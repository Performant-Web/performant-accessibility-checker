<?php
/**
 * The Alt text tab's list table (SPEC F5, CORE C3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\AltText\Query;
use WP_List_Table;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// phpcs:disable WordPress.Security.NonceVerification -- Reads which view and page to show; nothing here changes data.

/**
 * Images that lack alt text, or are marked decorative. Save, Undo and Decorative are done by assets/admin-tabs.js through the /alt routes.
 */
final class AltTextTab extends WP_List_Table {

	/**
	 * The view shown: `missing` or `decorative`.
	 *
	 * @var string
	 */
	private string $view = 'missing';

	/**
	 * The figures of the two views.
	 *
	 * @var array{missing:int,decorative:int}
	 */
	private array $counts = array(
		'missing'    => 0,
		'decorative' => 0,
	);

	/**
	 * Parent titles by attachment id, set when the page is loaded.
	 *
	 * @var array<int,int>
	 */
	private array $parents = array();

	/**
	 * Set up the table for the Alt text tab.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'image',
				'plural'   => 'images',
				'screen'   => 'perfa11y-alt',
			)
		);
		$view       = isset( $_GET['view'] ) && is_scalar( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
		$this->view = 'decorative' === $view ? 'decorative' : 'missing';
	}

	/**
	 * The whole tab: the sentence, the views and the list.
	 */
	public function render_tab(): void {
		$this->prepare_items();
		echo '<p class="perfa11y-alt-intro">' . esc_html( self::intro() ) . '</p>';
		echo '<p class="perfa11y-notice" data-perfa11y="alt-live" role="status" aria-live="polite"></p>';
		$this->views();
		echo '<form method="get" data-perfa11y="alt-form"><input type="hidden" name="page" value="' . esc_attr( Screen::SLUG ) . '"><input type="hidden" name="tab" value="alt"><input type="hidden" name="view" value="' . esc_attr( $this->view ) . '">';
		$this->display();
		echo '</form>';
	}

	/**
	 * The sentence above the list (SPEC F5).
	 */
	public static function intro(): string {
		return __( 'Alt text saved here is used wherever WordPress prints the image from the media library. An image already placed in a post keeps the alt text typed in that post; the fix on the Fixes tab can fill it in when it is empty.', 'performant-accessibility-checker' );
	}

