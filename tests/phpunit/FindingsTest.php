<?php
/**
 * The findings rows: replacing, carrying ignores over, recounting (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Core\Events;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Findings.
 */
class FindingsTest extends WP_UnitTestCase {

	/**
	 * The page row the tests use.
	 *
	 * @var int
	 */
	private int $page = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( 'f' ),
				'url'      => 'https://example.org/',
			)
		);
		$this->page = (int) $wpdb->insert_id;
	}

	public function tear_down() {
		$this->clear();
		delete_option( 'perfa11y_ignored_rules' );
		Events::clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function f( string $rule, string $kind = 'issue', int $impact = 2, int $elements = 1 ): array {
		return compact( 'rule', 'kind', 'impact', 'elements' ) + array( 'samples' => array() );
	}

	private function ignored( string $rule ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ignored FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d AND rule = %s', $this->page, $rule ) );
	}

	public function test_an_ignored_pair_stays_ignored_after_a_rescan(): void {
		global $wpdb;
		Findings::replace( $this->page, array( $this->f( 'label' ), $this->f( 'image-alt' ) ) );
		$wpdb->update( Lifecycle::table( 'findings' ), array( 'ignored' => 1 ), array( 'rule' => 'label' ) );
		Findings::replace( $this->page, array( $this->f( 'label' ), $this->f( 'image-alt' ) ) );
		$this->assertSame( 1, $this->ignored( 'label' ) );
		$this->assertSame( 0, $this->ignored( 'image-alt' ) );
		$this->assertSame( 1, Findings::recount( $this->page )['issues'] );
		$this->assertSame( 1, (int) Pages::find( $this->page )['issues'] );
	}

	public function test_a_rule_ignored_everywhere_is_marked(): void {
		update_option( 'perfa11y_ignored_rules', array( 'link-name' ) );
		Findings::replace( $this->page, array( $this->f( 'link-name' ) ) );
		$this->assertSame( 1, $this->ignored( 'link-name' ) );
	}

	public function test_recount_sums_and_takes_the_worst_of_issues_only(): void {
		Findings::replace(
			$this->page,
			array(
				$this->f( 'label', 'issue', 2, 3 ),
				$this->f( 'image-alt', 'issue', 3, 4 ),
				$this->f( 'color-contrast', 'review', 4, 9 ),
			)
		);
		$this->assertSame(
			array(
				'issues'   => 2,
				'reviews'  => 1,
				'elements' => 7,
				'worst'    => 3,
			),
			Findings::recount( $this->page )
		);
	}

	public function test_replace_with_none_clears_and_recount_is_zero(): void {
		Findings::replace( $this->page, array( $this->f( 'label' ) ) );
		Findings::replace( $this->page, array() );
		$this->assertSame(
			array(
				'issues'   => 0,
				'reviews'  => 0,
				'elements' => 0,
				'worst'    => 0,
			),
			Findings::recount( $this->page )
		);
	}

	private function page( string $path ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => md5( $path ),
				'url'         => 'https://example.org' . $path,
				'scan_status' => 'ok',
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_ignore_rule_everywhere_and_back_recounts_the_pages(): void {
		global $wpdb;
		$other = $this->page( '/other/' );
		Findings::replace( $this->page, array( $this->f( 'image-alt', 'issue', 4, 2 ), $this->f( 'label', 'issue', 2, 3 ) ) );
		Findings::replace( $other, array( $this->f( 'image-alt', 'issue', 4, 300 ) ) );
		Findings::recount( $this->page );
		Findings::recount( $other );
		// One finding of the rule ignored on its page alone beforehand.
		$wpdb->update( Lifecycle::table( 'findings' ), array( 'ignored' => 1 ), array( 'page_id' => $other ) );
		Findings::recount( $other );

		$this->assertSame( 2, Findings::ignore_rule( 'image-alt', true ) );
		$this->assertSame( array( 'image-alt' ), get_option( 'perfa11y_ignored_rules' ) );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) . " WHERE rule = 'image-alt' AND ignored = 0" ) );
		$row = Pages::find( $this->page );
		$this->assertSame( array( 1, 3, 2 ), array( (int) $row['issues'], (int) $row['elements'], (int) $row['worst'] ) );

		Findings::ignore_rule( 'image-alt', true );
		$this->assertSame( array( 'image-alt' ), get_option( 'perfa11y_ignored_rules' ) );

		$third = $this->page( '/third/' );
		Findings::replace( $third, array( $this->f( 'image-alt' ) ) );
		$this->assertSame( 1, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ignored FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d', $third ) ) );

		$this->assertSame( 3, Findings::ignore_rule( 'image-alt', false ) );
		$this->assertSame( array(), get_option( 'perfa11y_ignored_rules' ) );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) . ' WHERE ignored = 1' ) );
		$row = Pages::find( $this->page );
		$this->assertSame( array( 2, 5, 4 ), array( (int) $row['issues'], (int) $row['elements'], (int) $row['worst'] ) );
		$row = Pages::find( $other );
		$this->assertSame( array( 1, 300, 4 ), array( (int) $row['issues'], (int) $row['elements'], (int) $row['worst'] ) );

		$log = Events::recent();
		$this->assertSame( array( 'unignore', 'ignore', 'ignore' ), array_column( $log, 'kind' ) );
		$this->assertSame( array( 'rule' => 'image-alt' ), $log[0]['data'] );
	}

	public function test_by_rule_groups_pages_elements_and_the_highest_impact(): void {
		$other = $this->page( '/other/' );
		Findings::replace( $this->page, array( $this->f( 'image-alt', 'issue', 2, 2 ), $this->f( 'color-contrast', 'review', 3, 1 ) ) );
		Findings::replace( $other, array( $this->f( 'image-alt', 'issue', 4, 300 ) ) );
		$this->assertSame(
			array(
				array(
					'rule'     => 'image-alt',
					'impact'   => 4,
					'pages'    => 2,
					'elements' => 302,
				),
			),
			Findings::by_rule( 'issue', false )
		);
		$this->assertSame( array( 'color-contrast' ), array_column( Findings::by_rule( 'review', false ), 'rule' ) );
		$this->assertSame( array(), Findings::by_rule( 'issue', true ) );
	}

	public function test_ignore_one_changes_one_finding_and_recounts_its_page(): void {
		global $wpdb;
		$other = $this->page( 'other' );
		Findings::replace( $this->page, array( $this->f( 'label' ), $this->f( 'image-alt' ) ) );
		Findings::replace( $other, array( $this->f( 'label' ) ) );
		Findings::recount( $this->page );
		Findings::recount( $other );
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d AND rule = %s', $this->page, 'label' ) );

		$counters = Findings::ignore_one( $id, true );
		$this->assertSame( 1, $counters['issues'] );
		$this->assertSame( 1, $this->ignored( 'label' ) );
		$this->assertSame( 0, $this->ignored( 'image-alt' ) );
		$this->assertSame( 1, (int) Pages::find( $other )['issues'] );
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( 'SELECT ignored FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d', $other ) ) );

		$this->assertSame( 2, Findings::ignore_one( $id, false )['issues'] );
		$this->assertNull( Findings::ignore_one( 999999, true ) );
	}

	public function test_ignore_one_writes_an_event_with_rule_page_and_user(): void {
		global $wpdb;
		$user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $user );
		Findings::replace( $this->page, array( $this->f( 'label' ) ) );
		$id = (int) $wpdb->get_var( 'SELECT id FROM ' . Lifecycle::table( 'findings' ) );
		Findings::ignore_one( $id, true );
		Findings::ignore_one( $id, true );
		$events = Events::recent();
		$this->assertCount( 1, $events );
		$this->assertSame( 'ignore', $events[0]['kind'] );
		$this->assertSame( $user, $events[0]['user'] );
		$this->assertSame(
			array(
				'rule' => 'label',
				'page' => $this->page,
			),
			$events[0]['data']
		);
	}

	public function test_for_page_orders_and_decodes_samples(): void {
		$bad = $this->f( 'label' );
		Findings::replace( $this->page, array( $bad, $this->f( 'color-contrast', 'review', 4 ), $this->f( 'image-alt', 'issue', 3 ) ) );
		global $wpdb;
		$wpdb->update( Lifecycle::table( 'findings' ), array( 'samples' => 'not json' ), array( 'rule' => 'label' ) );
		$rows = Findings::for_page( $this->page );
		$this->assertSame( array( 'image-alt', 'label', 'color-contrast' ), array_column( $rows, 'rule' ) );
		$this->assertSame( array(), $rows[1]['samples'] );
	}
}
