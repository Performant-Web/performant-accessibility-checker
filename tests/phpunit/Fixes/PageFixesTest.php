<?php
/**
 * Page-wide fixes (SPEC F13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\PageFixes;
use Performant\AccessibilityChecker\Fixes\Registry;
use ReflectionProperty;
use WP_UnitTestCase;

/**
 * Covers Fixes\PageFixes.
 */
class PageFixesTest extends WP_UnitTestCase {

	private function lang( string $html ): string {
		return PageFixes::apply( $html, array( 'lang-dir' ) )['html'];
	}

	private function view( string $content ): string {
		$html = '<html lang="en"><head><meta name="viewport" content="' . $content . '"></head><body></body></html>';
		return PageFixes::apply( $html, array( 'scalable-viewport' ) )['html'];
	}

	/**
	 * The text direction of the locale before the test, restored in tear_down().
	 *
	 * @var string
	 */
	private string $direction = 'ltr';

	public function set_up(): void {
		parent::set_up();
		$this->direction = $GLOBALS['wp_locale']->text_direction;
	}

	public function tear_down(): void {
		remove_all_filters( 'wp_template_enhancement_output_buffer' );
		remove_all_filters( 'perfa11y_page_fixes_available' );
		// PageFixes keeps the slugs it was hooked with for the process; no test may leave one behind.
		perfa11y_accessible( new ReflectionProperty( PageFixes::class, 'slugs' ) )->setValue( null, array() );
		delete_option( 'perfa11y_fixes' );
		$GLOBALS['wp_locale']->text_direction = $this->direction;
		parent::tear_down();
	}

	public function test_lang_is_added(): void {
		$this->assertSame( '<html lang="en-US" class="x"><body>', $this->lang( '<html class="x"><body>' ) );
		$this->assertSame( '<html lang="en-US"><body>', $this->lang( '<html lang=" "><body>' ) );
	}

	public function test_lang_and_dir_are_kept(): void {
		$html = '<html lang="fr" dir="ltr"><body>';
		$this->assertSame( $html, $this->lang( $html ) );
		$this->assertSame( '<div>x</div>', $this->lang( '<div>x</div>' ) );
	}

	public function test_rtl_gets_dir(): void {
		$GLOBALS['wp_locale']->text_direction = 'rtl';
		$this->assertStringContainsString( 'dir="rtl"', $this->lang( '<html lang="ar"><body>' ) );
		$this->assertStringContainsString( 'dir="ltr"', $this->lang( '<html lang="ar" dir="ltr"><body>' ) );
	}

	public function test_viewport_zoom_blockers_are_dropped(): void {
		$out = $this->view( 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no' );
		$this->assertStringContainsString( 'content="width=device-width, initial-scale=1"', $out );
	}

	public function test_viewport_fine_values_stay(): void {
		$content = 'width=device-width,maximum-scale=5,user-scalable=yes';
		$html    = '<html lang="en"><head><meta name="viewport" content="' . $content . '"></head><body>';
		$this->assertSame( $html, PageFixes::apply( $html, array( 'scalable-viewport' ) )['html'] );
	}

	public function test_viewport_after_body_is_untouched(): void {
		$html = '<html lang="en"><head></head><body><meta name="viewport" content="user-scalable=no">';
		$this->assertSame( $html, PageFixes::apply( $html, array( 'scalable-viewport' ) )['html'] );
	}

	public function test_viewport_output_stays_escaped(): void {
		$out = $this->view( 'width=a&quot;&lt;b, user-scalable=0' );
		$this->assertStringContainsString( 'content="width=a&quot;&lt;b"', $out );
	}

	public function test_nothing_hooked_when_off_or_unavailable(): void {
		PageFixes::hook( '' );
		$this->assertFalse( has_filter( 'wp_template_enhancement_output_buffer' ) );
		add_filter( 'perfa11y_page_fixes_available', '__return_false' );
		PageFixes::hook( 'lang-dir' );
		$this->assertFalse( has_filter( 'wp_template_enhancement_output_buffer' ) );
	}

	public function test_hooked_when_on_and_available(): void {
		add_filter( 'perfa11y_page_fixes_available', '__return_true' );
		PageFixes::hook( 'lang-dir' );
		$this->assertNotFalse( has_filter( 'wp_template_enhancement_output_buffer' ) );
	}

	public function test_apply_makes_no_queries(): void {
		global $wpdb;
		$before = $wpdb->num_queries;
		$out    = $this->lang( '<!doctype html><html><head><title>x</title></head><body>' );
		$this->assertStringContainsString( '<html lang="en-US"', $out );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	/**
	 * The start of lab-six as the lab prints it (tests/e2e/fixtures/a11y-lab.php), through core's filter
	 * with the switch on: the page gets its language, and our code makes no query.
	 */
	public function test_lab_six_document_gets_lang_with_no_queries(): void {
		Registry::set( 'lang-dir', true );
		wp_cache_delete( 'alloptions', 'options' );
		// Forced on: the real check needs WordPress 6.9, and the nightly also runs 6.8. tear_down() removes it.
		add_filter( 'perfa11y_page_fixes_available', '__return_true' );
		Registry::boot();
		$html = "<!DOCTYPE html>\n<html>\n<head>\n<meta charset=\"utf-8\">\n<title>Lab six</title>\n</head>\n<body>\n";
		global $wpdb;
		$before = $wpdb->num_queries;
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook, called as core does.
		$out = apply_filters( 'wp_template_enhancement_output_buffer', $html, $html );
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertStringContainsString( '<html lang="en-US"', $out );
	}
}
