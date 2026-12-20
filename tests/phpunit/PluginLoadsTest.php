<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFA11Y_VERSION' ) );
		$this->assertTrue( defined( 'PERFA11Y_FILE' ) );
		$this->assertTrue( defined( 'PERFA11Y_DIR' ) );
		$this->assertFileExists( PERFA11Y_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFA11Y_FILE, false, false );
		$this->assertSame( $data['Version'], PERFA11Y_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFA11Y_VERSION . "\n", (string) file_get_contents( PERFA11Y_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfa11y_loaded' ) );
	}
}
