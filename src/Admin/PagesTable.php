<?php
/**
 * The Pages tab's list table (SPEC F4, CORE C3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Scan\State;
use WP_List_Table;

if ( ! class_exists( 'WP_List_Table' ) ) {
	require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification

/**
 * Reads page, filter, search and order from the query string; nothing here changes data.
 */
final class PagesTable extends WP_List_Table {

	public const PER_PAGE = 50;

	private const STATUSES = array( 'new', 'timeout', 'http', 'redirect', 'failed', 'ok' );

	private const RANK = 'is_home DESC, modified DESC, object_id DESC';

	/**
	 * Whether the table holds any row at all, filters aside.
	 *
	 * @var bool
	 */
	private bool $any = false;

	/**
	 * Titles of the rows shown, by row id.
	 *
	 * @var array<int,string>
	 */
	private array $titles = array();

	/**
	 * Set up the table for the Pages tab.
	 */
	public function __construct() {
		parent::__construct(
			array(
				'singular' => 'page',
				'plural'   => 'pages',
				'screen'   => 'perfa11y-pages',
			)
		);
	}

	/**
	 * The columns.
	 *
	 * @return array<string,string>
	 */
	public function get_columns() {
		return array(
			'url'     => __( 'Address', 'performant-accessibility-checker' ),
			'status'  => __( 'Status', 'performant-accessibility-checker' ),
			'issues'  => __( 'Issues', 'performant-accessibility-checker' ),
			'reviews' => __( 'To check', 'performant-accessibility-checker' ),
			'scanned' => __( 'Scanned', 'performant-accessibility-checker' ),
		);
	}

	/**
	 * Issues and Scanned sort.
	 *
	 * @return array<string,array{0:string,1:bool}>
	 */
	protected function get_sortable_columns() {
		return array(
			'issues'  => array( 'issues', true ),
			'scanned' => array( 'scanned', true ),
		);
	}

	/**
	 * The column that carries the row actions.
	 */
	protected function get_primary_column_name() {
		return 'url';
	}

