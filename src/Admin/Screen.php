<?php
/**
 * Tools → Accessibility Checker: the shell, the status header and the tabs (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Rest;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Status;

/**
 * One screen, rendered by the server: the Issues tab (the default) and the Pages tab so far.
 */
final class Screen {

	public const SLUG = 'performant-accessibility-checker';

	/**
	 * The hook suffix WordPress gave the screen.
	 *
	 * @var string
	 */
	private static string $hook = '';

	/**
	 * Hook the menu.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		MediaColumns::init();
	}

	/**
	 * Add the one submenu under Tools.
	 */
	public static function add_menu(): void {
		$hook = add_management_page(
			__( 'Accessibility Checker', 'performant-accessibility-checker' ),
			__( 'Accessibility Checker', 'performant-accessibility-checker' ),
			Rest::capability(),
			self::SLUG,
			array( self::class, 'render' )
		);
		if ( $hook ) {
			self::$hook = $hook;
			add_action( 'load-' . $hook, array( self::class, 'on_load' ) );
			add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		}
	}

	/**
	 * Create the tables for a site that predates network activation; retried on each visit (SPEC §11).
	 */
	public static function on_load(): void {
		Lifecycle::ensure_tables();
	}

	/**
	 * Our stylesheet and scripts, on our screen only.
	 *
	 * @param string $suffix The current screen's hook suffix.
	 */
	public static function enqueue( string $suffix ): void {
		if ( $suffix === self::$hook ) {
			wp_enqueue_style( 'perfa11y-admin', plugins_url( 'assets/admin.css', PERFA11Y_FILE ), array(), PERFA11Y_VERSION );
			wp_enqueue_script( 'perfa11y-admin', plugins_url( 'assets/admin.js', PERFA11Y_FILE ), array( 'wp-api-fetch' ), PERFA11Y_VERSION, true );
			wp_enqueue_script( 'perfa11y-admin-scan', plugins_url( 'assets/admin-scan.js', PERFA11Y_FILE ), array( 'perfa11y-admin' ), PERFA11Y_VERSION, true );
			wp_enqueue_script( 'perfa11y-admin-tabs', plugins_url( 'assets/admin-tabs.js', PERFA11Y_FILE ), array( 'perfa11y-admin' ), PERFA11Y_VERSION, true );
			wp_enqueue_script( 'perfa11y-admin-show', plugins_url( 'assets/admin-show.js', PERFA11Y_FILE ), array( 'perfa11y-admin' ), PERFA11Y_VERSION, true );
			wp_add_inline_script( 'perfa11y-admin', 'window.perfa11yScan = ' . wp_json_encode( self::settings() ) . ';', 'before' );
		}
	}

	/**
	 * The frame timeout in milliseconds, held to 1,000 to 90,000.
	 */
	public static function frame_timeout(): int {
		/**
		 * Filters how long one page may take in the scan frame, in milliseconds.
		 *
		 * @param int $timeout Default 45000.
		 */
		return max( 1000, min( 90000, (int) apply_filters( 'perfa11y_frame_timeout', 45000 ) ) );
	}

