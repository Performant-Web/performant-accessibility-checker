<?php
/**
 * The content fixes (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\ContentFixes;
use Performant\AccessibilityChecker\Fixes\Registry;
use WP_UnitTestCase;

/**
 * Covers Fixes\ContentFixes.
 */
class ContentFixesTest extends WP_UnitTestCase {

	private const ALL = '<p><a href="/x" target="_blank">About us</a> <a href="/y" title="About us">About us</a> <span tabindex="3">s</span></p>';

	public function tear_down() {
		remove_filter( 'the_content', array( ContentFixes::class, 'filter' ), 20 );
		delete_option( 'perfa11y_fixes' );
		parent::tear_down();
	}

	/**
	 * The fixed HTML, with the space core's remove_attribute() leaves inside the tag collapsed.
	 *
	 * @param string   $html  HTML.
	 * @param string[] $slugs Fix slugs.
	 */
	private function fixed( string $html, array $slugs ): string {
		return (string) preg_replace( array( '/ {2,}(?=\w)/', '/ +>/' ), array( ' ', '>' ), ContentFixes::apply( $html, $slugs ) );
	}

	private function boot( array $slugs ): void {
		update_option( 'perfa11y_fixes', $slugs, true );
		Registry::boot();
	}

	public function test_all_off_is_byte_for_byte_and_adds_no_query(): void {
		$expected = apply_filters( 'the_content', self::ALL );
		$this->boot( array() );
		$this->assertFalse( has_filter( 'the_content', array( ContentFixes::class, 'filter' ) ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertSame( $expected, apply_filters( 'the_content', self::ALL ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_one_on_adds_no_query_and_one_filter(): void {
		$this->boot( array( 'no-target', 'no-positive-tabindex' ) );
		$this->assertSame( 20, has_filter( 'the_content', array( ContentFixes::class, 'filter' ) ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		$out    = apply_filters( 'the_content', self::ALL );
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertStringNotContainsString( 'target=', $out );
		$this->assertStringContainsString( 'tabindex="0"', $out );
		$this->assertStringContainsString( 'title="About us"', $out );
	}

	public function test_no_target(): void {
		$slugs = array( 'no-target' );
		$this->assertSame( '<a href="/x" rel="noopener">x</a>', $this->fixed( '<a href="/x" target="_blank" rel="noopener">x</a>', $slugs ) );
		$self = '<a href="/x" target="_SELF">x</a>';
		$this->assertSame( $self, ContentFixes::apply( $self, $slugs ) );
		$this->assertSame( '<a href="/x">x</a>', $this->fixed( '<a href="/x" target="other">x</a>', $slugs ) );
		$div = '<div target="_blank">x</div>';
		$this->assertSame( $div, ContentFixes::apply( $div, $slugs ) );
	}

	public function test_no_target_leaves_stored_content(): void {
		$content = '<a href="/x" target="_blank">x</a>';
		$id      = self::factory()->post->create( array( 'post_content' => $content ) );
		$this->boot( array( 'no-target' ) );
		$this->go_to( get_permalink( $id ) );
		$this->assertStringNotContainsString( 'target', apply_filters( 'the_content', get_post( $id )->post_content ) );
		clean_post_cache( $id );
		$this->assertSame( $content, get_post( $id )->post_content );
	}

	public function test_no_redundant_title(): void {
		$slugs = array( 'no-redundant-title' );
		$this->assertSame( '<a>About us</a>', $this->fixed( '<a title="About us">About us</a>', $slugs ) );
		$keep = '<a title="Opens the PDF">About us</a>';
		$this->assertSame( $keep, ContentFixes::apply( $keep, $slugs ) );
		$this->assertSame( '<img alt="Kettle">', $this->fixed( '<img alt="Kettle" title="kettle">', $slugs ) );
		$this->assertSame( '<a>Tom &amp; Jerry</a>', $this->fixed( '<a title="Tom &amp; Jerry">Tom &amp; Jerry</a>', $slugs ) );
		$empty = '<a href="/x" title="Home"><img src="/h.png" alt=""></a>';
		$this->assertSame( $empty, ContentFixes::apply( $empty, $slugs ) );
		$this->assertSame( '<a> About  <b>us</b> </a>', $this->fixed( '<a title="about us"> About  <b>us</b> </a>', $slugs ) );
	}

	public function test_no_positive_tabindex(): void {
		$slugs = array( 'no-positive-tabindex' );
		$this->assertSame( '<span tabindex="0">x</span>', ContentFixes::apply( '<span tabindex="3">x</span>', $slugs ) );
		foreach ( array( '0', '-1', 'x', '+3' ) as $value ) {
			$tag = '<span tabindex="' . $value . '">x</span>';
			$this->assertSame( $tag, ContentFixes::apply( $tag, $slugs ) );
		}
	}

	public function test_switching_off_returns_original(): void {
		$tag = '<a href="/x" target="_blank">x</a>';
		$this->boot( array( 'no-target' ) );
		$this->assertStringNotContainsString( 'target', apply_filters( 'the_content', $tag ) );
		Registry::set( 'no-target', false );
		$this->assertStringContainsString( 'target="_blank"', apply_filters( 'the_content', $tag ) );
	}

	public function test_changes_lists_before_and_after(): void {
		$found = ContentFixes::changes( '<p><a href="/x" target="_blank">x</a></p>', array( 'no-target' ) );
		$this->assertSame(
			array(
				array(
					'before' => '<a href="/x" target="_blank">',
					'after'  => '<a href="/x">',
				),
			),
			$found['changed']
		);
	}
}
