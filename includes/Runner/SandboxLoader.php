<?php
/**
 * Sandbox Loader — manages the sandbox directory and fires the sandbox load action.
 *
 * The free plugin does not execute any sandbox PHP itself. load() fires the
 * 'allyworker_sandbox_load' action so that extensions (e.g. AllyWorker Pro)
 * can hook in and load files. Without an extension hooking that action, no
 * PHP files are executed.
 *
 * Usage from Plugin::init():
 *   $loader = new SandboxLoader();
 *   $loader->load(); // fires allyworker_sandbox_load when abilities are on
 *
 * The admin_notices hook (crash notice) is registered in __construct.
 * load() must be called explicitly from Plugin::init().
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Runner;

use AllyWorker\Admin\AdminMenu;

/**
 * Class SandboxLoader
 *
 * @since 1.0.0
 */
class SandboxLoader {

	/** Filename of the crash marker inside the sandbox directory. */
	private const CRASHED_MARKER = '.crashed';

	/** Absolute path to the sandbox directory. Set in register(). */
	private string $sandbox_dir;

	/** Absolute path to the .crashed marker file. Set in register(). */
	private string $crashed_file;

	/**
	 * Initialize sandbox paths and wire the admin notices hook.
	 *
	 * @since 1.0.0
	 */
	public function __construct() {
		$this->sandbox_dir  = ALLY_WORKER_SANDBOX_DIR;
		$this->crashed_file = $this->sandbox_dir . self::CRASHED_MARKER;

		add_action( 'admin_notices', [ $this, 'maybe_show_crash_notice' ] );
	}

	/**
	 * Fire the sandbox load action so extensions can load sandbox PHP files.
	 *
	 * The free plugin does not load any PHP files itself. Extensions such as
	 * AllyWorker Pro hook 'allyworker_sandbox_load' to provide that capability.
	 * This keeps the free plugin free of any arbitrary PHP execution path.
	 *
	 * Called explicitly from Plugin::init().
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function load(): void {
		if ( ! is_dir( $this->sandbox_dir ) ) {
			return;
		}

		$abilities_enabled = (bool) get_option( AdminMenu::ABILITIES_ENABLED_OPTION, false );
		if ( ! $abilities_enabled ) {
			return;
		}

		if ( $this->is_safe_mode() ) {
			return;
		}

		/**
		 * Fires when the AllyWorker sandbox is ready to be loaded.
		 *
		 * Extensions hook this action to load sandbox PHP files. The free plugin
		 * does not execute any PHP files itself — this action is the only way
		 * sandbox files are loaded, and only when an extension (e.g. AllyWorker
		 * Pro) is active and hooks it.
		 *
		 * @since 1.0.0
		 * @param string $sandbox_dir Absolute path to the sandbox directory.
		 */
		do_action( 'allyworker_sandbox_load', $this->sandbox_dir );
	}

	/**
	 * Admin notices callback — shows a safe-mode warning when .crashed exists.
	 *
	 * Registered via register() on the admin_notices hook.
	 *
	 * @since 1.0.0
	 * @return void
	 */
	public function maybe_show_crash_notice(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		if ( ! file_exists( $this->crashed_file ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw  = file_get_contents( $this->crashed_file );
		$info = is_string( $raw ) ? json_decode( $raw, true ) : null;

		$file_name = is_array( $info ) ? ( (string) ( $info['sandbox_file'] ?? '' ) ) : '';
		$error_msg = is_array( $info ) ? ( (string) ( $info['message'] ?? '' ) ) : '';

		$notice = sprintf(
			'<strong>%s</strong> %s',
			esc_html__( 'AllyWorker Sandbox: Safe mode is active.', 'allyworker' ),
			// phpcs:disable Generic.Files.LineLength -- long translatable string
			esc_html__( 'A sandbox file caused a fatal error. All sandbox files are disabled until you fix or delete the broken file, then delete the .crashed marker from the sandbox directory.', 'allyworker' )
			// phpcs:enable Generic.Files.LineLength
		);

		if ( '' !== $file_name ) {
			$notice .= ' <code>' . esc_html( $file_name ) . '</code>';
		}
		if ( '' !== $error_msg ) {
			$notice .= ' &mdash; ' . esc_html( $error_msg );
		}

		wp_admin_notice(
			$notice,
			[
				'type'           => 'error',
				'dismissible'    => false,
				'paragraph_wrap' => true,
			]
		);
	}


	/**
	 * Whether safe mode is currently active.
	 *
	 * True when the .crashed marker exists or ?allyworker_safe_mode=1 is set.
	 *
	 * @since 1.0.0
	 * @return bool
	 */
	private function is_safe_mode(): bool {
		if ( file_exists( $this->crashed_file ) ) {
			return true;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		return isset( $_GET['allyworker_safe_mode'] ) && '1' === $_GET['allyworker_safe_mode'];
	}

}
