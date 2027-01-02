<?php
/**
 * The fix registry (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Fixes;

use InvalidArgumentException;
use Performant\AccessibilityChecker\Fixes\ContentFixes;
use Performant\AccessibilityChecker\Fixes\Registry;
use WP_UnitTestCase;

/**
 * Covers Fixes\Registry.
 */
class RegistryTest extends WP_UnitTestCase {

	private function reload(): void {
		wp_cache_delete( 'alloptions', 'options' );
	}

	public function test_enabled_is_empty_for_missing_bad_or_unknown(): void {
		delete_option( 'perfa11y_fixes' );
		$this->assertSame( array(), Registry::enabled() );
		update_option( 'perfa11y_fixes', 'nonsense', true );
		$this->assertSame( array(), Registry::enabled() );
		update_option( 'perfa11y_fixes', array( 'nope' ), true );
		$this->assertSame( array(), Registry::enabled() );
	}

	public function test_enabled_makes_no_queries(): void {
		update_option( 'perfa11y_fixes', array( 'alt-from-library' ), true );
		wp_load_alloptions();
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertSame( array( 'alt-from-library' ), Registry::enabled() );
		$this->assertSame( $before, $wpdb->num_queries );
		delete_option( 'perfa11y_fixes' );
		wp_load_alloptions( true );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), Registry::enabled() );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_set_writes_autoloaded_option(): void {
		delete_option( 'perfa11y_fixes' );
		Registry::set( 'alt-from-library', true );
		$this->reload();
		$this->assertTrue( Registry::is_on( 'alt-from-library' ) );
		$this->assertArrayHasKey( 'perfa11y_fixes', wp_load_alloptions( true ) );
		Registry::set( 'alt-from-library', false );
		$this->assertFalse( Registry::is_on( 'alt-from-library' ) );
	}

	public function test_unknown_slug_throws(): void {
		$this->expectException( InvalidArgumentException::class );
		Registry::set( 'nope', true );
	}

	public function test_boot_hooks_one_content_filter_for_three_slugs(): void {
		remove_filter( 'the_content', array( ContentFixes::class, 'filter' ), 20 );
		update_option( 'perfa11y_fixes', array( 'no-target', 'no-redundant-title', 'no-positive-tabindex' ), true );
		Registry::boot();
		global $wp_filter;
		$hooked = 0;
		foreach ( $wp_filter['the_content']->callbacks[20] ?? array() as $callback ) {
			if ( array( ContentFixes::class, 'filter' ) === $callback['function'] ) {
				++$hooked;
			}
		}
		$this->assertSame( 1, $hooked );
		remove_filter( 'the_content', array( ContentFixes::class, 'filter' ), 20 );
		delete_option( 'perfa11y_fixes' );
	}

	public function test_page_fixes_listed_and_hooked_only_when_available(): void {
		$this->assertSame( \Performant\AccessibilityChecker\Fixes\PageFixes::class, Registry::FIXES['lang-dir'] );
		$this->assertSame( \Performant\AccessibilityChecker\Fixes\PageFixes::class, Registry::FIXES['scalable-viewport'] );
		update_option( 'perfa11y_fixes', array( 'lang-dir', 'scalable-viewport' ), true );
		add_filter( 'perfa11y_page_fixes_available', '__return_false' );
		Registry::boot();
		$this->assertFalse( has_filter( 'wp_template_enhancement_output_buffer' ) );
		remove_all_filters( 'perfa11y_page_fixes_available' );
		// Forced on: the real check needs WordPress 6.9, and the nightly also runs 6.8.
		add_filter( 'perfa11y_page_fixes_available', '__return_true' );
		Registry::boot();
		remove_all_filters( 'perfa11y_page_fixes_available' );
		$this->assertNotFalse( has_filter( 'wp_template_enhancement_output_buffer' ) );
		remove_all_filters( 'wp_template_enhancement_output_buffer' );
		delete_option( 'perfa11y_fixes' );
	}

	public function test_content_slugs_are_known(): void {
		foreach ( array( 'no-target', 'no-redundant-title', 'no-positive-tabindex' ) as $slug ) {
			$this->assertSame( ContentFixes::class, Registry::FIXES[ $slug ] );
		}
	}
}
