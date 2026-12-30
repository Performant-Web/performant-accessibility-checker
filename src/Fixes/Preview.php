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

	/**
	 * The preview of any fix but alt-from-library.
	 *
	 * @param string $slug Fix slug.
	 * @return array<string,mixed>
	 */
	public static function for( string $slug ): array {
		if ( PagePreview::handles( $slug ) ) {
			return PagePreview::for( $slug );
		}
		switch ( $slug ) {
			case 'search-label':
				return self::search();
			case 'comment-labels':
				return self::comments();
			case 'read-more-title':
				return self::read_more();
			default:
				return self::content( $slug );
		}
	}

	/**
	 * The site's own search form without and with the fix.
	 *
	 * @return array<string,mixed>
	 */
	private static function search(): array {
		$had = remove_filter( 'get_search_form', array( Labels::class, 'search' ), 20 );
		$old = (string) get_search_form( array( 'echo' => false ) );
		if ( $had ) {
			Labels::hook( 'search-label' );
		}
		$done = Labels::search_changes( $old );
		return self::answer( 0, $done['count'], 0, '', $old, $done['html'] );
	}

	/**
	 * The comment fields a visitor gets on the newest post that accepts comments, without and with the fix.
	 *
	 * @return array<string,mixed>
	 */
	private static function comments(): array {
		$id = self::newest( "AND comment_status = 'open'" );
		if ( ! $id ) {
			return self::answer( 0, 0, 0, '', '', '' );
		}
		$fields = self::capture_fields( $id );
		$done   = Labels::comment_changes( $fields );
		return self::answer( 1, $done['count'], $id, get_the_title( $id ), implode( "\n", $fields ), implode( "\n", $done['fields'] ) );
	}

	/**
	 * The comment_form fields for a logged-out visitor, as the site builds them, without our fix.
	 *
	 * @param int $post_id Post id.
	 * @return array<mixed>
	 */
	private static function capture_fields( int $post_id ): array {
		$had      = remove_filter( 'comment_form_fields', array( Labels::class, 'comments' ), 20 );
		$captured = array();
		$grab     = static function ( $fields ) use ( &$captured ) {
			$captured = is_array( $fields ) ? $fields : array();
			return $fields;
		};
		add_filter( 'comment_form_fields', $grab, PHP_INT_MAX );
		$user = get_current_user_id();
		wp_set_current_user( 0 );
		ob_start();
		comment_form( array(), $post_id );
		ob_end_clean();
		wp_set_current_user( $user );
		remove_filter( 'comment_form_fields', $grab, PHP_INT_MAX );
		if ( $had ) {
			Labels::hook( 'comment-labels' );
		}
		return $captured;
	}

	/**
	 * The "read more" link of the newest post with a more tag, without and with the fix.
	 *
	 * @return array<string,mixed>
	 */
	private static function read_more(): array {
		global $wpdb;
		$id   = self::newest( 'AND post_content LIKE %s', array( '%' . $wpdb->esc_like( '<!--more-->' ) . '%' ) );
		$post = $id ? get_post( $id ) : null;
		if ( ! $post ) {
			return self::answer( 0, 0, 0, '', '', '' );
		}
		$had  = remove_filter( 'the_content_more_link', array( ReadMore::class, 'filter' ), 20 );
		$link = '';
		$grab = static function ( $html ) use ( &$link ) {
			$link = is_string( $html ) ? $html : '';
			return $html;
		};
		add_filter( 'the_content_more_link', $grab, PHP_INT_MAX );
		$more            = $GLOBALS['more'] ?? null;
		$prev            = $GLOBALS['post'] ?? null;
		$GLOBALS['post'] = $post; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		setup_postdata( $post );
		$GLOBALS['more'] = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		get_the_content( null, false, $post );
		$after           = (string) ReadMore::filter( $link );
		$GLOBALS['post'] = $prev; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		wp_reset_postdata();
		$GLOBALS['more'] = $more; // phpcs:ignore WordPress.WP.GlobalVariablesOverride
		remove_filter( 'the_content_more_link', $grab, PHP_INT_MAX );
		if ( $had ) {
			ReadMore::hook();
		}
		return self::answer( 1, $after !== $link ? 1 : 0, $id, (string) $post->post_title, $link, $after );
	}

	/**
	 * The id of the newest published, unprotected post of F1's types that meets the extra condition: one query.
	 *
	 * @param string       $extra Extra SQL condition, with placeholders.
	 * @param array<mixed> $args  Its values.
	 */
	private static function newest( string $extra, array $args = array() ): int {
		global $wpdb;
		$types = Inventory::post_types();
		if ( ! $types ) {
			return 0;
		}
		$in  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ({$in}) AND post_status = 'publish' AND post_password = '' {$extra}
			ORDER BY post_modified_gmt DESC, ID DESC LIMIT 1";
		return (int) $wpdb->get_var( $wpdb->prepare( $sql, array_merge( $types, $args ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * The answer of a label or link preview: one example when something would change.
	 *
	 * @param int    $posts   Posts looked at.
	 * @param int    $changes Changes the fix would make.
	 * @param int    $post_id Post of the example.
	 * @param string $title   Its title.
	 * @param string $before  Markup without the fix.
	 * @param string $after   Markup with it.
	 * @return array<string,mixed>
	 */
	private static function answer( int $posts, int $changes, int $post_id, string $title, string $before, string $after ): array {
		return array(
			'posts'    => $posts,
			'changes'  => $changes,
			'examples' => $changes > 0 ? array(
				array(
					'post_id' => $post_id,
					'title'   => $title,
					'before'  => $before,
					'after'   => $after,
				),
			) : array(),
		);
	}
}
