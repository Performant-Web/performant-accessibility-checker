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

	public function test_start_and_end_keep_the_width(): void {
		$state = State::start( 'all', 390 );
		$this->assertSame( 390, $state['width'] );
		State::end( $state, 'finished' );
		$this->assertSame( 390, State::get()['last']['width'] );
		$this->assertSame( 1280, State::start( 'changed' )['width'] );
	}

	public function test_a_state_without_a_width_reads_as_1280(): void {
		State::save(
			array(
				'id'      => 1,
				'phase'   => 'scanning',
				'started' => 1,
				'last'    => array( 'finished' => 2 ),
			)
		);
		$this->assertSame( 1280, State::width( State::get() ) );
		$this->assertSame( 1280, State::width( State::get()['last'] ) );
		$this->assertSame( 1280, State::width( State::end( State::get(), 'cancelled' )['last'] ) );
	}
}
