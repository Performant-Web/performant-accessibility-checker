<?php
/**
 * The filter form above the Pages tab's list: status, rule and type dropdowns, then Filter (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\Lifecycle;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Prints the form only; the query logic of the filters stays in PagesTable::where().
 */
final class PagesFilter {

	/**
	 * Print the four dropdowns and the Filter button.
	 *
	 * @param array<string,string> $current Current value of status, rule, post_type and width ('' when unset).
	 */
	public static function render( array $current ): void {
		global $wpdb;
		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		$rules = $wpdb->get_col( "SELECT DISTINCT rule FROM {$finds} WHERE ignored = 0 ORDER BY rule" );
		$types = $wpdb->get_col( "SELECT DISTINCT object_subtype FROM {$pages} WHERE object_type = 'post' AND object_subtype <> '' ORDER BY object_subtype" );

		$statuses = PageStatus::labels();
		$kinds    = array( 'home' => __( 'Home', 'performant-accessibility-checker' ) ) + array_combine( (array) $types, (array) $types )
			+ array(
				'term'    => __( 'Term archive', 'performant-accessibility-checker' ),
				'archive' => __( 'Post type archive', 'performant-accessibility-checker' ),
				'author'  => __( 'Author archive', 'performant-accessibility-checker' ),
			);
		$rule_map = array_combine( (array) $rules, (array) $rules );

		self::select( 'status', $current, __( 'All statuses', 'performant-accessibility-checker' ), $statuses );
		self::select( 'rule', $current, __( 'All rules', 'performant-accessibility-checker' ), $rule_map );
		self::select( 'post_type', $current, __( 'All types', 'performant-accessibility-checker' ), $kinds );
		self::select(
			'width',
			$current,
			__( 'All widths', 'performant-accessibility-checker' ),
			array(
				'1280' => __( 'Desktop (1,280 px)', 'performant-accessibility-checker' ),
				'390'  => __( 'Phone (390 px)', 'performant-accessibility-checker' ),
			)
		);
		submit_button( __( 'Filter', 'performant-accessibility-checker' ), '', 'filter_action', false );
	}

	/**
	 * One filter dropdown.
	 *
	 * @param string                   $name    Query argument.
	 * @param array<string,string>     $current Current values by query argument.
	 * @param string                   $all     Label of the empty choice.
	 * @param array<int|string,string> $items   Value => label.
	 */
	private static function select( string $name, array $current, string $all, array $items ): void {
		$value = $current[ $name ] ?? '';
		echo '<label class="screen-reader-text" for="perfa11y-f-' . esc_attr( $name ) . '">' . esc_html( $all ) . '</label>';
		echo '<select name="' . esc_attr( $name ) . '" id="perfa11y-f-' . esc_attr( $name ) . '"><option value="">' . esc_html( $all ) . '</option>';
		foreach ( $items as $item => $label ) {
			echo '<option value="' . esc_attr( (string) $item ) . '"' . selected( $value, (string) $item, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select> ';
	}
}
