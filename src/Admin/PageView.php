<?php
/**
 * The page view: one page's findings, samples as text, and ignoring on that page (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\IgnoreNotes;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Rules;
use Performant\AccessibilityChecker\Scan\State;

// phpcs:disable WordPress.Security.NonceVerification

/**
 * Rendered by the server; the buttons are handled by assets/admin.js, which reloads the view after an action.
 */
final class PageView {

	private const MAX_SAMPLES = 5;

	/**
	 * Whether the request asks for the page view.
	 */
	public static function requested(): bool {
		return isset( $_GET['view'] ) && is_scalar( $_GET['view'] ) && 'page' === sanitize_key( wp_unslash( (string) $_GET['view'] ) );
	}

	/**
	 * The view for the page in the `id` argument.
	 */
	public static function render(): void {
		$id = isset( $_GET['id'] ) && is_scalar( $_GET['id'] ) ? absint( wp_unslash( (string) $_GET['id'] ) ) : 0;
		echo '<p><a href="' . esc_url( self::back_url() ) . '">' . esc_html__( '← Back to pages', 'performant-accessibility-checker' ) . '</a></p>';
		$page = $id ? Pages::find( $id ) : null;
		if ( ! $page ) {
			echo '<p class="perfa11y-empty">' . esc_html__( 'This page is no longer in the list.', 'performant-accessibility-checker' ) . '</p>';
			return;
		}
		self::header( $page );
		if ( 'ok' !== $page['scan_status'] ) {
			self::not_ok( $page );
			return;
		}
		$findings = Findings::for_page( $id );
		$counted  = array_filter( $findings, static fn( array $f ): bool => ! $f['ignored'] );
		$ignored  = array_filter( $findings, static fn( array $f ): bool => $f['ignored'] );
		if ( $counted ) {
			self::show_button( $page, $counted );
			self::list_findings( $counted, array() );
		} else {
			echo '<p class="perfa11y-empty">' . esc_html__( 'The automated checks found nothing on this page.', 'performant-accessibility-checker' ) . '</p>';
		}
		if ( $ignored ) {
			/* translators: %s: the number of ignored findings. */
			$label      = sprintf( __( 'Ignored (%s)', 'performant-accessibility-checker' ), number_format_i18n( count( $ignored ) ) );
			$everywhere = Findings::ignored_rules();
			NoteLine::prime( array_map( static fn( array $f ): string => self::note_key( $f, $everywhere ), $ignored ) );
			echo '<details class="perfa11y-ignored"><summary>' . esc_html( $label ) . '</summary>';
			self::list_findings( $ignored, $everywhere );
			echo '</details>';
		}
	}

	/**
	 * "Show on page" and its panel (SPEC F4, v0.3): only when a counted finding has samples to outline.
	 *
	 * @param array<string,mixed>            $page    The row.
	 * @param array<int,array<string,mixed>> $counted The findings that are not ignored.
	 */
	private static function show_button( array $page, array $counted ): void {
		$has = false;
		foreach ( $counted as $finding ) {
			$has = $has || ! empty( $finding['samples'] );
		}
		if ( ! $has ) {
			return;
		}
		$running = State::running();
		$label   = $running ? __( 'A scan is running', 'performant-accessibility-checker' ) : __( 'Show on page', 'performant-accessibility-checker' );
		echo '<p><button type="button" class="button perfa11y-show-button" data-perfa11y="show-page" data-id="' . esc_attr( (string) $page['id'] ) . '" data-width="' . esc_attr( (string) (int) ( $page['scan_width'] ?? 1280 ) ) . '"' . disabled( $running, true, false ) . '>' . esc_html( $label ) . '</button></p>';
		echo '<div class="perfa11y-show" data-perfa11y="show-panel" hidden></div>';
	}

	/**
	 * The way back.
	 */
	private static function back_url(): string {
		return add_query_arg(
			array(
				'page' => Screen::SLUG,
				'tab'  => 'pages',
			),
			admin_url( 'tools.php' )
		);
	}

