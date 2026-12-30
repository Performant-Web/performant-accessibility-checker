<?php
/**
 * The rows of `wp performant-a11y pages` and `list` (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Cli;

use Performant\AccessibilityChecker\Cli;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Rules;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Reads the page and finding rows the CLI prints, in the order and with the filters of SPEC F7.
 */
final class Rows {

	/**
	 * The page list rows in rank order, at most the cap.
	 *
	 * @param array<string,mixed> $assoc The flags: `status`.
	 * @return array<int,array<string,string>>
	 */
	public static function pages_rows( array $assoc ): array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$where = isset( $assoc['status'] ) ? $wpdb->prepare( 'WHERE scan_status = %s', (string) $assoc['status'] ) : '';
		$found = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY is_home DESC, modified DESC, object_id DESC LIMIT %d", Pages::cap() ),
			ARRAY_A
		);
		$rows  = array();
		foreach ( $found as $row ) {
			$rows[] = array(
				'url'         => (string) $row['url'],
				'type'        => self::type( $row ),
				'scan_status' => (string) $row['scan_status'],
				'scan_detail' => (string) ( $row['scan_detail'] ?? '' ),
				'issues'      => (string) (int) $row['issues'],
				'reviews'     => (string) (int) $row['reviews'],
				'scanned'     => (string) ( $row['scanned'] ?? '' ),
				'width'       => 'new' === $row['scan_status'] ? '' : (string) (int) $row['scan_width'],
			);
		}
		return $rows;
	}

	/**
	 * The `type` column: home, the post type, the taxonomy, or archive:<post type>.
	 *
	 * @param array<string,mixed> $row A page row.
	 */
	private static function type( array $row ): string {
		if ( 1 === (int) $row['is_home'] ) {
			return 'home';
		}
		if ( 'author' === $row['object_type'] ) {
			return 'author';
		}
		$subtype = (string) $row['object_subtype'];
		return 'archive' === $row['object_type'] ? 'archive:' . $subtype : $subtype;
	}

	/**
	 * One batch of finding lines after a key, with the eight columns.
	 *
	 * @param array<string,mixed> $assoc      The flags.
	 * @param int                 $after_page The last page_id read (0 to start).
	 * @param string              $after_rule The last rule read.
	 * @param string              $after_kind The last kind read.
	 * @param int                 $limit      Lines to read at most.
	 * @return array<int,array<string,string>>
	 */
	public static function list_rows( array $assoc, int $after_page, string $after_rule, string $after_kind, int $limit ): array {
		return array_map( array( self::class, 'present' ), self::batch( $assoc, $after_page, $after_rule, $after_kind, $limit ) );
	}

	/**
	 * The raw rows of one batch, keyed on (page_id, rule, kind) so the next batch continues after the last.
	 *
	 * Public so that `list` can read the cursor from the last raw row; the rows are not for other callers.
	 *
	 * @param array<string,mixed> $assoc      The flags.
	 * @param int                 $after_page The last page_id read.
	 * @param string              $after_rule The last rule read.
	 * @param string              $after_kind The last kind read.
	 * @param int                 $limit      Lines to read at most.
	 * @return array<int,array<string,mixed>>
	 */
	public static function batch( array $assoc, int $after_page, string $after_rule, string $after_kind, int $limit ): array {
		global $wpdb;
		$finds = Lifecycle::table( 'findings' );
		$pages = Lifecycle::table( 'pages' );
		$where = array( $wpdb->prepare( 'f.ignored = %d', empty( $assoc['ignored'] ) ? 0 : 1 ) );
		if ( isset( $assoc['rule'] ) ) {
			$where[] = $wpdb->prepare( 'f.rule = %s', (string) $assoc['rule'] );
		}
		if ( isset( $assoc['kind'] ) ) {
			$where[] = $wpdb->prepare( 'f.kind = %s', (string) $assoc['kind'] );
		}
		if ( isset( $assoc['impact'] ) ) {
			$where[] = $wpdb->prepare( 'f.impact = %d', 1 + (int) array_search( (string) $assoc['impact'], Cli::IMPACTS, true ) );
		}
		$where[] = $wpdb->prepare(
			'(f.page_id > %d OR (f.page_id = %d AND (f.rule > %s OR (f.rule = %s AND f.kind > %s))))',
			$after_page,
			$after_page,
			$after_rule,
			$after_rule,
			$after_kind
		);
		$sql     = "SELECT f.page_id, f.rule, f.kind, f.impact, f.elements, f.ignored, p.url, p.scanned FROM {$finds} f
			INNER JOIN {$pages} p ON p.id = f.page_id WHERE " . implode( ' AND ', $where ) . '
			ORDER BY f.page_id ASC, f.rule ASC, f.kind ASC LIMIT ' . max( 1, $limit );
		return (array) $wpdb->get_results( $sql, ARRAY_A );
	}

	/**
	 * A raw row as the eight columns.
	 *
	 * @param array<string,mixed> $row A row from batch().
	 * @return array<string,string>
	 */
	public static function present( array $row ): array {
		$rule  = (string) $row['rule'];
		$names = array( 'none', 'minor', 'moderate', 'serious', 'critical' );
		return array(
			'url'      => (string) $row['url'],
			'rule'     => $rule,
			'kind'     => (string) $row['kind'],
			'impact'   => $names[ max( 0, min( 4, (int) $row['impact'] ) ) ],
			'wcag'     => Rules::has( $rule ) ? Rules::wcag_label( $rule ) : '',
			'elements' => (string) (int) $row['elements'],
			'ignored'  => (string) (int) $row['ignored'],
			'scanned'  => (string) ( $row['scanned'] ?? '' ),
		);
	}
}
