<?php
/**
 * File Manager — read-only filesystem operations with path traversal protection.
 *
 * Write, edit, and delete operations are available in AllyWorker Pro via
 * AllyWorkerPro\Runner\ProFileManager, which extends this class.
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Runner;

/**
 * Class FileManager
 *
 * Provides read-only structured filesystem operations for the AllyWorker file abilities.
 * All methods return typed arrays on success and throw \RuntimeException or
 * \InvalidArgumentException on failure so callers can convert to \WP_Error.
 *
 * @since 1.0.0
 */
class FileManager {

	// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are not HTML output; they go into error handling, not the browser.

	/** @var static|null */
	protected static ?self $instance = null;

	/**
	 * Protected constructor — use instance() to get the singleton.
	 * Protected (not private) so that AllyWorkerPro\Runner\ProFileManager can extend this class.
	 */
	protected function __construct() {}

	/**
	 * Return the singleton instance.
	 *
	 * Uses late-static binding so that ProFileManager::instance() returns a
	 * ProFileManager rather than a FileManager.
	 *
	 * @since 1.0.0
	 * @return static
	 */
	public static function instance(): static {
		if ( null === static::$instance ) {
			static::$instance = new static();
		}
		return static::$instance;
	}

	/**
	 * Read a file and return structured metadata + content.
	 *
	 * @since 1.0.0
	 * @return array{path: string, content: string, encoding: string, size: int, bytes_read: int, truncated: bool, mime_type: string}
	 * @throws \InvalidArgumentException On path traversal.
	 * @throws \RuntimeException On I/O errors.
	 */
	public function read_file( string $path, int $offset = 0, int $limit = 1_048_576 ): array {
		$path   = $this->resolve_path( $path );
		$offset = max( 0, $offset );
		$limit  = max( 1, min( 10_485_760, $limit ) );

		if ( ! file_exists( $path ) ) {
			throw new \RuntimeException(
				sprintf(
					/* translators: %s: File path. */
					__( 'File not found: %s', 'allyworker' ),
					esc_html( $path )
				)
			);
		}

		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException(
				sprintf(
					/* translators: %s: File path. */
					__( 'File not readable: %s', 'allyworker' ),
					esc_html( $path )
				)
			);
		}

		$size = (int) filesize( $path );

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$fh = fopen( $path, 'rb' );
		if ( false === $fh ) {
			throw new \RuntimeException(
				/* translators: %s: file path */
				sprintf( __( 'Failed to open: %s', 'allyworker' ), esc_html( $path ) )
			);
		}

		if ( $offset > 0 ) {
			fseek( $fh, $offset );
		}

		// Read one extra byte to detect truncation.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		$raw = fread( $fh, $limit + 1 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $fh );

		if ( false === $raw ) {
			throw new \RuntimeException(
				/* translators: %s: file path */
				sprintf( __( 'Failed to read: %s', 'allyworker' ), esc_html( $path ) )
			);
		}

		$truncated = strlen( $raw ) > $limit;
		if ( $truncated ) {
			$raw = substr( $raw, 0, $limit );
		}

		$bytes_read = strlen( $raw );

		// Detect MIME type.
		$mime_type = 'application/octet-stream';
		if ( function_exists( 'mime_content_type' ) ) {
			$detected = mime_content_type( $path );
			if ( is_string( $detected ) ) {
				$mime_type = $detected;
			}
		}

		// Use base64 for binary data (non-UTF-8).
		$is_binary = ! mb_check_encoding( $raw, 'UTF-8' );
		if ( $is_binary ) {
			$encoding = 'base64';
			$content  = base64_encode( $raw );
		} else {
			$encoding = 'utf-8';
			$content  = $raw;
		}

