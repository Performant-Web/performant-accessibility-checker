<?php
/**
 * Lifecycle: tables, activation, table errors, uninstall, privacy text (SPEC §14).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use InvalidArgumentException;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Lifecycle.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables: the suite's temporary ones are invisible to SHOW TABLES.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop_everything();
	}

	public function tear_down() {
		$this->drop_everything();
		Lifecycle::activate( false );
		parent::tear_down();
	}

	private function drop_everything(): void {
		global $wpdb;
		foreach ( Lifecycle::TABLES as $name ) {
			$table = Lifecycle::table( $name );
			$wpdb->query( "DROP TABLE IF EXISTS `{$table}`" );
		}
		foreach ( array_merge( Lifecycle::OPTIONS_ALWAYS_REMOVED, Lifecycle::OPTIONS_KEPT_WITH_KEEP_DATA ) as $option ) {
			delete_option( $option );
		}
	}

	private function columns( string $name ): array {
		global $wpdb;
		$table = Lifecycle::table( $name );
		return $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" );
	}

	private function index_columns( string $name, string $key ): array {
		global $wpdb;
		$table = Lifecycle::table( $name );
		return $wpdb->get_col( $wpdb->prepare( "SHOW INDEX FROM `{$table}` WHERE Key_name = %s", $key ), 4 );
	}

	public function test_activation_creates_both_tables_and_defaults() {
		Lifecycle::activate( false );

		$this->assertSame(
			array( 'id', 'url_hash', 'url', 'object_type', 'object_subtype', 'object_id', 'is_home', 'modified', 'seen', 'queued', 'scan_status', 'scan_detail', 'scanned', 'scan_width', 'issues', 'reviews', 'elements', 'worst' ),
			$this->columns( 'pages' )
		);
		$this->assertSame(
			array( 'id', 'page_id', 'rule', 'kind', 'impact', 'elements', 'samples', 'ignored' ),
			$this->columns( 'findings' )
		);
		$this->assertSame( array( 'url_hash' ), $this->index_columns( 'pages', 'url_hash' ) );
		$this->assertSame( array( 'page_id', 'rule', 'kind' ), $this->index_columns( 'findings', 'page_rule_kind' ) );
		$this->assertSame( 2, (int) get_option( 'perfa11y_db_version' ) );
		$this->assertSame( array(), get_option( 'perfa11y_fixes' ) );
	}

	public function test_second_activation_changes_nothing() {
		Lifecycle::activate( false );
		update_option( 'perfa11y_fixes', array( 'alt-from-library' ) );
		Lifecycle::activate( false );
		$this->assertSame( array( 'alt-from-library' ), get_option( 'perfa11y_fixes' ) );
		$this->assertTrue( Lifecycle::ensure_tables() );
	}

	public function test_existing_fixes_survive_table_creation() {
		update_option( 'perfa11y_fixes', array( 'alt-from-library' ) );
		Lifecycle::ensure_tables();
		$this->assertSame( array( 'alt-from-library' ), get_option( 'perfa11y_fixes' ) );
	}

	public function test_duplicate_finding_is_refused() {
		global $wpdb;
		Lifecycle::activate( false );
		$table = Lifecycle::table( 'findings' );
		$row   = array(
			'page_id' => 1,
			'rule'    => 'image-alt',
			'kind'    => 'issue',
			'samples' => '[]',
		);
		$wpdb->suppress_errors( true );
		$first  = $wpdb->insert( $table, $row );
		$second = $wpdb->insert( $table, $row );
		$wpdb->suppress_errors( false );
		$this->assertSame( 1, $first );
		$this->assertFalse( $second );
	}

	public function test_table_creation_failure_is_stored_then_cleared() {
		$fail = static function ( $query ) {
			return str_contains( (string) $query, 'CREATE TABLE' ) ? 'CREATE TABLE broken (' : $query;
		};
		add_filter( 'query', $fail );
		$this->assertFalse( Lifecycle::ensure_tables() );
		remove_filter( 'query', $fail );

		$state = json_decode( (string) get_option( 'perfa11y_state' ), true );
		$this->assertNotEmpty( $state['table_error'] );
		$this->assertLessThanOrEqual( 255, strlen( $state['table_error'] ) );
		$this->assertFalse( get_option( 'perfa11y_db_version' ) );

		$this->assertTrue( Lifecycle::ensure_tables() );
		$state = json_decode( (string) get_option( 'perfa11y_state', '{}' ), true );
		$this->assertArrayNotHasKey( 'table_error', (array) $state );
	}

	public function test_unknown_table_name_throws() {
		$this->expectException( InvalidArgumentException::class );
		Lifecycle::table( 'nope' );
	}

	private function store_everything(): int {
		Lifecycle::activate( false );
		update_option( 'perfa11y_ignored_rules', array( 'image-alt' ) );
		$note = array(
			'note' => 'x',
			'user' => 1,
			'time' => 1,
		);
		update_option( 'perfa11y_ignore_notes', array( 'rule:image-alt' => $note ), false );
		update_option( 'perfa11y_state', '{}', false );
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => 'a.jpg',
				'post_mime_type' => 'image/jpeg',
			)
		);
		update_post_meta( $id, '_perfa11y_decorative', '1' );
		update_post_meta( $id, '_wp_attachment_image_alt', 'A cat' );
		return $id;
	}

	private function our_tables(): array {
		global $wpdb;
		return $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfa11y_' ) . '%' ) );
	}

	public function test_uninstall_removes_everything_but_alt_text() {
		global $wpdb;
		$id = $this->store_everything();
		Lifecycle::uninstall();

		$this->assertSame( array(), $this->our_tables() );
		$this->assertSame( 0, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", 'perfa11y\_%' ) ) );
		$this->assertSame( '', get_post_meta( $id, '_perfa11y_decorative', true ) );
		$this->assertSame( 'A cat', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	public function test_uninstall_with_keep_data_keeps_the_data() {
		$id = $this->store_everything();
		update_option( 'perfa11y_fixes', array( 'alt-from-library' ) );
		update_option( 'perfa11y_keep_data', 1, false );
		Lifecycle::uninstall();

		$this->assertCount( 2, $this->our_tables() );
		$this->assertSame( array( 'image-alt' ), get_option( 'perfa11y_ignored_rules' ) );
		$this->assertArrayHasKey( 'rule:image-alt', get_option( 'perfa11y_ignore_notes' ) );
		$this->assertSame( array( 'alt-from-library' ), get_option( 'perfa11y_fixes' ) );
		$this->assertSame( '1', get_post_meta( $id, '_perfa11y_decorative', true ) );
		$this->assertFalse( get_option( 'perfa11y_state' ) );
		$this->assertFalse( get_option( 'perfa11y_keep_data' ) );
		$this->assertFalse( get_option( 'perfa11y_db_version' ) );
	}

	public function test_uninstall_after_the_keep_data_route_keeps_the_tables() {
		$this->store_everything();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
		$request = new \WP_REST_Request( 'POST', '/performant-a11y/v1/settings' );
		$request->set_param( 'keep_data', true );
		$this->assertSame( 200, rest_do_request( $request )->get_status() );
		Lifecycle::uninstall();

		$this->assertCount( 2, $this->our_tables() );
	}

	public function test_privacy_text_is_suggested() {
		$this->assertStringContainsString( 'stores no personal data', Lifecycle::privacy_text() );
		$this->assertNotFalse( has_action( 'admin_init', array( Lifecycle::class, 'add_privacy_policy_content' ) ) );
	}
}
