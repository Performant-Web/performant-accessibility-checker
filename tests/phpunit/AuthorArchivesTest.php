<?php
/**
 * Author archive rows in the inventory (SPEC F10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Archives;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Which authors get rows and how they behave like the other archives.
 */
class AuthorArchivesTest extends WP_UnitTestCase {

	/**
	 * The id of the last scan run.
	 *
	 * @var int
	 */
	private int $scan = 0;

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
		add_filter( 'perfa11y_taxonomies', '__return_empty_array' );
	}

	public function tear_down() {
		$this->clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		foreach ( Lifecycle::TABLES as $name ) {
			$wpdb->query( 'DELETE FROM ' . Lifecycle::table( $name ) );
		}
	}

	/**
	 * Run a whole inventory; returns public_total.
	 */
	private function run_scan(): int {
		++$this->scan;
		$done   = 0;
		$public = 0;
		do {
			$answer = Inventory::batch( $this->scan, $done );
			$done   = $answer['done'];
			$public = $answer['public_total'] ?? $public;
		} while ( ! $answer['finished'] );
		$read = 0;
		do {
			$step    = Archives::batch( $this->scan, $read, $done );
			$read    = $step['done'];
			$public += (int) $step['total'];
		} while ( ! $step['finished'] );
		Inventory::finish( $this->scan, 'all', 1280 );
		return $public;
	}

	/**
	 * The author rows, by user id.
	 *
	 * @return array<int,array<string,string>>
	 */
	private function authors(): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( 'pages' ) . " WHERE object_type = 'author'", ARRAY_A );
		return array_column( $rows, null, 'object_id' );
	}

	private function set_modified( int $post, string $date ): void {
		global $wpdb;
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $date ), array( 'ID' => $post ) );
		clean_post_cache( $post );
	}

	private function user(): int {
		return self::factory()->user->create( array( 'role' => 'author' ) );
	}

	public function test_only_authors_with_a_published_post_get_a_row(): void {
		$a = $this->user();
		$b = $this->user();
		$c = $this->user();
		$d = $this->user();
		self::factory()->post->create( array( 'post_author' => $a ) );
		$newer = self::factory()->post->create( array( 'post_author' => $a ) );
		$this->set_modified( $newer, '2031-05-05 05:05:05' );
		self::factory()->post->create(
			array(
				'post_author' => $b,
				'post_type'   => 'page',
			)
		);
		self::factory()->post->create(
			array(
				'post_author' => $c,
				'post_status' => 'draft',
			)
		);
		self::factory()->post->create(
			array(
				'post_author'   => $d,
				'post_password' => 'secret',
			)
		);

		$this->run_scan();
		$rows = $this->authors();

		$this->assertSame( array( $a ), array_map( 'intval', array_keys( $rows ) ) );
		$this->assertSame( get_author_posts_url( $a ), $rows[ $a ]['url'] );
		$this->assertSame( '', $rows[ $a ]['object_subtype'] );
		$this->assertSame( '2031-05-05 05:05:05', $rows[ $a ]['modified'] );
	}

	public function test_the_filter_skip_url_and_post_types_leave_them_out(): void {
		$a = $this->user();
		self::factory()->post->create( array( 'post_author' => $a ) );

		add_filter( 'perfa11y_author_archives', '__return_false' );
		$this->run_scan();
		$this->assertSame( array(), $this->authors() );
		remove_filter( 'perfa11y_author_archives', '__return_false' );

		$address = get_author_posts_url( $a );
		$skip    = static fn( $s, $url ) => $s || $address === $url;
		$base    = $this->run_scan();
		add_filter( 'perfa11y_skip_url', $skip, 10, 2 );
		$public = $this->run_scan();
		remove_filter( 'perfa11y_skip_url', $skip, 10 );
		$this->assertArrayNotHasKey( $a, $this->authors() );
		$this->assertSame( $base, $public );

		$no_posts = static fn( $types ) => array_values( array_diff( $types, array( 'post' ) ) );
		add_filter( 'perfa11y_post_types', $no_posts );
		$this->run_scan();
		remove_filter( 'perfa11y_post_types', $no_posts );
		$this->assertSame( array(), $this->authors() );
	}

	public function test_a_changed_post_queues_the_author_and_a_deleted_author_hands_over(): void {
		global $wpdb;
		$a = $this->user();
		$b = $this->user();
		$p = self::factory()->post->create( array( 'post_author' => $a ) );
		self::factory()->post->create( array( 'post_author' => $b ) );
		$this->run_scan();
		$pages = Lifecycle::table( 'pages' );
		$wpdb->query( "UPDATE {$pages} SET scan_status = 'ok', scanned = '2090-01-01 00:00:00', scan_width = 1280" );

		$this->set_modified( $p, '2099-01-01 00:00:00' );
		++$this->scan;
		$done = Inventory::batch( $this->scan, 0 );
		$this->assertTrue( $done['finished'] );
		Archives::batch( $this->scan, 0, $done['done'] );
		Inventory::finish( $this->scan, 'changed', 1280 );
		$queued = $wpdb->get_col( "SELECT object_id FROM {$pages} WHERE queued = 1 AND object_type = 'author'" );
		$this->assertSame( array( (string) $a ), $queued );

		wp_delete_user( $a, $b );
		$this->run_scan();
		$this->assertSame( array( $b ), array_map( 'intval', array_keys( $this->authors() ) ) );
	}

	public function test_with_room_for_3_the_two_term_archives_come_first_then_one_author(): void {
		remove_filter( 'perfa11y_taxonomies', '__return_empty_array' );
		add_filter( 'perfa11y_max_pages', static fn() => 23 ); // The home page and 19 posts leave room for 3 archives.
		$cats = self::factory()->category->create_many( 2 );
		$u1   = $this->user();
		$u2   = $this->user();
		for ( $i = 0; $i < 19; $i++ ) {
			self::factory()->post->create(
				array(
					'post_author'   => 0 === $i % 2 ? $u1 : $u2,
					'post_category' => array( $cats[ $i % 2 ] ),
				)
			);
		}

		$this->run_scan();

		// The page list orders by rank (SPEC F1), so display order is by date. Here the cap decides which archives
		// get a row: both term archives are read before any author, leaving room for exactly one author.
		global $wpdb;
		$this->assertSame( 2, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . " WHERE object_type = 'term'" ) );
		$this->assertSame( 1, count( $this->authors() ) );
		$this->assertSame( 23, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) ) );
	}

	public function test_500_authors_take_one_archive_call_of_8_queries_or_fewer(): void {
		global $wpdb;
		$ids = self::factory()->user->create_many( 500, array( 'role' => 'author' ) );
		foreach ( $ids as $id ) {
			self::factory()->post->create( array( 'post_author' => $id ) );
		}
		$done  = Inventory::batch( 1, 0 );
		$count = 0;
		$spy   = static function ( $sql ) use ( &$count ) {
			if ( false !== stripos( $sql, 'SELECT' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		$step = Archives::batch( 1, 0, $done['done'] );
		remove_filter( 'query', $spy );
		$this->assertSame( 500, $step['done'] );
		$this->assertLessThanOrEqual( 8, $count );
		$this->assertSame( 500, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . " WHERE object_type = 'author'" ) );
	}
}