	/**
	 * What the script needs: the routes, the origin, the timeout, the state and its sentences.
	 *
	 * @return array<string,mixed>
	 */
	private static function settings(): array {
		$state = State::get();
		$parts = wp_parse_url( home_url() );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return array(
			'namespace'  => Rest::NAMESPACE_,
			'origin'     => ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . $port,
			'timeout'    => self::frame_timeout(),
			'retryDelay' => 5000,
			'user'       => get_current_user_id(),
			'state'      => array(
				'running' => State::running( $state ),
				'stopped' => State::stopped( $state ),
				'mine'    => get_current_user_id() === (int) ( $state['holder'] ?? 0 ),
				'phase'   => $state['phase'] ?? 'none',
			),
			'text'       => array(
				/* translators: {1}: the error. */
				'lost'      => __( 'The scan lost contact with the site: {1}.', 'performant-accessibility-checker' ),
				'session'   => __( 'Your session has ended. Reload this page to continue the scan.', 'performant-accessibility-checker' ),
				'ended'     => __( 'Your session has ended. Reload this page to continue.', 'performant-accessibility-checker' ),
				/* translators: {1}: a page address. */
				'store'     => __( 'The scan could not store a result for {1}.', 'performant-accessibility-checker' ),
				'nothing'   => __( 'Nothing has changed since the last scan.', 'performant-accessibility-checker' ),
				/* translators: {1}: pages read so far. */
				'listing'   => __( 'Listing pages: {1} read', 'performant-accessibility-checker' ),
				/* translators: {1}: pages done, {2}: pages in the scan. */
				'progress'  => __( '{1} of {2} pages', 'performant-accessibility-checker' ),
				/* translators: {1}: pages read so far. */
				'read'      => __( '{1} read', 'performant-accessibility-checker' ),
				'saved'     => __( 'Saved.', 'performant-accessibility-checker' ),
				'undo'      => __( 'Undo', 'performant-accessibility-checker' ),
				/* translators: {1}: a file name. */
				'undone'    => __( 'Alt text removed for {1}.', 'performant-accessibility-checker' ),
				/* translators: {1}: a file name. */
				'savedFor'  => __( 'Saved alt text for {1}.', 'performant-accessibility-checker' ),
				/* translators: {1}: a number of images. */
				'marked'    => __( 'Updated {1} images.', 'performant-accessibility-checker' ),
				/* translators: {1}: file names. */
				'skipped'   => __( 'Not changed: {1}.', 'performant-accessibility-checker' ),
				'ticked'    => __( 'Tick at least one image first.', 'performant-accessibility-checker' ),
				'fixError'  => __( 'The fix was not changed: {1}', 'performant-accessibility-checker' ),
				'keepError' => __( 'The setting was not saved: {1}', 'performant-accessibility-checker' ),
				'copied'    => __( 'Copied.', 'performant-accessibility-checker' ),
				'copyKeys'  => __( 'Press Ctrl+C (Cmd+C on a Mac) to copy.', 'performant-accessibility-checker' ),
				'note'      => __( 'Note', 'performant-accessibility-checker' ),
				'saveNote'  => __( 'Save note', 'performant-accessibility-checker' ),
				'cancel'    => __( 'Cancel', 'performant-accessibility-checker' ),
				'showBusy'  => __( 'A scan is running', 'performant-accessibility-checker' ),
				'showGone'  => __( 'This page is no longer in the list.', 'performant-accessibility-checker' ),
				'showFail'  => __( 'This page could not be shown here. Use Open page instead.', 'performant-accessibility-checker' ),
				/* translators: {1}: samples outlined, {2}: samples in the findings. */
				'outlined'  => __( 'Outlined {1} of {2} samples.', 'performant-accessibility-checker' ),
				'notFound'  => __( 'Not found on the page now', 'performant-accessibility-checker' ),
				'close'     => __( 'Close', 'performant-accessibility-checker' ),
				'altError'  => __( 'The change was not saved: {1}', 'performant-accessibility-checker' ),
			),
		);
	}

	/**
	 * The buttons row (SPEC F7).
	 */
	private static function buttons(): void {
		$state   = State::get();
		$running = State::running( $state );
		echo '<p class="perfa11y-actions">';
		echo '<button type="button" class="button button-primary" data-perfa11y="scan-all"' . disabled( $running, true, false ) . '>' . esc_html__( 'Scan site', 'performant-accessibility-checker' ) . '</button> ';
		if ( ! empty( $state['last']['finished'] ) ) {
			echo '<button type="button" class="button" data-perfa11y="scan-changed"' . disabled( $running, true, false ) . '>' . esc_html__( 'Scan changed pages', 'performant-accessibility-checker' ) . '</button> ';
		}
		echo '<span class="perfa11y-progress" data-perfa11y="progress" role="status">' . esc_html( self::progress( $state ) ) . '</span> ';
		if ( ! State::stopped( $state ) ) { // A stopped scan has Resume and Cancel in the header.
			echo '<button type="button" class="button" data-perfa11y="cancel"' . ( $running ? '' : ' hidden' ) . '>' . esc_html__( 'Cancel', 'performant-accessibility-checker' ) . '</button> ';
			echo '<button type="button" class="button" data-perfa11y="resume" hidden>' . esc_html__( 'Resume', 'performant-accessibility-checker' ) . '</button>';
		}
		echo '</p>';
		self::width_choice( $state, $running );
		echo '<p class="perfa11y-notice" data-perfa11y="notice" role="alert"></p>';
	}

	/**
	 * The width choice (SPEC F11): the running scan's width, else the last scan's, else Desktop.
	 *
	 * @param array<string,mixed> $state   The state.
	 * @param bool                $running Whether a scan is running.
	 */
	private static function width_choice( array $state, bool $running ): void {
		$width   = State::width( $running ? $state : (array) ( $state['last'] ?? array() ) );
		$choices = array(
			1280 => __( 'Desktop (1,280 px)', 'performant-accessibility-checker' ),
			390  => __( 'Phone (390 px)', 'performant-accessibility-checker' ),
		);
		echo '<fieldset class="perfa11y-width"><legend>' . esc_html__( 'Width', 'performant-accessibility-checker' ) . '</legend>';
		foreach ( $choices as $value => $label ) {
			echo '<label><input type="radio" name="perfa11y-width" data-perfa11y="scan-width" value="' . (int) $value . '"' . checked( $width, $value, false ) . disabled( $running, true, false ) . '> ' . esc_html( $label ) . '</label> ';
		}
		echo '</fieldset>';
	}

