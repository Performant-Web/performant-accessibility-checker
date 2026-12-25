<?php
/**
 * Lifecycle on a network (SPEC §11, §14).
 *
 * @package Performant\AccessibilityChecker
 * @group ms-required
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Cli\Cleanup;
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

	public function test_cleanup_network_cleans_sites_but_keeps_keep_data_and_blocks_new_tables() {
		$a = self::factory()->blog->create();
		$b = self::factory()->blog->create();
		Lifecycle::activate( true );
		switch_to_blog( $b );
		update_option( 'perfa11y_keep_data', 1 );
		restore_current_blog();

		$done = Cleanup::network();

		$this->assertSame( array(), $done['failed'] );
		$this->assertSame( 0, $this->tables_exist( get_main_site_id() ) );
		$this->assertSame( 0, $this->tables_exist( $a ) );
		$this->assertSame( 2, $this->tables_exist( $b ) );
		$this->assertSame( 1, (int) get_site_option( Lifecycle::CLEANED_OPTION ) );
		$this->assertFalse( Lifecycle::ensure_tables() );
		$this->assertSame( 0, $this->tables_exist( get_main_site_id() ) );
	}

	public function test_cleanup_network_reads_sites_in_batches_of_100_and_visits_each_once() {
		$sizes  = array();
		$spy    = static function ( $sites, $query ) use ( &$sizes ) {
			if ( 'ids' !== ( $query->query_vars['fields'] ?? '' ) ) {
				return $sites;
			}
			$batch   = array_slice( range( 1, 205 ), (int) $query->query_vars['offset'], (int) $query->query_vars['number'] );
			$sizes[] = count( $batch );
			return $batch;
		};
		$visits = array();
		// The third argument is 'switch' for a visit and 'restore' for switching back, which is not counted.
		$visit = static function ( $new_blog_id, $prev_blog_id, $context ) use ( &$visits ) {
			if ( 'switch' === $context ) {
				$visits[] = (int) $new_blog_id;
			}
		};
		add_filter( 'sites_pre_query', $spy, 10, 2 );
		add_action( 'switch_blog', $visit, 10, 3 );
		// Fake ids do not exist: switching to them fails softly, which is enough to count visits.
		Cleanup::network();
		remove_action( 'switch_blog', $visit, 10 );
		remove_filter( 'sites_pre_query', $spy, 10 );
		$this->assertSame( array( 100, 100, 5 ), $sizes );
		$this->assertSame( range( 1, 205 ), $visits );
	}

	public function test_cleanup_network_names_a_failed_site_and_leaves_the_option_unset() {
		$bad = self::factory()->blog->create();
		global $wpdb;
		$bad_table = $wpdb->get_blog_prefix( $bad ) . 'perfa11y_pages';
		Lifecycle::activate( true );
		$fail = static function ( $query ) use ( $bad_table ) {
			return str_contains( $query, 'DROP TABLE' ) && str_contains( $query, $bad_table ) ? 'DROP TABLE `no`.`such`.`bad`' : $query;
		};
		add_filter( 'query', $fail );
		$done = Cleanup::network();
		remove_filter( 'query', $fail );

		$this->assertSame( array( $bad ), array_keys( $done['failed'] ) );
		$this->assertContains( get_main_site_id(), $done['cleaned'] );
		$this->assertSame( 0, $this->tables_exist( get_main_site_id() ) );
		$this->assertFalse( get_site_option( Lifecycle::CLEANED_OPTION ) );
	}

	public function test_a_site_from_before_v02_gets_scan_width_on_its_first_ensure_tables_only() {
		global $wpdb;
		$id = self::factory()->blog->create();
		switch_to_blog( $id );
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "ALTER TABLE `{$table}` DROP COLUMN scan_width" );
		update_option( 'perfa11y_db_version', 1 );

		// A front-end request: WordPress's hooks run, the migration does not.
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own hooks.
		do_action( 'init' );
		do_action( 'wp_loaded' );
		do_action( 'template_redirect' );
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		$this->assertNotContains( 'scan_width', $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) );
		$this->assertSame( 1, (int) get_option( 'perfa11y_db_version' ) );

		$this->assertTrue( Lifecycle::ensure_tables() );
		$this->assertContains( 'scan_width', $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) );
		$this->assertSame( Lifecycle::DB_VERSION, (int) get_option( 'perfa11y_db_version' ) );
		restore_current_blog();
		wp_delete_site( $id );
	}
}
