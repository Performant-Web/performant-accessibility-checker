<?php
/**
 * Save, undo and the decorative mark for alt text (SPEC F5, §13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\AltText;

use WP_Error;

/**
 * Writes only what the owner typed, one image per save. Each write needs `edit_post` for that image.
 */
final class Editor {

	public const MAX_LENGTH = 500;
	public const MAX_IDS    = 50;

	/**
	 * Save one image's alt text.
	 *
	 * @param int    $id  Attachment id.
	 * @param string $alt The text as typed.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function save( int $id, string $alt ) {
		$refused = self::refuse( $id );
		if ( $refused ) {
			return $refused;
		}
		$alt = trim( sanitize_text_field( $alt ) );
		if ( '' === $alt ) {
			return self::error( 'perfa11y_empty_alt', 400 );
		}
		if ( mb_strlen( $alt ) > self::MAX_LENGTH ) {
			return self::error( 'perfa11y_alt_too_long', 400 );
		}
		update_post_meta( $id, Query::ALT_META, $alt );
		return array(
			'id'     => $id,
			'alt'    => $alt,
			'counts' => Query::counts(),
		);
	}

	/**
	 * Empty the alt text again.
	 *
	 * @param int $id Attachment id.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function undo( int $id ) {
		$refused = self::refuse( $id );
		if ( $refused ) {
			return $refused;
		}
		update_post_meta( $id, Query::ALT_META, '' );
		return array(
			'id'     => $id,
			'counts' => Query::counts(),
		);
	}

	/**
	 * Mark images decorative, or take the mark off. Images that cannot be marked are skipped and named.
	 *
	 * @param int[] $ids Attachment ids, at most 50.
	 * @param bool  $on  True to mark.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public static function decorative( array $ids, bool $on ) {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( count( $ids ) > self::MAX_IDS ) {
			return self::error( 'perfa11y_too_many', 400 );
		}
		$done    = array();
		$skipped = array();
		foreach ( $ids as $id ) {
			if ( $id < 1 || ! self::is_image( $id ) ) {
				$skipped[] = array(
					'id'     => $id,
					'reason' => 'not_image',
				);
			} elseif ( ! current_user_can( 'edit_post', $id ) ) {
				$skipped[] = array(
					'id'     => $id,
					'reason' => 'cannot_edit',
				);
			} else {
				$on ? update_post_meta( $id, Query::DECORATIVE, '1' ) : delete_post_meta( $id, Query::DECORATIVE );
				$done[] = $id;
			}
		}
		return array(
			'done'    => $done,
			'skipped' => $skipped,
			'counts'  => Query::counts(),
		);
	}

	/**
	 * The error for an id that is not an image (404) or not editable (403), else null.
	 *
	 * @param int $id Attachment id.
	 */
	private static function refuse( int $id ): ?WP_Error {
		if ( ! self::is_image( $id ) ) {
			return self::error( 'perfa11y_no_image', 404 );
		}
		return current_user_can( 'edit_post', $id ) ? null : self::error( 'perfa11y_cannot_edit', 403 );
	}

	/**
	 * Whether the id is an image attachment.
	 *
	 * @param int $id Post id.
	 */
	private static function is_image( int $id ): bool {
		if ( $id < 1 ) {
			return false;
		}
		$post = get_post( $id );
		return $post && 'attachment' === $post->post_type && 0 === strpos( (string) $post->post_mime_type, 'image/' );
	}

	/**
	 * An error in CORE C4's shape.
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 */
	private static function error( string $code, int $status ): WP_Error {
		return new WP_Error( $code, $code, array( 'status' => $status ) );
	}
}
