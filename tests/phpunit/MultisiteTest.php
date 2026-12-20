<?php
/**
 * Lifecycle on a network (SPEC §11, §14).
 *
 * @package Performant\AccessibilityChecker
 * @group ms-required
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Covers the per-site behaviour of Lifecycle.
 *
 * @group ms-required
 */
class MultisiteTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		// Real tables: the suite's temporary ones are invisible to SHOW TABLES.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		// Make the plugin network-active for the test.
		update_site_option( 'active_sitewide_plugins', array( plugin_basename( PERFA11Y_FILE ) => time() ) );
	}

	private function tables_exist( int $blog_id ): int {
		global $wpdb;
		$prefix = $wpdb->get_blog_prefix( $blog_id );
		return count( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $prefix . 'perfa11y_' ) . '%' ) ) );
	}

	public function test_new_site_gets_tables_and_deleting_it_drops_them() {
		$id = self::factory()->blog->create();
		$this->assertSame( 2, $this->tables_exist( $id ) );
		switch_to_blog( $id );
		$this->assertSame( array(), get_option( 'perfa11y_fixes' ) );
		restore_current_blog();

		wp_delete_site( $id );
		$this->assertSame( 0, $this->tables_exist( $id ) );
	}

	public function test_uninstall_walks_every_site() {
		$ids = array( self::factory()->blog->create(), self::factory()->blog->create() );
		Lifecycle::activate( false );
		Lifecycle::uninstall();
		foreach ( array_merge( $ids, array( get_main_site_id() ) ) as $id ) {
			$this->assertSame( 0, $this->tables_exist( $id ) );
			switch_to_blog( $id );
			$this->assertFalse( get_option( 'perfa11y_db_version' ) );
			restore_current_blog();
		}
	}

	public function test_cleaned_network_skips_the_walk_and_activation_clears_it() {
		$id = self::factory()->blog->create();
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		Lifecycle::uninstall();
		$this->assertSame( 2, $this->tables_exist( $id ) );
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION ) );

		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		Lifecycle::activate( true );
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION ) );
	}
}
