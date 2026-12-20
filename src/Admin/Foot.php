<?php
/**
 * The foot of the screen, under every tab: Keep data and Copy diagnostics (SPEC F7, §14, CORE C8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Status\Diagnostics;

/**
 * The block is built only when asked for (`diagnostics=1`), so an ordinary load pays no queries for it.
 */
final class Foot {

	/**
	 * Print the foot.
	 */
	public static function render(): void {
		echo '<div class="perfa11y-foot"><p><label><input type="checkbox" data-perfa11y="keep-data"' . checked( (bool) get_option( 'perfa11y_keep_data' ), true, false ) . '> ';
		echo esc_html__( 'Keep data when the plugin is deleted', 'performant-accessibility-checker' ) . '</label> ';
		echo '<span class="perfa11y-foot-live" data-perfa11y="foot-live" role="status" aria-live="polite"></span></p>';
		echo '<p class="description">' . esc_html__( 'Pages, findings, ignored rules, decorative marks and the fix setting stay in the database after the plugin is deleted. Alt text you saved is always kept.', 'performant-accessibility-checker' ) . '</p>';
		if ( self::requested() ) {
			self::diagnostics();
		} else {
			$url = add_query_arg( self::keep_args( array( 'page', 'tab', 'view', 'id' ) ) + array( 'diagnostics' => '1' ), admin_url( 'tools.php' ) );
			echo '<p><a class="button-link" href="' . esc_url( $url ) . '">' . esc_html__( 'Copy diagnostics', 'performant-accessibility-checker' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * The screen's own query arguments to carry to the reload, so the same tab and page stay.
	 *
	 * @param string[] $names Argument names.
	 * @return array<string,string>
	 */
	private static function keep_args( array $names ): array {
		$args = array();
		// phpcs:disable WordPress.Security.NonceVerification -- Reading where we are.
		foreach ( $names as $name ) {
			if ( isset( $_GET[ $name ] ) && is_scalar( $_GET[ $name ] ) ) {
				$args[ $name ] = sanitize_key( wp_unslash( (string) $_GET[ $name ] ) );
			}
		}
		// phpcs:enable WordPress.Security.NonceVerification
		return $args;
	}

	/**
	 * Whether the block was asked for.
	 */
	private static function requested(): bool {
		return isset( $_GET['diagnostics'] ) && '1' === $_GET['diagnostics']; // phpcs:ignore WordPress.Security.NonceVerification -- Reading what to show.
	}

	/**
	 * The label, the textarea and the Copy button.
	 */
	private static function diagnostics(): void {
		echo '<p><label for="perfa11y-diagnostics">' . esc_html__( 'Diagnostics for a support request', 'performant-accessibility-checker' ) . '</label><br>';
		echo '<textarea id="perfa11y-diagnostics" class="large-text code" rows="14" readonly>' . esc_textarea( Diagnostics::text() ) . '</textarea></p>';
		echo '<p><button type="button" class="button" data-perfa11y="copy-diagnostics">' . esc_html__( 'Copy', 'performant-accessibility-checker' ) . '</button></p>';
		echo '<p class="description">' . esc_html__( 'Paste this into your support request. It holds no addresses, names or page content.', 'performant-accessibility-checker' ) . '</p>';
	}
}
