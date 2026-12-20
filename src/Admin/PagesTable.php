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
	 * Post titles by object id.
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
	 * Shown as in SPEC F3.
	 *
	 * @return array<string,string>
	 */
	public static function status_labels(): array {
		return array(
			'new'      => __( 'Not scanned', 'performant-accessibility-checker' ),
			'timeout'  => __( 'No answer', 'performant-accessibility-checker' ),
			'http'     => __( 'Error page', 'performant-accessibility-checker' ),
			'redirect' => __( 'Redirects', 'performant-accessibility-checker' ),
			'failed'   => __( 'Scanner error', 'performant-accessibility-checker' ),
			'ok'       => __( 'Scanned', 'performant-accessibility-checker' ),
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
		} elseif ( '' !== $type ) {
			$parts[] = $wpdb->prepare( 'object_subtype = %s', $type );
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
	 * Titles of the posts shown, primed in one query.
	 */
	private function load_titles(): void {
		$ids = array();
		foreach ( $this->items as $row ) {
			if ( 'post' === $row['object_type'] && (int) $row['object_id'] > 0 ) {
				$ids[] = (int) $row['object_id'];
			}
		}
		if ( ! $ids ) {
			return;
		}
		_prime_post_caches( $ids, false, false );
		foreach ( $ids as $id ) {
			$this->titles[ $id ] = get_the_title( $id );
		}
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
		global $wpdb;
		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		$rules = $wpdb->get_col( "SELECT DISTINCT rule FROM {$finds} WHERE ignored = 0 ORDER BY rule" );
		$types = $wpdb->get_col( "SELECT DISTINCT object_subtype FROM {$pages} WHERE object_subtype <> '' ORDER BY object_subtype" );

		$statuses = self::status_labels();
		$kinds    = array( 'home' => __( 'Home', 'performant-accessibility-checker' ) ) + array_combine( (array) $types, (array) $types );
		$rule_map = array_combine( (array) $rules, (array) $rules );

		$this->select( 'status', __( 'All statuses', 'performant-accessibility-checker' ), $statuses );
		$this->select( 'rule', __( 'All rules', 'performant-accessibility-checker' ), $rule_map );
		$this->select( 'post_type', __( 'All types', 'performant-accessibility-checker' ), $kinds );
		submit_button( __( 'Filter', 'performant-accessibility-checker' ), '', 'filter_action', false );
	}

	/**
	 * One filter dropdown.
	 *
	 * @param string               $name  Query argument.
	 * @param string               $all   Label of the empty choice.
	 * @param array<string,string> $items Value => label.
	 */
	private function select( string $name, string $all, array $items ): void {
		$current = $this->arg( $name );
		echo '<label class="screen-reader-text" for="perfa11y-f-' . esc_attr( $name ) . '">' . esc_html( $all ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="perfa11y-f-' . esc_attr( $name ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $items as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '"' . selected( $current, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
	}

	/**
	 * Address, then the title and the row action.
	 *
	 * @param array<string,mixed> $item The row.
	 */
	protected function column_url( $item ): string {
		$id    = (int) $item['object_id'];
		$title = $item['is_home'] ? __( 'Home page', 'performant-accessibility-checker' ) : ( $this->titles[ $id ] ?? '' );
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
		$labels = self::status_labels();
		$out    = esc_html( $labels[ $item['scan_status'] ] ?? $item['scan_status'] );
		if ( ! empty( $item['scanned'] ) && $item['modified'] > $item['scanned'] ) {
			$out .= '<br><em>' . esc_html__( 'Changed since scan', 'performant-accessibility-checker' ) . '</em>';
		}
		$reason = self::reason( $item );
		return '' === $reason ? $out : $out . '<br><span class="perfa11y-reason">' . esc_html( $reason ) . '</span>';
	}

	/**
	 * Why a page is not `ok` (SPEC must-never 7).
	 *
	 * @param array<string,mixed> $item The row.
	 */
	public static function reason( array $item ): string {
		$detail = (string) ( $item['scan_detail'] ?? '' );
		switch ( $item['scan_status'] ) {
			case 'timeout':
				return __( 'No answer from this page within the time limit.', 'performant-accessibility-checker' );
			case 'http':
				/* translators: %s: HTTP status code. */
				return sprintf( __( 'The page answered with status %s.', 'performant-accessibility-checker' ), $detail );
			case 'redirect':
				/* translators: %s: address. */
				return sprintf( __( 'It sends visitors to %s.', 'performant-accessibility-checker' ), $detail );
			case 'failed':
				return $detail;
			default:
				return '';
		}
	}

	/**
	 * What to do about a page that is not `ok` (SPEC F3), empty when there is nothing to do.
	 *
	 * @param string $status The scan status.
	 */
	public static function fix( string $status ): string {
		switch ( $status ) {
			case 'timeout':
				return sprintf(
					/* translators: %d: seconds. */
					__( 'No answer from this page within %d seconds. Common causes: a caching or speed plugin served a stored copy or held back scripts (exclude addresses that contain perfa11y_scan); the site forbids showing its pages in a frame (X-Frame-Options: DENY or a frame-ancestors rule); the theme does not call wp_footer().', 'performant-accessibility-checker' ),
					(int) ( Screen::frame_timeout() / 1000 )
				);
			case 'http':
				return __( 'Open the page in a private window to see what visitors get.', 'performant-accessibility-checker' );
			case 'redirect':
				return __( 'This address sends visitors elsewhere, so there is nothing to scan here.', 'performant-accessibility-checker' );
			case 'failed':
				return __( 'Scan this page again. If it fails again, copy the diagnostics and ask for help.', 'performant-accessibility-checker' );
			default:
				return '';
		}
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
