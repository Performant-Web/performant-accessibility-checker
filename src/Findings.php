<?php
/**
 * The findings table: replacing a page's rows, ignoring a rule and recounting totals (SPEC F3, F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\Core\Events;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Writes the findings of one page at a time, so a page never has two rows for a rule and kind.
 */
final class Findings {

	private const MAX_ELEMENTS_SUM = 4294967295;

	private const MAX_COUNT = 65535;

	public const IGNORED_OPTION = 'perfa11y_ignored_rules';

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

		$everywhere = array_flip( array_map( 'strval', self::ignored_rules() ) );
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

	/**
	 * The rules ignored everywhere.
	 *
	 * @return string[]
	 */
	public static function ignored_rules(): array {
		return array_values( array_map( 'strval', (array) get_option( self::IGNORED_OPTION, array() ) ) );
	}

	/**
	 * One line per rule of a kind (SPEC F4): the highest impact, the pages and the elements, in the tab's order.
	 *
	 * @param string $kind    issue or review.
	 * @param bool   $ignored The ignored findings instead of the counted ones.
	 * @return array<int,array{rule:string,impact:int,pages:int,elements:int}>
	 */
	public static function by_rule( string $kind, bool $ignored ): array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT rule, MAX(impact) AS impact, COUNT(DISTINCT page_id) AS pages, SUM(elements) AS elements
				FROM {$table} WHERE kind = %s AND ignored = %d GROUP BY rule",
				$kind,
				$ignored ? 1 : 0
			),
			ARRAY_A
		);
		$lines = array();
		foreach ( $rows as $row ) {
			$lines[] = array(
				'rule'     => (string) $row['rule'],
				'impact'   => (int) $row['impact'],
				'pages'    => (int) $row['pages'],
				'elements' => (int) $row['elements'],
			);
		}
		usort(
			$lines,
			static function ( array $a, array $b ): int {
				return array( $b['impact'], $b['pages'], $a['rule'] ) <=> array( $a['impact'], $a['pages'], $b['rule'] );
			}
		);
		return $lines;
	}

	/**
	 * How many lines the Ignored view has: distinct rule and kind pairs with an ignored finding.
	 */
	public static function ignored_lines(): int {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM ( SELECT DISTINCT rule, kind FROM {$table} WHERE ignored = 1 ) AS pairs" );
	}

	/**
	 * Ignore a rule everywhere, or stop, and recount the pages that hold it in one statement (SPEC F4).
	 *
	 * @param string $rule Rule id, already checked against Rules.
	 * @param bool   $on   Ignore, or stop ignoring.
	 * @return int The pages recounted.
	 */
	public static function ignore_rule( string $rule, bool $on ): int {
		global $wpdb;
		$rules = array_values( array_diff( self::ignored_rules(), array( $rule ) ) );
		if ( $on ) {
			$rules[] = $rule;
		}
		update_option( self::IGNORED_OPTION, $rules, false );
		if ( ! $on ) {
			IgnoreNotes::forget( IgnoreNotes::rule_key( $rule ) );
		}

		$table = Lifecycle::table( 'findings' );
		$pages = Lifecycle::table( 'pages' );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET ignored = %d WHERE rule = %s", $on ? 1 : 0, $rule ) );
		$held = $wpdb->prepare( "SELECT DISTINCT page_id FROM {$table} WHERE rule = %s", $rule );
		$wpdb->query(
			"UPDATE {$pages} p INNER JOIN ( {$held} ) AS held ON held.page_id = p.id
			LEFT JOIN (
				SELECT page_id, SUM(kind = 'issue') AS issues, SUM(kind = 'review') AS reviews,
					SUM(CASE WHEN kind = 'issue' THEN elements ELSE 0 END) AS elements,
					MAX(CASE WHEN kind = 'issue' THEN impact ELSE 0 END) AS worst
				FROM {$table} WHERE ignored = 0 AND page_id IN ( {$held} ) GROUP BY page_id
			) AS c ON c.page_id = p.id
			SET p.issues = LEAST(" . self::MAX_COUNT . ', COALESCE(c.issues, 0)), p.reviews = LEAST(' . self::MAX_COUNT . ', COALESCE(c.reviews, 0)),
				p.elements = LEAST(' . self::MAX_ELEMENTS_SUM . ', COALESCE(c.elements, 0)), p.worst = LEAST(4, COALESCE(c.worst, 0))'
		);
		$count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT page_id) FROM {$table} WHERE rule = %s", $rule ) );

		Events::record( $on ? 'ignore' : 'unignore', array( 'rule' => $rule ) );
		return $count;
	}

	/**
	 * One finding by id, or null.
	 *
	 * @param int $id The finding row.
	 * @return array<string,mixed>|null
	 */
	public static function find( int $id ): ?array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Every finding of a page in the view's order: not ignored first, issues before reviews, highest impact, rule id.
	 *
	 * @param int $page_id The page row.
	 * @return array<int,array{id:int,rule:string,kind:string,impact:int,elements:int,samples:array<int,array<string,string>>,ignored:bool}>
	 */
	public static function for_page( int $page_id ): array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$rows  = (array) $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, page_id, rule, kind, impact, elements, samples, ignored FROM {$table} WHERE page_id = %d
				ORDER BY ignored ASC, kind = 'review' ASC, impact DESC, rule ASC",
				$page_id
			),
			ARRAY_A
		);
		$out   = array();
		foreach ( $rows as $row ) {
			$samples = json_decode( (string) $row['samples'], true );
			$out[]   = array(
				'id'       => (int) $row['id'],
				'page_id'  => (int) $row['page_id'],
				'rule'     => (string) $row['rule'],
				'kind'     => (string) $row['kind'],
				'impact'   => (int) $row['impact'],
				'elements' => (int) $row['elements'],
				'samples'  => is_array( $samples ) ? array_values( array_filter( $samples, 'is_array' ) ) : array(),
				'ignored'  => 1 === (int) $row['ignored'],
			);
		}
		return $out;
	}

	/**
	 * Ignore one finding on its page, or stop, and recount that page (SPEC F4).
	 * Setting the state it already has changes nothing and writes no event.
	 *
	 * @param int  $id The finding row.
	 * @param bool $on Ignore, or stop ignoring.
	 * @return array{issues:int,reviews:int,elements:int,worst:int}|null The page's counters; null when there is no such finding.
	 */
	public static function ignore_one( int $id, bool $on ): ?array {
		global $wpdb;
		$finding = self::find( $id );
		if ( ! $finding ) {
			return null;
		}
		$page_id = (int) $finding['page_id'];
		if ( ! $on ) {
			IgnoreNotes::forget( IgnoreNotes::finding_key( $page_id, (string) $finding['rule'], (string) $finding['kind'] ) );
		}
		if ( ( 1 === (int) $finding['ignored'] ) !== $on ) {
			$wpdb->update( Lifecycle::table( 'findings' ), array( 'ignored' => $on ? 1 : 0 ), array( 'id' => $id ) );
			Events::record(
				$on ? 'ignore' : 'unignore',
				array(
					'rule' => (string) $finding['rule'],
					'page' => $page_id,
				)
			);
		}
		return self::recount( $page_id );
	}
}
