<?php
/**
 * The screen's stylesheet budget (SPEC §10).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use WP_UnitTestCase;

/**
 * Covers assets/admin.css.
 */
class ScreenTest extends WP_UnitTestCase {

	public function test_admin_css_is_3_kb_or_less_gzipped(): void {
		$css = (string) file_get_contents( PERFA11Y_DIR . '/assets/admin.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 3072, strlen( (string) gzencode( $css, 9 ) ) );
	}
}
