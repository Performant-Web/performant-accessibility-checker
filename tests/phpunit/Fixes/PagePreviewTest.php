<?php
/**
 * Previews of the page-wide fixes (SPEC F13).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\PagePreview;
use Performant\AccessibilityChecker\Fixes\Preview;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Fixes\PagePreview.
 */
class PagePreviewTest extends WP_UnitTestCase {

	private const HTML = '<html class="x">';
	private const META = '<meta name="viewport" content="width=device-width, user-scalable=no">';

	private function page( string $path, ?string $scanned ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( $path ),
				'url'      => 'https://example.org' . $path,
				'scanned'  => $scanned,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function finding( int $page, string $rule, string $html, int $ignored = 0 ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => $rule,
				'kind'    => 'issue',
				'samples' => wp_json_encode( array( array( 'html' => $html ) ) ),
				'ignored' => $ignored,
			)
		);
	}

	public function test_lang_dir_preview_orders_by_scan_then_id(): void {
		$old   = $this->page( '/old/', '2026-01-01 00:00:00' );
		$new_a = $this->page( '/a/', '2026-02-01 00:00:00' );
		$new_b = $this->page( '/b/', '2026-02-01 00:00:00' );
		$this->finding( $old, 'html-has-lang', self::HTML );
		$this->finding( $new_b, 'html-has-lang', self::HTML );
		$this->finding( $new_a, 'html-has-lang', self::HTML, 1 );
		$other = $this->page( '/v/', '2026-03-01 00:00:00' );
		$this->finding( $other, 'meta-viewport', self::META );

		$found = Preview::for( 'lang-dir' );
		$this->assertSame( 2, $found['pages'] );
		$this->assertSame( 2, $found['changes'] );
		$this->assertSame( array( $new_b, $old ), wp_list_pluck( $found['examples'], 'page_id' ) );
		$this->assertStringContainsString( 'lang="en-US"', $found['examples'][0]['after'] );
		$this->assertSame( 'https://example.org/b/', $found['examples'][0]['title'] );
	}

	public function test_viewport_preview_drops_user_scalable(): void {
		$this->finding( $this->page( '/v/', '2026-03-01 00:00:00' ), 'meta-viewport', self::META );
		$found = Preview::for( 'scalable-viewport' );
		$this->assertSame( 1, $found['changes'] );
		$this->assertStringNotContainsString( 'user-scalable', $found['examples'][0]['after'] );
		$this->assertStringContainsString( 'width=device-width', $found['examples'][0]['after'] );
	}

	public function test_empty_states(): void {
		$none = Preview::for( 'lang-dir' );
		$this->assertSame( "Scan the site first: this preview uses the scan's findings.", $none['message'] );
		$this->assertSame( array(), $none['examples'] );

		$this->page( '/scanned/', '2026-01-01 00:00:00' );
		$none = Preview::for( 'lang-dir' );
		$this->assertSame( 'No scanned page has this problem, so there is nothing to show.', $none['message'] );
		$this->assertSame( array(), $none['examples'] );
		$this->assertTrue( PagePreview::handles( 'lang-dir' ) );
	}

	public function test_few_queries_with_2000_pages(): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		for ( $i = 0; $i < 2000; $i += 500 ) {
			$values = array();
			for ( $j = $i; $j < $i + 500; $j++ ) {
				$values[] = $wpdb->prepare( '(%s, %s, %s)', md5( "p$j" ), "https://example.org/$j/", '2026-01-01 00:00:00' );
			}
			$wpdb->query( "INSERT INTO {$table} (url_hash, url, scanned) VALUES " . implode( ',', $values ) ); // phpcs:ignore WordPress.DB
		}
		$wpdb->query( $wpdb->prepare( "INSERT INTO {$finds} (page_id, rule, kind, samples) SELECT id, 'html-has-lang', 'issue', %s FROM {$table}", wp_json_encode( array( array( 'html' => self::HTML ) ) ) ) ); // phpcs:ignore WordPress.DB
		$before = $wpdb->num_queries;
		$found  = Preview::for( 'lang-dir' );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( 2000, $found['pages'] );
		$this->assertCount( 50, $found['examples'] );
	}
}
