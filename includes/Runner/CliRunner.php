<?php
/**
 * CLI Runner — WP-CLI subprocess wrapper.
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Runner;

/**
 * Class CliRunner
 *
 * @since 1.0.0
 */
class CliRunner {

	/** @var self|null */
	private static ?self $instance = null;

	/**
	 * Private constructor — use instance() to get the singleton.
	 */
	private function __construct() {}

	/**
	 * Return the singleton instance of CliRunner.
	 *
	 * @since 1.0.0
	 * @return self
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Run a WP-CLI command and return combined output.
	 *
	 * @since 1.0.0
	 * @param string $command  Arguments without the leading "wp".
	 * @param int    $timeout  Seconds before the process is killed.
	 * @return string Combined stdout + stderr.
	 *
	 * @throws \RuntimeException When WP-CLI is not found or process fails to open.
	 */
	public function run( string $command, int $timeout = 30 ): string {
		$wp  = $this->locate_binary();
		$cmd = escapeshellcmd( $wp )
			. ' ' . $command
			. ' --path=' . escapeshellarg( ABSPATH )
			. ' --no-color 2>&1';

		$descriptors = [
			0 => [ 'pipe', 'r' ],
			1 => [ 'pipe', 'w' ],
			2 => [ 'pipe', 'w' ],
		];

		// phpcs:ignore WordPress.WP.AlternativeFunctions.proc_open_proc_open, Generic.PHP.ForbiddenFunctions.Found -- proc_open is required for WP-CLI subprocess management
		$process = proc_open( $cmd, $descriptors, $pipes, ABSPATH, $this->safe_env() );

		if ( ! is_resource( $process ) ) {
			throw new \RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message, not HTML output
				__( 'AllyWorker: Failed to open WP-CLI subprocess.', 'allyworker' )
			);
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pipe I/O from proc_open; WP_Filesystem has no equivalent
		fclose( $pipes[0] );

		$output   = '';
		$deadline = time() + $timeout;

		while ( ! feof( $pipes[1] ) ) {
			if ( time() > $deadline ) {
				proc_terminate( $process );
				$output .= "\n[AllyWorker] Command timed out after {$timeout}s.";
				break;
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- pipe I/O from proc_open
			$chunk = fread( $pipes[1], 4096 );
			if ( false !== $chunk ) {
				$output .= $chunk;
			}
		}

		$stderr = stream_get_contents( $pipes[2] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pipe I/O from proc_open
		fclose( $pipes[1] );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- pipe I/O from proc_open
		fclose( $pipes[2] );
		proc_close( $process );

		if ( $stderr ) {
			$output .= "\n[stderr]\n" . $stderr;
		}

		return $output ?: '[No output]';
	}

	/**
	 * Locate the WP-CLI binary.
	 *
	 * @return string Absolute path to the WP-CLI binary.
	 * @throws \RuntimeException When not found.
	 */
	private function locate_binary(): string {
		$candidates = [
			ABSPATH . 'wp-cli.phar',
			'/usr/local/bin/wp',
			'/usr/bin/wp',
		];

		// Use which as last resort — escapeshellcmd before exec.
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_shell_exec -- fallback WP-CLI location detection
		$which = trim( (string) shell_exec( escapeshellcmd( 'which wp' ) . ' 2>/dev/null' ) );
		if ( $which ) {
			$candidates[] = $which;
		}

		foreach ( $candidates as $path ) {
			if ( $path && file_exists( $path ) && is_executable( $path ) ) {
				return $path;
			}
		}

		throw new \RuntimeException( // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception message, not HTML output
			__( 'AllyWorker: WP-CLI not found. Install WP-CLI to use this ability.', 'allyworker' )
		);
	}

	/**
	 * Build subprocess environment with credentials stripped.
	 *
	 * @return array<string, string>
	 */
	private function safe_env(): array {
		$env = getenv();
		if ( ! is_array( $env ) ) {
			return [];
		}
		unset( $env['HTTP_AUTHORIZATION'], $env['ALLYWORKER_SECRET'] );
		return $env;
	}
}
