<?php
/**
 * The status header's lines (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Status;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Status::line() and its place in GET /status.
 */
class StatusTest extends WP_UnitTestCase {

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
		delete_site_option( Lifecycle::CLEANED_OPTION );
		remove_all_filters( 'perfa11y_max_pages' );
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "DELETE FROM {$table}" );
	}

	private function rows( int $n ): void {
		global $wpdb;
		for ( $i = 1; $i <= $n; $i++ ) {
			$url = "http://example.org/p{$i}/";
			$wpdb->insert(
				Lifecycle::table( 'pages' ),
				array(
					'url_hash' => Pages::hash( $url ),
					'url'      => $url,
				)
			);
		}
	}

	public function test_grey_when_nothing_has_been_scanned(): void {
		$line = Status::line();
		$this->assertSame( 'grey', $line['colour'] );
		$this->assertStringStartsWith( 'Nothing scanned yet.', $line['text'] );
	}

	public function test_no_line_after_a_scan_ended_and_all_is_well(): void {
		State::save( array( 'last' => array( 'finished' => 5 ) ) );
		$this->assertNull( Status::line() );
	}

	public function test_cap_line_with_20_rows(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		$this->rows( 20 );
		State::save( array( 'public_total' => 26 ) );
		$line = Status::line();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( '20 of 26 pages are in the list', $line['text'] );
		$this->assertStringContainsString( 'perfa11y_max_pages', $line['fix'] );
	}

	public function test_cap_line_with_18_rows(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		$this->rows( 18 );
		State::save( array( 'public_total' => 26 ) );
		$this->assertSame( '18 of 26 pages are in the list', Status::line()['text'] );
	}

	public function test_cap_line_is_not_shown_while_a_scan_runs(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		State::save(
			array(
				'phase'        => 'scanning',
				'public_total' => 26,
			)
		);
		$this->assertNull( Status::line() );
	}

	public function test_table_error_beats_cap_and_grey(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		State::save(
			array(
				'public_total' => 26,
				'table_error'  => 'boom',
			)
		);
		$line = Status::line();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertSame( "The plugin's tables could not be created: boom", $line['text'] );
	}

	public function test_cleaned_beats_table_error(): void {
		State::save( array( 'table_error' => 'boom' ) );
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$line = Status::line();
		$this->assertSame( 'red', $line['colour'] );
		$this->assertStringStartsWith( "The plugin's data was removed by cleanup.", $line['text'] );
	}

	public function test_get_status_carries_the_line(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
		$data = rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/status' ) )->get_data();
		$this->assertSame( Status::line(), $data['header'] );
	}
}
