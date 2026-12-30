<?php
/**
 * The media library's list view: the Alt text column and the search by alt text (SPEC F12).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\AltText\Query;
use Performant\AccessibilityChecker\Rest;
use WP_Query;

/**
 * Read-only. Registers the column only on upload.php, the search also on the attachment query of the grid and modal (admin-ajax), and nothing for a user without the capabilities.
 */
final class MediaColumns {

	public const COLUMN = 'perfa11y_alt';

	private const LENGTH = 80;

	/**
	 * Hook the media screen's load action.
	 */
	public static function init(): void {
		add_action( 'load-upload.php', array( self::class, 'on_load' ) );
		// Core's handler runs at priority 1; the grid view and the media modal send their query here.
		add_action( 'wp_ajax_query-attachments', array( self::class, 'on_ajax' ), 0 );
	}

	/**
	 * Register the column and the search for this request, for a user who may use them.
	 */
	public static function on_load(): void {
		if ( ! self::allowed() ) {
			return;
		}
		add_filter( 'manage_media_columns', array( self::class, 'columns' ) );
		add_action( 'manage_media_custom_column', array( self::class, 'cell' ), 10, 2 );
		self::add_search();
	}

	/**
	 * Register the search for the attachment query of the grid view and the media modal.
	 */
	public static function on_ajax(): void {
		if ( self::allowed() ) {
			self::add_search();
		}
	}

	/**
	 * Hook the join and the search clause; each one returns its input unless is_search() holds.
	 */
	private static function add_search(): void {
		add_filter( 'posts_search', array( self::class, 'search' ), 10, 2 );
		add_filter( 'posts_join', array( self::class, 'join' ), 10, 2 );
	}

	/**
	 * Whether the user may see our additions.
	 */
	private static function allowed(): bool {
		return current_user_can( 'upload_files' ) && current_user_can( Rest::capability() );
	}

	/**
	 * Put the Alt text column after Title.
	 *
	 * @param array<string,string> $columns The columns.
	 * @return array<string,string>
	 */
	public static function columns( $columns ): array {
		$columns = (array) $columns;
		$label   = __( 'Alt text', 'performant-accessibility-checker' );
		if ( ! isset( $columns['title'] ) ) {
			$columns[ self::COLUMN ] = $label;
			return $columns;
		}
		$out = array();
		foreach ( $columns as $key => $value ) {
			$out[ $key ] = $value;
			if ( 'title' === $key ) {
				$out[ self::COLUMN ] = $label;
			}
		}
		return $out;
	}

	/**
	 * Print one cell.
	 *
	 * @param string $column  The column key.
	 * @param int    $post_id The attachment.
	 */
	public static function cell( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}
		$post_id = (int) $post_id;
		if ( 0 !== strpos( (string) get_post_mime_type( $post_id ), 'image/' ) ) {
			echo '—';
			return;
		}
		if ( get_post_meta( $post_id, Query::DECORATIVE, true ) ) {
			echo esc_html__( 'Decorative', 'performant-accessibility-checker' );
			return;
		}
		$alt = trim( (string) get_post_meta( $post_id, '_wp_attachment_image_alt', true ) );
		if ( '' === $alt ) {
			$url = add_query_arg(
				array(
					'page' => Screen::SLUG,
					'tab'  => 'alt',
				),
				admin_url( 'tools.php' )
			);
			echo esc_html__( 'Missing', 'performant-accessibility-checker' ) . ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Add on the Alt text tab', 'performant-accessibility-checker' ) . '</a>';
			return;
		}
		if ( mb_strlen( $alt ) > self::LENGTH ) {
			$alt = mb_substr( $alt, 0, self::LENGTH ) . '…';
		}
		echo esc_html( $alt );
	}

	/**
	 * Whether the query is an attachment search: the list view's main query, or the query of the grid view and the modal.
	 *
	 * @param WP_Query $query The query.
	 */
	private static function is_search( WP_Query $query ): bool {
		if ( ! is_admin() || 'attachment' !== $query->get( 'post_type' ) || '' === (string) $query->get( 's' ) ) {
			return false;
		}
		return $query->is_main_query() || doing_action( 'wp_ajax_query-attachments' );
	}

	/**
	 * One join on the alt text meta key.
	 *
	 * @param string   $join  The join clause.
	 * @param WP_Query $query The query.
	 */
	public static function join( $join, $query ): string {
		$join = (string) $join;
		if ( ! self::is_search( $query ) ) {
			return $join;
		}
		global $wpdb;
		return $join . " LEFT JOIN {$wpdb->postmeta} AS perfa11y_alt ON ( perfa11y_alt.post_id = {$wpdb->posts}.ID AND perfa11y_alt.meta_key = '_wp_attachment_image_alt' )";
	}

	/**
	 * Widen WordPress's search with the alt text, matched against the whole search string.
	 *
	 * @param string   $search The search clause.
	 * @param WP_Query $query  The query.
	 */
	public static function search( $search, $query ): string {
		$search = (string) $search;
		if ( ! self::is_search( $query ) || 0 !== strpos( $search, ' AND ' ) ) {
			return $search;
		}
		global $wpdb;
		$like = '%' . $wpdb->esc_like( (string) $query->get( 's' ) ) . '%';
		$alt  = $wpdb->prepare( 'perfa11y_alt.meta_value LIKE %s', $like ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One placeholder.
		return ' AND ( (' . substr( $search, 5 ) . ') OR ' . $alt . ' ) ';
	}
}
