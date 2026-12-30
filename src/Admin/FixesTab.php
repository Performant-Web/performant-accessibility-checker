<?php
/**
 * The Fixes tab: one card per fix (SPEC F6, F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Fixes\PageFixes;
use Performant\AccessibilityChecker\Fixes\Registry;

/**
 * Rendering only. Each Preview is a link, so it works without JavaScript; the switch is the one control that needs it.
 */
final class FixesTab {

	/**
	 * Print the tab: the F6 card first, then the six of F8 in SPEC's order.
	 */
	public static function render(): void {
		$open = self::previewing();
		echo '<div class="perfa11y-fixes">';
		foreach ( array_keys( Registry::FIXES ) as $slug ) {
			if ( PageFixes::class === Registry::FIXES[ $slug ] ) {
				continue; // Cards for the page-wide fixes come with their previews (F13, next issue).
			}
			FixCard::render( $slug, $slug === $open );
		}
		echo '</div>';
	}

	/**
	 * The slug whose preview was asked for; `preview=1` means the first fix, as in F6. Empty when none or unknown.
	 */
	private static function previewing(): string {
		$asked = isset( $_GET['preview'] ) && is_string( $_GET['preview'] ) ? sanitize_key( wp_unslash( $_GET['preview'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Reads which view to show; nothing changes.
		if ( '1' === $asked ) {
			$asked = FixCard::FIRST;
		}
		return isset( Registry::FIXES[ $asked ] ) ? $asked : '';
	}
}
