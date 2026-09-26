<?php
/**
 * Ability: allyworker/create-upload-link
 *
 * @package AllyWorker
 * @since   1.0.0
 */

declare( strict_types=1 );

namespace AllyWorker\Abilities\Files;

use AllyWorker\Abilities\AbstractAbility;
use AllyWorker\REST\UploadEndpoint;

/**
 * Class CreateUploadLink
 *
 * @since 1.0.0
 */
class CreateUploadLink extends AbstractAbility {

	/**
	 * File extensions that a common host handler configuration may execute as
	 * PHP (or another server-side language), not just the literal ".php".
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
	 * Browser-executable script and stylesheet extensions.
	 *
	 * Uploading these files to ABSPATH (which includes active theme and plugin
	 * directories) constitutes arbitrary script/style injection — a browser-side
	 * equivalent of the server-side PHP execution risk. WordPress.org guidelines
	 * prohibit plugins from enabling this in the free tier.
	 *
	 * AllyWorker Pro provides JavaScript/CSS upload support for development and
	 * staging environments via the sandbox-restricted file-write ability.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const BROWSER_SCRIPT_EXTENSIONS = [
		// JavaScript variants.
		'js', 'mjs', 'cjs',
		// Stylesheet variants.
		'css', 'scss', 'sass', 'less',
	];

	/**
	 * Exact filenames (case-insensitive) that control server execution
	 * behavior and must never be uploaded, regardless of extension.
	 *
	 * @since 1.0.0
	 * @var list<string>
	 */
	private const EXECUTABLE_BASENAMES = [
		'.htaccess', '.htpasswd', '.php.ini', '.user.ini', 'php.ini', 'web.config',
	];

	/** {@inheritDoc} */
	public function get_category(): string {
		return 'allyworker-general';
	}

	/** {@inheritDoc} */
	public function get_name(): string {
		return 'allyworker/create-upload-link';
	}

	/** {@inheritDoc} */
	public function get_label(): string {
		return __( 'Create Upload Link', 'allyworker' );
	}

	/** {@inheritDoc} */
	public function get_description(): string {
		return __( 'Creates a temporary upload endpoint and header-only bearer token that external tools (e.g. curl) can use to upload one file into the WordPress filesystem. Accepts raw PUT/POST bodies and multipart/form-data with a field named "file".', 'allyworker' );
	}

	/** {@inheritDoc} */
	public function get_input_schema(): array {
		return [
			'type'                 => 'object',
			'properties'           => [
				'path'               => [
					'type'        => 'string',
					'description' => 'Destination file path. Relative paths are resolved from the WordPress root (ABSPATH).',
					'minLength'   => 1,
				],
				'expires_in'         => [
					'type'        => 'integer',
					'description' => 'Seconds before the upload token expires. Minimum 30, maximum 3600.',
					'default'     => 900,
					'minimum'     => 30,
					'maximum'     => 3600,
				],
				'max_bytes'          => [
					'type'        => 'integer',
					'description' => 'Maximum upload size in bytes accepted by this endpoint. Default is 536870912 (512 MiB).',
					'default'     => 536_870_912,
					'minimum'     => 1,
				],
				'overwrite'          => [
					'type'        => 'boolean',
					'description' => 'Whether the upload may replace an existing destination file.',
					'default'     => false,
				],
				'create_directories' => [
					'type'        => 'boolean',
					'description' => 'Whether to create parent directories if they do not exist.',
					'default'     => true,
				],
			],
			'required'             => [ 'path' ],
			'additionalProperties' => false,
		];
	}

	/** {@inheritDoc} */
	public function get_output_schema(): array {
		return [
			'type'       => 'object',
			'properties' => [
				'upload_url'    => [
					'type'        => 'string',
					'description' => 'Temporary upload endpoint URL.',
				],
				'upload_token'  => [
					'type'        => 'string',
					'description' => 'Temporary bearer token. Send as the token_header value.',
				],
				'token_header'  => [
					'type'        => 'string',
					'description' => 'HTTP header that must carry upload_token.',
				],
				'method'        => [
					'type'        => 'string',
					'description' => 'Recommended HTTP method.',
				],
				'path'          => [
					'type'        => 'string',
					'description' => 'Absolute destination path.',
				],
				'expires_at'    => [
					'type'        => 'integer',
					'description' => 'Unix timestamp when the upload token expires.',
				],
				'max_bytes'     => [
					'type'        => 'integer',
					'description' => 'Maximum upload size accepted by the endpoint.',
				],
				'overwrite'     => [
					'type'        => 'boolean',
					'description' => 'Whether existing files may be replaced.',
				],
				'curl_examples' => [
					'type'        => 'array',
					'description' => 'Example curl commands. Replace /path/to/local-file with the local file to upload.',
					'items'       => [ 'type' => 'string' ],
				],
			],
		];
	}

