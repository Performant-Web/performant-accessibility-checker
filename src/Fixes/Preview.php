<?php
/**
 * What a fix would change on recent posts (SPEC F6, F8 Previews).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use Performant\AccessibilityChecker\Inventory;

/**
 * Reads stored content and writes nothing.
 */
final class Preview {

	public const POSTS    = 100;
	public const EXAMPLES = 50;

	/**
	 * The 100 most recently modified published, unprotected posts of F1's post types: one query.
	 *
	 * @return array<int,object{ID:string,post_title:string,post_content:string}>
	 */
	public static function recent_posts(): array {
		global $wpdb;
		$types = Inventory::post_types();
		if ( ! $types ) {
			return array();
		}
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql   = "SELECT ID, post_title, post_content FROM {$wpdb->posts}
			WHERE post_type IN ({$in}) AND post_status = 'publish' AND post_password = ''
			ORDER BY post_modified_gmt DESC, ID DESC LIMIT %d";
		$found = $wpdb->get_results( $wpdb->prepare( $sql, array_merge( $types, array( self::POSTS ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return is_array( $found ) ? $found : array();
	}

	/**
	 * What one content fix would change on the recent posts.
	 *
	 * @param string $slug A slug of ContentFixes::SLUGS.
	 * @return array{posts:int,changes:int,examples:list<array{post_id:int,title:string,before:string,after:string}>}
	 */
	public static function content( string $slug ): array {
		$posts    = self::recent_posts();
		$count    = 0;
		$examples = array();
		foreach ( $posts as $post ) {
			$found  = ContentFixes::changes( (string) $post->post_content, array( $slug ) );
			$count += count( $found['changed'] );
			foreach ( $found['changed'] as $change ) {
				if ( count( $examples ) >= self::EXAMPLES ) {
					break;
				}
				$examples[] = array(
					'post_id' => (int) $post->ID,
					'title'   => (string) $post->post_title,
					'before'  => $change['before'],
					'after'   => $change['after'],
				);
			}
		}
		return array(
			'posts'    => count( $posts ),
			'changes'  => $count,
			'examples' => $examples,
		);
	}
}
