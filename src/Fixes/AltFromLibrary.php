<?php
/**
 * Fix: fill an empty alt attribute from the media library (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use Performant\AccessibilityChecker\AltText\Query;
use Performant\AccessibilityChecker\Inventory;
use WP_HTML_Tag_Processor;

/**
 * Changes only the HTML sent; nothing is written to the database.
 */
final class AltFromLibrary {

	private const PREVIEW_POSTS   = 100;
	private const PREVIEW_CHANGES = 50;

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
		$processor = new WP_HTML_Tag_Processor( $tag );
		if ( ! $processor->next_tag( 'img' ) ) {
			return $tag;
		}
		$text = self::alt_for( $processor, $attachment_id );
		if ( null === $text ) {
			return $tag;
		}
		$processor->set_attribute( 'alt', $text );
		return $processor->get_updated_html();
	}

	/**
	 * The text to set on the img the processor is on, or null unless all five conditions hold.
	 *
	 * @param WP_HTML_Tag_Processor $img           Processor on an img tag.
	 * @param int                   $attachment_id Attachment id from the wp-image-<id> class, 0 if none.
	 */
	public static function alt_for( WP_HTML_Tag_Processor $img, int $attachment_id ): ?string {
		if ( $attachment_id <= 0 ) {
			return null;
		}
		$alt = $img->get_attribute( 'alt' );
		if ( is_string( $alt ) && '' !== trim( $alt ) ) {
			return null;
		}
		if ( self::marked_decorative( $img ) || '1' === get_post_meta( $attachment_id, Query::DECORATIVE, true ) ) {
			return null;
		}
		$text = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		$text = is_string( $text ) ? trim( $text ) : '';
		return '' === $text ? null : $text;
	}

	/**
	 * What the fix would change on the 100 most recently modified published posts. Writes nothing.
	 *
	 * @return array{posts:int,images:int,changes:list<array{post_id:int,title:string,attachment_id:int,thumbnail:string,alt:string}>}
	 */
	public static function preview(): array {
		$posts = self::read_posts();
		$ids   = array();
		foreach ( $posts as $post ) {
			$ids = array_merge( $ids, self::attachment_ids( $post->post_content ) );
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( $ids ) {
			update_meta_cache( 'post', $ids );
			_prime_post_caches( $ids, false, false );
		}
		$images  = 0;
		$changes = array();
		foreach ( $posts as $post ) {
			$img = new WP_HTML_Tag_Processor( $post->post_content );
			while ( $img->next_tag( 'img' ) ) {
				$id   = self::attachment_id( $img );
				$text = self::alt_for( $img, $id );
				if ( null === $text ) {
					continue;
				}
				++$images;
				if ( count( $changes ) < self::PREVIEW_CHANGES ) {
					$thumb     = wp_get_attachment_image_url( $id, 'thumbnail' );
					$changes[] = array(
						'post_id'       => (int) $post->ID,
						'title'         => (string) $post->post_title,
						'attachment_id' => $id,
						'thumbnail'     => is_string( $thumb ) ? $thumb : '',
						'alt'           => $text,
					);
				}
			}
		}
		return array(
			'posts'   => count( $posts ),
			'images'  => $images,
			'changes' => $changes,
		);
	}

	/**
	 * The published, unprotected posts of F1's post types, newest modified first: one query.
	 *
	 * @return array<int,object{ID:string,post_title:string,post_content:string}>
	 */
	private static function read_posts(): array {
		global $wpdb;
		$types = Inventory::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql   = "SELECT ID, post_title, post_content FROM {$wpdb->posts}
			WHERE post_type IN ({$in}) AND post_status = 'publish' AND post_password = ''
			ORDER BY post_modified_gmt DESC, ID DESC LIMIT %d";
		$found = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $types, array( self::PREVIEW_POSTS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $found ) ? $found : array();
	}

	/**
	 * Attachment ids of every img in the content.
	 *
	 * @param string $content Post content.
	 * @return int[]
	 */
	private static function attachment_ids( string $content ): array {
		$ids = array();
		$img = new WP_HTML_Tag_Processor( $content );
		while ( $img->next_tag( 'img' ) ) {
			$ids[] = self::attachment_id( $img );
		}
		return $ids;
	}

	/**
	 * The id in the first wp-image-<id> class, as core does; 0 if none.
	 *
	 * @param WP_HTML_Tag_Processor $img Processor on an img tag.
	 */
	private static function attachment_id( WP_HTML_Tag_Processor $img ): int {
		foreach ( $img->class_list() as $class ) {
			if ( 1 === preg_match( '/^wp-image-(\d+)$/', (string) $class, $m ) ) {
				return (int) $m[1];
			}
		}
		return 0;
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