	/**
	 * Title, address, the F3 label and the scan time.
	 *
	 * @param array<string,mixed> $page The row.
	 */
	private static function header( array $page ): void {
		$title = $page['is_home'] ? __( 'Home page', 'performant-accessibility-checker' ) : '';
		if ( '' === $title ) {
			$title = PagesTable::row_title( $page );
			if ( '' !== $title && 'author' === $page['object_type'] ) {
				/* translators: %s: the author's display name. */
				$title = sprintf( __( 'Author archive: %s', 'performant-accessibility-checker' ), $title );
			}
		}
		$labels  = PageStatus::labels();
		$scanned = '—';
		if ( ! empty( $page['scanned'] ) ) {
			$scanned = (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $page['scanned'] . ' UTC' ) );
		}
		echo '<h2>' . esc_html( '' !== $title ? $title : $page['url'] ) . '</h2>';
		echo '<p><a href="' . esc_url( $page['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $page['url'] ) . '</a></p>';
		echo '<p class="perfa11y-page-status">' . esc_html( $labels[ $page['scan_status'] ] ?? $page['scan_status'] ) . ' · '
			/* translators: %s: the date and time of the last scan. */
			. esc_html( sprintf( __( 'Scanned: %s', 'performant-accessibility-checker' ), $scanned ) ) . '</p>';
		if ( 'new' !== $page['scan_status'] ) {
			/* translators: %s: the frame width in pixels, such as 390. */
			echo '<p class="perfa11y-page-width">' . esc_html( sprintf( __( 'Scanned at %s pixels wide.', 'performant-accessibility-checker' ), number_format_i18n( (int) ( $page['scan_width'] ?? 1280 ) ) ) ) . '</p>';
		}
	}

	/**
	 * A page that was not read: the reason and the fix, no findings (SPEC must-never 7).
	 *
	 * @param array<string,mixed> $page The row.
	 */
	private static function not_ok( array $page ): void {
		$status = (string) $page['scan_status'];
		if ( 'new' === $status ) {
			echo '<p class="perfa11y-empty">' . esc_html__( 'Not scanned', 'performant-accessibility-checker' ) . '</p>';
			return;
		}
		$detail = PageStatus::reason( $page );
		if ( '' !== $detail ) {
			echo '<p class="perfa11y-reason">' . esc_html( $detail ) . '</p>';
		}
		$fix = PageStatus::fix( $status );
		if ( '' !== $fix ) {
			echo '<p class="perfa11y-fix"><strong>' . esc_html__( 'How to fix:', 'performant-accessibility-checker' ) . '</strong> ' . esc_html( $fix ) . '</p>';
		}
	}

	/**
	 * The findings, one block each.
	 *
	 * @param array<int,array<string,mixed>> $findings   The findings in order.
	 * @param string[]                       $everywhere Rules ignored everywhere, for the ignored section; empty otherwise.
	 */
	private static function list_findings( array $findings, array $everywhere ): void {
		foreach ( $findings as $finding ) {
			self::finding( $finding, $everywhere );
		}
	}

	/**
	 * One finding.
	 *
	 * @param array<string,mixed> $finding    The finding.
	 * @param string[]            $everywhere Rules ignored everywhere.
	 */
	private static function finding( array $finding, array $everywhere ): void {
		$rule  = (string) $finding['rule'];
		$title = Rules::title( $rule );
		echo '<section class="perfa11y-finding" data-rule="' . esc_attr( $rule ) . '" data-kind="' . esc_attr( (string) $finding['kind'] ) . '">';
		echo '<h3>' . esc_html( $title ) . '</h3>';
		if ( 'review' === $finding['kind'] ) {
			echo '<p><strong>' . esc_html__( 'Needs a person to check', 'performant-accessibility-checker' ) . '</strong></p>';
		}
		$count = (int) $finding['elements'];
		/* translators: %s: the number of elements. */
		$elements = sprintf( _n( '%s element', '%s elements', $count, 'performant-accessibility-checker' ), number_format_i18n( $count ) );
		echo '<p>' . esc_html( Rules::impact_label( (int) $finding['impact'] ) . ' · ' . Rules::wcag_label( $rule ) . ' · ' . $elements ) . '</p>';
		foreach ( array_slice( $finding['samples'], 0, self::MAX_SAMPLES ) as $sample ) {
			// Always text: the page's own HTML is never rendered here (SPEC §13).
			echo '<div class="perfa11y-sample" data-perfa11y-target="' . esc_attr( (string) ( $sample['target'] ?? '' ) ) . '"><code>' . esc_html( (string) ( $sample['target'] ?? '' ) ) . '</code>'
				. '<pre><code>' . esc_html( (string) ( $sample['html'] ?? '' ) ) . '</code></pre>'
				. '<p>' . esc_html( (string) ( $sample['summary'] ?? '' ) ) . '</p></div>';
		}
		$cause = Rules::cause( $rule );
		if ( null !== $cause ) {
			echo '<p class="perfa11y-cause">' . esc_html( $cause ) . '</p>';
		}
		$fix = Rules::fix( $rule );
		if ( null !== $fix ) {
			echo '<p class="perfa11y-fix"><strong>' . esc_html__( 'How to fix:', 'performant-accessibility-checker' ) . '</strong> ' . esc_html( $fix ) . '</p>';
		}
		$parts = array();
		foreach ( Rules::links( $rule ) as $link ) {
			$parts[] = '<a href="' . esc_url( $link['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $link['label'] ) . '</a>';
		}
		$parts[] = self::action( $finding, $title, $everywhere );
		echo '<p class="perfa11y-line-actions">' . implode( ' | ', $parts ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		if ( $finding['ignored'] ) {
			echo self::note( $finding, $title, $everywhere ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Built from escaped parts.
		}
		echo '</section>';
	}

	/**
	 * The note's key: the rule's when it is ignored everywhere, else the finding's.
	 *
	 * @param array<string,mixed> $finding    The finding.
	 * @param string[]            $everywhere Rules ignored everywhere.
	 */
	private static function note_key( array $finding, array $everywhere ): string {
		if ( in_array( $finding['rule'], $everywhere, true ) ) {
			return IgnoreNotes::rule_key( (string) $finding['rule'] );
		}
		return IgnoreNotes::finding_key( (int) $finding['page_id'], (string) $finding['rule'], (string) $finding['kind'] );
	}

	/**
	 * The note line of an ignored finding and, unless its rule is ignored everywhere, the button. Escaped.
	 *
	 * @param array<string,mixed> $finding    The finding.
	 * @param string              $title      The rule's title.
	 * @param string[]            $everywhere Rules ignored everywhere.
	 */
	private static function note( array $finding, string $title, array $everywhere ): string {
		$key  = self::note_key( $finding, $everywhere );
		$line = NoteLine::line( $key );
		if ( ! in_array( $finding['rule'], $everywhere, true ) ) {
			$line .= ' ' . NoteLine::button( $key, array( 'id' => (int) $finding['id'] ), $title );
		}
		return '' === trim( $line ) ? '' : '<p class="perfa11y-note-line">' . trim( $line ) . '</p>';
	}

	/**
	 * The button or note after the links, escaped.
	 *
	 * @param array<string,mixed> $finding    The finding.
	 * @param string              $title      The rule's title.
	 * @param string[]            $everywhere Rules ignored everywhere.
	 */
	private static function action( array $finding, string $title, array $everywhere ): string {
		if ( $finding['ignored'] && in_array( $finding['rule'], $everywhere, true ) ) {
			return esc_html__( 'Ignored everywhere', 'performant-accessibility-checker' );
		}
		$on    = ! $finding['ignored'];
		$label = $on ? __( 'Ignore on this page', 'performant-accessibility-checker' ) : __( 'Stop ignoring', 'performant-accessibility-checker' );
		return '<button type="button" class="button button-small perfa11y-ignore-finding" data-id="' . esc_attr( (string) $finding['id'] ) . '" data-on="' . ( $on ? '1' : '0' ) . '">'
			. esc_html( $label ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button>';
	}
}
