<?php
/**
 * The read-more title fix (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\ReadMore;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Covers Fixes\ReadMore.
 */
class ReadMoreTest extends WP_UnitTestCase {

	private const LINK = '<a href="/p#more-1" class="more-link">Continue reading</a>';

	private function with_title( string $title ) {
		$GLOBALS['post'] = self::factory()->post->create_and_get( array( 'post_title' => $title ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride
	}

	public function test_title_is_escaped_and_html_parses(): void {
		$this->with_title( '5" <b>pipe</b>' );
		$out = ReadMore::filter( self::LINK );
		$this->assertStringContainsString( 'aria-label="Continue reading 5&quot; pipe"', $out );
		$tags = new WP_HTML_Tag_Processor( $out );
		$tags->next_tag( 'A' );
		$this->assertSame( 'Continue reading 5" pipe', $tags->get_attribute( 'aria-label' ) );
	}

	public function test_unchanged_cases(): void {
		$this->with_title( '   ' );
		$this->assertSame( self::LINK, ReadMore::filter( self::LINK ) );
		$this->with_title( 'Real' );
		$labelled = '<a href="/p" aria-label="Mine">More</a>';
		$this->assertSame( $labelled, ReadMore::filter( $labelled ) );
		unset( $GLOBALS['post'] );
		$this->assertSame( self::LINK, ReadMore::filter( self::LINK ) );
	}
}
