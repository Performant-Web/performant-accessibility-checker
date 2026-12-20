<?php
/**
 * Pages: the address hash, the cap, reading rows (SPEC F1).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Pages.
 */
class PagesTest extends WP_UnitTestCase {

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
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "DELETE FROM {$table}" );
	}

	private function insert( string $url, int $object_id, int $is_home, string $modified, int $queued ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'  => Pages::hash( $url ),
				'url'       => $url,
				'object_id' => $object_id,
				'is_home'   => $is_home,
				'modified'  => $modified,
				'queued'    => $queued,
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_hash_ignores_case_of_scheme_and_host_and_fragment(): void {
		$this->assertSame( Pages::hash( 'https://example.com/a/' ), Pages::hash( 'HTTPS://Example.COM/a/#top' ) );
		$this->assertNotSame( Pages::hash( 'https://example.com/a/' ), Pages::hash( 'https://example.com/A/' ) );
		$this->assertNotSame( Pages::hash( 'https://example.com/a/' ), Pages::hash( 'https://example.com/a/?p=1' ) );
	}

	public function test_cap_defaults_to_2000_and_is_at_least_1(): void {
		$this->assertSame( 2000, Pages::cap() );
		add_filter( 'perfa11y_max_pages', static fn() => 0 );
		$this->assertSame( 1, Pages::cap() );
	}

	public function test_find_count_and_next_queued_follow_the_rank(): void {
		$this->assertNull( Pages::next_queued() );
		$this->assertNull( Pages::find( 999999 ) );

		$old  = $this->insert( 'https://e.test/old/', 5, 0, '2020-01-01 00:00:00', 1 );
		$new  = $this->insert( 'https://e.test/new/', 6, 0, '2024-01-01 00:00:00', 1 );
		$tie  = $this->insert( 'https://e.test/tie/', 9, 0, '2024-01-01 00:00:00', 1 );
		$home = $this->insert( 'https://e.test/', 0, 1, '1970-01-01 00:00:00', 1 );
		$this->insert( 'https://e.test/not-queued/', 1, 0, '2030-01-01 00:00:00', 0 );

		$this->assertSame( 5, Pages::count() );
		$this->assertSame( $home, (int) Pages::next_queued()['id'] );
		$this->assertSame( 'https://e.test/old/', Pages::find( $old )['url'] );

		global $wpdb;
		$wpdb->update( Lifecycle::table( 'pages' ), array( 'queued' => 0 ), array( 'id' => $home ) );
		$this->assertSame( $tie, (int) Pages::next_queued()['id'] );
		$wpdb->update( Lifecycle::table( 'pages' ), array( 'queued' => 0 ), array( 'id' => $tie ) );
		$this->assertSame( $new, (int) Pages::next_queued()['id'] );
	}
}
