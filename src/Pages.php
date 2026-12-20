<?php
/**
 * The page list: rows of the pages table, the address hash, the rank and the cap (SPEC F1).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Reads the page list. Rows change only in Inventory's batches; nothing here hooks into saving a post.
 */
final class Pages {

	public const DEFAULT_CAP = 2000;

	/**
	 * The key of an address: MD5 with scheme and host lower-cased and any fragment removed.
	 *
	 * @param string $url The address as WordPress returns it.
	 */
	public static function hash( string $url ): string {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return md5( $url );
		}
		$clean = strtolower( $parts['scheme'] ?? 'http' ) . '://' . strtolower( $parts['host'] );
		if ( isset( $parts['port'] ) ) {
			$clean .= ':' . $parts['port'];
		}
		$clean .= $parts['path'] ?? '';
		if ( isset( $parts['query'] ) ) {
			$clean .= '?' . $parts['query'];
		}
		return md5( $clean );
	}

	/**
	 * The most rows the list may hold: the filter `perfa11y_max_pages`, at least 1.
	 */
	public static function cap(): int {
		/**
		 * Filters the most pages the page list holds.
		 *
		 * @param int $cap The default, 2000.
		 */
		return max( 1, (int) apply_filters( 'perfa11y_max_pages', self::DEFAULT_CAP ) );
	}

	/**
	 * One row by id.
	 *
	 * @param int $id The row's id.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * How many rows the list has.
	 */
	public static function count(): int {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
	}

	/**
	 * The first queued row by the rank (home first, then newest, then highest object id).
	 *
	 * @return array<string,mixed>|null
	 */
	public static function next_queued(): ?array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$row   = $wpdb->get_row(
			"SELECT * FROM {$table} WHERE queued = 1 ORDER BY is_home DESC, modified DESC, object_id DESC LIMIT 1",
			ARRAY_A
		);
		return is_array( $row ) ? $row : null;
	}
}
