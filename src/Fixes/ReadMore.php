<?php
/**
 * Fix: the post title in "read more" links (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use WP_HTML_Tag_Processor;

/**
 * Adds an aria-label to the link; changes only the HTML sent.
 */
final class ReadMore {

	/**
	 * Hook the filter.
	 *
	 * @param string $slug Fix slug (unused).
	 */
	public static function hook( string $slug = '' ): void {
		unset( $slug );
		add_filter( 'the_content_more_link', array( self::class, 'filter' ), 20 );
	}

	/**
	 * The link with an aria-label naming the current post, or unchanged.
	 *
	 * @param mixed $link The link markup.
	 * @return mixed
	 */
	public static function filter( $link ) {
		$post = get_post();
		if ( ! is_string( $link ) || ! $post ) {
			return $link;
		}
		$title = trim( wp_strip_all_tags( $post->post_title ) );
		if ( '' === $title ) {
			return $link;
		}
		$tags = new WP_HTML_Tag_Processor( $link );
		if ( ! $tags->next_tag( 'A' ) || null !== $tags->get_attribute( 'aria-label' ) ) {
			return $link;
		}
		/* translators: %s: post title. */
		$tags->set_attribute( 'aria-label', sprintf( __( 'Continue reading %s', 'performant-accessibility-checker' ), $title ) );
		return $tags->get_updated_html();
	}
}
