<?php
/**
 * The scan's state (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Scan;

use Performant\AccessibilityChecker\Scan\State;
use WP_UnitTestCase;

/**
 * Covers State.
 */
class StateTest extends WP_UnitTestCase {

	public function tear_down() {
		delete_option( State::OPTION );
		parent::tear_down();
	}

	public function test_start_counts_up_and_keeps_table_error_and_last(): void {
		State::save(
			array(
				'id'          => 4,
				'phase'       => 'finished',
				'table_error' => 'boom',
				'last'        => array(
					'started'  => 1,
					'finished' => 2,
					'phase'    => 'finished',
				),
			)
		);
		$state = State::start( 'all' );
		$this->assertSame( 5, $state['id'] );
		$this->assertSame( 'inventory', $state['phase'] );
		$this->assertSame( 'boom', State::get()['table_error'] );
		$this->assertSame( 2, State::get()['last']['finished'] );
	}

	public function test_stopped_after_120_seconds_only_while_running(): void {
		$state = array(
			'phase'     => 'scanning',
			'heartbeat' => 1000,
		);
		$this->assertFalse( State::stopped( $state, 1120 ) );
		$this->assertTrue( State::stopped( $state, 1121 ) );
		$state['phase'] = 'finished';
		$this->assertFalse( State::stopped( $state, 5000 ) );
	}

	public function test_end_sets_last(): void {
		$state = State::end( State::start( 'all' ), 'cancelled' );
		$this->assertSame( 'cancelled', State::get()['last']['phase'] );
		$this->assertFalse( State::running( $state ) );
	}
}
