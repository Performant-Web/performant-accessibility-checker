<?php
/**
 * Test-only: the product fixture of SPEC §10. tests/ never ships (.distignore).
 *
 * Seeds our two tables and the media library directly, with multi-row inserts, so the screen budgets can
 * be measured on 2,000 pages, 40,000 findings and 20,000 image attachments (5,000 without alt text).
 * Attachments have no files. Everything seeded is marked, so `perfa11y_fixture_clear()` removes it.
 *
 *   bin/dev wp eval-file wp-content/plugins/performant-accessibility-checker/tests/fixtures/a11y/seed.php
 *
 * tests/phpunit/Admin/BudgetTest.php includes this file and calls the functions.
 *
 * @package Performant\AccessibilityChecker
 */

use Performant\AccessibilityChecker\Lifecycle;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

const PERFA11Y_FIXTURE_HOST = 'https://fixture.example/';
const PERFA11Y_FIXTURE_FLAG = 'perfa11y-fixture';

if ( ! function_exists( 'perfa11y_fixture_insert' ) ) {
	/**
	 * Insert rows in chunks of 1,000, one query each.
	 *
	 * @param string          $table   Table name.
	 * @param string          $columns Column list, as SQL.
	 * @param int             $count   Rows to make.
	 * @param callable        $row     Gets the row number (0-based), returns the prepared "( ... )" values.
	 */
	function perfa11y_fixture_insert( string $table, string $columns, int $count, callable $row ): void {
		global $wpdb;
		for ( $start = 0; $start < $count; $start += 1000 ) {
			$values = array();
			for ( $n = $start; $n < min( $count, $start + 1000 ); $n++ ) {
				$values[] = $row( $n );
			}
			$wpdb->query( "INSERT INTO {$table} ({$columns}) VALUES " . implode( ', ', $values ) );
		}
	}

	/**
	 * The rule ids the fixture spreads its findings over.
	 *
	 * @return string[]
	 */
	function perfa11y_fixture_rules(): array {
		$data = json_decode( (string) file_get_contents( dirname( __DIR__, 3 ) . '/data/rules.json' ), true );
		return array_keys( $data['rules'] );
	}

	/**
	 * Seed pages, findings (spread evenly, a page gets `$findings / $pages` of them) and attachments.
	 *
	 * @param int $pages       Page rows.
	 * @param int $findings    Finding rows; at most the number of rules per page.
	 * @param int $attachments Image attachments, without files.
	 * @param int $missing     How many of them lack alt text (the rest have some).
	 */
	function perfa11y_fixture_seed( int $pages = 2000, int $findings = 40000, int $attachments = 20000, int $missing = 5000 ): void {
		global $wpdb;
		Lifecycle::ensure_tables();
		$rules = perfa11y_fixture_rules();
		$per   = max( 1, intdiv( $findings, max( 1, $pages ) ) );

		perfa11y_fixture_insert(
			Lifecycle::table( 'pages' ),
			'url_hash, url, object_subtype, scan_status, issues, elements, worst',
			$pages,
			static fn( int $n ): string => $wpdb->prepare( '(%s, %s, %s, %s, %d, %d, %d)', md5( PERFA11Y_FIXTURE_FLAG . $n ), PERFA11Y_FIXTURE_HOST . "p{$n}/", 'page', 'ok', $per, $per * 2, 1 + $n % 4 )
		);
		$first = (int) $wpdb->get_var( 'SELECT MIN(id) FROM ' . Lifecycle::table( 'pages' ) . " WHERE url LIKE '" . PERFA11Y_FIXTURE_HOST . "%'" );
		perfa11y_fixture_insert(
			Lifecycle::table( 'findings' ),
			'page_id, rule, kind, impact, elements, samples',
			$findings,
			static fn( int $n ): string => $wpdb->prepare( '(%d, %s, %s, %d, %d, %s)', $first + intdiv( $n, $per ), $rules[ ( intdiv( $n, $per ) + $n % $per ) % count( $rules ) ], 'issue', 1 + $n % 4, 2, '[]' )
		);

		perfa11y_fixture_insert(
			$wpdb->posts,
			'post_author, post_date, post_date_gmt, post_modified, post_modified_gmt, post_content, post_title, post_excerpt, post_status, comment_status, ping_status, post_name, to_ping, pinged, post_content_filtered, post_type, post_mime_type, guid',
			$attachments,
			static fn( int $n ): string => $wpdb->prepare(
				"(1, %s, %s, %s, %s, '', %s, '', 'inherit', 'closed', 'closed', %s, '', '', '', 'attachment', 'image/jpeg', %s)",
				gmdate( 'Y-m-d H:i:s', 1700000000 + $n ),
				gmdate( 'Y-m-d H:i:s', 1700000000 + $n ),
				gmdate( 'Y-m-d H:i:s', 1700000000 + $n ),
				gmdate( 'Y-m-d H:i:s', 1700000000 + $n ),
				"fixture-image-{$n}",
				"fixture-image-{$n}",
				PERFA11Y_FIXTURE_HOST . "image-{$n}.jpg"
			)
		);
		$ids = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE guid LIKE '" . PERFA11Y_FIXTURE_HOST . "image-%' ORDER BY ID" ) );
		// The first `$missing` have no alt meta at all or an empty one; the others have text.
		perfa11y_fixture_insert(
			$wpdb->postmeta,
			'post_id, meta_key, meta_value',
			count( $ids ),
			static fn( int $n ): string => $wpdb->prepare( '(%d, %s, %s)', $ids[ $n ], '_wp_attachment_image_alt', $n < $missing ? ( 0 === $n % 2 ? '' : '  ' ) : "Fixture image {$n}" )
		);
	}

	/**
	 * Remove everything the seed made.
	 */
	function perfa11y_fixture_clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) . " WHERE url LIKE '" . PERFA11Y_FIXTURE_HOST . "%'" );
		$wpdb->query( "DELETE m FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.guid LIKE '" . PERFA11Y_FIXTURE_HOST . "image-%'" );
		$wpdb->query( "DELETE FROM {$wpdb->posts} WHERE guid LIKE '" . PERFA11Y_FIXTURE_HOST . "image-%'" );
	}
}

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	perfa11y_fixture_clear();
	perfa11y_fixture_seed();
	WP_CLI::success( 'Seeded 2,000 pages, 40,000 findings and 20,000 image attachments.' );
}
