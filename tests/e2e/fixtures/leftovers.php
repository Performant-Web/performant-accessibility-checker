<?php
/**
 * Test-only: the leftover scan of QUALITY §3.1 for tests/e2e/org/lifecycle.spec.ts. Run with
 * `wp eval-file <this file>`, with the plugin inactive or uninstalled: it uses no plugin code.
 *
 * Prints a JSON list of what still carries our prefix, each as `<where>:<name>`: options and network
 * options, user and post meta keys, cron hooks on any site, Action Scheduler groups, tables, and an
 * uploads folder.
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.NamingConventions.PrefixAllGlobals -- a test-only scan.

global $wpdb;
$perfa11y_like  = '%' . $wpdb->esc_like( 'perfa11y' ) . '%';
$perfa11y_found = array();
$perfa11y_scan  = static function ( string $where, string $sql ) use ( $wpdb, &$perfa11y_found ) {
	foreach ( (array) $wpdb->get_col( $sql ) as $name ) {
		$perfa11y_found[] = $where . ':' . $name;
	}
};

$perfa11y_sites = is_multisite() ? get_sites(
	array(
		'fields' => 'ids',
		'number' => 0,
	)
) : array( get_current_blog_id() );
foreach ( $perfa11y_sites as $perfa11y_site ) {
	if ( is_multisite() ) {
		switch_to_blog( (int) $perfa11y_site );
	}
	$perfa11y_scan( 'option', $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", $perfa11y_like ) );
	$perfa11y_scan( 'postmeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $perfa11y_like ) );
	wp_cache_delete( 'cron', 'options' );
	foreach ( (array) _get_cron_array() as $perfa11y_hooks ) {
		foreach ( array_keys( (array) $perfa11y_hooks ) as $perfa11y_hook ) {
			if ( false !== strpos( (string) $perfa11y_hook, 'perfa11y' ) ) {
				$perfa11y_found[] = 'cron:' . $perfa11y_hook;
			}
		}
	}
	// Tables named with this site's prefix: the database also holds other installs' (Plugin Check's `wp_pc_`).
	$perfa11y_scan( 'table', $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $wpdb->prefix . 'perfa11y' ) . '%' ) );
	$perfa11y_groups = $wpdb->prefix . 'actionscheduler_groups';
	if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $perfa11y_groups ) ) ) ) {
		$perfa11y_scan( 'actionscheduler_group', $wpdb->prepare( "SELECT slug FROM {$perfa11y_groups} WHERE slug LIKE %s", $perfa11y_like ) );
	}
	if ( is_multisite() ) {
		restore_current_blog();
	}
}
if ( is_multisite() ) {
	$perfa11y_scan( 'sitemeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s", $perfa11y_like ) );
}
$perfa11y_scan( 'usermeta', $wpdb->prepare( "SELECT DISTINCT meta_key FROM {$wpdb->usermeta} WHERE meta_key LIKE %s", $perfa11y_like ) );
foreach ( (array) glob( wp_upload_dir( null, false )['basedir'] . '/*perfa11y*' ) as $perfa11y_path ) {
	$perfa11y_found[] = 'uploads:' . basename( (string) $perfa11y_path );
}

$perfa11y_found = array_values( array_unique( $perfa11y_found ) );
sort( $perfa11y_found );
echo wp_json_encode( $perfa11y_found );
