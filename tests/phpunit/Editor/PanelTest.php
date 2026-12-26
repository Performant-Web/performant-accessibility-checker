<?php
/**
 * The editor panel's gate and settings (SPEC F9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Editor;

use Performant\AccessibilityChecker\Editor\Panel;
use Performant\AccessibilityChecker\Scan\State;
use WP_UnitTestCase;

/**
 * Covers Editor\Panel.
 */
class PanelTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		add_filter( 'use_block_editor_for_post', '__return_false' );
		remove_action( 'add_meta_boxes', array( Panel::class, 'add_box' ), 10 );
		add_action( 'add_meta_boxes', array( Panel::class, 'add_box' ), 10, 2 );
		delete_option( 'perfa11y_state' );
		wp_dequeue_script( 'perfa11y-editor-classic' );
		wp_dequeue_script( 'perfa11y-editor-scan' );
		wp_deregister_script( 'perfa11y-editor-classic' );
		wp_deregister_script( 'perfa11y-editor-scan' );
		$GLOBALS['wp_meta_boxes'] = array(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	}

	public function tear_down() {
		unset( $GLOBALS['post'], $GLOBALS['wp_meta_boxes'] );
		parent::tear_down();
	}

	private function open( int $post_id, string $suffix = 'post.php' ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['post'] = get_post( $post_id );
		do_action( 'add_meta_boxes', $GLOBALS['post']->post_type, $GLOBALS['post'] );
		Panel::enqueue( $suffix );
	}

	private function has_box( string $type ): bool {
		return isset( $GLOBALS['wp_meta_boxes'][ $type ]['normal']['default']['perfa11y-editor'] );
	}

	public function test_administrator_gets_box_and_scripts(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->open( self::factory()->post->create() );
		$this->assertTrue( $this->has_box( 'post' ) );
		$this->assertTrue( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfa11y-editor-scan', 'enqueued' ) );
	}

	public function test_user_without_the_screen_capability_gets_nothing(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->open( self::factory()->post->create( array( 'post_author' => $author ) ) );
		$this->assertFalse( $this->has_box( 'post' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-scan', 'enqueued' ) );
	}

	public function test_post_type_outside_the_list_gets_nothing(): void {
		register_post_type( 'perfa11y_other', array( 'public' => true ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		add_filter( 'perfa11y_post_types', static fn( $types ) => array_values( array_diff( $types, array( 'perfa11y_other' ) ) ) );
		$this->open( self::factory()->post->create( array( 'post_type' => 'perfa11y_other' ) ) );
		$this->assertFalse( $this->has_box( 'perfa11y_other' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		unregister_post_type( 'perfa11y_other' );
	}

	public function test_other_screens_enqueue_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->open( self::factory()->post->create(), 'edit.php' );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
	}

	public function test_block_editor_enqueues_no_classic_script(): void {
		remove_filter( 'use_block_editor_for_post', '__return_false' );
		add_filter( 'use_block_editor_for_post', '__return_true' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->open( self::factory()->post->create() );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		remove_filter( 'use_block_editor_for_post', '__return_true' );
	}

	private function open_block_editor( int $post_id ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride
		$GLOBALS['post'] = get_post( $post_id );
		Panel::enqueue_block_editor();
	}

	public function test_block_editor_gets_editor_script_for_administrator(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->open_block_editor( self::factory()->post->create() );
		$this->assertTrue( wp_script_is( 'perfa11y-editor', 'enqueued' ) );
		$this->assertTrue( wp_script_is( 'perfa11y-editor-scan', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		wp_dequeue_script( 'perfa11y-editor' );
		wp_deregister_script( 'perfa11y-editor' );
	}

	public function test_block_editor_gets_nothing_without_the_screen_capability(): void {
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		wp_set_current_user( $author );
		$this->open_block_editor( self::factory()->post->create( array( 'post_author' => $author ) ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-scan', 'enqueued' ) );
	}

	public function test_editor_script_is_4_kb_or_less_gzipped(): void {
		$file = dirname( __DIR__, 3 ) . '/assets/editor.js';
		$this->assertFileExists( $file );
		$this->assertLessThanOrEqual( 4096, strlen( gzencode( (string) file_get_contents( $file ), 9 ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	public function test_front_end_enqueues_neither(): void {
		wp_set_current_user( 0 );
		do_action( 'wp_enqueue_scripts' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertFalse( wp_script_is( 'perfa11y-editor-classic', 'enqueued' ) );
		$this->assertFalse( wp_script_is( 'perfa11y-editor-scan', 'enqueued' ) );
	}

	public function test_saving_a_post_runs_no_query_of_ours_and_hooks_nothing(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$id      = self::factory()->post->create();
		$queries = array();
		$count   = static function ( $query ) use ( &$queries, $wpdb ) {
			if ( false !== strpos( $query, $wpdb->prefix . 'perfa11y_' ) ) {
				$queries[] = $query;
			}
			return $query;
		};
		add_filter( 'query', $count );
		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Changed',
			)
		);
		remove_filter( 'query', $count );
		$this->assertSame( array(), $queries );
		foreach ( array( 'save_post', 'save_post_post', 'post_updated', 'wp_after_insert_post' ) as $hook ) {
			foreach ( $GLOBALS['wp_filter'][ $hook ]->callbacks ?? array() as $callbacks ) {
				foreach ( $callbacks as $callback ) {
					$this->assertFalse( is_array( $callback['function'] ) && Panel::class === $callback['function'][0] );
				}
			}
		}
	}

	public function test_width_is_1280_on_a_fresh_site_and_390_after_a_phone_scan(): void {
		$post = get_post( self::factory()->post->create() );
		$this->assertSame( 1280, Panel::settings( $post )['width'] );
		$this->assertFalse( Panel::settings( $post )['running'] );
		State::save(
			array(
				'phase' => 'finished',
				'last'  => array( 'width' => 390 ),
			)
		);
		$this->assertSame( 390, Panel::settings( $post )['width'] );
	}

	public function test_running_while_scanning(): void {
		$post = get_post( self::factory()->post->create() );
		State::save( State::start( 'all', 390 ) );
		$state          = State::get();
		$state['phase'] = 'scanning';
		State::save( $state );
		$settings = Panel::settings( $post );
		$this->assertTrue( $settings['running'] );
		$this->assertSame( 390, $settings['width'] );
	}
}
