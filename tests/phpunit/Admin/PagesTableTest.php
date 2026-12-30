<?php
/**
 * The Pages tab's list table (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\PageStatus;
use Performant\AccessibilityChecker\Admin\PagesTable;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification

/**
 * Covers PagesTable.
 */
class PagesTableTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		$_GET = array();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		foreach ( array( 'pages', 'findings' ) as $name ) {
			$table = Lifecycle::table( $name );
			$wpdb->query( "DELETE FROM {$table}" );
		}
	}

	/**
	 * Insert a page row.
	 *
	 * @param string              $url   The address.
	 * @param array<string,mixed> $extra Columns.
	 */
	private function row( string $url, array $extra = array() ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array_merge(
				array(
					'url_hash' => Pages::hash( $url ),
					'url'      => $url,
				),
				$extra
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Load the table with query arguments.
	 *
	 * @param array<string,string> $get Query arguments.
	 * @return string[] The addresses listed.
	 */
	private function urls( array $get = array() ): array {
		$_GET  = $get;
		$table = new PagesTable();
		$table->prepare_items();
		return array_column( $table->items, 'url' );
	}

	public function test_default_order_is_the_rank(): void {
		$this->row( 'http://e.test/old/', array( 'modified' => '2020-01-01 00:00:00' ) );
		$this->row( 'http://e.test/new/', array( 'modified' => '2024-01-01 00:00:00' ) );
		$this->row(
			'http://e.test/',
			array(
				'is_home'  => 1,
				'modified' => '2000-01-01 00:00:00',
			)
		);
		$this->assertSame( array( 'http://e.test/', 'http://e.test/new/', 'http://e.test/old/' ), $this->urls() );
	}

	public function test_sort_by_issues_descending(): void {
		$this->row( 'http://e.test/a/', array( 'issues' => 1 ) );
		$this->row( 'http://e.test/b/', array( 'issues' => 9 ) );
		$this->assertSame(
			array( 'http://e.test/b/', 'http://e.test/a/' ),
			$this->urls(
				array(
					'orderby' => 'issues',
					'order'   => 'desc',
				)
			)
		);
	}

	public function test_width_filter(): void {
		foreach ( array( 390, 390, 1280, 1280, 1280 ) as $i => $width ) {
			$this->row(
				"http://e.test/w{$i}/",
				array(
					'scan_status' => 'ok',
					'scan_width'  => $width,
				)
			);
		}
		$this->row( 'http://e.test/n/', array( 'scan_status' => 'new' ) );
		$this->assertCount( 2, $this->urls( array( 'width' => '390' ) ) );
		$this->assertCount( 3, $this->urls( array( 'width' => '1280' ) ) );
		$this->assertCount( 6, $this->urls( array( 'width' => '500' ) ) );
	}

	public function test_status_filter(): void {
		$this->row( 'http://e.test/a/', array( 'scan_status' => 'timeout' ) );
		$this->row( 'http://e.test/b/', array( 'scan_status' => 'ok' ) );
		$this->assertSame( array( 'http://e.test/a/' ), $this->urls( array( 'status' => 'timeout' ) ) );
	}

	public function test_rule_filter_skips_ignored_findings(): void {
		global $wpdb;
		$a = $this->row( 'http://e.test/a/' );
		$b = $this->row( 'http://e.test/b/' );
		$c = $this->row( 'http://e.test/c/' );
		foreach ( array( array( $a, 0 ), array( $b, 1 ) ) as $pair ) {
			$wpdb->insert(
				Lifecycle::table( 'findings' ),
				array(
					'page_id' => $pair[0],
					'rule'    => 'image-alt',
					'kind'    => 'issue',
					'samples' => '[]',
					'ignored' => $pair[1],
				)
			);
		}
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $c,
				'rule'    => 'label',
				'kind'    => 'issue',
				'samples' => '[]',
			)
		);
		$this->assertSame( array( 'http://e.test/a/' ), $this->urls( array( 'rule' => 'image-alt' ) ) );
	}

	public function test_search_matches_part_of_the_address(): void {
		$this->row( 'http://e.test/lab-six/' );
		$this->row( 'http://e.test/other/' );
		$this->assertSame( array( 'http://e.test/lab-six/' ), $this->urls( array( 's' => 'lab-six' ) ) );
	}

	public function test_51_rows_make_two_pages(): void {
		for ( $i = 1; $i <= 51; $i++ ) {
			$this->row( "http://e.test/p{$i}/", array( 'object_id' => $i ) );
		}
		$this->assertCount( 50, $this->urls() );
		$this->assertCount( 1, $this->urls( array( 'paged' => '2' ) ) );
	}

	public function test_a_page_of_50_rows_takes_10_queries_or_fewer(): void {
		$ids = self::factory()->post->create_many( 50 );
		foreach ( $ids as $id ) {
			$this->row(
				"http://e.test/q{$id}/",
				array(
					'object_type' => 'post',
					'object_id'   => $id,
				)
			);
		}
		wp_cache_flush();
		$count   = 0;
		$counter = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $counter );
		$_GET  = array();
		$table = new PagesTable();
		$table->prepare_items();
		ob_start();
		$table->display();
		ob_end_clean();
		remove_filter( 'query', $counter );
		$this->assertLessThanOrEqual( 10, $count );
	}

	public function test_an_address_is_printed_escaped(): void {
		$this->row( 'http://e.test/<script>alert(1)</script>/' );
		$_GET  = array();
		$table = new PagesTable();
		$table->prepare_items();
		ob_start();
		$table->display();
		$html = ob_get_clean();
		$this->assertStringNotContainsString( '<script>', $html );
		$this->assertStringContainsString( '&lt;script&gt;', $html );
	}

	public function test_empty_states(): void {
		$_GET  = array();
		$table = new PagesTable();
		$table->prepare_items();
		ob_start();
		$table->no_items();
		$this->assertSame( 'No results yet.', ob_get_clean() );

		$this->row( 'http://e.test/a/' );
		$_GET  = array( 'status' => 'failed' );
		$table = new PagesTable();
		$table->prepare_items();
		ob_start();
		$table->no_items();
		$this->assertSame( 'No pages match these filters.', ob_get_clean() );
	}

	/**
	 * Render the table for the current query arguments and return its HTML.
	 */
	private function html(): string {
		$table = new PagesTable();
		$table->prepare_items();
		ob_start();
		$table->display();
		return (string) ob_get_clean();
	}

	/**
	 * The status cell of the first row, as column_status() renders it, without the header.
	 */
	private function status_cell(): string {
		$table = new PagesTable();
		$table->prepare_items();
		$method = new \ReflectionMethod( PagesTable::class, 'column_status' );
		$method->setAccessible( true );
		return trim( wp_strip_all_tags( (string) $method->invoke( $table, $table->items[0] ) ) );
	}

	public function test_changed_since_scan_label_only_when_modified_after_scan(): void {
		$_GET = array();

		$this->clear();
		$this->row(
			'http://e.test/changed/',
			array(
				'scan_status' => 'ok',
				'scanned'     => '2024-01-01 00:00:00',
				'modified'    => '2024-02-01 00:00:00',
			)
		);
		$this->assertStringContainsString( 'Changed since scan', $this->html() );

		$this->clear();
		$this->row(
			'http://e.test/unchanged/',
			array(
				'scan_status' => 'ok',
				'scanned'     => '2024-02-01 00:00:00',
				'modified'    => '2024-01-01 00:00:00',
			)
		);
		$this->assertSame( PageStatus::labels()['ok'], $this->status_cell() );
		$this->assertStringNotContainsString( 'Changed since scan', $this->html() );

		$this->clear();
		$this->row(
			'http://e.test/new/',
			array(
				'scan_status' => 'new',
				'scanned'     => null,
				'modified'    => '2024-02-01 00:00:00',
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'Not scanned', $html );
		$this->assertStringNotContainsString( 'Changed since scan', $html );
	}

	public function test_sort_by_scanned_in_both_directions(): void {
		$this->row(
			'http://e.test/early/',
			array(
				'scan_status' => 'ok',
				'scanned'     => '2024-01-01 00:00:00',
			)
		);
		$this->row(
			'http://e.test/late/',
			array(
				'scan_status' => 'ok',
				'scanned'     => '2024-03-01 00:00:00',
			)
		);
		$this->row( 'http://e.test/never/', array( 'scan_status' => 'new' ) );

		// Never-scanned rows (NULL) sort last descending. Ascending they sort first, because NULL is the lowest value.
		// The issue allowed asserting this as-is rather than changing the product.
		$this->assertSame(
			array(
				'http://e.test/late/',
				'http://e.test/early/',
				'http://e.test/never/',
			),
			$this->urls(
				array(
					'orderby' => 'scanned',
					'order'   => 'desc',
				)
			)
		);
		$this->assertSame(
			array(
				'http://e.test/never/',
				'http://e.test/early/',
				'http://e.test/late/',
			),
			$this->urls(
				array(
					'orderby' => 'scanned',
					'order'   => 'asc',
				)
			)
		);
	}

	public function test_type_filter_separates_posts_terms_and_archives(): void {
		$this->row(
			'http://e.test/p1/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'post',
				'object_id'      => 1,
			)
		);
		$this->row(
			'http://e.test/p2/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'post',
				'object_id'      => 2,
			)
		);
		$this->row(
			'http://e.test/t1/',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => 3,
			)
		);
		$this->row(
			'http://e.test/t2/',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => 4,
			)
		);
		$this->row(
			'http://e.test/a/',
			array(
				'object_type'    => 'archive',
				'object_subtype' => 'post',
			)
		);
		$this->assertEqualSets( array( 'http://e.test/t1/', 'http://e.test/t2/' ), $this->urls( array( 'post_type' => 'term' ) ) );
		$this->assertSame( array( 'http://e.test/a/' ), $this->urls( array( 'post_type' => 'archive' ) ) );
		$this->assertEqualSets( array( 'http://e.test/p1/', 'http://e.test/p2/' ), $this->urls( array( 'post_type' => 'post' ) ) );
	}

	public function test_author_filter_lists_only_author_rows_with_the_display_name(): void {
		$user = self::factory()->user->create_and_get( array( 'display_name' => 'Ada Writer' ) );
		$this->row(
			'http://e.test/p/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'post',
				'object_id'      => 1,
			)
		);
		$this->row(
			'http://e.test/au/',
			array(
				'object_type' => 'author',
				'object_id'   => $user->ID,
			)
		);
		$this->assertSame( array( 'http://e.test/au/' ), $this->urls( array( 'post_type' => 'author' ) ) );
		$_GET = array( 'post_type' => 'author' );
		$html = $this->html();
		$this->assertStringContainsString( 'Ada Writer', $html );
		$this->assertStringNotContainsString( 'Author archive: Ada Writer', $html );
	}

	public function test_a_term_row_shows_the_term_not_the_post_with_the_same_id(): void {
		$_GET = array();
		$term = self::factory()->category->create_and_get( array( 'name' => 'Tidings' ) );
		self::factory()->post->create(
			array(
				'post_title' => 'Wrong post',
				'import_id'  => $term->term_id,
			)
		);
		$this->row(
			'http://e.test/t/',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => $term->term_id,
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'Tidings (Category)', $html );
		$this->assertStringNotContainsString( 'Wrong post', $html );
	}
}
