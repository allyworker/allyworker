<?php
/**
 * DB Runner — $wpdb query interface.
 *
 * @package AllyWorker
 */

declare( strict_types=1 );

namespace AllyWorker\Runner;

/**
 * Class DbRunner
 *
 * @since 1.0.0
 */
class DbRunner {

	/** @var self|null */
	private static ?self $instance = null;

	/**
	 * Private constructor — use instance() to get the singleton.
	 */
	private function __construct() {}

	/**
	 * Return the singleton instance of DbRunner.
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
	 * Execute a SQL query via $wpdb.
	 *
	 * @since 1.0.0
	 * @param string  $sql  SQL with optional $wpdb->prepare() placeholders.
	 * @param mixed[] $args Values for placeholders.
	 * @return string JSON rows for SELECT; affected count for mutations.
	 *
	 * @throws \RuntimeException On query failure.
	 */
	public function query( string $sql, array $args = [] ): string {
		global $wpdb;

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		$prepared = ! empty( $args ) ? $wpdb->prepare( $sql, ...$args ) : $sql;

		$verb = strtoupper( strtok( ltrim( $prepared ), " \t\n\r" ) ?: '' );

		if ( in_array( $verb, [ 'SELECT', 'SHOW', 'DESCRIBE', 'EXPLAIN' ], true ) ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$results = $wpdb->get_results( $prepared, ARRAY_A );
			if ( '' !== (string) $wpdb->last_error ) {
				throw new \RuntimeException( '[AllyWorker DB] ' . esc_html( $wpdb->last_error ) );
			}
			return wp_json_encode( $results, JSON_PRETTY_PRINT ) ?: '[]';
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$affected = $wpdb->query( $prepared );
		if ( false === $affected ) {
			throw new \RuntimeException( '[AllyWorker DB] ' . esc_html( $wpdb->last_error ) );
		}
		return sprintf( 'Query OK. Rows affected: %d', (int) $affected );
	}
}
