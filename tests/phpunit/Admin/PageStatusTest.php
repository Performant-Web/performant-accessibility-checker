<?php
/**
 * The F3 status labels, reasons and fixes (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\PageStatus;
use WP_UnitTestCase;

/**
 * Covers PageStatus.
 */
class PageStatusTest extends WP_UnitTestCase {

	/**
	 * A row as the Pages tab reads it.
	 *
	 * @param string $status The scan status.
	 * @param string $detail The scan detail.
	 * @return array<string,string>
	 */
	private function row( string $status, string $detail ): array {
		return array(
			'scan_status' => $status,
			'scan_detail' => $detail,
		);
	}

	public function test_labels_cover_the_six_statuses(): void {
		$labels = PageStatus::labels();
		foreach ( array( 'new', 'timeout', 'http', 'redirect', 'failed', 'ok' ) as $status ) {
			$this->assertArrayHasKey( $status, $labels );
			$this->assertNotSame( '', $labels[ $status ] );
		}
		$this->assertSame( 'No answer', $labels['timeout'] );
	}

	public function test_reason_for_http_names_the_status(): void {
		$this->assertStringContainsString( '500', PageStatus::reason( $this->row( 'http', '500' ) ) );
	}

	public function test_reason_for_redirect_names_the_address(): void {
		$this->assertStringContainsString( 'https://example.org/other', PageStatus::reason( $this->row( 'redirect', 'https://example.org/other' ) ) );
	}

	public function test_reason_for_failed_is_the_detail(): void {
		$this->assertSame( 'boom', PageStatus::reason( $this->row( 'failed', 'boom' ) ) );
	}

	public function test_reason_for_ok_is_empty(): void {
		$this->assertSame( '', PageStatus::reason( $this->row( 'ok', '' ) ) );
	}

	public function test_fix_for_timeout_names_the_default_seconds(): void {
		$this->assertStringContainsString( '45 seconds', PageStatus::fix( 'timeout' ) );
	}

	public function test_fix_for_http_redirect_and_failed_match_spec(): void {
		$this->assertSame( 'Open the page in a private window to see what visitors get.', PageStatus::fix( 'http' ) );
		$this->assertSame( 'This address sends visitors elsewhere, so there is nothing to scan here.', PageStatus::fix( 'redirect' ) );
		$this->assertSame( 'Scan this page again. If it fails again, copy the diagnostics and ask for help.', PageStatus::fix( 'failed' ) );
	}

	public function test_fix_for_ok_and_new_is_empty(): void {
		$this->assertSame( '', PageStatus::fix( 'ok' ) );
		$this->assertSame( '', PageStatus::fix( 'new' ) );
	}
}