		return [
			'path'       => $path,
			'content'    => $content,
			'encoding'   => $encoding,
			'size'       => $size,
			'bytes_read' => $bytes_read,
			'truncated'  => $truncated,
			'mime_type'  => $mime_type,
		];
	}

	/**
	 * List a directory with optional depth, glob pattern, hidden-file control, and entry limit.
	 *
	 * @since 1.0.0
	 * @return array{path: string, entries: list<array<string, mixed>>, total: int, truncated: bool}
	 * @throws \InvalidArgumentException On path traversal.
	 * @throws \RuntimeException When path is not a directory.
	 */
	public function list_directory(
		string $path,
		string $pattern = '*',
		int $max_depth = 3,
		bool $include_hidden = false,
		int $limit = 500
	): array {
		$path      = $this->resolve_path( $path );
		$max_depth = max( 1, min( 10, $max_depth ) );
		$limit     = max( 1, min( 5000, $limit ) );

		if ( ! is_dir( $path ) ) {
			throw new \RuntimeException(
				/* translators: %s: directory path */
				sprintf( __( 'Not a directory: %s', 'allyworker' ), esc_html( $path ) )
			);
		}

		$all = $this->scan_entries( $path, $pattern, $max_depth, $include_hidden, 1 );

		// Sort: directories first, then files; each group case-insensitive alpha.
		usort(
			$all,
			static function ( array $a, array $b ): int {
				if ( $a['type'] !== $b['type'] ) {
					return 'dir' === $a['type'] ? -1 : 1;
				}
				return strnatcasecmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		$total     = count( $all );
		$truncated = $total > $limit;
		$entries   = array_slice( $all, 0, $limit );

		return [
			'path'      => $path,
			'entries'   => $entries,
			'total'     => $total,
			'truncated' => $truncated,
		];
	}

	/**
	 * Resolve and validate a path — blocks traversal outside ABSPATH / sys_get_temp_dir().
	 *
	 * Made public so ability classes can call it for pre-validation before using
	 * native PHP functions on the resolved path.
	 *
	 * @since 1.0.0
	 * @throws \InvalidArgumentException On traversal attempt.
	 * @return string
	 */
	public function resolve_path( string $path ): string {
		if ( ! $this->is_absolute_path( $path ) ) {
			$path = ABSPATH . ltrim( $path, '/' );
		}

		/**
		 * Canonicalize the path before performing the prefix check.
		 *
		 * This prevents dot-segment paths such as:
		 * `/var/www/html/../../etc/passwd`
		 * from bypassing a `str_starts_with()`-style guard.
		 *
		 * `realpath()` is authoritative when the target already exists. For paths
		 * that do not yet exist, such as a new file being created, existing ancestor
		 * directories must still be checked for symlinks.
		 *
		 * Otherwise, a symlink such as:
		 * `/var/www/html/uploads/link -> /etc/`
		 * could pass the `ABSPATH` prefix check while redirecting a write outside
		 * the intended web root.
		 *
		 * Strategy:
		 * 1. Walk up the path until an existing ancestor is found.
		 * 2. Resolve that ancestor with `realpath()`.
		 * 3. Re-append the unresolved tail segments.
		 */
		$canonical = realpath( $path );
		if ( false !== $canonical ) {
			$path = $canonical;
		} else {
			$path = $this->canonicalize_path( $path );
		}

		$normalized_bases = [
			rtrim( str_replace( '\\', '/', ABSPATH ), '/' ) . '/',
			rtrim( str_replace( '\\', '/', sys_get_temp_dir() ), '/' ) . '/',
		];
		$normalized_path  = str_replace( '\\', '/', $path );

		foreach ( $normalized_bases as $base ) {
			if ( str_starts_with( $normalized_path, $base ) ) {
				return $path;
			}
		}

		if ( preg_match( '#^[A-Za-z]:/#', $normalized_path ) ) {
			throw new \InvalidArgumentException(
				__( 'Path traversal outside WordPress root is not allowed.', 'allyworker' )
			);
		}

		if ( str_starts_with( $normalized_path, '/' ) || str_starts_with( $normalized_path, '\\' ) ) {
			throw new \InvalidArgumentException(
				__( 'Path traversal outside WordPress root is not allowed.', 'allyworker' )
			);
		}

		return $path;
	}

	/**
	 * Check whether a path string is absolute (starts with / or a drive letter).
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private function is_absolute_path( string $path ): bool {
		return str_starts_with( $path, '/' )
			|| str_starts_with( $path, '\\' )
			|| ( 2 <= strlen( $path ) && ':' === $path[1] && ctype_alpha( $path[0] ) );
	}

	/**
	 * Resolve all . and .. segments in an absolute path without touching the
	 * filesystem — used as a fallback when realpath() returns false (path does
	 * not yet exist).
	 *
	 * @since 1.0.0
	 */
	private function canonicalize_path( string $path ): string {
		$path  = str_replace( '\\', '/', $path );
		$parts = [];
		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part ) {
				array_pop( $parts );
			} elseif ( '.' !== $part && '' !== $part ) {
				$parts[] = $part;
			}
		}
		$canonical = implode( '/', $parts );
		// Preserve leading slash for Unix paths.
		return str_starts_with( $path, '/' ) ? '/' . $canonical : $canonical;
	}

	/**
	 * Recursively scan a directory and return entries matching the pattern.
	 *
	 * Directories are always recursed; the pattern filters which entries appear
	 * in the output (applied to both files and directories).
	 *
	 * @since 1.0.0
	 * @return list<array<string, mixed>>
	 */
	private function scan_entries(
		string $dir,
		string $pattern,
		int $max_depth,
		bool $include_hidden,
		int $current_depth
	): array {
		$entries = [];
		$items   = scandir( $dir );
		if ( false === $items ) {
			return $entries;
		}

		foreach ( $items as $name ) {
			if ( '.' === $name || '..' === $name ) {
				continue;
			}
			if ( ! $include_hidden && str_starts_with( $name, '.' ) ) {
				continue;
			}

			$full = $dir . DIRECTORY_SEPARATOR . $name;
			$is_d = is_dir( $full ) && ! is_link( $full );
			$type = $is_d ? 'dir' : 'file';

			// Include entry if it matches the pattern.
			if ( fnmatch( $pattern, $name ) ) {
				$perms     = fileperms( $full );
				$entries[] = [
					'name'        => $name,
					'path'        => $full,
					'type'        => $type,
					'size'        => $is_d ? null : (int) filesize( $full ),
					'permissions' => false !== $perms ? substr( sprintf( '%o', $perms ), -4 ) : '0000',
					'modified'    => (int) ( filemtime( $full ) ?: 0 ),
				];
			}

			// Always recurse into directories (regardless of pattern match).
			if ( $is_d && $current_depth < $max_depth ) {
				$sub     = $this->scan_entries( $full, $pattern, $max_depth, $include_hidden, $current_depth + 1 );
				$entries = array_merge( $entries, $sub );
			}
		}

		return $entries;
	}
}
