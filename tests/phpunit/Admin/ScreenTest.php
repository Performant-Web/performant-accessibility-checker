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

	/**
	 * Screen::$hook as it was before this test changed it; null when the test has not changed it.
	 *
	 * @var string|null
	 */
	private ?string $saved_hook = null;

	public function set_up(): void {
		parent::set_up();
		$GLOBALS['wp_scripts'] = null; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function tear_down(): void {
		if ( null !== $this->saved_hook ) {
			$property = new \ReflectionProperty( Screen::class, 'hook' );
			$property->setAccessible( true );
			$property->setValue( null, $this->saved_hook );
			$this->saved_hook = null;
		}
		parent::tear_down();
	}

	public function test_admin_css_is_3_kb_or_less_gzipped(): void {
		$css = (string) file_get_contents( PERFA11Y_DIR . '/assets/admin.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$this->assertLessThanOrEqual( 3072, strlen( (string) gzencode( $css, 9 ) ) );
	}

	public function test_admin_scripts_are_10_kb_or_less_gzipped_together(): void {
		$total = 0;
		foreach ( array( 'admin', 'admin-scan', 'admin-tabs', 'admin-show' ) as $name ) {
			$js     = (string) file_get_contents( PERFA11Y_DIR . '/assets/' . $name . '.js' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$total += strlen( (string) gzencode( $js, 9 ) );
		}
		$this->assertLessThanOrEqual( 10240, $total );
	}

	public function test_admin_scripts_are_enqueued_on_our_screen(): void {
		$property = new \ReflectionProperty( Screen::class, 'hook' );
		$property->setAccessible( true );
		$this->saved_hook = (string) $property->getValue( null );
		$property->setValue( null, 'tools_page_' . Screen::SLUG );
		Screen::enqueue( 'tools_page_' . Screen::SLUG );
		foreach ( array( 'perfa11y-admin', 'perfa11y-admin-scan', 'perfa11y-admin-tabs', 'perfa11y-admin-show' ) as $handle ) {
			$this->assertTrue( wp_script_is( $handle, 'enqueued' ), $handle );
		}
		$scripts = wp_scripts();
		$this->assertContains( 'perfa11y-admin', $scripts->registered['perfa11y-admin-scan']->deps );
		$this->assertContains( 'perfa11y-admin', $scripts->registered['perfa11y-admin-tabs']->deps );
		$this->assertContains( 'perfa11y-admin', $scripts->registered['perfa11y-admin-show']->deps );
	}

	public function test_frame_timeout_is_held_to_its_range(): void {
		$this->assertSame( 45000, Screen::frame_timeout() );
		add_filter( 'perfa11y_frame_timeout', static fn() => 10 );
		$this->assertSame( 1000, Screen::frame_timeout() );
		add_filter( 'perfa11y_frame_timeout', static fn() => 200000, 20 );
		$this->assertSame( 90000, Screen::frame_timeout() );
	}

	public function test_admin_scripts_are_not_enqueued_on_the_dashboard(): void {
		Screen::enqueue( 'index.php' );
		foreach ( array( 'perfa11y-admin', 'perfa11y-admin-scan', 'perfa11y-admin-tabs', 'perfa11y-admin-show' ) as $handle ) {
			$this->assertFalse( wp_script_is( $handle, 'enqueued' ), $handle );
		}
	}

	private function screen_html(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_width_fieldset_defaults_to_desktop_before_any_scan(): void {
		delete_option( 'perfa11y_state' );
		$html = $this->screen_html();
		$this->assertStringContainsString( '<legend>Width</legend>', $html );
		$this->assertMatchesRegularExpression( '/value="1280" checked=.checked.\s*>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="390"[^>]*checked/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="perfa11y-width"[^>]*disabled/', $html );
	}

	public function test_width_follows_the_last_scan(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$state = \Performant\AccessibilityChecker\Scan\State::start( 'all', 390 );
		\Performant\AccessibilityChecker\Scan\State::end( $state, 'finished' );
		$html = $this->screen_html();
		$this->assertMatchesRegularExpression( '/value="390" checked=.checked./', $html );
		$this->assertDoesNotMatchRegularExpression( '/value="1280"[^>]*checked/', $html );
	}

	public function test_width_radios_are_disabled_while_a_scan_runs(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		\Performant\AccessibilityChecker\Scan\State::start( 'all', 390 );
		$html = $this->screen_html();
		$this->assertSame( 2, preg_match_all( '/name="perfa11y-width"[^>]*disabled/', $html ) );
		$this->assertMatchesRegularExpression( '/value="390" checked=.checked./', $html );
	}
}
