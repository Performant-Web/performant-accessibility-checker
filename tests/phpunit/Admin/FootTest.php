<?php
/**
 * The foot of the screen: Keep data and Copy diagnostics (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\Foot;
use Performant\AccessibilityChecker\Admin\Screen;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers Foot, and that Screen prints it under every tab.
 */
class FootTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		Lifecycle::ensure_tables();
	}

	public function tear_down() {
		$_GET = array();
		delete_option( 'perfa11y_keep_data' );
		parent::tear_down();
	}

	private function foot(): string {
		ob_start();
		Foot::render();
		return (string) ob_get_clean();
	}

	private function screen(): string {
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_keep_data_is_unticked_by_default_and_ticked_when_set(): void {
		$this->assertStringContainsString( 'Keep data when the plugin is deleted', $this->foot() );
		$this->assertDoesNotMatchRegularExpression( '/data-perfa11y="keep-data" checked/', $this->foot() );
		update_option( 'perfa11y_keep_data', 1, false );
		$this->assertMatchesRegularExpression( '/data-perfa11y="keep-data" checked/', $this->foot() );
	}

	public function test_every_tab_and_the_page_view_has_the_foot(): void {
		$views = array(
			array(),
			array( 'tab' => 'pages' ),
			array( 'tab' => 'alt' ),
			array( 'tab' => 'fixes' ),
			array(
				'tab'  => 'pages',
				'view' => 'page',
			),
		);
		foreach ( $views as $get ) {
			$_GET = $get;
			$this->assertStringContainsString( 'data-perfa11y="keep-data"', $this->screen(), wp_json_encode( $get ) );
		}
	}

	public function test_no_textarea_without_diagnostics(): void {
		$html = $this->foot();
		$this->assertStringNotContainsString( '<textarea', $html );
		$this->assertStringContainsString( 'diagnostics=1', $html );
	}

	public function test_the_textarea_holds_the_escaped_block_when_asked(): void {
		$_GET['diagnostics'] = '1';
		$html                = $this->foot();
		$this->assertStringContainsString( '<textarea id="perfa11y-diagnostics"', $html );
		$this->assertStringContainsString( 'rows="14"', $html );
		$this->assertStringContainsString( 'Diagnostics for a support request', $html );
		$this->assertStringContainsString( 'data-perfa11y="copy-diagnostics"', $html );
		$this->assertStringNotContainsString( '</textarea></textarea>', $html );
	}
}
