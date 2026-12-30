<?php
/**
 * Inventory: what is listed, the rank, the cap, the batches, the changed set (SPEC F1).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Archives;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Inventory.
 */
class InventoryTest extends WP_UnitTestCase {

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
		add_filter( 'perfa11y_taxonomies', '__return_empty_array' ); // Uncategorized would add an archive row.
	}

	public function tear_down() {
		$this->clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		foreach ( Lifecycle::TABLES as $name ) {
			$table = Lifecycle::table( $name );
			$wpdb->query( "DELETE FROM {$table}" );
		}
	}

	/**
	 * Run every batch of a new scan.
	 *
	 * @param string        $scope `all` or `changed`.
	 * @param callable|null $now   The clock.
	 * @param int           $width The scan's frame width.
	 * @return array<int,array<string,mixed>> The batches' answers.
	 */
	private function run_scan( string $scope = 'all', ?callable $now = null, int $width = 1280 ): array {
		++$this->scan;
		$done    = 0;
		$answers = array();
		do {
			$answer    = Inventory::batch( $this->scan, $done, $now );
			$answers[] = $answer;
			$done      = $answer['done'];
		} while ( ! $answer['finished'] && $done < 5000 );

		$archives = 0;
		do {
			$step     = Archives::batch( $this->scan, $archives, $done, $now );
			$archives = $step['done'];
		} while ( ! $step['finished'] );
		$answers[ count( $answers ) - 1 ]['queued'] = Inventory::finish( $this->scan, $scope, $width );
		return $answers;
	}

	private function rows(): array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY is_home DESC, modified DESC, object_id DESC", ARRAY_A );
	}

	private function posts( int $n, array $args = array() ): array {
		$ids = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$ids[] = self::factory()->post->create( $args + array( 'post_status' => 'publish' ) );
		}
		return $ids;
	}

	/**
	 * Give posts distinct modified dates, the first id the oldest.
	 *
	 * @param int[] $ids Post ids.
	 */
	private function stagger( array $ids ): void {
		global $wpdb;
		foreach ( $ids as $i => $id ) {
			$date = gmdate( 'Y-m-d H:i:s', 1700000000 + $i * 60 );
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $date,
					'post_modified_gmt' => $date,
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );
		}
	}

	public function test_six_public_pages_all_queued(): void {
		$this->posts( 3 );
		$this->posts( 2, array( 'post_type' => 'page' ) );
		$this->posts( 1, array( 'post_status' => 'draft' ) );
		$this->posts(
			1,
			array(
				'post_type'   => 'page',
				'post_status' => 'private',
			)
		);
		$this->posts( 1, array( 'post_password' => 'secret' ) );

		$answers = $this->run_scan();

		$this->assertCount( 6, $this->rows() );
		$this->assertSame( 6, $answers[0]['public_total'] );
		$this->assertSame( 6, end( $answers )['queued'] );
		$this->assertSame( 6, Pages::count() );
		$this->assertSame( 1, (int) Pages::next_queued()['is_home'] );
	}

	public function test_cap_keeps_home_and_newest(): void {
		$ids = $this->posts( 25 );
		$this->stagger( $ids );
		add_filter( 'perfa11y_max_pages', static fn() => 20 );

		$answers = $this->run_scan();
		$rows    = $this->rows();

		$this->assertCount( 20, $rows );
		$this->assertSame( 26, $answers[0]['public_total'] );
		$listed = array_map( 'intval', array_column( $rows, 'object_id' ) );
		foreach ( array_slice( $ids, 6 ) as $id ) {
			$this->assertContains( $id, $listed );
		}
		$this->assertNotContains( $ids[5], $listed );
	}

	public function test_skipped_posts_still_use_their_place(): void {
		$ids = $this->posts( 25 );
		$this->stagger( $ids );
		add_filter( 'perfa11y_max_pages', static fn() => 20 );
		$skip = array( get_permalink( $ids[24] ), get_permalink( $ids[23] ) );
		add_filter( 'perfa11y_skip_url', static fn( $s, $url ) => in_array( $url, $skip, true ) ? true : $s, 10, 2 );

		$answers = $this->run_scan();

		$this->assertCount( 18, $this->rows() );
		$this->assertSame( 26, $answers[0]['public_total'] );
	}

	public function test_static_front_page_is_the_only_row_for_its_address(): void {
		$front = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$this->posts( 2 );
		update_option( 'show_on_front', 'page' );
		update_option( 'page_on_front', $front );

		$answers = $this->run_scan();
		$rows    = $this->rows();

		$this->assertCount( 3, $rows );
		$this->assertSame( 3, $answers[0]['public_total'] );
		$matching = array_filter( $rows, static fn( $r ) => home_url( '/' ) === $r['url'] );
		$this->assertCount( 1, $matching );
		$this->assertSame( 'home', array_values( $matching )[0]['object_type'] );
		$this->assertSame( $front, (int) array_values( $matching )[0]['object_id'] );
	}

	public function test_changed_scope_queues_only_what_changed(): void {
		global $wpdb;
		$ids = $this->posts( 3 );
		$this->posts( 2, array( 'post_type' => 'page' ) );
		$this->stagger( $ids );
		$this->run_scan();

		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "UPDATE {$table} SET scan_status = 'ok', scanned = '2030-01-01 00:00:00', queued = 0" );

		$newer = '2030-06-01 00:00:00';
		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $newer ), array( 'ID' => $ids[0] ) );
		clean_post_cache( $ids[0] );

		$answers = $this->run_scan( 'changed' );
		$this->assertSame( 2, end( $answers )['queued'] );
		$queued = $wpdb->get_col( "SELECT object_id FROM {$table} WHERE queued = 1 ORDER BY is_home DESC" );
		$this->assertSame( array( '0', (string) $ids[0] ), $queued );
	}

	public function test_changed_scope_queues_rows_scanned_at_another_width(): void {
		global $wpdb;
		$this->posts( 3 );
		$this->run_scan();
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "UPDATE {$table} SET scan_status = 'ok', scanned = '2030-01-01 00:00:00', scan_width = 390, queued = 0" );

		$answers = $this->run_scan( 'changed', null, 1280 );
		$this->assertSame( 4, end( $answers )['queued'] );

		$wpdb->query( "UPDATE {$table} SET queued = 0" );
		$answers = $this->run_scan( 'changed', null, 390 );
		$this->assertSame( 0, end( $answers )['queued'] );
	}

	public function test_trashed_post_loses_row_and_findings(): void {
		global $wpdb;
		$ids = $this->posts( 2 );
		$this->run_scan();

		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT id FROM {$pages} WHERE object_id = %d", $ids[0] ), ARRAY_A );
		$wpdb->insert(
			$finds,
			array(
				'page_id' => $row['id'],
				'rule'    => 'image-alt',
				'kind'    => 'issue',
				'samples' => '[]',
			)
		);

		wp_trash_post( $ids[0] );
		$this->run_scan();

		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages} WHERE object_id = {$ids[0]}" ) );
		$this->assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$finds}" ) );
		$this->assertCount( 2, $this->rows() );
	}

	public function test_1200_posts_take_three_batches_of_at_most_500(): void {
		global $wpdb;
		$this->bulk_posts( 1200 );

		$reads = array();
		$spy   = static function ( $sql ) use ( &$reads ) {
			if ( preg_match( '/ORDER BY post_modified_gmt DESC, ID DESC LIMIT (\d+) OFFSET (\d+)/', $sql, $m ) ) {
				$reads[] = array( (int) $m[1], (int) $m[2] );
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		$answers = $this->run_scan();
		remove_filter( 'query', $spy );

		$this->assertCount( 3, $answers );
		$this->assertSame( array( 500, 1000, 1200 ), array_column( $answers, 'done' ) );
		$this->assertSame( 1201, Pages::count() );
		foreach ( $reads as $read ) {
			$this->assertLessThanOrEqual( 501, $read[0] ); // 500 plus the one looked ahead.
		}
		$this->assertSame( array( 0, 500, 1000 ), array_column( $reads, 1 ) );
	}

	public function test_a_batch_that_reaches_20_seconds_ends_after_one_post(): void {
		$this->posts( 3 );
		$time = 0.0;
		$now  = static function () use ( &$time ) {
			$time += 21.0;
			return $time;
		};

		$answers = $this->run_scan( 'all', $now );

		$this->assertCount( 3, $answers );
		$this->assertSame( array( 1, 2, 3 ), array_column( $answers, 'done' ) );
		$this->assertCount( 4, $this->rows() );
	}

	public function test_a_500_post_batch_sends_8_queries_or_fewer(): void {
		global $wpdb;
		$this->bulk_posts( 1200 );

		$count = 0;
		$spy   = static function ( $sql ) use ( &$count, $wpdb ) {
			if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) || false !== strpos( $sql, 'post_modified_gmt DESC, ID DESC LIMIT' ) || false !== strpos( $sql, 'AS qualifying' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		$first = Inventory::batch( 1, 0 );
		remove_filter( 'query', $spy );

		$this->assertSame( 500, $first['done'] );
		$this->assertLessThanOrEqual( 8, $count );

		$count = 0;
		add_filter( 'query', $spy );
		Inventory::batch( 1, 500 );
		remove_filter( 'query', $spy );
		$this->assertLessThanOrEqual( 8, $count );
	}

	public function test_a_batch_that_is_first_and_last_sends_8_queries_or_fewer(): void {
		global $wpdb;
		$this->bulk_posts( 499 );

		foreach ( array( 'all', 'changed' ) as $scope ) {
			$this->clear();
			$count = 0;
			$spy   = static function ( $sql ) use ( &$count, $wpdb ) {
				if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) || false !== strpos( $sql, 'post_modified_gmt DESC, ID DESC LIMIT' ) || false !== strpos( $sql, 'AS qualifying' ) ) {
					++$count;
				}
				return $sql;
			};
			add_filter( 'query', $spy );
			$result = Inventory::batch( 1, 0 );
			$step   = Archives::batch( 1, 0, $result['done'] );
			Inventory::finish( 1, $scope, 1280 );
			remove_filter( 'query', $spy );

			$this->assertTrue( $result['finished'], $scope );
			$this->assertCount( 500, $this->rows(), $scope );
			$this->assertTrue( $step['finished'], $scope );
			$this->assertLessThanOrEqual( 8, $count, $scope );
		}
	}

	public function test_changed_scope_queues_the_archive_of_a_changed_posts_categories(): void {
		global $wpdb;
		remove_filter( 'perfa11y_taxonomies', '__return_empty_array' );
		$a   = self::factory()->category->create();
		$b   = self::factory()->category->create();
		$c   = self::factory()->category->create();
		$one = $this->posts( 1, array( 'post_category' => array( $a ) ) )[0];
		$two = $this->posts( 1, array( 'post_category' => array( $a, $b ) ) )[0];
		$this->posts( 1, array( 'post_category' => array( $c ) ) );
		$this->run_scan();
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "UPDATE {$table} SET scan_status = 'ok', scanned = '2030-01-01 00:00:00', queued = 0" );

		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2030-06-01 00:00:00' ), array( 'ID' => $one ) );
		clean_post_cache( $one );
		$answers = $this->run_scan( 'changed' );
		$queued  = $wpdb->get_results( "SELECT object_type, object_id FROM {$table} WHERE queued = 1 AND is_home = 0", ARRAY_A );

		// The post, and the category archive it is in; the home row is queued by the newest post's date.
		$this->assertSame( 3, end( $answers )['queued'] );
		$this->assertContains(
			array(
				'object_type' => 'term',
				'object_id'   => (string) $a,
			),
			$queued
		);
		$this->assertNotContains(
			array(
				'object_type' => 'term',
				'object_id'   => (string) $c,
			),
			$queued
		);
		$this->assertNotContains(
			array(
				'object_type' => 'term',
				'object_id'   => (string) $b,
			),
			$queued
		);
		unset( $two );
	}

	public function test_a_changed_post_in_two_categories_queues_both_archives(): void {
		global $wpdb;
		remove_filter( 'perfa11y_taxonomies', '__return_empty_array' );
		$a   = self::factory()->category->create();
		$b   = self::factory()->category->create();
		$c   = self::factory()->category->create();
		$two = $this->posts( 1, array( 'post_category' => array( $a, $b ) ) )[0];
		$this->posts( 1, array( 'post_category' => array( $c ) ) );
		$this->run_scan();
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "UPDATE {$table} SET scan_status = 'ok', scanned = '2030-01-01 00:00:00', queued = 0" );

		$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => '2030-06-01 00:00:00' ), array( 'ID' => $two ) );
		clean_post_cache( $two );
		$this->run_scan( 'changed' );
		$queued = $wpdb->get_results( "SELECT object_type, object_id FROM {$table} WHERE queued = 1 AND is_home = 0", ARRAY_A );
		$rows   = array();
		foreach ( $queued as $row ) {
			$rows[] = array( $row['object_type'], (int) $row['object_id'] );
		}
		$expected = array(
			array( 'post', $two ),
			array( 'term', $a ),
			array( 'term', $b ),
		);
		usort( $rows, static fn( $x, $y ) => array( $x[0], $x[1] ) <=> array( $y[0], $y[1] ) );
		usort( $expected, static fn( $x, $y ) => array( $x[0], $x[1] ) <=> array( $y[0], $y[1] ) );

		$this->assertSame( $expected, $rows );
		$this->assertSame( 1, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE is_home = 1 AND queued = 1" ) );
	}

	public function test_saving_a_post_touches_neither_table(): void {
		global $wpdb;
		$seen = 0;
		$spy  = static function ( $sql ) use ( &$seen, $wpdb ) {
			if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) ) {
				++$seen;
			}
			return $sql;
		};
		add_filter( 'query', $spy );
		self::factory()->post->create( array( 'post_status' => 'publish' ) );
		remove_filter( 'query', $spy );

		$this->assertSame( 0, $seen );
		$this->assertSame( 0, Pages::count() );
	}

	/**
	 * Insert published posts directly: factories are too slow for 1,200.
	 *
	 * @param int $n How many.
	 */
	private function bulk_posts( int $n ): void {
		global $wpdb;
		$date = '2024-01-01 00:00:00';
		for ( $i = 0; $i < $n; $i += 200 ) {
			$values = array();
			$end    = min( $n, $i + 200 );
			for ( $j = $i; $j < $end; $j++ ) {
				$values[] = $wpdb->prepare( "('post','publish',%s,%s,%s,%s,'','',%s,'','',%s,%s,'')", "Post {$j}", 'x', $date, $date, "post-{$j}", $date, $date );
			}
			$wpdb->query(
				"INSERT INTO {$wpdb->posts} (post_type,post_status,post_title,post_content,post_date,post_date_gmt,post_excerpt,to_ping,post_name,pinged,post_content_filtered,post_modified,post_modified_gmt,post_password) VALUES " . implode( ',', $values )
			);
		}
	}

	public function test_translations_that_are_separate_posts_are_each_their_own_row(): void {
		$english = self::factory()->post->create(
			array(
				'post_title'  => 'About',
				'post_name'   => 'about',
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$french  = self::factory()->post->create(
			array(
				'post_title'  => 'À propos',
				'post_name'   => 'a-propos',
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		update_post_meta( $french, '_translation_of', $english );

		$this->run_scan();
		$ids = array_map( 'intval', array_column( $this->rows(), 'object_id' ) );

		$this->assertContains( $english, $ids );
		$this->assertContains( $french, $ids );
		$this->assertCount( 3, $this->rows(), 'home and the two translations' );
	}
}
