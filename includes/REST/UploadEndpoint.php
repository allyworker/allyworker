<?php
/**
 * Signed file upload REST endpoint.
 *
 * Provides a temporary, header-authenticated upload URL that external tools
 * (e.g. curl) can use to upload files directly into the WordPress filesystem
 * without sending the file through the MCP JSON transport.
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\REST;

use AllyWorker\Admin\AbilityPolicy;

/**
 * Class UploadEndpoint
 *
 * @since 1.0.0
 */
class UploadEndpoint {

	private const ROUTE_NAMESPACE = 'allyworker/v1';
	private const ROUTE           = '/upload';

	/**
	 * File extensions that a common host handler configuration may execute as
	 * PHP (or another server-side language), not just the literal ".php".
	 * Kept in sync with CreateUploadLink::EXECUTABLE_EXTENSIONS.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const EXECUTABLE_EXTENSIONS = [
		'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8',
		'phps', 'pht', 'phtml', 'phar',
		'cgi', 'pl', 'py', 'rb', 'sh', 'bash',
		'asp', 'aspx', 'ashx', 'asmx', 'cer', 'jsp', 'jspx', 'jsw', 'jsv', 'jhtml',
		'cfm', 'cfc', 'shtml', 'exe', 'dll', 'so', 'action',
	];

	/**
	 * Exact filenames (case-insensitive) that control server execution
	 * behavior and must never be uploaded, regardless of extension.
	 * Kept in sync with CreateUploadLink::EXECUTABLE_BASENAMES.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const EXECUTABLE_BASENAMES = [
		'.htaccess', '.htpasswd', '.php.ini', '.user.ini', 'php.ini', 'web.config',
	];

	/**
	 * Browser-executable script and stylesheet extensions blocked at the transport
	 * layer. The free plugin must not allow uploading JS or CSS to paths under
	 * ABSPATH (including active theme/plugin assets), as this constitutes arbitrary
	 * browser-script insertion prohibited by WordPress.org plugin guidelines.
	 *
	 * This list is intentionally enforced here — at the endpoint level — in
	 * addition to CreateUploadLink::BROWSER_SCRIPT_EXTENSIONS, so that stale
	 * signed tokens issued before the block was introduced cannot bypass the guard.
	 *
	 * JS/CSS upload support is available in AllyWorker Pro via the
	 * allyworker/script-upload-link ability (allyworker-pro/v1/script-upload).
	 *
	 * Kept in sync with CreateUploadLink::BROWSER_SCRIPT_EXTENSIONS.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const BROWSER_SCRIPT_EXTENSIONS = [ 'js', 'mjs', 'cjs', 'css', 'scss', 'sass', 'less' ];

	/**
	 * Wire the rest_api_init hook.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	/**
	 * Register the upload REST route.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE,
			[
				'methods'             => [ 'POST', 'PUT' ],
				'callback'            => [ self::class, 'handle' ],
				'permission_callback' => '__return_true',
			]
		);
	}

	/**
	 * Sign an upload-link payload into a bearer token.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $payload
	 * @return string|\WP_Error
	 */
	public static function sign_payload( array $payload ): string|\WP_Error {
		$json = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $json ) ) {
			return new \WP_Error( 'upload_token_encode_failed', 'Could not encode upload token payload.' );
		}

		$body      = self::base64url_encode( $json );
		$signature = hash_hmac( 'sha256', $body, self::token_secret(), true );

		return $body . '.' . self::base64url_encode( $signature );
	}

	/**
	 * Verify a bearer token and return its payload.
	 *
	 * @since 1.0.0
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function verify_token( string $token ): array|\WP_Error {
		$parts = explode( '.', $token, 2 );
		if ( 2 !== count( $parts ) ) {
			return new \WP_Error( 'invalid_upload_token', 'Invalid upload token.', [ 'status' => 401 ] );
		}

		[ $body, $sig ] = $parts;

		$expected = self::base64url_encode(
			hash_hmac( 'sha256', $body, self::token_secret(), true )
		);
		if ( ! hash_equals( $expected, $sig ) ) {
			return new \WP_Error( 'invalid_upload_token', 'Invalid upload token signature.', [ 'status' => 401 ] );
		}

		$json = self::base64url_decode( $body );
		if ( false === $json ) {
			return new \WP_Error( 'invalid_upload_token', 'Invalid upload token payload.', [ 'status' => 401 ] );
		}

		/** @var array<string, mixed>|null $decoded */
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'invalid_upload_token', 'Invalid upload token payload.', [ 'status' => 401 ] );
		}

		$payload = [
			'path'               => $decoded['path'] ?? null,
			'expires_at'         => $decoded['expires_at'] ?? null,
			'max_bytes'          => $decoded['max_bytes'] ?? null,
			'overwrite'          => $decoded['overwrite'] ?? null,
			'create_directories' => $decoded['create_directories'] ?? null,
		];

		$expires_at = (int) $payload['expires_at'];
		if ( $expires_at < time() ) {
			return new \WP_Error( 'upload_token_expired', 'Upload token has expired.', [ 'status' => 401 ] );
		}

		return $payload;
	}

	/**
	 * Handle a signed upload request.
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request Incoming REST request.
	 * @return array<string, mixed>|\WP_Error
	 */
	public static function handle( \WP_REST_Request $request ): array|\WP_Error {
		if ( ! self::abilities_enabled() ) {
			return new \WP_Error( 'allyworker_disabled', 'AllyWorker abilities are disabled.', [ 'status' => 403 ] );
		}

		// A previously issued token must be rejected if the create-upload-link
		// ability has since been disabled individually in Ability Settings.
		// Tokens carry no ability-state snapshot — we re-check on every request.
		if ( ! AbilityPolicy::is_enabled( 'allyworker/create-upload-link' ) ) {
			return new \WP_Error( 'ability_disabled', 'The upload-link ability is currently disabled.', [ 'status' => 403 ] );
		}

		$token = self::get_token_from_request( $request );
		if ( '' === $token ) {
			return new \WP_Error( 'missing_upload_token', 'Missing upload token.', [ 'status' => 401 ] );
		}

		$payload = self::verify_token( $token );
		if ( is_wp_error( $payload ) ) {
			return $payload;
		}

		$destination = self::prepare_destination( $payload );
		if ( is_wp_error( $destination ) ) {
			return $destination;
		}

		$source = self::open_source( $request );
		if ( is_wp_error( $source ) ) {
			return $source;
		}

		$stream = $source['stream'];
		$result = $destination['overwrite']
			? self::overwrite_stream( $stream, $destination['path'], $destination['max_bytes'] )
			: self::create_stream( $stream, $destination['path'], $destination['max_bytes'] );

		fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		clearstatcache( true, $destination['path'] );

		return [
			'path'                => $destination['path'],
			'bytes_written'       => $result['bytes_written'],
			'created'             => $result['created'],
			'directories_created' => $destination['directories_created'],
			'size'                => filesize( $destination['path'] ),
			'source'              => $source['source'],
			'filename'            => $source['filename'],
		];
	}


	/**
	 * Resolve and validate the upload destination from a verified token payload.
	 *
	 * @since 1.0.0
	 * @param array<string, mixed> $payload
	 * @return array{path: string, max_bytes: int, overwrite: bool, directories_created: array<int, string>}|\WP_Error
	 */
	private static function prepare_destination( array $payload ): array|\WP_Error {
		if ( ! is_string( $payload['path'] ) || '' === $payload['path'] ) {
			return new \WP_Error( 'invalid_upload_token', 'Upload token does not contain a valid path.', [ 'status' => 401 ] );
		}

		try {
			$resolved = self::resolve_path( $payload['path'] );
		} catch ( \InvalidArgumentException $e ) {
			return new \WP_Error( 'path_outside_base', $e->getMessage(), [ 'status' => 400 ] );
		}

		// Reject writes through a final symlink.
		if ( is_link( $resolved ) ) {
			return new \WP_Error( 'symlink_write_rejected', sprintf( 'Refusing to write through symlink path: %s', $resolved ) );
		}

		// PHP files and execution-control files must stay in the sandbox.
		$sandbox_error = self::check_php_execution_sandbox( $resolved );
		if ( is_wp_error( $sandbox_error ) ) {
			return $sandbox_error;
		}

		// Browser-script and stylesheet files (JS, CSS, SCSS, etc.) are blocked at
		// the transport layer. Uploading these to ABSPATH constitutes arbitrary
		// browser-script injection, which is prohibited for free WordPress.org plugins.
		// This check mirrors CreateUploadLink::BROWSER_SCRIPT_EXTENSIONS and is
		// enforced here so that stale tokens cannot bypass the ability-level guard.
		// Pro-signed tokens use the separate allyworker-pro/v1/script-upload route.
		$browser_script_error = self::check_browser_script( $resolved );
		if ( is_wp_error( $browser_script_error ) ) {
			return $browser_script_error;
		}

		$parent_dir          = dirname( $resolved );
		$directories_created = [];

		if ( ! is_dir( $parent_dir ) ) {
			if ( true !== $payload['create_directories'] ) {
				return new \WP_Error( 'directory_not_found', sprintf( 'Parent directory does not exist: %s', $parent_dir ) );
			}

			$directories_created = self::ensure_parent_dir( $parent_dir );
			if ( is_wp_error( $directories_created ) ) {
				return $directories_created;
			}
		}

		if ( ! wp_is_writable( $parent_dir ) ) {
			return new \WP_Error( 'directory_not_writable', sprintf( 'Parent directory is not writable: %s', $parent_dir ) );
		}

		return [
			'path'                => $resolved,
			'max_bytes'           => max( 1, (int) $payload['max_bytes'] ),
			'overwrite'           => true === $payload['overwrite'],
			'directories_created' => $directories_created,
		];
	}


	/**
	 * Open the uploaded file as a stream (multipart or raw body).
	 *
	 * @since 1.0.0
	 * @param \WP_REST_Request $request
	 * @return array{stream: resource, source: string, filename: string}|\WP_Error
	 */
	private static function open_source( \WP_REST_Request $request ): array|\WP_Error {
		$files = $request->get_file_params();
		foreach ( $files as $field => $candidate ) {
			if ( 'file' === $field || 1 === count( $files ) ) {
				return self::open_multipart_source( $candidate );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$stream = fopen( 'php://input', 'rb' );
		if ( false === $stream ) {
			return new \WP_Error( 'upload_read_failed', 'Could not read upload request body.' );
		}

		return [
			'stream'   => $stream,
			'source'   => 'raw',
			'filename' => '',
		];
	}

	/**
	 * Open a multipart upload as a stream.
	 *
	 * @since 1.0.0
	 * @param array<array-key, mixed> $file
	 * @return array{stream: resource, source: string, filename: string}|\WP_Error
	 */
	private static function open_multipart_source( array $file ): array|\WP_Error {
		$error = (int) ( $file['error'] ?? UPLOAD_ERR_NO_FILE );
		if ( UPLOAD_ERR_OK !== $error ) {
			return new \WP_Error( 'upload_failed', self::upload_error_message( $error ) );
		}

		$tmp_name = is_string( $file['tmp_name'] ?? null ) ? (string) $file['tmp_name'] : '';
		if ( '' === $tmp_name || ! is_uploaded_file( $tmp_name ) ) {
			return new \WP_Error( 'invalid_upload', 'The multipart upload did not contain a valid uploaded file.' );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$stream = fopen( $tmp_name, 'rb' );
		if ( false === $stream ) {
			return new \WP_Error( 'upload_read_failed', 'Could not read uploaded file.' );
		}

		$name = is_string( $file['name'] ?? null ) ? sanitize_file_name( (string) $file['name'] ) : '';

		return [
			'stream'   => $stream,
			'source'   => 'multipart',
			'filename' => $name,
		];
	}

	/**
	 * Write an upload stream to a new (non-existent) destination file.
	 *
	 * @since 1.0.0
	 * @param resource $source
	 * @return array{bytes_written: int, created: bool}|\WP_Error
	 */
	private static function create_stream( $source, string $resolved, int $max_bytes ): array|\WP_Error {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$target = fopen( $resolved, 'xb' );
		if ( false === $target ) {
			if ( file_exists( $resolved ) ) {
				return new \WP_Error( 'file_exists', sprintf( 'Destination already exists: %s', $resolved ) );
			}
			return new \WP_Error( 'upload_write_failed', sprintf( 'Could not open destination for writing: %s', $resolved ) );
		}

		$bytes_written = self::copy_limited_stream( $source, $target, $max_bytes );
		fclose( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( is_wp_error( $bytes_written ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $resolved );
			return $bytes_written;
		}

		chmod( $resolved, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		return [
			'bytes_written' => $bytes_written,
			'created'       => true,
		];
	}

	/**
	 * Write an upload stream, replacing the destination if it already exists.
	 *
	 * @since 1.0.0
	 * @param resource $source
	 * @return array{bytes_written: int, created: bool}|\WP_Error
	 */
	private static function overwrite_stream( $source, string $resolved, int $max_bytes ): array|\WP_Error {
		$created = ! file_exists( $resolved );
		$tmp     = tempnam( dirname( $resolved ), '.allyworker-upload-' );
		if ( false === $tmp ) {
			return new \WP_Error( 'upload_temp_failed', sprintf( 'Could not create temporary upload file in: %s', dirname( $resolved ) ) );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$target = fopen( $tmp, 'wb' );
		if ( false === $target ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $tmp );
			return new \WP_Error( 'upload_write_failed', sprintf( 'Could not open destination for writing: %s', $resolved ) );
		}

		$bytes_written = self::copy_limited_stream( $source, $target, $max_bytes );
		fclose( $target ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		if ( is_wp_error( $bytes_written ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $tmp );
			return $bytes_written;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
		if ( ! rename( $tmp, $resolved ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
			@unlink( $tmp );
			return new \WP_Error( 'upload_move_failed', sprintf( 'Could not move uploaded file into place: %s', $resolved ) );
		}

		chmod( $resolved, 0644 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod

		return [
			'bytes_written' => $bytes_written,
			'created'       => $created,
		];
	}

	/**
	 * Copy a stream while enforcing a byte limit.
	 *
	 * @since 1.0.0
	 * @param resource $source
	 * @param resource $target
	 * @return int|\WP_Error
	 */
	private static function copy_limited_stream( $source, $target, int $max_bytes ): int|\WP_Error {
		$bytes_written = 0;
		while ( ! feof( $source ) ) {
			$chunk = fread( $source, 1_048_576 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
			if ( false === $chunk ) {
				return new \WP_Error( 'upload_read_failed', 'Could not read upload stream.' );
			}
			if ( '' === $chunk ) {
				continue;
			}

			$bytes_written += strlen( $chunk );
			if ( $bytes_written > $max_bytes ) {
				return new \WP_Error(
					'upload_too_large',
					sprintf( 'Upload exceeds the signed URL limit of %d bytes.', $max_bytes )
				);
			}

			$written = fwrite( $target, $chunk ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
			if ( false === $written || $written !== strlen( $chunk ) ) {
				// fwrite() may return an integer < strlen($chunk) on a partial write
				// (e.g. disk-full condition) without returning false. Treat any
				// partial write as a failure to avoid silently truncated uploads.
				return new \WP_Error( 'upload_write_failed', 'Could not write upload stream.' );
			}
		}

		return $bytes_written;
	}

	/**
	 * Resolve a path and ensure it stays within ABSPATH.
	 *
	 * @since 1.0.0
	 * @throws \InvalidArgumentException When path is outside allowed roots.
	 * @return string
	 */
	private static function resolve_path( string $path ): string {
		// Prepend ABSPATH to relative paths.
		if ( ! str_starts_with( $path, '/' ) && ! str_starts_with( $path, '\\' )
			&& ! ( strlen( $path ) >= 2 && ':' === $path[1] ) ) {
			$path = ABSPATH . $path;
		}

		// Canonicalize by resolving '..' and '.' components BEFORE the prefix check.
		// A raw str_starts_with on a path like /var/www/html/../../etc/passwd would
		// pass the prefix check even though the resolved path leaves ABSPATH.
		$slash_path = str_replace( '\\', '/', $path );
		$parts      = [];
		foreach ( explode( '/', $slash_path ) as $part ) {
			if ( '..' === $part ) {
				array_pop( $parts );
			} elseif ( '.' !== $part && '' !== $part ) {
				$parts[] = $part;
			}
		}
		$normalized_path = rtrim( ( str_starts_with( $slash_path, '/' ) ? '/' : '' ) . implode( '/', $parts ), '/' );

		$allowed_bases = [
			rtrim( str_replace( '\\', '/', ABSPATH ), '/' ),
			rtrim( str_replace( '\\', '/', sys_get_temp_dir() ), '/' ),
		];

		// String-based check against canonicalized path.
		$passes_string_check = false;
		foreach ( $allowed_bases as $base ) {
			if ( str_starts_with( $normalized_path, $base . '/' ) || $normalized_path === $base ) {
				$passes_string_check = true;
				break;
			}
		}

		if ( ! $passes_string_check ) {
			throw new \InvalidArgumentException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message, not HTML output
				__( 'Path traversal outside WordPress root is not allowed.', 'allyworker' )
			);
		}

		// Symlink check: if the parent directory already exists, resolve it via
		// realpath() and re-validate. A string-based check does not catch symlinks
		// in intermediate path components that point outside the allowed bases
		// (e.g. /var/www/html/wp-content/uploads/evil-link/../../etc/passwd where
		// evil-link is a symlink to a parent directory).
		$parent_dir = dirname( $path );
		if ( is_dir( $parent_dir ) ) {
			$real_parent = realpath( $parent_dir );
			if ( false !== $real_parent ) {
				$real_normalized   = rtrim( str_replace( '\\', '/', $real_parent ), '/' );
				$passes_real_check = false;
				foreach ( $allowed_bases as $base ) {
					if ( str_starts_with( $real_normalized, $base . '/' ) || $real_normalized === $base ) {
						$passes_real_check = true;
						break;
					}
				}
				if ( ! $passes_real_check ) {
					throw new \InvalidArgumentException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message, not HTML output
						__( 'Path traversal outside WordPress root is not allowed.', 'allyworker' )
					);
				}
			}
		}

		return $path;
	}

	/**
	 * Determine whether a file extension or name requires the sandbox.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private static function path_requires_sandbox( string $path ): bool {
		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( in_array( $extension, self::EXECUTABLE_EXTENSIONS, true ) ) {
			return true;
		}

		return in_array(
			strtolower( basename( $path ) ),
			self::EXECUTABLE_BASENAMES,
			true
		);
	}

	/**
	 * Block PHP and server-configuration file uploads unconditionally.
	 *
	 * The free plugin has no arbitrary PHP execution path. This check runs
	 * inside prepare_destination() — after token verification — so a
	 * hand-crafted token cannot bypass the block that CreateUploadLink applies
	 * at token-issuance time.
	 *
	 * @since 1.0.0
	 * @return true|\WP_Error
	 */
	private static function check_php_execution_sandbox( string $path ): bool|\WP_Error {
		if ( ! self::path_requires_sandbox( $path ) ) {
			return true;
		}

		return new \WP_Error(
			'php_upload_not_supported',
			// phpcs:ignore Generic.Files.LineLength -- long error message
			'Uploading PHP and server-configuration files is not supported. Use AllyWorker Pro for development and staging environments.'
		);
	}

	/**
	 * Block browser-script and stylesheet file uploads at the transport layer.
	 *
	 * Uploading JS or CSS files to any path under ABSPATH (including active theme
	 * and plugin directories) constitutes arbitrary browser-script insertion, which
	 * is prohibited for free WordPress.org plugins. This mirrors the ability-level
	 * guard in CreateUploadLink so that stale signed tokens cannot bypass it.
	 *
	 * JS/CSS upload support is available in AllyWorker Pro via
	 * allyworker/script-upload-link (endpoint: allyworker-pro/v1/script-upload).
	 *
	 * @since 1.0.0
	 * @return true|\WP_Error
	 */
	private static function check_browser_script( string $path ): bool|\WP_Error {
		$extension = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		if ( ! in_array( $extension, self::BROWSER_SCRIPT_EXTENSIONS, true ) ) {
			return true;
		}

		return new \WP_Error(
			'browser_script_upload_not_supported',
			// phpcs:ignore Generic.Files.LineLength -- long error message
			'Uploading JavaScript and CSS files is not supported in AllyWorker free. Use AllyWorker Pro (allyworker/script-upload-link) for development and staging environments.'
		);
	}

	/**
	 * Create a parent directory tree and return the list of directories created.
	 *
	 * @since 1.0.0
	 * @return array<int, string>|\WP_Error
	 */
	private static function ensure_parent_dir( string $parent_dir ): array|\WP_Error {
		if ( is_dir( $parent_dir ) ) {
			return [];
		}

		// Collect which directories will be created.
		$cursor       = $parent_dir;
		$dirs_to_make = [];
		while ( ! is_dir( $cursor ) ) {
			$dirs_to_make[] = $cursor;
			$cursor         = dirname( $cursor );
		}
		$dirs_created = array_reverse( $dirs_to_make );

		if ( ! wp_mkdir_p( $parent_dir ) ) {
			return new \WP_Error( 'mkdir_failed', sprintf( 'Failed to create directory: %s', $parent_dir ) );
		}

		return $dirs_created;
	}

	/**
	 * Extract the upload token from the request (custom header or Bearer).
	 *
	 * @since 1.0.0
	 * @return string
	 */
	public static function get_token_from_request( \WP_REST_Request $request ): string {
		$header = $request->get_header( 'x-allyworker-upload-token' );
		if ( is_string( $header ) && '' !== trim( $header ) ) {
			return trim( $header );
		}

		$auth = $request->get_header( 'authorization' );
		if ( ! is_string( $auth ) ) {
			return '';
		}

		if ( preg_match( '/^\s*Bearer\s+(.+?)\s*$/i', $auth, $matches ) === 1 ) {
			return trim( $matches[1] );
		}

		return '';
	}

	/**
	 * Return the HMAC signing secret.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function token_secret(): string {
		return wp_salt( 'auth' ) . '|' . wp_salt( 'secure_auth' ) . '|allyworker-upload-link';
	}

	/**
	 * Base64url-encode a binary string.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function base64url_encode( string $value ): string {
		return rtrim( strtr( base64_encode( $value ), '+/', '-_' ), '=' );
	}

	/**
	 * Base64url-decode a string. Returns false on invalid input.
	 *
	 * @since 1.0.0
	 * @return string|false
	 */
	private static function base64url_decode( string $value ): string|false {
		$padding = strlen( $value ) % 4;
		if ( 0 !== $padding ) {
			$value .= str_repeat( '=', 4 - $padding );
		}

		return base64_decode( strtr( $value, '-_', '+/' ), true );
	}

	/**
	 * Human-readable PHP upload error message.
	 *
	 * @since 1.0.0
	 * @return string
	 */
	private static function upload_error_message( int $error ): string {
		return match ( $error ) {
			UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Uploaded file exceeds the configured PHP upload size limit.',
			UPLOAD_ERR_PARTIAL                        => 'The file was only partially uploaded.',
			UPLOAD_ERR_NO_FILE                        => 'No file was uploaded.',
			UPLOAD_ERR_NO_TMP_DIR                     => 'The server is missing a temporary upload directory.',
			UPLOAD_ERR_CANT_WRITE                     => 'The server could not write the uploaded file to disk.',
			UPLOAD_ERR_EXTENSION                      => 'A PHP extension stopped the file upload.',
			default                                   => 'The upload failed.',
		};
	}

	/**
	 * Check whether AllyWorker abilities are currently enabled.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private static function abilities_enabled(): bool {
		return (bool) get_option( 'allyworker_abilities_enabled', false );
	}
}
