<?php
/**
 * The findings table: replacing a page's rows and recounting its totals (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Writes the findings of one page at a time, so a page never has two rows for a rule and kind.
 */
final class Findings {

	private const MAX_ELEMENTS_SUM = 4294967295;

	private const MAX_COUNT = 65535;

	/**
	 * Replace a page's findings with new ones, keeping what the owner ignored.
	 *
	 * @param int                            $page_id  The page row.
	 * @param array<int,array<string,mixed>> $findings Checked findings: rule, kind, impact, elements, samples (a list).
	 */
	public static function replace( int $page_id, array $findings ): void {
		global $wpdb;
		$table   = Lifecycle::table( 'findings' );
		$ignored = array();
		if ( $findings ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare( "SELECT rule, kind FROM {$table} WHERE page_id = %d AND ignored = 1", $page_id ),
				ARRAY_A
			);
			foreach ( (array) $rows as $row ) {
				$ignored[ $row['rule'] . '|' . $row['kind'] ] = true;
			}
		}
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE page_id = %d", $page_id ) );
		if ( ! $findings ) {
			return;
		}

		$everywhere = array_flip( array_map( 'strval', (array) get_option( 'perfa11y_ignored_rules', array() ) ) );
		$values     = array();
		foreach ( $findings as $finding ) {
			$is_ignored = isset( $ignored[ $finding['rule'] . '|' . $finding['kind'] ] ) || isset( $everywhere[ $finding['rule'] ] );
			$values[]   = $wpdb->prepare(
				'(%d, %s, %s, %d, %d, %s, %d)',
				$page_id,
				$finding['rule'],
				$finding['kind'],
				$finding['impact'],
				$finding['elements'],
				(string) wp_json_encode( array_values( $finding['samples'] ) ),
				$is_ignored ? 1 : 0
			);
		}
		$wpdb->query( "INSERT INTO {$table} (page_id, rule, kind, impact, elements, samples, ignored) VALUES " . implode( ', ', $values ) );
	}

	/**
	 * Count a page's findings that are not ignored, write the counters to its row and return them.
	 *
	 * @param int $page_id The page row.
	 * @return array{issues:int,reviews:int,elements:int,worst:int}
	 */
	public static function recount( int $page_id ): array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );

		$row      = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(kind = 'issue'), 0) AS issues, COALESCE(SUM(kind = 'review'), 0) AS reviews,
					COALESCE(SUM(CASE WHEN kind = 'issue' THEN elements ELSE 0 END), 0) AS elements,
					COALESCE(MAX(CASE WHEN kind = 'issue' THEN impact ELSE 0 END), 0) AS worst
				FROM {$table} WHERE page_id = %d AND ignored = 0",
				$page_id
			),
			ARRAY_A
		);
		$counters = array(
			'issues'   => min( self::MAX_COUNT, (int) ( $row['issues'] ?? 0 ) ),
			'reviews'  => min( self::MAX_COUNT, (int) ( $row['reviews'] ?? 0 ) ),
			'elements' => min( self::MAX_ELEMENTS_SUM, (int) ( $row['elements'] ?? 0 ) ),
			'worst'    => max( 0, min( 4, (int) ( $row['worst'] ?? 0 ) ) ),
		);
		$wpdb->update( Lifecycle::table( 'pages' ), $counters, array( 'id' => $page_id ) );
		return $counters;
	}
}
