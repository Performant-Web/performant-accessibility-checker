<?php
/**
 * The diagnostics block and the Site Health → Info section (SPEC F7, CORE C8).
 *
 * @package Performant\AccessibilityChecker\Status
 */

namespace Performant\AccessibilityChecker\Status;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Fixes\Registry;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Rules;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Status;

/**
 * Builds the support text as plain `Label: value` lines. Never an address, a selector, a snippet, an email or a user id.
 * Built only on request: nothing here runs on an ordinary load of our screen.
 */
final class Diagnostics {

	private const SECTION = 'performant-accessibility-checker';

	/**
	 * The groups Site Health → Info shows; core already shows the rest.
	 */
	private const SITE_HEALTH = array( 'version', 'settings', 'last', 'pages', 'findings', 'top', 'status' );

	private const IMPACTS = array(
		4 => 'critical',
		3 => 'serious',
		2 => 'moderate',
		1 => 'minor',
		0 => 'none',
	);

	/**
	 * Hook the Site Health section.
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'site_health' ) );
	}

	/**
	 * The whole block, one line per fact.
	 */
	public static function text(): string {
		$lines = array();
		foreach ( self::groups() as $group ) {
			$lines = array_merge( $lines, $group );
		}
		return implode( "\n", $lines );
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param array<string,mixed> $info Core's sections.
	 * @return array<string,mixed>
	 */
	public static function site_health( array $info ): array {
		$groups = self::groups();
		$fields = array();
		foreach ( self::SITE_HEALTH as $key ) {
			$fields[ $key ] = array(
				'label' => 'version' === $key ? __( 'Version', 'performant-accessibility-checker' ) : explode( ': ', $groups[ $key ][0], 2 )[0],
				'value' => implode( "\n", $groups[ $key ] ),
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Accessibility Checker', 'performant-accessibility-checker' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The groups of lines, in the order of the block.
	 *
	 * @return array<string,string[]>
	 */
	private static function groups(): array {
		$state   = State::get();
		$error   = (string) ( $state['table_error'] ?? '' );
		$groups  = array(
			'version'  => self::version(),
			'site'     => self::site(),
			'env'      => self::environment(),
			'theme'    => array( self::line( __( 'Theme', 'performant-accessibility-checker' ), self::theme() ) ),
			'plugins'  => array( self::line( __( 'Active plugins', 'performant-accessibility-checker' ), self::plugins() ) ),
			'settings' => array( self::settings() ),
			'last'     => self::last( $state ),
		);
		$numbers = null;
		if ( '' !== $error ) {
			/* translators: %s: the stored database error. */
			$missing            = sprintf( __( 'Tables: missing (%s)', 'performant-accessibility-checker' ), $error );
			$groups['pages']    = array( $missing );
			$groups['findings'] = array( $missing );
			$groups['top']      = array( $missing );
		} else {
			$numbers            = Status::numbers();
			$groups['pages']    = self::pages( $numbers, $state );
			$groups['findings'] = self::findings();
			$groups['top']      = array( self::line( __( 'Top rules', 'performant-accessibility-checker' ), self::top_rules() ) );
		}
		$groups['status'] = array( self::status( $numbers ) );
		$groups['log']    = self::log();
		return $groups;
	}

	/**
	 * A label and a value.
	 *
	 * @param string $label Translated label.
	 * @param string $value The value.
	 */
	private static function line( string $label, string $value ): string {
		return $label . ': ' . $value;
	}

	/**
	 * The plugin and axe-core versions.
	 *
	 * @return string[]
	 */
	private static function version(): array {
		return array(
			'Performant Accessibility Checker ' . PERFA11Y_VERSION,
			self::line( 'axe-core', Rules::axe_version() ),
		);
	}

	/**
	 * Home scheme and host only, and whether this is multisite.
	 *
	 * @return string[]
	 */
	private static function site(): array {
		$parts = wp_parse_url( home_url() );
		$host  = isset( $parts['host'] ) ? $parts['host'] : '';
		return array(
			self::line( __( 'Site', 'performant-accessibility-checker' ), ( $parts['scheme'] ?? 'http' ) . '://' . $host ),
			self::line( __( 'Multisite', 'performant-accessibility-checker' ), is_multisite() ? 'yes' : 'no' ),
		);
	}

	/**
	 * WordPress, PHP, database and web server.
	 *
	 * @return string[]
	 */
	private static function environment(): array {
		global $wpdb;
		$server = isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '';
		$server = '' === $server ? 'unknown' : substr( $server, 0, 100 );
		return array(
			self::line( 'WordPress', get_bloginfo( 'version' ) ),
			self::line( 'PHP', PHP_VERSION ),
			self::line( __( 'Database', 'performant-accessibility-checker' ), (string) $wpdb->db_server_info() ),
			self::line( __( 'Web server', 'performant-accessibility-checker' ), $server ),
		);
	}

	/**
	 * The active theme's name and version.
	 */
	private static function theme(): string {
		$theme = wp_get_theme();
		return $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
	}

	/**
	 * Active plugins, names and versions only.
	 */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		$names = array();
		foreach ( get_plugins() as $file => $plugin ) {
			if ( in_array( $file, $active, true ) ) {
				$names[] = trim( $plugin['Name'] . ' ' . $plugin['Version'] );
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * Keep data, fixes on, and how many rules are ignored everywhere (the count, not the ids).
	 */
	private static function settings(): string {
		$fixes = Registry::enabled();
		return self::line(
			__( 'Settings', 'performant-accessibility-checker' ),
			sprintf(
				'keep data %s; fixes on: %s; rules ignored everywhere: %d',
				get_option( 'perfa11y_keep_data' ) ? 'on' : 'off',
				$fixes ? implode( ', ', $fixes ) : 'none',
				count( \Performant\AccessibilityChecker\Findings::ignored_rules() )
			)
		);
	}

	/**
	 * The last scan, and the one in progress.
	 *
	 * @param array<string,mixed> $state The state.
	 * @return string[]
	 */
	private static function last( array $state ): array {
		$label    = __( 'Last scan', 'performant-accessibility-checker' );
		$finished = (int) ( $state['last']['finished'] ?? 0 );
		if ( $finished > 0 ) {
			$value = sprintf( '%s UTC (%s, %s)', gmdate( 'Y-m-d H:i', $finished ), (string) ( $state['scope'] ?? '' ), (string) ( $state['last']['phase'] ?? '' ) );
		} else {
			$value = 'none';
		}
		$lines = array( self::line( $label, $value ) );
		if ( State::running( $state ) ) {
			$lines[] = self::line( __( 'Scan now', 'performant-accessibility-checker' ), (string) $state['phase'] );
		}
		return $lines;
	}

	/**
	 * Rows, public pages, the cap and pages per status.
	 *
	 * @param array<string,mixed> $numbers From Status::numbers().
	 * @param array<string,mixed> $state   The state.
	 * @return string[]
	 */
	private static function pages( array $numbers, array $state ): array {
		$by = array();
		foreach ( $numbers['by_status'] as $status => $count ) {
			$by[] = $status . ' ' . $count;
		}
		return array(
			self::line( __( 'Pages', 'performant-accessibility-checker' ), sprintf( '%d of %d (cap %d)', $numbers['rows'], (int) ( $state['public_total'] ?? 0 ), Pages::cap() ) ),
			self::line( __( 'Pages by status', 'performant-accessibility-checker' ), implode( ', ', $by ) ),
		);
	}

	/**
	 * Findings per kind and impact, and how many are ignored: one query.
	 *
	 * @return string[]
	 */
	private static function findings(): array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$rows  = (array) $wpdb->get_results( "SELECT kind, impact, ignored, COUNT(*) AS n FROM {$table} GROUP BY kind, impact, ignored", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; one aggregate.
		$count = array();
		$skip  = 0;
		foreach ( $rows as $row ) {
			if ( (int) $row['ignored'] ) {
				$skip += (int) $row['n'];
				continue;
			}
			$key           = $row['kind'] . ':' . (int) $row['impact'];
			$count[ $key ] = ( $count[ $key ] ?? 0 ) + (int) $row['n'];
		}
		$parts = array();
		foreach ( array( 'issue', 'review' ) as $kind ) {
			$part = array();
			foreach ( self::IMPACTS as $impact => $name ) {
				$part[] = $name . ' ' . ( $count[ $kind . ':' . $impact ] ?? 0 );
			}
			$parts[] = $kind . ' ' . implode( ', ', $part );
		}
		return array(
			self::line( __( 'Findings', 'performant-accessibility-checker' ), implode( '; ', $parts ) ),
			self::line( __( 'Ignored findings', 'performant-accessibility-checker' ), (string) $skip ),
		);
	}

	/**
	 * The ten rules with the most pages among counted issues.
	 */
	private static function top_rules(): string {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$rows  = (array) $wpdb->get_results( "SELECT rule, COUNT(DISTINCT page_id) AS pages FROM {$table} WHERE kind = 'issue' AND ignored = 0 GROUP BY rule ORDER BY pages DESC, rule ASC LIMIT 10", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; one aggregate.
		$parts = array();
		foreach ( $rows as $row ) {
			$parts[] = $row['rule'] . ' ' . (int) $row['pages'];
		}
		return $parts ? implode( ', ', $parts ) : 'none';
	}

	/**
	 * The header's colour, with its text and fix only when it is red or amber.
	 *
	 * @param array<string,mixed>|null $numbers From Status::numbers(), null when the tables are missing.
	 */
	private static function status( ?array $numbers ): string {
		$line = Status::line( $numbers );
		$text = self::line( __( 'Status', 'performant-accessibility-checker' ), $line['colour'] );
		if ( in_array( $line['colour'], array( 'red', 'amber' ), true ) ) {
			$text .= ' - ' . $line['text'] . ( $line['fix'] ? ' ' . $line['fix'] : '' );
		}
		return $text;
	}

	/**
	 * The last 20 log entries, newest first: time and kind, plus the counts of a scan. Nothing else.
	 *
	 * @return string[]
	 */
	private static function log(): array {
		$lines = array( __( 'Log:', 'performant-accessibility-checker' ) );
		foreach ( Events::recent( 20 ) as $entry ) {
			$line = gmdate( 'Y-m-d H:i', (int) $entry['t'] ) . ' ' . preg_replace( '/[^a-z_-]/', '', (string) $entry['kind'] );
			if ( 'scan' === $entry['kind'] ) {
				$counts = array();
				foreach ( (array) $entry['data'] as $name => $value ) {
					$counts[] = preg_replace( '/[^a-z_]/', '', (string) $name ) . ' ' . (int) $value;
				}
				$line .= ' ' . implode( ', ', $counts );
			}
			$lines[] = $line;
		}
		return $lines;
	}
}