	/**
	 * One request value as a string.
	 *
	 * @param string $key Query argument.
	 */
	private function arg( string $key ): string {
		return isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) ? trim( sanitize_text_field( wp_unslash( (string) $_GET[ $key ] ) ) ) : '';
	}

	/**
	 * The WHERE clause for the filters and the search.
	 */
	private function where(): string {
		global $wpdb;
		$parts  = array();
		$status = $this->arg( 'status' );
		if ( in_array( $status, self::STATUSES, true ) ) {
			$parts[] = $wpdb->prepare( 'scan_status = %s', $status );
		}
		$rule = $this->arg( 'rule' );
		if ( '' !== $rule ) {
			$finds   = Lifecycle::table( 'findings' );
			$parts[] = $wpdb->prepare( "id IN ( SELECT page_id FROM {$finds} WHERE rule = %s AND ignored = 0 )", $rule );
		}
		$type = $this->arg( 'post_type' );
		if ( 'home' === $type ) {
			$parts[] = 'is_home = 1';
		} elseif ( in_array( $type, array( 'term', 'archive', 'author' ), true ) ) {
			$parts[] = $wpdb->prepare( 'object_type = %s', $type );
		} elseif ( '' !== $type ) {
			$parts[] = $wpdb->prepare( "object_type = 'post' AND object_subtype = %s", $type );
		}
		$width = $this->arg( 'width' );
		if ( in_array( $width, array( '1280', '390' ), true ) ) {
			$parts[] = $wpdb->prepare( "scan_width = %d AND scan_status <> 'new'", (int) $width );
		}
		$search = $this->arg( 's' );
		if ( '' !== $search ) {
			$parts[] = $wpdb->prepare( 'url LIKE %s', '%' . $wpdb->esc_like( $search ) . '%' );
		}
		return $parts ? 'WHERE ' . implode( ' AND ', $parts ) : '';
	}

	/**
	 * Load the current page of rows.
	 */
	public function prepare_items(): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$where = $this->where();
		$by    = $this->arg( 'orderby' );
		$dir   = 'asc' === strtolower( $this->arg( 'order' ) ) ? 'ASC' : 'DESC';
		$order = in_array( $by, array( 'issues', 'scanned' ), true ) ? "{$by} {$dir}, " . self::RANK : self::RANK;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} {$where}" );
		$paged = max( 1, absint( $this->arg( 'paged' ) ) );

		$this->items = (array) $wpdb->get_results(
			$wpdb->prepare( "SELECT * FROM {$table} {$where} ORDER BY {$order} LIMIT %d OFFSET %d", self::PER_PAGE, ( $paged - 1 ) * self::PER_PAGE ),
			ARRAY_A
		);
		$this->any   = $total > 0 || ( '' !== $where && (bool) $wpdb->get_var( "SELECT 1 FROM {$table} LIMIT 1" ) );
		$this->set_pagination_args(
			array(
				'total_items' => $total,
				'per_page'    => self::PER_PAGE,
			)
		);
		$this->load_titles();
	}

	/**
	 * Titles of the posts, terms and archives shown; posts and terms are primed in one query each.
	 */
	private function load_titles(): void {
		$posts   = array();
		$terms   = array();
		$authors = array();
		foreach ( $this->items as $row ) {
			if ( 'post' === $row['object_type'] && (int) $row['object_id'] > 0 ) {
				$posts[] = (int) $row['object_id'];
			} elseif ( 'term' === $row['object_type'] && (int) $row['object_id'] > 0 ) {
				$terms[] = (int) $row['object_id'];
			} elseif ( 'author' === $row['object_type'] && (int) $row['object_id'] > 0 ) {
				$authors[] = (int) $row['object_id'];
			}
		}
		if ( $authors ) {
			cache_users( $authors );
		}
		if ( $posts ) {
			_prime_post_caches( $posts, false, false );
		}
		if ( $terms ) {
			_prime_term_caches( $terms, false );
		}
		foreach ( $this->items as $row ) {
			$this->titles[ (int) $row['id'] ] = self::row_title( $row );
		}
	}

	/**
	 * The title of a row: the post's, "<term> (<taxonomy>)", or the archives label. Empty when it no longer exists.
	 *
	 * @param array<string,mixed> $row The row.
	 */
	public static function row_title( array $row ): string {
		$id   = (int) $row['object_id'];
		$type = (string) $row['object_type'];
		if ( 'post' === $type && $id > 0 ) {
			return get_the_title( $id );
		}
		if ( 'term' === $type && $id > 0 ) {
			$term = get_term( $id, (string) $row['object_subtype'] );
			$tax  = $term instanceof \WP_Term ? get_taxonomy( $term->taxonomy ) : null;
			return $term instanceof \WP_Term && $tax ? sprintf( '%s (%s)', $term->name, $tax->labels->singular_name ) : '';
		}
		if ( 'author' === $type && $id > 0 ) {
			$user = get_userdata( $id );
			/* translators: %s: the author's display name. */
			return $user ? sprintf( __( 'Author archive: %s', 'performant-accessibility-checker' ), $user->display_name ) : '';
		}
		if ( 'archive' === $type ) {
			$object = get_post_type_object( (string) $row['object_subtype'] );
			return $object ? (string) $object->labels->archives : '';
		}
		return '';
	}

	/**
	 * The empty state: no rows at all, or none that match.
	 */
	public function no_items(): void {
		echo esc_html( $this->any ? __( 'No pages match these filters.', 'performant-accessibility-checker' ) : __( 'No results yet.', 'performant-accessibility-checker' ) );
	}

	/**
	 * The filter form above the table.
	 *
	 * @param string $which top or bottom.
	 */
	protected function extra_tablenav( $which ): void {
		if ( 'top' !== $which ) {
			return;
		}
		PagesFilter::render(
			array(
				'status'    => $this->arg( 'status' ),
				'rule'      => $this->arg( 'rule' ),
				'post_type' => $this->arg( 'post_type' ),
				'width'     => $this->arg( 'width' ),
			)
		);
	}

	/**
	 * Address, then the title and the row action.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_url( $item ): string {
		$title = $item['is_home'] ? __( 'Home page', 'performant-accessibility-checker' ) : ( $this->titles[ (int) $item['id'] ] ?? '' );
		$out   = '<a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $item['url'] ) . '</a>';
		if ( '' !== $title ) {
			$out .= '<br><span class="perfa11y-title">' . esc_html( $title ) . '</span>';
		}
		$open    = '<a href="' . esc_url( $item['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open page', 'performant-accessibility-checker' ) . '</a>';
		$view    = add_query_arg(
			array(
				'page' => Screen::SLUG,
				'tab'  => 'pages',
				'view' => 'page',
				'id'   => (int) $item['id'],
			),
			admin_url( 'tools.php' )
		);
		$actions = array(
			'view' => '<a href="' . esc_url( $view ) . '">' . esc_html__( 'View findings', 'performant-accessibility-checker' ) . '</a>',
			'open' => $open,
		);
		if ( ! State::running() ) {
			$actions['scan'] = '<a href="#" class="perfa11y-scan-page" data-id="' . esc_attr( (string) (int) $item['id'] ) . '">' . esc_html__( 'Scan this page', 'performant-accessibility-checker' ) . '</a>';
		}
		return $out . $this->row_actions( $actions );
	}

	/**
	 * The label, "Changed since scan", and the reason when the page is not `ok`.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_status( $item ): string {
		$labels = PageStatus::labels();
		$out    = esc_html( $labels[ $item['scan_status'] ] ?? $item['scan_status'] );
		if ( ! empty( $item['scanned'] ) && $item['modified'] > $item['scanned'] ) {
			$out .= '<br><em>' . esc_html__( 'Changed since scan', 'performant-accessibility-checker' ) . '</em>';
		}
		$reason = PageStatus::reason( $item );
		return '' === $reason ? $out : $out . '<br><span class="perfa11y-reason">' . esc_html( $reason ) . '</span>';
	}

	/**
	 * One cell.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_issues( $item ): string {
		return 'ok' === $item['scan_status'] ? (string) (int) $item['issues'] : '—';
	}

	/**
	 * One cell.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_reviews( $item ): string {
		return 'ok' === $item['scan_status'] ? (string) (int) $item['reviews'] : '—';
	}

	/**
	 * One cell.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_scanned( $item ): string {
		if ( empty( $item['scanned'] ) ) {
			return '—';
		}
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		return esc_html( (string) wp_date( $format, (int) strtotime( $item['scanned'] . ' UTC' ) ) );
	}

	/**
	 * A cell without its own method.
	 *
	 * @param array<string,mixed> $item        The row.
	 * @param string              $column_name Column.
	 */
	protected function column_default( $item, $column_name ): string {
		return esc_html( (string) ( $item[ $column_name ] ?? '' ) );
	}
}
