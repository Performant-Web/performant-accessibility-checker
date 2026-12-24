<?php
/**
 * The F3 status vocabulary: what each scan status is called, why a page is not `ok`, and what to do (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared by the Pages tab, the page view and the status header, so they never disagree.
 */
final class PageStatus {

	/**
	 * Shown as in SPEC F3.
	 *
	 * @return array<string,string>
	 */
	public static function labels(): array {
		return array(
			'new'      => __( 'Not scanned', 'performant-accessibility-checker' ),
			'timeout'  => __( 'No answer', 'performant-accessibility-checker' ),
			'http'     => __( 'Error page', 'performant-accessibility-checker' ),
			'redirect' => __( 'Redirects', 'performant-accessibility-checker' ),
			'failed'   => __( 'Scanner error', 'performant-accessibility-checker' ),
			'ok'       => __( 'Scanned', 'performant-accessibility-checker' ),
		);
	}

	/**
	 * Why a page is not `ok` (SPEC must-never 7).
	 *
	 * @param array<string,mixed> $item The row.
	 */
	public static function reason( array $item ): string {
		$detail = (string) ( $item['scan_detail'] ?? '' );
		switch ( $item['scan_status'] ) {
			case 'timeout':
				return __( 'No answer from this page within the time limit.', 'performant-accessibility-checker' );
			case 'http':
				/* translators: %s: HTTP status code. */
				return sprintf( __( 'The page answered with status %s.', 'performant-accessibility-checker' ), $detail );
			case 'redirect':
				/* translators: %s: address. */
				return sprintf( __( 'It sends visitors to %s.', 'performant-accessibility-checker' ), $detail );
			case 'failed':
				return $detail;
			default:
				return '';
		}
	}

	/**
	 * What to do about a page that is not `ok` (SPEC F3), empty when there is nothing to do.
	 *
	 * @param string $status The scan status.
	 */
	public static function fix( string $status ): string {
		switch ( $status ) {
			case 'timeout':
				return sprintf(
					/* translators: %d: seconds. */
					__( 'No answer from this page within %d seconds. Common causes: a caching or speed plugin served a stored copy or held back scripts (exclude addresses that contain perfa11y_scan); the site forbids showing its pages in a frame (X-Frame-Options: DENY or a frame-ancestors rule); the theme does not call wp_footer().', 'performant-accessibility-checker' ),
					(int) ( Screen::frame_timeout() / 1000 )
				);
			case 'http':
				return __( 'Open the page in a private window to see what visitors get.', 'performant-accessibility-checker' );
			case 'redirect':
				return __( 'This address sends visitors elsewhere, so there is nothing to scan here.', 'performant-accessibility-checker' );
			case 'failed':
				return __( 'Scan this page again. If it fails again, copy the diagnostics and ask for help.', 'performant-accessibility-checker' );
			default:
				return '';
		}
	}
}
