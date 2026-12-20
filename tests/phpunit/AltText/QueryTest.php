<?php
/**
 * The alt text list (SPEC F5).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\AltText;

use InvalidArgumentException;
use Performant\AccessibilityChecker\AltText\Query;
use WP_UnitTestCase;

/**
 * Covers AltText\Query.
 */
class QueryTest extends WP_UnitTestCase {

	private function image( string $date = '2026-01-01 10:00:00', ?string $alt = null ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/jpeg',
				'post_date'      => $date,
			)
		);
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return $id;
	}

	private function queries( callable $run ): int {
		$count = 0;
		$tally = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $tally );
		$run();
		remove_filter( 'query', $tally );
		return $count;
	}

	public function test_missing_list_and_counts(): void {
		$old   = $this->image( '2026-01-01 10:00:00' );
		$tie_a = $this->image( '2026-02-01 10:00:00' );
		$tie_b = $this->image( '2026-02-01 10:00:00' );
		$new   = $this->image( '2026-03-01 10:00:00' );
		$this->image( '2026-01-05 10:00:00', 'A kettle' );
		$spaces = $this->image( '2026-01-06 10:00:00', '   ' );
		self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );

		$this->assertSame( 5, Query::counts()['missing'] );
		$page = Query::page( 'missing', 1 );
		$this->assertSame( array( $new, $tie_b, $tie_a, $spaces, $old ), $page['ids'] );
		$this->assertSame( 5, $page['total'] );
	}

	public function test_decorative_leaves_missing_and_counts_whatever_the_alt(): void {
		$a = $this->image();
		$b = $this->image( '2026-01-02 10:00:00', 'Has text' );
		update_post_meta( $a, '_perfa11y_decorative', '1' );
		update_post_meta( $b, '_perfa11y_decorative', '1' );
		$this->assertSame(
			array(
				'missing'    => 0,
				'decorative' => 2,
			),
			Query::counts()
		);
		$this->assertSame( array( $b, $a ), Query::page( 'decorative', 1 )['ids'] );
		$this->assertSame( array(), Query::page( 'missing', 1 )['ids'] );
	}

	public function test_paging_and_one_query_per_call(): void {
		for ( $i = 0; $i < 51; $i++ ) {
			$this->image();
		}
		$this->assertCount( 50, Query::page( 'missing', 1 )['ids'] );
		$second = Query::page( 'missing', 2 );
		$this->assertCount( 1, $second['ids'] );
		$this->assertSame( 51, $second['total'] );
		$this->assertSame( 1, $this->queries( static fn() => Query::page( 'missing', 1 ) ) );
		$this->assertSame( 1, $this->queries( static fn() => Query::counts() ) );
	}

	public function test_unknown_view_is_refused(): void {
		$this->expectException( InvalidArgumentException::class );
		Query::page( 'all', 1 );
	}
}