	/** {@inheritDoc} */
	public function get_annotations(): array {
		return [
			'readonly'    => false,
			'destructive' => false,
			'idempotent'  => false,
		];
	}

	/** {@inheritDoc} */
	public function get_instructions(): string {
		return implode(
			"\n",
			[
				'Use this when a file is too large or inconvenient to send through the MCP JSON transport.',
				'Recommended curl form: curl -X PUT -H "$token_header: $upload_token" --data-binary @/path/to/local-file "$upload_url"',
				'Multipart form is also accepted: curl -H "$token_header: $upload_token" -F file=@/path/to/local-file "$upload_url"',
				'Server-executable files (*.php and variants, *.cgi, *.pl, *.py, *.sh, *.asp/*.aspx, *.jsp, etc.) and server-configuration files (.htaccess, php.ini, .user.ini, web.config) cannot be uploaded. Browser-script and stylesheet files (*.js, *.mjs, *.cjs, *.css, *.scss, *.sass, *.less) are also blocked to prevent modification of active theme and plugin assets. This ability is for non-executable content files only.',
			]
		);
	}

	/** {@inheritDoc} */
	public function execute( array $input ): array|\WP_Error {
		if ( empty( $input['path'] ) || ! is_string( $input['path'] ) ) {
			return new \WP_Error( 'allyworker_invalid_input', __( 'path must be a non-empty string.', 'allyworker' ) );
		}

		// Resolve and validate the destination path.
		$path = (string) $input['path'];
		if ( ! str_starts_with( $path, '/' ) && ! str_starts_with( $path, '\\' )
			&& ! ( strlen( $path ) >= 2 && ':' === $path[1] ) ) {
			$path = ABSPATH . $path;
		}

		// Server-executable and server-configuration file uploads are not supported in
		// the free plugin. Uploading executable files via the MCP API and having them
		// auto-execute via a sandbox loader (or a host's handler configuration for
		// non-".php" extensions such as ".phtml") constitutes an arbitrary code
		// execution path. The free plugin intentionally has no such path. AllyWorker
		// Pro provides PHP execution capabilities for development and staging
		// environments via allyworker/php-execute and allyworker/file-write
		// (sandbox-restricted).
		$extension    = strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
		$is_exec_file = in_array( $extension, self::EXECUTABLE_EXTENSIONS, true )
			|| in_array( strtolower( basename( $path ) ), self::EXECUTABLE_BASENAMES, true );
		if ( $is_exec_file ) {
			return new \WP_Error(
				'php_upload_not_supported',
				// phpcs:ignore Generic.Files.LineLength -- long translatable string
				__( 'Uploading PHP and server-configuration files is not supported in AllyWorker free. Use AllyWorker Pro for development and staging environments.', 'allyworker' )
			);
		}

		// Uploading JavaScript or CSS files anywhere under ABSPATH (including active
		// theme and plugin directories) constitutes arbitrary browser-script injection,
		// which is prohibited by WordPress.org plugin guidelines.
		// AllyWorker Pro supports JS/CSS uploads for development environments.
		if ( in_array( $extension, self::BROWSER_SCRIPT_EXTENSIONS, true ) ) {
			return new \WP_Error(
				'browser_script_upload_not_supported',
				// phpcs:ignore Generic.Files.LineLength -- long translatable string
				__( 'Uploading JavaScript and CSS files is not supported in AllyWorker free to prevent modification of active theme and plugin assets. Use AllyWorker Pro for development and staging environments.', 'allyworker' )
			);
		}

		$expires_in         = max( 30, min( 3600, (int) ( $input['expires_in'] ?? 900 ) ) );
		$max_bytes          = max( 1, (int) ( $input['max_bytes'] ?? 536_870_912 ) );
		$expires_at         = time() + $expires_in;
		$overwrite          = true === ( $input['overwrite'] ?? false );
		$create_directories = false !== ( $input['create_directories'] ?? true );

		$payload = [
			'path'               => $path,
			'expires_at'         => $expires_at,
			'max_bytes'          => $max_bytes,
			'overwrite'          => $overwrite,
			'create_directories' => $create_directories,
		];

		$token = UploadEndpoint::sign_payload( $payload );
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$upload_url   = rest_url( 'allyworker/v1/upload' );
		$token_header = 'X-AllyWorker-Upload-Token';

		return [
			'upload_url'    => $upload_url,
			'upload_token'  => $token,
			'token_header'  => $token_header,
			'method'        => 'PUT',
			'path'          => $path,
			'expires_at'    => $expires_at,
			'max_bytes'     => $max_bytes,
			'overwrite'     => $overwrite,
			'curl_examples' => [
				sprintf(
					'curl -X PUT -H "%s: $upload_token" --data-binary @/path/to/local-file %s',
					$token_header,
					escapeshellarg( $upload_url )
				),
				sprintf(
					'curl -H "%s: $upload_token" -F file=@/path/to/local-file %s',
					$token_header,
					escapeshellarg( $upload_url )
				),
			],
		];
	}
}