	/**
	 * The two views, with their counts.
	 *
	 * @return array<string,string>
	 */
	protected function get_views() {
		$labels = array(
			'missing'    => __( 'Missing', 'performant-accessibility-checker' ),
			'decorative' => __( 'Decorative', 'performant-accessibility-checker' ),
		);
		$views  = array();
		foreach ( $labels as $view => $label ) {
			$url            = add_query_arg(
				array(
					'page' => Screen::SLUG,
					'tab'  => 'alt',
					'view' => $view,
				),
				admin_url( 'tools.php' )
			);
			$here           = $view === $this->view;
			$views[ $view ] = '<a href="' . esc_url( $url ) . '"' . ( $here ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( $label ) . ' <span class="count" data-perfa11y-count="' . esc_attr( $view ) . '">(' . (int) $this->counts[ $view ] . ')</span></a>';
		}
		return $views;
	}

	/**
	 * The columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		$columns = array(
			'cb'     => '<input type="checkbox">',
			'thumb'  => __( 'Image', 'performant-accessibility-checker' ),
			'file'   => __( 'File name', 'performant-accessibility-checker' ),
			'parent' => __( 'Uploaded to', 'performant-accessibility-checker' ),
			'alt'    => 'missing' === $this->view ? __( 'Alt text', 'performant-accessibility-checker' ) : __( 'Decorative', 'performant-accessibility-checker' ),
		);
		return $columns;
	}

	/**
	 * The one bulk action of the view.
	 *
	 * @return array<string,string>
	 */
	protected function get_bulk_actions() {
		return 'missing' === $this->view
			? array( 'decorative' => __( 'Mark as decorative', 'performant-accessibility-checker' ) )
			: array( 'notdecorative' => __( 'Not decorative', 'performant-accessibility-checker' ) );
	}

	/**
	 * The column that carries the row's name for small screens.
	 */
	protected function get_primary_column_name() {
		return 'file';
	}

	/**
	 * Load the current page and prime what the rows read, so a page costs a fixed number of queries.
	 */
	public function prepare_items(): void {
		$this->counts = Query::counts();
		$paged        = max( 1, isset( $_GET['paged'] ) && is_scalar( $_GET['paged'] ) ? absint( wp_unslash( (string) $_GET['paged'] ) ) : 1 );
		$page         = Query::page( $this->view, $paged );
		$ids          = $page['ids'];
		$this->items  = array_map( static fn( int $id ): array => array( 'id' => $id ), $ids );
		$this->set_pagination_args(
			array(
				'total_items' => $page['total'],
				'per_page'    => Query::PER_PAGE,
			)
		);
		if ( ! $ids ) {
			return;
		}
		_prime_post_caches( $ids, false, false );
		update_meta_cache( 'post', $ids );
		$parents = array();
		foreach ( $ids as $id ) {
			$parent = (int) get_post_field( 'post_parent', $id );
			if ( $parent > 0 ) {
				$this->parents[ $id ] = $parent;
				$parents[]            = $parent;
			}
		}
		if ( $parents ) {
			_prime_post_caches( array_values( array_unique( $parents ) ), false, false );
		}
	}

	/**
	 * The empty state of the view.
	 */
	public function no_items(): void {
		echo esc_html(
			'missing' === $this->view
				? __( 'Every image in the media library has alt text or is marked decorative.', 'performant-accessibility-checker' )
				: __( 'No image is marked decorative.', 'performant-accessibility-checker' )
		);
	}

	/**
	 * The file name of an image.
	 *
	 * @param int $id Attachment id.
	 */
	private function file_name( int $id ): string {
		$file = (string) get_attached_file( $id );
		return '' !== $file ? wp_basename( $file ) : get_the_title( $id );
	}

	/**
	 * The row tag carries what the script needs.
	 *
	 * @param array{id:int} $item The row.
	 */
	public function single_row( $item ): void {
		echo '<tr data-id="' . (int) $item['id'] . '" data-name="' . esc_attr( $this->file_name( (int) $item['id'] ) ) . '">';
		$this->single_row_columns( $item );
		echo '</tr>';
	}

	/**
	 * The bulk checkbox.
	 *
	 * @param array{id:int} $item The row.
	 */
	protected function column_cb( $item ): string {
		/* translators: %s: a file name. */
		$label = sprintf( __( 'Select %s', 'performant-accessibility-checker' ), $this->file_name( (int) $item['id'] ) );
		return '<input type="checkbox" name="ids[]" value="' . (int) $item['id'] . '" aria-label="' . esc_attr( $label ) . '">';
	}

	/**
	 * The thumbnail; decorative here, since the file name follows.
	 *
	 * @param array{id:int} $item The row.
	 */
	protected function column_thumb( $item ): string {
		return (string) wp_get_attachment_image( (int) $item['id'], array( 60, 60 ), false, array( 'alt' => '' ) );
	}

	/**
	 * The file name.
	 *
	 * @param array{id:int} $item The row.
	 */
	protected function column_file( $item ): string {
		return esc_html( $this->file_name( (int) $item['id'] ) );
	}

	/**
	 * The parent post: linked when the user can edit it.
	 *
	 * @param array{id:int} $item The row.
	 */
	protected function column_parent( $item ): string {
		$parent = $this->parents[ (int) $item['id'] ] ?? 0;
		if ( ! $parent ) {
			return '—';
		}
		$title = get_the_title( $parent );
		$title = '' !== $title ? $title : __( '(no title)', 'performant-accessibility-checker' );
		$link  = current_user_can( 'edit_post', $parent ) ? get_edit_post_link( $parent ) : '';
		return $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title );
	}

	/**
	 * The controls: a field with Save and Decorative, or Not decorative.
	 *
	 * @param array{id:int} $item The row.
	 */
	protected function column_alt( $item ): string {
		$id = (int) $item['id'];
		if ( 'decorative' === $this->view ) {
			return '<button type="button" class="button" data-perfa11y-act="notdecorative">' . esc_html__( 'Not decorative', 'performant-accessibility-checker' ) . '</button>';
		}
		/* translators: %s: a file name. */
		$label = sprintf( __( 'Alt text for %s', 'performant-accessibility-checker' ), $this->file_name( $id ) );
		return '<span class="perfa11y-alt-controls"><label class="screen-reader-text" for="perfa11y-alt-' . $id . '">' . esc_html( $label ) . '</label>'
			. '<input type="text" class="regular-text" id="perfa11y-alt-' . $id . '" maxlength="500" data-perfa11y-field> '
			. '<button type="button" class="button button-primary" data-perfa11y-act="save">' . esc_html__( 'Save', 'performant-accessibility-checker' ) . '</button> '
			. '<button type="button" class="button" data-perfa11y-act="decorative">' . esc_html__( 'Decorative', 'performant-accessibility-checker' ) . '</button></span>';
	}
}
