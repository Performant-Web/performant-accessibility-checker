<?php
/**
 * Tools → Accessibility Checker: the shell, the status header and the tabs (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Rest;
use Performant\AccessibilityChecker\Status;

/**
 * One screen, rendered by the server. Only the Pages tab exists so far.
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
	 * Our stylesheet, on our screen only.
	 *
	 * @param string $suffix The current screen's hook suffix.
	 */
	public static function enqueue( string $suffix ): void {
		if ( $suffix === self::$hook ) {
			wp_enqueue_style( 'perfa11y-admin', plugins_url( 'assets/admin.css', PERFA11Y_FILE ), array(), PERFA11Y_VERSION );
		}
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
			self::tabs();
			self::pages_tab();
		}
		echo '</div>';
	}

	/**
	 * The status header.
	 */
	private static function header(): void {
		$line = Status::line();
		if ( ! $line ) {
			return;
		}
		$class = array(
			'red'   => 'notice-error',
			'amber' => 'notice-warning',
			'grey'  => 'perfa11y-grey',
		)[ $line['colour'] ];
		echo '<div class="notice inline ' . esc_attr( $class ) . '"><p>' . esc_html( $line['text'] ) . '</p>';
		if ( $line['fix'] ) {
			echo '<p>' . esc_html( $line['fix'] ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * The tab bar: Pages only, until the other tabs land.
	 */
	private static function tabs(): void {
		$args = array(
			'page' => self::SLUG,
			'tab'  => 'pages',
		);
		$url  = add_query_arg( $args, admin_url( 'tools.php' ) );
		echo '<nav class="nav-tab-wrapper"><a href="' . esc_url( $url ) . '" class="nav-tab nav-tab-active" aria-current="page">' . esc_html__( 'Pages', 'performant-accessibility-checker' ) . '</a></nav>';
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
