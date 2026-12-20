<?php
/**
 * The event log: record, recent, retention and cap, uninstall (SPEC §9, CORE C6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Core;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Core\Events and its uninstall handling.
 */
class EventsTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Events::clear();
		delete_option( Lifecycle::CLEANED_OPTION );
	}

	public function tear_down() {
		Events::clear();
		delete_option( 'perfa11y_keep_data' );
		parent::tear_down();
	}

	/**
	 * Seed the stored list directly, to control each entry's time.
	 *
	 * @param int[] $times One entry per time, oldest first.
	 */
	private function seed( array $times ): void {
		$entries = array();
		foreach ( $times as $i => $t ) {
			$entries[] = array(
				't'    => $t,
				'kind' => 'scan',
				'user' => 0,
				'data' => array( 'n' => $i ),
			);
		}
		update_option( Events::OPTION, $entries, false );
	}

	public function test_entry_holds_time_kind_user_and_data() {
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		$before = time();

		Events::record(
			'ignore',
			array(
				'rule' => 'image-alt',
				'page' => 7,
			)
		);

		$entries = Events::recent( 1 );
		$this->assertCount( 1, $entries );
		$this->assertGreaterThanOrEqual( $before, $entries[0]['t'] );
		$this->assertLessThanOrEqual( time(), $entries[0]['t'] );
		$this->assertSame( 'ignore', $entries[0]['kind'] );
		$this->assertSame( $user, $entries[0]['user'] );
		$this->assertSame(
			array(
				'rule' => 'image-alt',
				'page' => 7,
			),
			$entries[0]['data']
		);
	}

	public function test_five_hundred_and_one_records_keep_the_newest_five_hundred() {
		for ( $i = 0; $i < 501; $i++ ) {
			Events::record( 'scan', array( 'n' => $i ) );
		}
		$stored = get_option( Events::OPTION );
		$this->assertCount( 500, $stored );
		// The first record (n 0) was the oldest and is the one dropped.
		$this->assertSame( 1, $stored[0]['data']['n'] );
		$this->assertSame( 500, $stored[499]['data']['n'] );
	}

	public function test_entry_older_than_thirty_days_is_dropped_on_next_record() {
		$now = time();
		$this->seed( array( $now - 31 * DAY_IN_SECONDS ) );

		Events::record( 'scan' );

		$stored = get_option( Events::OPTION );
		$this->assertCount( 1, $stored );
		$this->assertSame( 'scan', $stored[0]['kind'] );
		$this->assertGreaterThanOrEqual( $now, $stored[0]['t'] );
	}

	public function test_entry_twenty_nine_days_old_is_kept() {
		$now              = time();
		$twenty_nine_days = $now - 29 * DAY_IN_SECONDS;
		$this->seed( array( $twenty_nine_days ) );

		Events::record( 'scan' );

		$stored = get_option( Events::OPTION );
		$this->assertCount( 2, $stored );
		$this->assertSame( $twenty_nine_days, $stored[0]['t'] );
	}

	public function test_recent_returns_the_newest_three_by_time_descending() {
		$now = time();
		$this->seed( array( $now - 300, $now - 100, $now - 200, $now - 50 ) );

		$recent = Events::recent( 3 );

		$this->assertSame(
			array( $now - 50, $now - 100, $now - 200 ),
			array_column( $recent, 't' )
		);
	}

	public function test_recent_orders_equal_times_later_recorded_first() {
		Events::record( 'scan', array( 'n' => 1 ) );
		Events::record( 'fix', array( 'n' => 2 ) );

		$recent = Events::recent( 2 );

		$this->assertSame( 'fix', $recent[0]['kind'] );
		$this->assertSame( 'scan', $recent[1]['kind'] );
	}

	public function test_log_option_is_not_autoloaded() {
		Events::record( 'scan' );

		$this->assertArrayNotHasKey( Events::OPTION, wp_load_alloptions() );
	}

	public function test_uninstall_deletes_the_log_without_keep_data() {
		Events::record( 'scan' );

		Lifecycle::uninstall();

		$this->assertFalse( get_option( Events::OPTION ) );
	}

	public function test_uninstall_keeps_the_log_with_keep_data() {
		Events::record( 'scan' );
		update_option( 'perfa11y_keep_data', 1, false );

		Lifecycle::uninstall();

		$this->assertCount( 1, Events::recent() );
	}
}
