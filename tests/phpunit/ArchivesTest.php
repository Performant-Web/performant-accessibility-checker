<?php
/**
 * Archive rows in the inventory (SPEC F10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Archives;
use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Which archives get rows, the cap, the batches and what goes away.
 */
class ArchivesTest extends WP_UnitTestCase {

	/**
	 * The id of the last scan run.
	 *
	 * @var int
	 */
	private int $scan = 0;

	public function set_up() {
		parent::set_up();
		add_filter( 'perfa11y_author_archives', '__return_false' ); // Author archives have their own test.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
		update_option( 'show_on_front', 'posts' );
		update_option( 'page_on_front', 0 );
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
	 * Run a whole inventory.
	 *
	 * @param callable|null $now The clock.
	 * @return array{posts:int,archives:int,total:int,public:int} Calls of each phase, the archive total and public_total.
	 */
	private function run_scan( ?callable $now = null ): array {
		++$this->scan;
		$done  = 0;
		$calls = array(
			'posts'    => 0,
			'archives' => 0,
			'total'    => 0,
			'public'   => 0,
		);
		do {
			$answer = Inventory::batch( $this->scan, $done, $now );
			$done   = $answer['done'];
			if ( null !== $answer['public_total'] ) {
				$calls['public'] = $answer['public_total'];
			}
			++$calls['posts'];
		} while ( ! $answer['finished'] );
		$read = 0;
		do {
			$step            = Archives::batch( $this->scan, $read, $done, $now );
			$read            = $step['done'];
			$calls['total'] += (int) $step['total'];
			++$calls['archives'];
		} while ( ! $step['finished'] );
		Inventory::finish( $this->scan, 'all', 1280 );
		$calls['public'] += $calls['total'];
		return $calls;
	}

	private function count_type( string $type ): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . ' WHERE object_type = %s', $type ) );
	}

	private function register_book(): void {
		register_post_type(
			'book',
			array(
				'public'      => true,
				'has_archive' => true,
			)
		);
	}

	private function only( array $taxonomies ): void {
		add_filter( 'perfa11y_taxonomies', static fn() => $taxonomies );
	}

	public function test_terms_with_posts_and_post_type_archives_get_rows(): void {
		$this->register_book();
		$a = self::factory()->category->create();
		$b = self::factory()->category->create();
		self::factory()->category->create();
		$t = self::factory()->tag->create();
		self::factory()->post->create(
			array(
				'post_category' => array( $a ),
				'tags_input'    => array( $t ),
			)
		);
		self::factory()->post->create( array( 'post_category' => array( $b ) ) );
		$this->only( array( 'category', 'post_tag' ) );

		$this->run_scan();

		$this->assertSame( 3, $this->count_type( 'term' ) );
		$this->assertSame( 1, $this->count_type( 'archive' ) );
		$this->assertSame( 2, $this->count_type( 'post' ) );
		unregister_post_type( 'book' );
	}

	public function test_the_cap_keeps_home_and_posts_before_archives(): void {
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		$cats = self::factory()->category->create_many( 3 );
		for ( $i = 0; $i < 25; $i++ ) {
			self::factory()->post->create( array( 'post_category' => array( $cats[ $i % 3 ] ) ) );
		}
		$this->only( array( 'category' ) );
		$this->register_book();

		$calls = $this->run_scan();

		$this->assertSame( 20, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) ) );
		$this->assertSame( 0, $this->count_type( 'term' ) + $this->count_type( 'archive' ) );
		$this->assertSame( 4, $calls['total'] ); // 3 category archives and the book archive.
		$this->assertSame( 30, $calls['public'] ); // The home page, 25 posts and 4 archives, cap or not.
		unregister_post_type( 'book' );
	}

	public function test_a_post_type_archive_row_goes_when_the_archive_is_gone(): void {
		$this->register_book();
		self::factory()->post->create( array( 'post_status' => 'publish' ) );

		$this->run_scan();
		global $wpdb;
		$row = $wpdb->get_row( 'SELECT id, object_type, object_subtype, object_id FROM ' . Lifecycle::table( 'pages' ) . " WHERE object_type = 'archive'", ARRAY_A );
		$this->assertSame( 'book', $row['object_subtype'] );
		$this->assertSame( '0', (string) $row['object_id'] );

		$page_id = (int) $row['id'];
		Findings::replace(
			$page_id,
			array(
				array(
					'rule'     => 'label',
					'kind'     => 'issue',
					'impact'   => 2,
					'elements' => 1,
					'samples'  => array(),
				),
			)
		);
		$this->assertCount( 1, Findings::for_page( $page_id ) );

		unregister_post_type( 'book' );
		$this->run_scan();
		$this->assertSame( 0, $this->count_type( 'archive' ) );
		$this->assertSame( array(), Findings::for_page( $page_id ) );
	}

	public function test_500_term_archives_take_one_archive_call_of_8_queries_or_fewer(): void {
		global $wpdb;
		$cat = self::factory()->category->create();
		self::factory()->post->create_many( 3, array( 'post_category' => array( $cat ) ) );
		$post = self::factory()->post->create();
		$ids  = array();
		for ( $i = 0; $i < 498; $i++ ) {
			$ids[] = self::factory()->category->create();
		}
		foreach ( $ids as $id ) {
			wp_set_object_terms( $post, array( $id ), 'category', true );
		}
		$this->only( array( 'category' ) );

		$count = 0;
		$spy   = static function ( $sql ) use ( &$count, $wpdb ) {
			if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) || false !== strpos( $sql, 'tt.taxonomy IN' ) || false !== strpos( $sql, 'GROUP BY post_type' ) ) {
				++$count;
			}
			return $sql;
		};
		$done  = Inventory::batch( 1, 0 );
		add_filter( 'query', $spy );
		$step = Archives::batch( 1, 0, $done['done'] );
		Inventory::finish( 1, 'all', 1280 );
		remove_filter( 'query', $spy );

		$this->assertTrue( $done['finished'] );
		$this->assertTrue( $step['finished'] );
		$this->assertSame( 500, $step['done'] );
		$this->assertLessThanOrEqual( 8, $count );
	}

	public function test_a_slow_clock_reads_one_archive_per_call_and_the_rows_end_the_same(): void {
		$post = self::factory()->post->create();
		foreach ( array( 'a', 'b', 'c' ) as $slug ) {
			wp_set_object_terms( $post, array( $slug ), 'post_tag', true );
		}
		$this->only( array( 'post_tag' ) );
		$this->run_scan();
		$fast = $this->count_type( 'term' );
		$this->clear();

		$time  = 0.0;
		$calls = $this->run_scan(
			static function () use ( &$time ) {
				$time += 21.0;
				return $time;
			}
		);

		$this->assertSame( 3, $fast );
		$this->assertSame( $fast, $this->count_type( 'term' ) );
		$this->assertSame( 3, $calls['archives'] );
	}

	public function test_skipped_deleted_unlinkable_and_filtered_out_archives_have_no_row(): void {
		$a = self::factory()->category->create();
		$b = self::factory()->category->create();
		self::factory()->post->create( array( 'post_category' => array( $a, $b ) ) );
		$this->only( array( 'category' ) );
		$skip = get_term_link( $a );
		add_filter( 'perfa11y_skip_url', static fn( $s, $url ) => $skip === $url ? true : $s, 10, 2 );

		$this->run_scan();
		$this->assertSame( 1, $this->count_type( 'term' ) ); // $a is skipped, $b is not.
		wp_delete_term( $b, 'category' );
		$this->run_scan();
		$this->assertSame( 0, $this->count_type( 'term' ) );

		$c = self::factory()->category->create();
		self::factory()->post->create( array( 'post_category' => array( $c ) ) );
		add_filter( 'term_link', static fn() => new \WP_Error( 'x' ) );
		$this->run_scan();
		$this->assertSame( 0, $this->count_type( 'term' ) );
	}

	public function test_a_taxonomy_removed_by_the_filter_loses_its_rows(): void {
		$a = self::factory()->category->create();
		self::factory()->post->create( array( 'post_category' => array( $a ) ) );
		$this->run_scan();
		$this->assertGreaterThan( 0, $this->count_type( 'term' ) );

		$this->only( array() );
		$this->run_scan();
		$this->assertSame( 0, $this->count_type( 'term' ) );
	}

	public function test_authors_fill_only_what_posts_and_term_archives_leave(): void {
		remove_filter( 'perfa11y_author_archives', '__return_false' );
		$cats = self::factory()->category->create_many( 2 );
		$u1   = self::factory()->user->create( array( 'role' => 'author' ) );
		$u2   = self::factory()->user->create( array( 'role' => 'author' ) );
		for ( $i = 0; $i < 19; $i++ ) {
			self::factory()->post->create(
				array(
					'post_author'   => 0 === $i % 2 ? $u1 : $u2,
					'post_category' => array( $cats[ $i % 2 ] ),
				)
			);
		}
		$this->only( array( 'category' ) );

		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		$this->run_scan();
		$this->assertSame( 20, (int) $GLOBALS['wpdb']->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) ) );
		$this->assertSame( 0, $this->count_type( 'term' ) + $this->count_type( 'author' ) );

		add_filter( 'perfa11y_max_pages', static fn() => 22, 11 );
		$this->run_scan();
		$this->assertSame( 2, $this->count_type( 'term' ) );
		$this->assertSame( 0, $this->count_type( 'author' ) );
	}
}
