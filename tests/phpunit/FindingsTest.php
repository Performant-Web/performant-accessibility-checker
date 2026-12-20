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
}
