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
				'heartbeat'    => time(),
				'public_total' => 26,
			)
		);
		$this->assertSame( 'grey', Status::line()['colour'] );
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

	private function page( string $status, int $issues = 0, int $reviews = 0, ?int $scanned = null ): void {
		global $wpdb;
		$url = 'http://example.org/s' . wp_generate_uuid4() . '/';
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => Pages::hash( $url ),
				'url'         => $url,
				'scan_status' => $status,
				'issues'      => $issues,
				'reviews'     => $reviews,
				'scanned'     => gmdate( 'Y-m-d H:i:s', $scanned ?? time() ),
			)
		);
	}

	private function last( int $started = 0 ): array {
		return array(
			'started'  => $started,
			'finished' => $started + 10,
			'phase'    => 'finished',
		);
	}

	public function test_stopped_line_with_resume_and_cancel(): void {
		State::save(
			array(
				'phase'     => 'scanning',
				'heartbeat' => time() - 121,
				'done'      => 4,
				'total'     => 6,
			)
		);
		$line = Status::line();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'The scan stopped at 4 of 6 pages.', $line['text'] );
		$this->assertTrue( $line['stopped'] );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'dashboard' );
		ob_start();
		\Performant\AccessibilityChecker\Admin\Screen::render();
		$html = ob_get_clean();
		$this->assertStringContainsString( 'data-perfa11y="resume"', $html );
		$this->assertStringContainsString( 'data-perfa11y="cancel"', $html );
		$this->assertSame( 1, substr_count( $html, 'data-perfa11y="resume"' ) );
	}

	public function test_stopped_line_while_listing_pages(): void {
		State::save(
			array(
				'phase'          => 'inventory',
				'heartbeat'      => time() - 500,
				'inventory_done' => 3,
			)
		);
		$this->assertSame( 'The scan stopped while listing pages: 3 read.', Status::line()['text'] );
	}

	public function test_running_line_names_the_holder(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Ada' ) );
		State::save(
			array(
				'phase'     => 'scanning',
				'heartbeat' => time() - 30,
				'holder'    => $user,
				'done'      => 2,
				'total'     => 5,
			)
		);
		$line = Status::line();
		$this->assertSame( 'grey', $line['colour'] );
		$this->assertSame( 'A scan started by Ada is running: 2 of 5 pages.', $line['text'] );
		$this->assertSame( '2 of 5 pages', $line['figures'] );
		is_multisite() ? wpmu_delete_user( $user ) : wp_delete_user( $user );
		$this->assertSame( 'A scan started by another administrator is running: 2 of 5 pages.', Status::line()['text'] );
	}

	public function test_running_line_while_listing(): void {
		State::save(
			array(
				'phase'          => 'inventory',
				'heartbeat'      => time(),
				'inventory_done' => 7,
			)
		);
		$this->assertSame( 'A scan started by another administrator is listing pages: 7 read.', Status::line()['text'] );
	}

	public function test_no_answer_line(): void {
		State::save( array( 'last' => $this->last( time() - 100 ) ) );
		$this->page( 'timeout' );
		$this->page( 'timeout' );
		$this->page( 'timeout' );
		$line = Status::line();
		$this->assertSame( 'amber', $line['colour'] );
		$this->assertSame( 'The scanner got no answer from any page.', $line['text'] );
		$this->assertStringContainsString( 'Common causes', $line['fix'] );
	}

	public function test_one_ok_row_among_timeouts_gives_green(): void {
		State::save( array( 'last' => $this->last( time() - 100 ) ) );
		$this->page( 'timeout' );
		$this->page( 'ok' );
		$this->assertSame( 'green', Status::line()['colour'] );
	}

	public function test_green_line_with_unscanned_pages(): void {
		State::save( array( 'last' => $this->last( 1000 ) ) );
		$this->page( 'ok', 3, 1, 5 );
		$this->page( 'ok', 4, 0, 5 );
		$this->page( 'ok', 0, 0, 5 );
		$this->page( 'ok', 0, 0, 5 );
		foreach ( array( 'timeout', 'http', 'redirect', 'failed' ) as $status ) {
			$this->page( $status, 0, 0, 5 );
		}
		$line = Status::line();
		$this->assertSame( 'green', $line['colour'] );
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), 1010 );
		$this->assertSame( "Last scan {$date}, at 1,280 pixels wide: 4 pages scanned, 7 issues on 2 pages, 1 to check by hand, 4 pages could not be scanned.", $line['text'] );
	}

	public function test_green_line_names_the_width(): void {
		State::save( array( 'last' => $this->last( 1000 ) + array( 'width' => 390 ) ) );
		$this->assertStringContainsString( ', at 390 pixels wide: ', Status::line()['text'] );
		State::save( array( 'last' => $this->last( 1000 ) + array( 'width' => 1280 ) ) );
		$this->assertStringContainsString( ', at 1,280 pixels wide: ', Status::line()['text'] );
		State::save( array( 'last' => $this->last( 1000 ) ) );
		$this->assertStringContainsString( ', at 1,280 pixels wide: ', Status::line()['text'] );
	}

	public function test_green_line_without_unscanned_pages_and_singulars(): void {
		State::save( array( 'last' => $this->last( 1000 ) ) );
		$this->page( 'ok', 1, 0, 5 );
		$text = Status::line()['text'];
		$this->assertStringEndsWith( ': 1 page scanned, 1 issue on 1 page, 0 to check by hand.', $text );
	}

	public function test_running_hides_cap_and_green(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		State::save(
			array(
				'phase'        => 'scanning',
				'heartbeat'    => time(),
				'public_total' => 26,
				'last'         => $this->last( 1000 ),
			)
		);
		$this->assertSame( 'grey', Status::line()['colour'] );
	}

	public function test_precedence_of_the_lower_lines(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		State::save(
			array(
				'public_total' => 26,
				'last'         => $this->last( time() - 100 ),
			)
		);
		$this->page( 'timeout' );
		$this->assertSame( 'The scanner got no answer from any page.', Status::line()['text'] );
		$this->clear();
		$this->page( 'ok' );
		$this->assertStringContainsString( 'pages are in the list', Status::line()['text'] );
		add_filter( 'perfa11y_max_pages', static fn() => 50, 20 );
		$this->assertSame( 'green', Status::line()['colour'] );
	}

	public function test_line_costs_three_queries_or_fewer_and_has_no_score(): void {
		global $wpdb;
		State::save( array( 'last' => $this->last( 1000 ) ) );
		$this->page( 'ok', 2, 1, 5 );
		$this->page( 'timeout', 0, 0, 5 );
		$before = $wpdb->num_queries;
		$line   = Status::line();
		$this->assertLessThanOrEqual( 3, $wpdb->num_queries - $before );
		$this->assertDoesNotMatchRegularExpression( '/%|score|grade/i', $line['text'] . $line['fix'] );
	}
}
