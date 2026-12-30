<?php
/**
 * The Issues tab: one line per rule, the review section and the Ignored view (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\IgnoreNotes;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Rules;
use Performant\AccessibilityChecker\Scan\State;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.Security.NonceVerification

/**
 * Rendered by the server; the buttons are handled by assets/admin.js, which reloads the tab after an action.
 */
final class IssuesTab {

	/**
	 * The tab, or its Ignored view.
	 */
	public static function render(): void {
		if ( 'ignored' === self::view() ) {
			self::ignored_view();
			return;
		}
		$issues  = Findings::by_rule( 'issue', false );
		$reviews = Findings::by_rule( 'review', false );
		if ( $issues ) {
			self::section( 'issue', __( 'Issues', 'performant-accessibility-checker' ), $issues, null );
		} else {
			self::empty_state();
		}
		// Nothing to say, say nothing: no empty review table (design-guidance 5, 15).
		if ( $reviews ) {
			self::section( 'review', __( 'Needs a person to check', 'performant-accessibility-checker' ), $reviews, null );
		}
		$ignored = Findings::ignored_lines();
		if ( $ignored > 0 ) {
			/* translators: %s: the number of ignored lines. */
			$label = sprintf( __( 'Ignored (%s)', 'performant-accessibility-checker' ), number_format_i18n( $ignored ) );
			echo '<p class="perfa11y-ignored-link"><a href="' . esc_url( self::url( array( 'view' => 'ignored' ) ) ) . '">' . esc_html( $label ) . '</a></p>';
		}
	}

