<?php
/**
 * Storing a page's outcome (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Scan;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Scan\Results;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Scan\Token;
use WP_Error;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Results.
 */
class ResultsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function page( int $queued = 1 ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( (string) wp_rand() ),
				'url'      => 'https://example.org/p/',
				'queued'   => $queued,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function fixture( string $name ): array {
		$path = dirname( __DIR__, 2 ) . '/fixtures/messages/' . $name . '.json';
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		return json_decode( (string) file_get_contents( $path ), true );
	}

	private function send( int $id, array $message ) {
		return Results::store( $id, array( 'token' => Token::issue( $id ) ) + $message );
	}

	private function finding( array $over = array() ): array {
		return $over + array(
			'rule'     => 'image-alt',
			'kind'     => 'issue',
			'impact'   => 3,
			'elements' => 1,
			'samples'  => array(),
		);
	}

	private function ok( array $findings ): array {
		return array(
			'outcome'  => 'ok',
			'axe'      => '4.10.2',
			'findings' => $findings,
		);
	}

	private function count_findings( int $id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d', $id ) );
	}

	private function assert_error( $result, string $code, int $status ): void {
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( $code, $result->get_error_code() );
		$this->assertSame( $status, $result->get_error_data()['status'] );
	}

	public function test_lab_six_is_stored(): void {
		$id  = $this->page();
		$out = $this->send( $id, $this->fixture( 'lab-six' ) );
		$row = Pages::find( $id );
		$this->assertSame( 6, $this->count_findings( $id ) );
		$this->assertSame( 'ok', $row['scan_status'] );
		$this->assertSame( array( 6, 7, 4 ), array( (int) $row['issues'], (int) $row['elements'], (int) $row['worst'] ) );
		$this->assertTrue( $out['was_queued'] );
		$this->assertSame( 0, (int) $row['queued'] );
		$this->assertNotNull( $row['scanned'] );
	}

	public function test_a_second_store_is_not_queued_again(): void {
		$id = $this->page();
		$this->send( $id, $this->fixture( 'lab-clean' ) );
		$this->assertFalse( $this->send( $id, $this->fixture( 'lab-clean' ) )['was_queued'] );
	}

	public function test_review_findings_do_not_count_as_issues(): void {
		$id = $this->page();
		$this->send( $id, $this->fixture( 'lab-review' ) );
		$row = Pages::find( $id );
		$this->assertSame( 1, $this->count_findings( $id ) );
		$this->assertSame( array( 0, 1, 0 ), array( (int) $row['issues'], (int) $row['reviews'], (int) $row['elements'] ) );
	}

	public function test_lab_many_keeps_five_samples(): void {
		global $wpdb;
		$id = $this->page();
		$this->send( $id, $this->fixture( 'lab-many' ) );
		$samples = json_decode( (string) $wpdb->get_var( 'SELECT samples FROM ' . Lifecycle::table( 'findings' ) ), true );
		$this->assertCount( 5, $samples );
		$this->assertSame( 300, (int) Pages::find( $id )['elements'] );
	}

	public function test_each_outcome_gives_its_status_row(): void {
		$cases = array(
			array( array( 'outcome' => 'timeout' ), 'timeout', null ),
			array(
				array(
					'outcome' => 'http',
					'status'  => 500,
				),
				'http',
				'500',
			),
			array(
				array(
					'outcome' => 'redirect',
					'target'  => 'https://example.org/x/',
				),
				'redirect',
				'https://example.org/x/',
			),
			array(
				array(
					'outcome' => 'failed',
					'message' => 'boom',
				),
				'failed',
				'boom',
			),
		);
		foreach ( $cases as list( $message, $status, $detail ) ) {
			$id = $this->page();
			$this->send( $id, $this->fixture( 'lab-six' ) );
			$out = $this->send( $id, $message );
			$row = Pages::find( $id );
			$this->assertSame( $status, $row['scan_status'] );
			$this->assertSame( $detail, $row['scan_detail'] );
			$this->assertSame( 0, $this->count_findings( $id ) );
			$this->assertSame( 0, (int) $row['issues'] );
			$this->assertSame( $status, $out['scan_status'] );
		}
	}

	public function test_bad_tokens_and_missing_rows(): void {
		$id    = $this->page();
		$other = $this->page();
		$msg   = $this->fixture( 'lab-six' );
		$this->assert_error( Results::store( $id, array( 'token' => Token::issue( $other ) ) + $msg ), 'perfa11y_bad_token', 403 );
		$this->assert_error( Results::store( $id, array( 'token' => Token::issue( $id, time() - 1000 ) ) + $msg ), 'perfa11y_bad_token', 403 );
		$this->assert_error( Results::store( $id, array( 'token' => 5 ) + $msg ), 'perfa11y_bad_result', 400 );
		$this->assertSame( 'new', Pages::find( $id )['scan_status'] );
		$this->assertSame( 0, $this->count_findings( $id ) );

		global $wpdb;
		$wpdb->delete( Lifecycle::table( 'pages' ), array( 'id' => $id ) );
		$this->assert_error( $this->send( $id, $msg ), 'perfa11y_no_page', 404 );
	}

	public function test_refused_bodies_store_nothing(): void {
		$bodies = array(
			array( 'outcome' => 'nope' ),
			array( 'outcome' => 'http' ),
			array(
				'outcome' => 'http',
				'status'  => 600,
			),
			array(
				'outcome' => 'http',
				'status'  => '500',
			),
			array(
				'outcome' => 'ok',
				'axe'     => '4',
			),
			$this->ok( array( $this->finding( array( 'kind' => 'x' ) ) ) ),
			$this->ok( array( $this->finding(), $this->finding() ) ),
			$this->ok( array( $this->finding( array( 'impact' => -1 ) ) ) ),
			$this->ok( array( $this->finding( array( 'elements' => 0 ) ) ) ),
			$this->ok( array( $this->finding( array( 'elements' => '3' ) ) ) ),
			$this->ok( array( $this->finding( array( 'elements' => 1.5 ) ) ) ),
		);
		foreach ( $bodies as $body ) {
			$id = $this->page();
			$this->assert_error( $this->send( $id, $body ), 'perfa11y_bad_result', 400 );
			$row = Pages::find( $id );
			$this->assertSame( 'new', $row['scan_status'] );
			$this->assertSame( 1, (int) $row['queued'] );
			$this->assertSame( 0, $this->count_findings( $id ) );
		}
	}

	public function test_values_are_put_right(): void {
		global $wpdb;
		$id      = $this->page();
		$samples = array_fill(
			0,
			7,
			array(
				'html' => str_repeat( 'é', 400 ),
			)
		);
		$big     = $this->finding(
			array(
				'impact'   => 9,
				'elements' => 70000,
				'samples'  => $samples,
			)
		);
		$this->send( $id, $this->ok( array( $big ) ) );
		$row  = $wpdb->get_row( 'SELECT * FROM ' . Lifecycle::table( 'findings' ), ARRAY_A );
		$kept = json_decode( $row['samples'], true );
		$this->assertSame( array( 4, 65535 ), array( (int) $row['impact'], (int) $row['elements'] ) );
		$this->assertCount( 5, $kept );
		$this->assertSame( 300, mb_strlen( $kept[0]['html'], 'UTF-8' ) );
		$this->assertSame( '', $kept[0]['target'] );
	}

	public function test_unknown_rules_are_dropped_and_counted(): void {
		$id  = $this->page();
		$out = $this->send( $id, $this->ok( array( $this->finding( array( 'rule' => 'not-a-rule' ) ), $this->finding() ) ) );
		$this->assertSame( 1, $out['dropped'] );
		$this->assertSame( 1, $this->count_findings( $id ) );
	}

	public function test_the_hook_fires(): void {
		$id   = $this->page();
		$seen = array();
		add_action(
			'perfa11y_page_scanned',
			function ( $page, $status, $counters ) use ( &$seen ) {
				$seen = array( $page, $status, $counters['issues'] );
			},
			10,
			3
		);
		$this->send( $id, $this->fixture( 'lab-six' ) );
		$this->assertSame( array( $id, 'ok', 6 ), $seen );
	}

	public function test_twenty_findings_take_ten_queries_or_fewer(): void {
		global $wpdb;
		$id    = $this->page();
		$rules = array_slice( \Performant\AccessibilityChecker\Rules::ids(), 0, 20 );
		$list  = array_map( fn( $r ) => $this->finding( array( 'rule' => $r ) ), $rules );
		$this->send( $id, $this->ok( array() ) ); // Warm caches.
		$before = $wpdb->num_queries;
		$this->send( $id, $this->ok( $list ) );
		$this->assertLessThanOrEqual( 10, $wpdb->num_queries - $before );
		$this->assertSame( 20, $this->count_findings( $id ) );
	}

	private function width_of( int $id ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT scan_width FROM ' . Lifecycle::table( 'pages' ) . ' WHERE id = %d', $id ) );
	}

	public function test_a_row_queued_by_a_390_scan_stores_390(): void {
		$state          = State::start( 'all', 390 );
		$state['phase'] = 'scanning';
		State::save( $state );
		$id = $this->page();
		$this->assertIsArray( $this->send( $id, $this->ok( array() ) ) );
		$this->assertSame( 390, $this->width_of( $id ) );
		delete_option( State::OPTION );
	}

	public function test_a_single_page_result_stores_its_width_only(): void {
		$other = $this->page( 0 );
		$id    = $this->page( 0 );
		$this->assertIsArray( $this->send( $id, $this->ok( array() ) + array( 'width' => 390 ) ) );
		$this->assertSame( 390, $this->width_of( $id ) );
		$this->assertSame( 1280, $this->width_of( $other ) );
		$this->assertIsArray( $this->send( $id, $this->ok( array() ) ) );
		$this->assertSame( 1280, $this->width_of( $id ) );
	}

	public function test_a_bad_width_is_refused_and_stores_nothing(): void {
		$id = $this->page( 0 );
		$this->assert_error( $this->send( $id, $this->ok( array( $this->finding() ) ) + array( 'width' => 500 ) ), 'perfa11y_bad_result', 400 );
		$this->assertSame( 0, $this->count_findings( $id ) );
		global $wpdb;
		$this->assertNull( $wpdb->get_var( $wpdb->prepare( 'SELECT scanned FROM ' . Lifecycle::table( 'pages' ) . ' WHERE id = %d', $id ) ) );
	}
}
