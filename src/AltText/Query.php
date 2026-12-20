<?php
/**
 * The list of images for the Alt text tab and its counts (SPEC F5).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\AltText;

use InvalidArgumentException;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Image attachments whose alt text is missing, or that the owner marked decorative.
 */
final class Query {

	public const PER_PAGE   = 50;
	public const ALT_META   = '_wp_attachment_image_alt';
	public const DECORATIVE = '_perfa11y_decorative';

	/**
	 * One page of a view, newest upload first.
	 *
	 * @param string $view  `missing` or `decorative`.
	 * @param int    $paged Page number, from 1.
	 *
	 * @return array{ids:int[],total:int}
	 * @throws InvalidArgumentException For any other view.
	 */
	public static function page( string $view, int $paged ): array {
		if ( ! in_array( $view, array( 'missing', 'decorative' ), true ) ) {
			throw new InvalidArgumentException( 'Unknown view.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
		global $wpdb;
		$offset = ( max( 1, $paged ) - 1 ) * self::PER_PAGE;
		$where  = 'missing' === $view ? self::missing_condition() : self::decorative_condition();
		// The total rides along in the same query, so a page costs one query here.
		$args = array_merge( self::keys(), self::keys(), array( self::PER_PAGE, $offset ) );
		$rows = $wpdb->get_results(
			$wpdb->prepare( // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The placeholders live in the SQL fragments.
				'SELECT p.ID, ( SELECT COUNT(*) ' . self::from() . ' WHERE ' . self::base() . " AND {$where} ) AS total " . self::from() . ' WHERE ' . self::base() . " AND {$where} ORDER BY p.post_date DESC, p.ID DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				...$args
			),
			ARRAY_A
		);
		$rows = is_array( $rows ) ? $rows : array();
		return array(
			'ids'   => array_map( static fn( $r ) => (int) $r['ID'], $rows ),
			'total' => $rows ? (int) $rows[0]['total'] : 0,
		);
	}

	/**
	 * The two figures of the view tabs, from one query.
	 *
	 * @return array{missing:int,decorative:int}
	 */
	public static function counts(): array {
		global $wpdb;
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT SUM( CASE WHEN ' . self::missing_condition() . ' THEN 1 ELSE 0 END ) AS missing, SUM( CASE WHEN ' . self::decorative_condition() . ' THEN 1 ELSE 0 END ) AS decorative ' . self::from() . ' WHERE ' . self::base(), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				...self::keys()
			),
			ARRAY_A
		);
		return array(
			'missing'    => (int) ( $row['missing'] ?? 0 ),
			'decorative' => (int) ( $row['decorative'] ?? 0 ),
		);
	}

	/**
	 * Placeholder values for one from(): alt key and decorative key, each twice (join and subquery).
	 *
	 * @return string[]
	 */
	private static function keys(): array {
		return array( self::ALT_META, self::ALT_META, self::DECORATIVE, self::DECORATIVE );
	}

	/**
	 * The attachments joined to one row per meta key: the lowest meta_id, as get_post_meta() reads it.
	 * Placeholders, in order: alt key, alt key, decorative key, decorative key.
	 */
	private static function from(): string {
		global $wpdb;
		return "FROM {$wpdb->posts} p"
			. " LEFT JOIN {$wpdb->postmeta} a ON a.post_id = p.ID AND a.meta_key = %s"
			. " AND a.meta_id = ( SELECT MIN( m.meta_id ) FROM {$wpdb->postmeta} m WHERE m.post_id = p.ID AND m.meta_key = %s )"
			. " LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = %s"
			. " AND d.meta_id = ( SELECT MIN( n.meta_id ) FROM {$wpdb->postmeta} n WHERE n.post_id = p.ID AND n.meta_key = %s )";
	}

	/**
	 * Image attachments only.
	 */
	private static function base(): string {
		return "p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE 'image/%%'";
	}

	/**
	 * Alt text missing or empty after PHP trim() (spaces, tabs, newlines, CR, VT, NUL), and not decorative.
	 */
	private static function missing_condition(): string {
		$blank = "TRIM( REPLACE( REPLACE( REPLACE( REPLACE( REPLACE( a.meta_value, CHAR(0), ' ' ), CHAR(9), ' ' ), CHAR(10), ' ' ), CHAR(11), ' ' ), CHAR(13), ' ' ) )";
		return "( a.meta_id IS NULL OR {$blank} = '' ) AND ( d.meta_id IS NULL OR d.meta_value <> '1' )";
	}

	/**
	 * Marked decorative, whatever the alt text.
	 */
	private static function decorative_condition(): string {
		return "d.meta_value = '1'";
	}
}
