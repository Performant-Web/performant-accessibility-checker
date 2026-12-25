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

	public function test_content_slugs_are_known(): void {
		foreach ( array( 'no-target', 'no-redundant-title', 'no-positive-tabindex' ) as $slug ) {
			$this->assertSame( ContentFixes::class, Registry::FIXES[ $slug ] );
		}
	}
}
