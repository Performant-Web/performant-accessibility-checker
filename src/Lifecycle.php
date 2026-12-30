<?php
/**
 * Activation, migrations, per-site tables, uninstall and the privacy-policy text (SPEC §14, CORE C12, C13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use InvalidArgumentException;
use WP_Site;

/**
 * Owns everything the plugin creates in the database. A later component that stores something adds one
 * line to the registry below; uninstall.php never changes.
 */
final class Lifecycle {

	/**
	 * The schema version this code writes.
	 */
	public const DB_VERSION = 2;

	/**
	 * Tables, by short name.
	 */
	public const TABLES = array( 'pages', 'findings' );

	/**
	 * Options removed on uninstall unless "Keep data" is ticked.
	 */
	public const OPTIONS_KEPT_WITH_KEEP_DATA = array( 'perfa11y_fixes', 'perfa11y_ignored_rules', 'perfa11y_ignore_notes', 'perfa11y_log' );

	/**
	 * Options removed on uninstall whatever "Keep data" says.
	 */
	public const OPTIONS_ALWAYS_REMOVED = array( 'perfa11y_state', 'perfa11y_db_version', 'perfa11y_keep_data' );

	/**
	 * Post meta keys removed on uninstall unless "Keep data" is ticked. Never `_wp_attachment_image_alt`.
	 */
	public const META_KEPT_WITH_KEEP_DATA = array( '_perfa11y_decorative' );

	/**
	 * Network option set by `wp performant-a11y cleanup --network`.
	 */
	public const CLEANED_OPTION = 'perfa11y_cleaned';

	/**
	 * Hook the per-site table setup and the privacy text.
	 */
	public static function register(): void {
		add_action( 'wp_initialize_site', array( self::class, 'on_initialize_site' ), 200 );
		add_action( 'wp_uninitialize_site', array( self::class, 'on_uninitialize_site' ) );
		add_action( 'admin_init', array( self::class, 'add_privacy_policy_content' ) );
	}

	/**
	 * Activation hook.
	 *
	 * @param bool $network_wide Whether activated for the whole network. Only the current site gets tables now.
	 */
	public static function activate( bool $network_wide ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- Part of the hook's contract.
		delete_site_option( self::CLEANED_OPTION );
		self::ensure_tables();
	}

	/**
	 * The full name of one of our tables on the current site.
	 *
	 * @param string $name `pages` or `findings`.
	 * @throws InvalidArgumentException For any other name.
	 */
	public static function table( string $name ): string {
		global $wpdb;
		if ( ! in_array( $name, self::TABLES, true ) ) {
			throw new InvalidArgumentException( 'Unknown table: ' . esc_html( $name ) );
		}
		return $wpdb->prefix . 'perfa11y_' . $name;
	}

	/**
	 * Run the migrations when the stored schema version is missing or older. Never throws.
	 *
	 * @return bool True when both tables exist.
	 */
	public static function ensure_tables(): bool {
		if ( is_multisite() && get_site_option( self::CLEANED_OPTION ) ) {
			return false;
		}
		if ( (int) get_option( 'perfa11y_db_version', 0 ) >= self::DB_VERSION ) {
			return true;
		}

		self::create_tables();
		$missing = self::missing_table();
		$state   = (array) json_decode( (string) get_option( 'perfa11y_state', '' ), true );

		if ( '' !== $missing ) {
			global $wpdb;
			$error = '' !== (string) $wpdb->last_error ? (string) $wpdb->last_error : 'Could not create table ' . $missing;

			$state['table_error'] = substr( $error, 0, 255 );
			update_option( 'perfa11y_state', wp_json_encode( $state ), false );
			return false;
		}

		unset( $state['table_error'] );
		if ( $state ) {
			update_option( 'perfa11y_state', wp_json_encode( $state ), false );
		} else {
			delete_option( 'perfa11y_state' );
		}
		add_option( 'perfa11y_fixes', array(), '', true );
		update_option( 'perfa11y_db_version', self::DB_VERSION, true );
		return true;
	}

