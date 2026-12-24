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
use WP_UnitTestCase;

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
		perfa11y_fixture_seed();
	}

	public static function wpTearDownAfterClass() {
		perfa11y_fixture_clear();
	}

	public function set_up() {
		parent::set_up();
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
}
