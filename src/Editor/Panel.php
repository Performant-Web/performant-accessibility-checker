<?php
/**
 * The editor panel's gate and settings: who sees it, what is loaded (SPEC §8b F9, §9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Editor;

use Performant\AccessibilityChecker\Admin\Screen;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Rest;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Status;
use WP_Post;

/**
 * The classic editor's box and the block editor's panel script. Nothing is hooked on save: the classic save reloads the screen, which fetches again.
 */
final class Panel {

	public const BOX = 'perfa11y-editor';

	/**
	 * Hook the admin actions.
	 */
	public static function init(): void {
		add_action( 'add_meta_boxes', array( self::class, 'add_box' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
		add_action( 'enqueue_block_editor_assets', array( self::class, 'enqueue_block_editor' ) );
	}

	/**
	 * The post this screen edits when the current user may see the panel, else null.
	 *
	 * @param WP_Post|null $post The post being edited.
	 */
	private static function target( ?WP_Post $post ): ?WP_Post {
		if ( ! $post || $post->ID <= 0 || 'attachment' === $post->post_type ) {
			return null;
		}
		if ( ! in_array( $post->post_type, Inventory::post_types(), true ) ) {
			return null;
		}
		if ( ! current_user_can( Rest::capability() ) || ! current_user_can( 'edit_post', $post->ID ) ) {
			return null;
		}
		return $post;
	}

	/**
	 * Add the box; the block editor shows it only as a back-compat box, which the sidebar panel replaces.
	 *
	 * @param string       $post_type The post type.
	 * @param WP_Post|null $post      The post.
	 */
	public static function add_box( $post_type, $post = null ): void {
		if ( ! self::target( $post instanceof WP_Post ? $post : null ) ) {
			return;
		}
		add_meta_box(
			self::BOX,
			__( 'Accessibility Checker', 'performant-accessibility-checker' ),
			array( self::class, 'render' ),
			$post_type,
			'normal',
			'default',
			array( '__back_compat_meta_box' => true )
		);
	}

	/**
	 * The empty container the script fills.
	 *
	 * @param WP_Post $post The post.
	 */
	public static function render( $post ): void {
		printf( '<div data-perfa11y-editor="%d"></div>', (int) $post->ID );
	}

	/**
	 * The scripts, on the classic edit screens of a post the user may see the panel for.
	 *
	 * @param string $suffix The screen's hook suffix.
	 */
	public static function enqueue( string $suffix ): void {
		if ( ! in_array( $suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$post = self::target( get_post() );
		if ( ! $post || use_block_editor_for_post( $post ) ) {
			return;
		}
		wp_enqueue_script( 'perfa11y-editor-classic', plugins_url( 'assets/editor-classic.js', PERFA11Y_FILE ), array( 'perfa11y-editor-scan', 'wp-i18n' ), PERFA11Y_VERSION, true );
		wp_set_script_translations( 'perfa11y-editor-classic', 'performant-accessibility-checker' );
		self::enqueue_scan( $post );
	}

	/**
	 * The block editor's sidebar panel script, for a post the user may see the panel for.
	 */
	public static function enqueue_block_editor(): void {
		$post = self::target( get_post() );
		if ( ! $post ) {
			return;
		}
		$deps = array( 'perfa11y-editor-scan', 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-api-fetch', 'wp-i18n' );
		wp_enqueue_script( 'perfa11y-editor', plugins_url( 'assets/editor.js', PERFA11Y_FILE ), $deps, PERFA11Y_VERSION, true );
		wp_set_script_translations( 'perfa11y-editor', 'performant-accessibility-checker' );
		self::enqueue_scan( $post );
	}

	/**
	 * The single-page scan and the settings both editors share.
	 *
	 * @param WP_Post $post The post.
	 */
	private static function enqueue_scan( WP_Post $post ): void {
		wp_enqueue_script( 'perfa11y-editor-scan', plugins_url( 'assets/editor-scan.js', PERFA11Y_FILE ), array( 'wp-api-fetch', 'wp-i18n' ), PERFA11Y_VERSION, true );
		wp_set_script_translations( 'perfa11y-editor-scan', 'performant-accessibility-checker' );
		wp_add_inline_script( 'perfa11y-editor-scan', 'window.perfa11yEditor = ' . wp_json_encode( self::settings( $post ) ) . ';', 'before' );
	}

	/**
	 * What the scripts need.
	 *
	 * @param WP_Post $post The post.
	 * @return array<string,mixed>
	 */
	public static function settings( WP_Post $post ): array {
		$state = State::get();
		$last  = is_array( $state['last'] ?? null ) ? $state['last'] : array();
		$parts = wp_parse_url( home_url() );
		$port  = isset( $parts['port'] ) ? ':' . $parts['port'] : '';
		return array(
			'root'       => esc_url_raw( rest_url( Rest::NAMESPACE_ ) ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'postId'     => (int) $post->ID,
			'width'      => State::width( State::running( $state ) ? $state : $last ),
			'running'    => State::running( $state ),
			'timeout'    => Screen::frame_timeout(),
			'homeOrigin' => ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . $port,
			'limits'     => Status::limits(),
		);
	}
}
