<?php
/**
 * Fix: fill an empty alt attribute from the media library (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use Performant\AccessibilityChecker\AltText\Query;
use WP_HTML_Tag_Processor;

/**
 * Changes only the HTML sent; nothing is written to the database.
 */
final class AltFromLibrary {

	/**
	 * Hook the filter.
	 */
	public static function hook(): void {
		add_filter( 'wp_content_img_tag', array( self::class, 'filter' ), 10, 3 );
	}

	/**
	 * Return the tag with alt filled in, or unchanged unless all five conditions hold.
	 *
	 * @param string $tag           The img tag.
	 * @param string $context       Core's context (unused).
	 * @param int    $attachment_id Attachment id from the wp-image-<id> class, 0 if none.
	 */
	public static function filter( string $tag, string $context = '', int $attachment_id = 0 ): string {
		unset( $context );
		if ( $attachment_id <= 0 ) {
			return $tag;
		}
		$processor = new WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag( 'img' ) ) {
			return $tag;
		}
		$alt = $processor->get_attribute( 'alt' );
		if ( is_string( $alt ) && '' !== trim( $alt ) ) {
			return $tag;
		}
		if ( self::marked_decorative( $processor ) ) {
			return $tag;
		}
		if ( '1' === get_post_meta( $attachment_id, Query::DECORATIVE, true ) ) {
			return $tag;
		}
		$text = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$text = is_string( $text ) ? trim( $text ) : '';
		if ( '' === $text ) {
			return $tag;
		}
		$processor->set_attribute( 'alt', $text );
		return $processor->get_updated_html();
	}

	/**
	 * Whether the tag itself says the image is decorative.
	 *
	 * @param WP_HTML_Tag_Processor $processor Processor on the img tag.
	 */
	private static function marked_decorative( WP_HTML_Tag_Processor $processor ): bool {
		$role = $processor->get_attribute( 'role' );
		$role = is_string( $role ) ? strtolower( trim( $role ) ) : '';
		$aria = $processor->get_attribute( 'aria-hidden' );
		$aria = is_string( $aria ) ? strtolower( trim( $aria ) ) : '';
		return in_array( $role, array( 'presentation', 'none' ), true ) || 'true' === $aria;
	}
}