	/**
	 * The progress sentence for a scan that is running.
	 *
	 * @param array<string,mixed> $state The state.
	 */
	private static function progress( array $state ): string {
		if ( ! State::running( $state ) ) {
			return '';
		}
		if ( 'inventory' === $state['phase'] ) {
			/* translators: %d: pages read so far. */
			return sprintf( __( 'Listing pages: %d read', 'performant-accessibility-checker' ), (int) $state['inventory_done'] );
		}
		/* translators: 1: pages done, 2: pages in the scan. */
		return sprintf( __( '%1$d of %2$d pages', 'performant-accessibility-checker' ), (int) $state['done'], (int) $state['total'] );
	}

	/**
	 * The screen.
	 */
	public static function render(): void {
		if ( ! current_user_can( Rest::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'performant-accessibility-checker' ), '', array( 'response' => 403 ) );
		}
		echo '<div class="wrap perfa11y"><h1>' . esc_html__( 'Accessibility Checker', 'performant-accessibility-checker' ) . '</h1>';
		self::header();
		echo '<p class="perfa11y-limits">' . esc_html( Status::limits() ) . '</p>';
		if ( ! ( is_multisite() && get_site_option( Lifecycle::CLEANED_OPTION ) ) ) {
			self::buttons();
			$tab = self::tab();
			self::tabs( $tab );
			if ( 'pages' === $tab && PageView::requested() ) {
				PageView::render();
			} elseif ( 'pages' === $tab ) {
				self::pages_tab();
			} elseif ( 'alt' === $tab ) {
				( new AltTextTab() )->render_tab();
			} elseif ( 'fixes' === $tab ) {
				FixesTab::render();
			} else {
				IssuesTab::render();
			}
			Foot::render();
		}
		echo '</div>';
	}

	/**
	 * The status header.
	 */
	private static function header(): void {
		$line  = Status::line();
		$class = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'grey'  => 'perfa11y-grey',
			'green' => 'notice-success',
		)[ $line['colour'] ];
		$text  = esc_html( $line['text'] );
		if ( isset( $line['figures'], $line['phase'] ) ) {
			$span = '<span data-perfa11y-progress data-phase="' . esc_attr( $line['phase'] ) . '">' . esc_html( $line['figures'] ) . '</span>';
			$text = str_replace( esc_html( $line['figures'] ), $span, $text );
		}
		echo '<div class="notice inline ' . esc_attr( $class ) . '"><p>' . $text . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped above.
		if ( ! empty( $line['stopped'] ) ) {
			echo '<p><button type="button" class="button button-primary" data-perfa11y="resume">' . esc_html__( 'Resume', 'performant-accessibility-checker' ) . '</button> <button type="button" class="button" data-perfa11y="cancel">' . esc_html__( 'Cancel', 'performant-accessibility-checker' ) . '</button></p>';
		}
		if ( $line['fix'] ) {
			echo '<p>' . esc_html( $line['fix'] ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The tab asked for; Issues by default.
	 */
	private static function tab(): string {
		$tab = isset( $_GET['tab'] ) && is_scalar( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- Reading which tab to show.
		return in_array( $tab, array( 'pages', 'alt', 'fixes' ), true ) ? $tab : 'issues';
	}

	/**
	 * The tab bar.
	 *
	 * @param string $current The tab shown.
	 */
	private static function tabs( string $current ): void {
		$tabs = array(
			'issues' => __( 'Issues', 'performant-accessibility-checker' ),
			'pages'  => __( 'Pages', 'performant-accessibility-checker' ),
			'alt'    => __( 'Alt text', 'performant-accessibility-checker' ),
			'fixes'  => __( 'Fixes', 'performant-accessibility-checker' ),
		);
		echo '<nav class="nav-tab-wrapper">';
		foreach ( $tabs as $tab => $label ) {
			$args = array(
				'page' => self::SLUG,
				'tab'  => $tab,
			);
			$url  = add_query_arg( $args, admin_url( 'tools.php' ) );
			$here = $tab === $current;
			echo '<a href="' . esc_url( $url ) . '" class="nav-tab' . ( $here ? ' nav-tab-active" aria-current="page' : '' ) . '">' . esc_html( $label ) . '</a>';
		}
		echo '</nav>';
	}

	/**
	 * The Pages tab.
	 */
	private static function pages_tab(): void {
		$table = new PagesTable();
		$table->prepare_items();
		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::SLUG ) . '"><input type="hidden" name="tab" value="pages">';
		$table->search_box( __( 'Search addresses', 'performant-accessibility-checker' ), 'perfa11y-search' );
		$table->display();
		echo '</form>';
	}
}