	/**
	 * Migration 1: both tables.
	 */
	private static function create_tables(): void {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$pages   = self::table( 'pages' );
		$finds   = self::table( 'findings' );

		// dbDelta is picky: two spaces after PRIMARY KEY, one definition per line.
		dbDelta(
			"CREATE TABLE {$pages} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  url_hash CHAR(32) NOT NULL,
  url TEXT NOT NULL,
  object_type VARCHAR(8) NOT NULL DEFAULT '',
  object_subtype VARCHAR(32) NOT NULL DEFAULT '',
  object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  is_home TINYINT(1) NOT NULL DEFAULT 0,
  modified DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
  seen INT UNSIGNED NOT NULL DEFAULT 0,
  queued TINYINT(1) NOT NULL DEFAULT 0,
  scan_status VARCHAR(8) NOT NULL DEFAULT 'new',
  scan_detail VARCHAR(255) NULL DEFAULT NULL,
  scanned DATETIME NULL DEFAULT NULL,
  scan_width SMALLINT UNSIGNED NOT NULL DEFAULT 1280,
  issues SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  reviews SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  elements INT UNSIGNED NOT NULL DEFAULT 0,
  worst TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY home_modified (is_home,modified,object_id),
  KEY queue (queued,is_home,modified),
  KEY object (object_type,object_id),
  KEY subtype (object_subtype),
  KEY scan_status (scan_status),
  KEY issues (issues),
  KEY scanned (scanned)
) {$charset};"
		);
		dbDelta(
			"CREATE TABLE {$finds} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id BIGINT UNSIGNED NOT NULL,
  rule VARCHAR(64) NOT NULL,
  kind VARCHAR(6) NOT NULL,
  impact TINYINT NOT NULL DEFAULT 0,
  elements SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  samples TEXT NOT NULL,
  ignored TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY page_rule_kind (page_id,rule,kind),
  KEY rule_kind (rule,kind,ignored),
  KEY ignored_kind (ignored,kind,impact)
) {$charset};"
		);
	}

	/**
	 * The first of our tables that does not exist on this site, or an empty string.
	 */
	private static function missing_table(): string {
		global $wpdb;
		foreach ( self::TABLES as $name ) {
			$table = self::table( $name );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
				return $table;
			}
		}
		return '';
	}

	/**
	 * A new site on a network where we are network-active gets its tables.
	 *
	 * @param WP_Site $site The new site.
	 */
	public static function on_initialize_site( WP_Site $site ): void {
		if ( ! function_exists( 'is_plugin_active_for_network' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		if ( ! is_plugin_active_for_network( plugin_basename( PERFA11Y_FILE ) ) ) {
			return;
		}
		switch_to_blog( (int) $site->blog_id );
		self::ensure_tables();
		restore_current_blog();
	}

	/**
	 * A site being deleted loses its tables and options, whatever its Keep data says.
	 *
	 * @param WP_Site $site The site going away.
	 */
	public static function on_uninitialize_site( WP_Site $site ): void {
		switch_to_blog( (int) $site->blog_id );
		self::remove_site_data( false );
		restore_current_blog();
	}

	/**
	 * Uninstall (SPEC §14): the current site, or every site of a network.
	 */
	public static function uninstall(): void {
		if ( ! is_multisite() ) {
			self::remove_site_data( true );
			return;
		}
		if ( ! get_site_option( self::CLEANED_OPTION ) ) {
			$offset = 0;
			$more   = true;
			while ( $more ) {
				$ids = get_sites(
					array(
						'fields'  => 'ids',
						'number'  => 100,
						'offset'  => $offset,
						'orderby' => 'blog_id',
						'order'   => 'ASC',
					)
				);
				foreach ( $ids as $id ) {
					switch_to_blog( (int) $id );
					self::remove_site_data( true );
					restore_current_blog();
				}
				$offset += 100;
				$more    = 100 === count( $ids );
			}
		}
		delete_site_option( self::CLEANED_OPTION );
	}

	/**
	 * What uninstall does for the current site, for `cleanup --network` (SPEC F7, §14).
	 *
	 * @return string The database error, or '' when the site was cleaned.
	 */
	public static function cleanup_site(): string {
		$error = '';
		self::remove_site_data( true, $error );
		return $error;
	}

	/**
	 * Remove what we stored on the current site.
	 *
	 * @param bool   $honour_keep_data Whether this site's "Keep data" applies.
	 * @param string $error           Set to the database error of a failed DROP TABLE.
	 */
	private static function remove_site_data( bool $honour_keep_data, string &$error = '' ): void {
		global $wpdb;
		$keep = $honour_keep_data && (bool) get_option( 'perfa11y_keep_data' );

		$options = self::OPTIONS_ALWAYS_REMOVED;
		if ( ! $keep ) {
			$options = array_merge( $options, self::OPTIONS_KEPT_WITH_KEEP_DATA );
			foreach ( self::TABLES as $name ) {
				$table = self::table( $name );
				$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $table ) . '`' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our own table name.
				if ( '' !== $wpdb->last_error && '' === $error ) {
					$error = $wpdb->last_error;
				}
			}
			foreach ( self::META_KEPT_WITH_KEEP_DATA as $key ) {
				delete_post_meta_by_key( $key );
			}
		}
		foreach ( $options as $option ) {
			delete_option( $option );
		}
	}

	/**
	 * The suggested privacy-policy text (CORE C13).
	 */
	public static function privacy_text(): string {
		return __( 'Performant Accessibility Checker stores no personal data and contacts no outside service. When an administrator scans the site, it stores, for each public page, the names of the automated checks that failed and short extracts of that page\'s public HTML (at most 300 characters each), which anyone can already see on the page. They are replaced at the page\'s next scan and removed with the plugin.', 'performant-accessibility-checker' );
	}

	/**
	 * Register the suggested text on Settings > Privacy.
	 */
	public static function add_privacy_policy_content(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( 'Performant Accessibility Checker', wp_kses_post( wpautop( self::privacy_text(), false ) ) );
		}
	}
}
