<?php
/**
 * The diagnostics block (SPEC F7, CORE C8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Status;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Fixes\Registry;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Status\Diagnostics;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Status\Diagnostics.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		delete_option( State::OPTION );
		delete_option( 'perfa11y_ignored_rules' );
		delete_option( Registry::OPTION );
		Events::clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function page( string $path, string $status ): int {
		global $wpdb;
		$url = 'https://example.test/' . $path . '/';
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => Pages::hash( $url ),
				'url'         => $url,
				'scan_status' => $status,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function finding( int $page, string $rule, string $kind, int $impact, int $ignored = 0 ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => $rule,
				'kind'    => $kind,
				'impact'  => $impact,
				'samples' => '<a href="mailto:a@b.test">x</a>',
				'ignored' => $ignored,
			)
		);
	}

	private function seed(): void {
		$a = $this->page( 'secret-page', 'ok' );
		$b = $this->page( 'b', 'ok' );
		$c = $this->page( 'c', 'ok' );
		$this->page( 'd', 'timeout' );
		$this->page( 'e', 'new' );
		$this->finding( $a, 'image-alt', 'issue', 4 );
		$this->finding( $b, 'image-alt', 'issue', 4 );
		$this->finding( $c, 'color-contrast', 'issue', 3 );
		$this->finding( $a, 'region', 'review', 2 );
		$this->finding( $b, 'label', 'issue', 3, 1 );
		update_option( Registry::OPTION, array( 'alt-from-library' ) );
		update_option( 'perfa11y_ignored_rules', array( 'label' ) );
		State::save(
			array(
				'scope'        => 'all',
				'phase'        => 'finished',
				'public_total' => 5,
				'last'         => array(
					'started'  => 1,
					'finished' => 1700000000,
					'phase'    => 'finished',
				),
			)
		);
	}

	public function test_text_holds_the_counts(): void {
		$this->seed();
		$text = Diagnostics::text();
		$this->assertStringContainsString( 'Pages: 5 of 5 (cap ', $text );
		$this->assertStringContainsString( 'Pages by status: ok 3, timeout 1, http 0, redirect 0, failed 0, new 1', $text );
		$this->assertStringContainsString( 'issue critical 2, serious 1, moderate 0, minor 0, none 0; review critical 0, serious 0, moderate 1, minor 0, none 0', $text );
		$this->assertStringContainsString( 'Ignored findings: 1', $text );
		$this->assertStringContainsString( 'Top rules: image-alt 2, color-contrast 1', $text );
		$this->assertStringContainsString( 'rules ignored everywhere: 1', $text );
		$this->assertStringContainsString( 'Last scan: 2023-11-14 22:13 UTC (all, finished)', $text );
		$this->assertStringContainsString( 'Site: http://', $text );
	}

	public function test_no_address_selector_or_email(): void {
		$this->seed();
		$text = Diagnostics::text();
		$this->assertStringNotContainsString( 'secret-page', $text );
		$this->assertStringNotContainsString( 'mailto', $text );
		$this->assertStringNotContainsString( '@', $text );
		$this->assertMatchesRegularExpression( '#^Site: https?://[^/\s]+$#m', $text );
	}

	public function test_log_is_capped_newest_first_and_bare(): void {
		for ( $i = 0; $i < 25; $i++ ) {
			Events::record( 'ignore', array( 'rule' => 'image-alt' ) );
		}
		Events::record(
			'scan',
			array(
				'ok'      => 6,
				'dropped' => 0,
			)
		);
		$text  = Diagnostics::text();
		$lines = array_slice( explode( "\n", $text ), array_search( 'Log:', explode( "\n", $text ), true ) + 1 );
		$this->assertCount( 20, $lines );
		$this->assertMatchesRegularExpression( '/ scan ok 6, dropped 0$/', $lines[0] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d\d-\d\d \d\d:\d\d ignore$/', $lines[1] );
	}

	public function test_missing_tables_make_no_queries_on_ours(): void {
		State::save( array( 'table_error' => 'boom' ) );
		$seen = 0;
		$cb   = static function ( $sql ) use ( &$seen ) {
			if ( false !== strpos( $sql, $GLOBALS['wpdb']->prefix . 'perfa11y_' ) ) {
				++$seen;
			}
			return $sql;
		};
		add_filter( 'query', $cb );
		$text = Diagnostics::text();
		remove_filter( 'query', $cb );
		$this->assertSame( 0, $seen );
		$this->assertStringContainsString( 'Tables: missing (boom)', $text );
	}

	public function test_at_most_four_queries_on_our_tables(): void {
		$this->seed();
		$seen = 0;
		$cb   = static function ( $sql ) use ( &$seen ) {
			if ( false !== strpos( $sql, $GLOBALS['wpdb']->prefix . 'perfa11y_' ) ) {
				++$seen;
			}
			return $sql;
		};
		add_filter( 'query', $cb );
		Diagnostics::text();
		remove_filter( 'query', $cb );
		$this->assertLessThanOrEqual( 4, $seen );
	}

	public function test_site_health_section(): void {
		$info = Diagnostics::site_health( array() );
		$this->assertCount( 7, $info['performant-accessibility-checker']['fields'] );
	}
}
