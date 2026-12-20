<?php
/**
 * The Fixes tab: the description, the preview panel and the switch (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Fixes\AltFromLibrary;
use Performant\AccessibilityChecker\Fixes\Registry;

/**
 * Rendering only. The preview is a link, so it works without JavaScript; the switch is the one control that needs it.
 */
final class FixesTab {

	private const FIX = 'alt-from-library';

	/**
	 * Print the tab.
	 */
	public static function render(): void {
		$on = Registry::is_on( self::FIX );
		echo '<div class="perfa11y-fixes"><h2>' . esc_html__( 'Fill in missing alt text from the media library', 'performant-accessibility-checker' ) . '</h2>';
		echo '<p class="perfa11y-alt-intro">' . esc_html__( "WordPress copies an image's alt text into a post only when the image is inserted. An image inserted before its alt text was written stays without one. While this fix is on, an empty alt attribute is filled from the media library as the page is sent. Your posts are not changed, and switching the fix off undoes it at once.", 'performant-accessibility-checker' ) . '</p>';
		if ( $on ) {
			echo '<p><strong>' . esc_html__( 'This fix is on.', 'performant-accessibility-checker' ) . '</strong> ';
			echo '<button type="button" class="button" data-perfa11y="fix-switch" data-fix="' . esc_attr( self::FIX ) . '" data-on="0">' . esc_html__( 'Switch off', 'performant-accessibility-checker' ) . '</button> ';
			echo '<span class="perfa11y-fix-error" data-perfa11y="fix-error" role="alert"></span></p>';
			echo '<p>' . esc_html__( 'If the site uses a page cache, clear it to see the change.', 'performant-accessibility-checker' ) . '</p>';
		}
		if ( self::previewing() ) {
			self::panel( $on );
		} else {
			$url = add_query_arg(
				array(
					'page'    => Screen::SLUG,
					'tab'     => 'fixes',
					'preview' => 1,
				),
				admin_url( 'tools.php' )
			);
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Preview', 'performant-accessibility-checker' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * Whether the preview was asked for.
	 */
	private static function previewing(): bool {
		return isset( $_GET['preview'] ) && '1' === $_GET['preview']; // phpcs:ignore WordPress.Security.NonceVerification -- Reads which view to show; nothing changes.
	}

	/**
	 * The preview panel; Switch on is inside it, and only when there is something to change.
	 *
	 * @param bool $on Whether the fix is on.
	 */
	private static function panel( bool $on ): void {
		$preview = AltFromLibrary::preview();
		echo '<div class="perfa11y-preview"><h3>' . esc_html__( 'Preview', 'performant-accessibility-checker' ) . '</h3>';
		if ( 0 === $preview['images'] ) {
			echo '<p>' . esc_html__( 'None of the 100 most recently changed posts has an image this fix would change.', 'performant-accessibility-checker' ) . '</p></div>';
			return;
		}
		/* translators: %d: number of posts. */
		$posts = sprintf( _n( '%d post read', '%d posts read', $preview['posts'], 'performant-accessibility-checker' ), $preview['posts'] );
		/* translators: %d: number of images. */
		$images = sprintf( _n( '%d image would change', '%d images would change', $preview['images'], 'performant-accessibility-checker' ), $preview['images'] );
		echo '<p>' . esc_html( $posts . ', ' . $images ) . '</p>';
		self::table( $preview['changes'] );
		if ( ! $on ) {
			echo '<p><button type="button" class="button button-primary" data-perfa11y="fix-switch" data-fix="' . esc_attr( self::FIX ) . '" data-on="1">' . esc_html__( 'Switch on', 'performant-accessibility-checker' ) . '</button> ';
			echo '<span class="perfa11y-fix-error" data-perfa11y="fix-error" role="alert"></span></p>';
		}
		echo '</div>';
	}

	/**
	 * The first changes as a table.
	 *
	 * @param array<int,array{post_id:int,title:string,attachment_id:int,thumbnail:string,alt:string}> $changes The changes.
	 */
	private static function table( array $changes ): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Post', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Image', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Alt text that would be added', 'performant-accessibility-checker' ) . '</th></tr></thead><tbody>';
		foreach ( $changes as $change ) {
			$title = '' === $change['title'] ? __( '(no title)', 'performant-accessibility-checker' ) : $change['title'];
			$link  = get_edit_post_link( $change['post_id'], 'raw' );
			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</td><td>';
			echo '' === $change['thumbnail'] ? '&mdash;' : '<img src="' . esc_url( $change['thumbnail'] ) . '" alt="" width="60">';
			echo '</td><td>' . esc_html( $change['alt'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