	/**
	 * "No results yet." before anything is scanned, else the no-issues sentence (SPEC F4).
	 */
	private static function empty_state(): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$ok    = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE scan_status = 'ok'" );
		$state = State::get();
		if ( 0 === $ok && empty( $state['last'] ) ) {
			echo '<p class="perfa11y-empty">' . esc_html__( 'No results yet.', 'performant-accessibility-checker' ) . '</p>';
			return;
		}
		$text = sprintf(
			/* translators: %s: the number of pages scanned. */
			__( 'The automated checks found no issues on the %s pages scanned. They cannot find every problem: also try the site with a keyboard alone, and read your alt text and link text for sense.', 'performant-accessibility-checker' ),
			number_format_i18n( $ok )
		);
		echo '<p class="perfa11y-empty">' . esc_html( $text ) . '</p>';
	}

	/**
	 * Ignored findings of both kinds; a rule ignored everywhere can be un-ignored here.
	 */
	private static function ignored_view(): void {
		echo '<p><a href="' . esc_url( self::url( array() ) ) . '">' . esc_html__( '← All issues', 'performant-accessibility-checker' ) . '</a></p>';
		$issues  = Findings::by_rule( 'issue', true );
		$reviews = Findings::by_rule( 'review', true );
		if ( ! $issues && ! $reviews ) {
			echo '<p class="perfa11y-empty">' . esc_html__( 'Nothing is ignored.', 'performant-accessibility-checker' ) . '</p>';
			return;
		}
		$everywhere = Findings::ignored_rules();
		NoteLine::prime( array_map( array( IgnoreNotes::class, 'rule_key' ), $everywhere ) );
		if ( $issues ) {
			self::section( 'issue', __( 'Ignored issues', 'performant-accessibility-checker' ), $issues, $everywhere );
		}
		if ( $reviews ) {
			self::section( 'review', __( 'Ignored, needs a person to check', 'performant-accessibility-checker' ), $reviews, $everywhere );
		}
	}

	/**
	 * One section: a heading and a table of lines.
	 *
	 * @param string                                                          $kind       issue or review.
	 * @param string                                                          $heading    The heading.
	 * @param array<int,array{rule:string,impact:int,pages:int,elements:int}> $lines      The lines.
	 * @param string[]|null                                                   $everywhere Rules ignored everywhere in the Ignored view; null on the tab.
	 */
	private static function section( string $kind, string $heading, array $lines, ?array $everywhere ): void {
		echo '<h2>' . esc_html( $heading ) . '</h2>';
		echo '<table class="widefat striped perfa11y-issues" data-kind="' . esc_attr( $kind ) . '"><thead><tr>';
		echo '<th scope="col">' . esc_html__( 'Rule', 'performant-accessibility-checker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'Impact', 'performant-accessibility-checker' ) . '</th>';
		echo '<th scope="col">' . esc_html__( 'WCAG', 'performant-accessibility-checker' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Pages', 'performant-accessibility-checker' ) . '</th>';
		echo '<th scope="col" class="num">' . esc_html__( 'Elements', 'performant-accessibility-checker' ) . '</th>';
		echo '</tr></thead><tbody>';
		foreach ( $lines as $line ) {
			self::line( $line, $everywhere );
		}
		echo '</tbody></table>';
	}

	/**
	 * One line.
	 *
	 * @param array{rule:string,impact:int,pages:int,elements:int} $line       The line.
	 * @param string[]|null                                        $everywhere Rules ignored everywhere in the Ignored view; null on the tab.
	 */
	private static function line( array $line, ?array $everywhere ): void {
		$rule  = $line['rule'];
		$title = Rules::title( $rule );
		echo '<tr data-rule="' . esc_attr( $rule ) . '"><td class="perfa11y-rule"><strong>' . esc_html( $title ) . '</strong>';
		$cause = Rules::cause( $rule );
		if ( null !== $cause ) {
			echo '<p class="perfa11y-cause">' . esc_html( $cause ) . '</p>';
		}
		$fix = Rules::fix( $rule );
		if ( null !== $fix ) {
			echo '<p class="perfa11y-fix"><strong>' . esc_html__( 'How to fix:', 'performant-accessibility-checker' ) . '</strong> ' . esc_html( $fix ) . '</p>';
		}
		echo '<p class="perfa11y-line-actions">' . self::actions( $line, $title, $everywhere ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		if ( null !== $everywhere && in_array( $rule, $everywhere, true ) ) {
			$key = IgnoreNotes::rule_key( $rule );
			echo '<p class="perfa11y-note-line">' . trim( NoteLine::line( $key ) . ' ' . NoteLine::button( $key, array( 'rule' => $rule ), $title ) ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		}
		echo '</td>';
		echo '<td>' . esc_html( Rules::impact_label( $line['impact'] ) ) . '</td>';
		echo '<td>' . esc_html( Rules::wcag_label( $rule ) ) . '</td>';
		echo '<td class="num">' . esc_html( number_format_i18n( $line['pages'] ) ) . '</td>';
		echo '<td class="num">' . esc_html( number_format_i18n( $line['elements'] ) ) . '</td></tr>';
	}

	/**
	 * The links and the button under a line, escaped.
	 *
	 * @param array{rule:string,impact:int,pages:int,elements:int} $line       The line.
	 * @param string                                               $title      The rule's title.
	 * @param string[]|null                                        $everywhere Rules ignored everywhere in the Ignored view; null on the tab.
	 */
	private static function actions( array $line, string $title, ?array $everywhere ): string {
		$rule  = $line['rule'];
		$parts = array();
		foreach ( Rules::links( $rule ) as $link ) {
			$parts[] = '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link['label'] ) . '</a>';
		}
		if ( null !== $everywhere && ! in_array( $rule, $everywhere, true ) ) {
			/* translators: %s: the number of pages. */
			$parts[] = esc_html( sprintf( __( 'Ignored on %s pages', 'performant-accessibility-checker' ), number_format_i18n( $line['pages'] ) ) );
		}
		$pages   = array(
			'tab'  => 'pages',
			'rule' => $rule,
		);
		$parts[] = '<a href="' . esc_url( self::url( $pages ) ) . '">' . esc_html__( 'View pages', 'performant-accessibility-checker' ) . '</a>';
		if ( null === $everywhere && Rules::has( $rule ) ) {
			$parts[] = self::button( $rule, true, __( 'Ignore everywhere', 'performant-accessibility-checker' ), $title );
		} elseif ( null !== $everywhere && in_array( $rule, $everywhere, true ) ) {
			$parts[] = self::button( $rule, false, __( 'Stop ignoring', 'performant-accessibility-checker' ), $title );
		}
		return implode( ' | ', $parts );
	}

	/**
	 * A button for POST /rules/ignore; its accessible name carries the rule's title.
	 *
	 * @param string $rule  Rule id.
	 * @param bool   $on    Ignore, or stop.
	 * @param string $label Visible text.
	 * @param string $title The rule's title.
	 */
	private static function button( string $rule, bool $on, string $label, string $title ): string {
		return '<button type="button" class="button button-small perfa11y-ignore-rule" data-rule="' . esc_attr( $rule ) . '" data-on="' . ( $on ? '1' : '0' ) . '">'
			. esc_html( $label ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button>';
	}

	/**
	 * The current view argument.
	 */
	private static function view(): string {
		return isset( $_GET['view'] ) && is_scalar( $_GET['view'] ) ? sanitize_key( wp_unslash( (string) $_GET['view'] ) ) : '';
	}

	/**
	 * An address on our screen.
	 *
	 * @param array<string,string> $args Query arguments besides the page; the tab defaults to issues.
	 */
	private static function url( array $args ): string {
		$base = array(
			'page' => Screen::SLUG,
			'tab'  => 'issues',
		);
		return add_query_arg( array_merge( $base, $args ), admin_url( 'tools.php' ) );
	}
}
