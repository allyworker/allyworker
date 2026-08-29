<?php
// Stubs file — only for static analysis tooling, never loaded by WordPress.
if ( defined( 'ABSPATH' ) ) {
	return; // WordPress is running; these stubs are not needed.
}
if ( 'cli' !== php_sapi_name() ) {
	exit; // Block direct HTTP access.
}

/**
 * WordPress global constants stubs for static analysis.
 * These are always defined by WordPress before plugin code runs.
 */

define('ABSPATH', '/');
define('WP_CONTENT_DIR', '/wp-content');
define('WP_PLUGIN_DIR', '/wp-content/plugins');
define('WPINC', 'wp-includes');
define('HOUR_IN_SECONDS', 3600);