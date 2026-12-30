<?php
/**
 * The screen budgets of SPEC §10, on the product fixture (tests/fixtures/a11y).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\AltTextTab;
use Performant\AccessibilityChecker\Admin\IssuesTab;
use Performant\AccessibilityChecker\Admin\PagesTable;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Scan\State;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

require_once dirname( __DIR__, 2 ) . '/fixtures/a11y/seed.php';

/**
 * Query counts always; server time only when PERFA11Y_NIGHTLY=1 (row 111 (2)).
 *
 * @group nightly
 */
class BudgetTest extends WP_UnitTestCase {

	/**
	 * Seeded once for the class: 20,000 attachments are too many to build for each test.
	 */
	public static function wpSetUpBeforeClass() {
		remove_filter( 'query', array( new self(), '_create_temporary_tables' ) );
		Lifecycle::ensure_tables();
		perfa11y_fixture_clear();
		perfa11y_fixture_seed( 2000, 40000, 20000, 5000, 200 );
	}

	public static function wpTearDownAfterClass() {
		global $wpdb;
		perfa11y_fixture_clear();
		self::assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE guid LIKE '" . PERFA11Y_FIXTURE_HOST . "%'" ), 'no fixture post is left' );
		self::assertSame( 0, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->terms} WHERE slug LIKE 'perfa11y-fixture%'" ), 'no fixture term is left' );
		self::assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . " WHERE url LIKE '" . PERFA11Y_FIXTURE_HOST . "%'" ), 'no fixture row is left' );
	}

	public function set_up() {
		parent::set_up();
		add_filter( 'perfa11y_author_archives', '__return_false' ); // Author archives have their own test.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Run a render, counting the queries sent and the time taken.
	 *
	 * @param callable $render What to render.
	 * @return array{0:int,1:float,2:string} Queries, milliseconds, HTML.
	 */
	private function measure( callable $render ): array {
		$count   = 0;
		$counter = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		wp_cache_flush();
		add_filter( 'query', $counter );
		$start = microtime( true );
		ob_start();
		$render();
		$html = (string) ob_get_clean();
		$ms   = ( microtime( true ) - $start ) * 1000;
		remove_filter( 'query', $counter );
		return array( $count, $ms, $html );
	}

	/**
	 * Server time is judged on the nightly run only.
	 *
	 * @param float $ms     Time taken.
	 * @param int   $budget Budget in ms.
	 */
	private function assert_time( float $ms, int $budget ): void {
		if ( '1' === getenv( 'PERFA11Y_NIGHTLY' ) ) {
			$this->assertLessThan( $budget, $ms );
		}
	}

	public function test_issues_tab_takes_8_queries_or_fewer(): void {
		list( $queries, $ms, $html ) = $this->measure( array( IssuesTab::class, 'render' ) );
		$this->assertLessThanOrEqual( 8, $queries );
		$this->assertStringContainsString( 'perfa11y-issues', $html );
		$this->assert_time( $ms, 400 );
	}

	public function test_pages_tab_takes_10_queries_or_fewer_and_paginates_at_50(): void {
		$_GET                        = array();
		list( $queries, $ms, $html ) = $this->measure(
			static function (): void {
				$table = new PagesTable();
				$table->prepare_items();
				$table->display();
			}
		);
		$this->assertLessThanOrEqual( 10, $queries );
		preg_match_all( '#fixture\.example/p\d+/#', $html, $found );
		$this->assertCount( 50, array_unique( $found[0] ) );
		$this->assertStringContainsString( '2,000 items', $html );
		$this->assertStringContainsString( "total-pages'>40<", $html );
		$this->assert_time( $ms, 300 );
	}

	public function test_alt_text_tab_takes_12_queries_or_fewer(): void {
		$_GET                        = array();
		list( $queries, $ms, $html ) = $this->measure( static fn() => ( new AltTextTab() )->render_tab() );
		$this->assertLessThanOrEqual( 12, $queries );
		$this->assertSame( 50, substr_count( $html, 'data-name=' ) );
		$this->assertStringContainsString( '(5000)', $html );
		$this->assert_time( $ms, 500 );
	}

	/**
	 * Run the inventory on 2,000 term archives through the route; every archive call is judged.
	 * The scan drops the rows it did not see, so the page rows are seeded again afterwards.
	 */
	public function test_archive_batches_take_8_queries_of_ours_and_500_rows(): void {
		global $wpdb;
		try {
			perfa11y_fixture_terms( 2000 );
			$this->clear_pages();
			update_option( 'show_on_front', 'posts' );
			add_filter( 'perfa11y_max_pages', static fn() => 5000 );
			do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
			$this->rest( 'POST', '/scan', array( 'scope' => 'all' ) );

			$pages         = Lifecycle::table( 'pages' );
			$archive_calls = 0;
			$rows          = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages}" );
			for ( $i = 0; $i < 20; $i++ ) {
				$posts_phase = empty( State::get()['posts_finished'] );
				$ours        = 0;
				$counter     = static function ( $sql ) use ( &$ours, $wpdb ) {
					if ( str_contains( $sql, $wpdb->prefix . 'perfa11y_' ) || str_contains( $sql, 'GROUP BY' ) ) {
						++$ours;
					}
					return $sql;
				};
				add_filter( 'query', $counter );
				$data = $this->rest( 'POST', '/scan/step' )->get_data();
				remove_filter( 'query', $counter );
				$now = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages}" );
				if ( ! $posts_phase ) {
					++$archive_calls;
					$this->assertLessThanOrEqual( 8, $ours, 'queries of ours in an archive call' );
					$this->assertLessThanOrEqual( 500, $now - $rows, 'rows an archive call adds' );
				}
				$rows = $now;
				if ( 'scanning' === $data['phase'] ) {
					break;
				}
			}
			$this->assertSame( 'scanning', $data['phase'] );
			$this->assertSame( 4, $archive_calls );
			$this->assertSame( 2000, (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$pages} WHERE object_type = 'term'" ) );
		} finally {
			// No assertions here: a failure in the restore would replace the failure that stopped the test.
			$this->restore_pages();
		}
		// Checked after the restore, and only when the body passed, so it cannot hide a body failure.
		$this->assertSame( 2000, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) ) );
		$this->assertSame( 40000, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) ) );
	}

	/**
	 * Empty the page rows and their findings. The findings go too: the raw delete skips Inventory's join.
	 */
	private function clear_pages(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
	}

	/**
	 * Put back the 2,000 pages and 40,000 findings the class seeds.
	 */
	private function restore_pages(): void {
		delete_option( State::OPTION );
		$this->clear_pages();
		perfa11y_fixture_seed_pages( 2000, 40000, 200 );
	}

	private function rest( string $method, string $route, array $params = array() ) {
		$request = new WP_REST_Request( $method, '/performant-a11y/v1' . $route );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		return rest_do_request( $request );
	}
}
