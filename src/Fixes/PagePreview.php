<?php
/**
 * What the page-wide fixes would change, read from the stored scan findings (SPEC F13 Previews).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use Performant\AccessibilityChecker\Admin\PagesTable;
use Performant\AccessibilityChecker\Lifecycle;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Makes no HTTP request, not even to the site (Must never 4); writes nothing.
 */
final class PagePreview {

	/**
	 * Most finding rows read in one call (a page can have two viewport rules).
	 */
	private const READ = 500;

	/**
	 * Rules whose first sample is the tag a fix edits.
	 */
	private const RULES = array(
		PageFixes::LANG_DIR => array( 'html-has-lang' ),
		PageFixes::VIEWPORT => array( 'meta-viewport', 'meta-viewport-large' ),
	);

	/**
	 * Whether the slug is one of ours.
	 *
	 * @param string $slug Fix slug.
	 */
	public static function handles( string $slug ): bool {
		return isset( self::RULES[ $slug ] );
	}

	/**
	 * The preview of a page-wide fix.
	 *
	 * @param string $slug A slug of PageFixes.
	 * @return array<string,mixed>
	 */
	public static function for( string $slug ): array {
		$rows = self::rows( $slug );
		if ( ! $rows ) {
			return array(
				'pages'    => 0,
				'changes'  => 0,
				'examples' => array(),
				'message'  => self::scanned_any()
					? __( 'No scanned page has this problem, so there is nothing to show.', 'performant-accessibility-checker' )
					: __( "Scan the site first: this preview uses the scan's findings.", 'performant-accessibility-checker' ),
			);
		}
		$switched = switch_to_locale( get_locale() );
		$found    = self::changed( $slug, $rows );
		if ( $switched ) {
			restore_previous_locale();
		}
		return array(
			'pages'    => self::count_pages( $slug ),
			'changes'  => count( $found ),
			'examples' => array_slice( $found, 0, Preview::EXAMPLES ),
		);
	}

	/**
	 * The pages whose first sample the fix would change, in the order of the rows.
	 *
	 * @param string                         $slug Fix slug.
	 * @param array<int,array<string,mixed>> $rows Finding rows joined with their pages.
	 * @return list<array{page_id:int,url:string,title:string,before:string,after:string}>
	 */
	private static function changed( string $slug, array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$page = (int) $row['id'];
			if ( isset( $out[ $page ] ) ) {
				continue;
			}
			$samples = json_decode( (string) $row['samples'], true );
			$html    = is_array( $samples ) && isset( $samples[0]['html'] ) && is_string( $samples[0]['html'] ) ? $samples[0]['html'] : '';
			$done    = PageFixes::apply( $html, array( $slug ) )['changed'];
			if ( ! $done ) {
				continue;
			}
			$title        = PagesTable::row_title( $row );
			$out[ $page ] = array(
				'page_id' => $page,
				'url'     => (string) $row['url'],
				'title'   => '' !== $title ? $title : (string) $row['url'],
				'before'  => $done[0]['before'],
				'after'   => $done[0]['after'],
			);
		}
		return array_values( $out );
	}

	/**
	 * The matching findings with their pages: one query, newest scan first.
	 *
	 * @param string $slug Fix slug.
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( string $slug ): array {
		global $wpdb;
		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		$rules = self::RULES[ $slug ];
		$in    = implode( ',', array_fill( 0, count( $rules ), '%s' ) );
		$sql   = "SELECT p.id, p.url, p.object_type, p.object_subtype, p.object_id, f.samples
			FROM {$finds} f INNER JOIN {$pages} p ON p.id = f.page_id
			WHERE f.kind = 'issue' AND f.ignored = 0 AND f.rule IN ({$in})
			ORDER BY p.scanned DESC, p.id ASC, f.id ASC LIMIT %d";
		$found = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $rules, array( self::READ ) ) ), ARRAY_A );
		return is_array( $found ) ? $found : array();
	}

	/**
	 * How many pages have a matching finding: one query.
	 *
	 * @param string $slug Fix slug.
	 */
	private static function count_pages( string $slug ): int {
		global $wpdb;
		$rules = self::RULES[ $slug ];
		$in    = implode( ',', array_fill( 0, count( $rules ), '%s' ) );
		$sql   = 'SELECT COUNT(DISTINCT page_id) FROM ' . Lifecycle::table( 'findings' ) . " WHERE kind = 'issue' AND ignored = 0 AND rule IN ({$in})";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, $rules ) );
	}

	/**
	 * Whether any page has been scanned.
	 */
	private static function scanned_any(): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( 'SELECT 1 FROM ' . Lifecycle::table( 'pages' ) . ' WHERE scanned IS NOT NULL LIMIT 1' );
	}
}
