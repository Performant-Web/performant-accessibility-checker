<?php
/**
 * The screen's stylesheet budget (SPEC §10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\Screen;
use WP_UnitTestCase;

/**
 * Covers assets/admin.css.
 */
class ScreenTest extends WP_UnitTestCase {

	public function test_admin_css_is_3_kb_or_less_gzipped(): void {
		$css = (string) file_get_contents( PERFA11Y_DIR . '/assets/admin.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 3072, strlen( (string) gzencode( $css, 9 ) ) );
	}

	public function test_admin_js_is_10_kb_or_less_gzipped(): void {
		$js = (string) file_get_contents( PERFA11Y_DIR . '/assets/admin.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 10240, strlen( (string) gzencode( $js, 9 ) ) );
	}

	public function test_frame_timeout_is_held_to_its_range(): void {
		$this->assertSame( 45000, Screen::frame_timeout() );
		add_filter( 'perfa11y_frame_timeout', static fn() => 10 );
		$this->assertSame( 1000, Screen::frame_timeout() );
		add_filter( 'perfa11y_frame_timeout', static fn() => 200000, 20 );
		$this->assertSame( 90000, Screen::frame_timeout() );
	}

	public function test_admin_js_is_not_enqueued_on_the_dashboard(): void {
		Screen::enqueue( 'index.php' );
		$this->assertFalse( wp_script_is( 'perfa11y-admin', 'enqueued' ) );
	}
}
