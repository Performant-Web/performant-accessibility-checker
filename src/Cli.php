<?php
/**
 * WP-CLI: status, pages and list (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Reads the accessibility scan's results. There is no scan command: a scan needs a browser. Run it from Tools → Accessibility Checker.
 */
final class Cli {

	public const BATCH = 1000;

	private const STATUSES = array( 'new', 'timeout', 'http', 'redirect', 'failed', 'ok' );
	public const IMPACTS   = array( 'minor', 'moderate', 'serious', 'critical' );
	private const KINDS    = array( 'issue', 'review' );
	private const FORMATS  = array( 'table', 'json', 'csv' );

	private const PAGE_FIELDS = array( 'url', 'type', 'scan_status', 'scan_detail', 'issues', 'reviews', 'scanned', 'width' );
	private const LIST_FIELDS = array( 'url', 'rule', 'kind', 'impact', 'wcag', 'elements', 'ignored', 'scanned' );

	/**
	 * Prints the green line's numbers, the scan's phase and the bundled axe-core version.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int,string>    $args  Positional arguments (none).
	 * @param array<string,string> $assoc Flags (none).
	 */
	public function status( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		self::require_tables();
		foreach ( self::status_lines() as $field => $value ) {
			\WP_CLI::line( $field . ': ' . $value );
		}
	}

	/**
	 * Lists the pages of the page list, in the order of the Pages tab.
	 *
	 * ## OPTIONS
	 *
	 * [--status=<scan_status>]
	 * : Only pages with this scan status: new, timeout, http, redirect, failed or ok.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int,string>    $args  Positional arguments (none).
	 * @param array<string,string> $assoc Flags.
	 */
	public function pages( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		self::guard( $assoc );
		\WP_CLI\Utils\format_items( $assoc['format'] ?? 'table', Cli\Rows::pages_rows( $assoc ), self::PAGE_FIELDS );
	}

	/**
	 * Lists the findings, one line each, by page, rule and kind.
	 *
	 * ## OPTIONS
	 *
	 * [--rule=<rule>]
	 * : Only this axe-core rule.
	 *
	 * [--impact=<impact>]
	 * : Only this impact: minor, moderate, serious or critical.
	 *
	 * [--kind=<kind>]
	 * : issue or review.
	 *
	 * [--ignored]
	 * : The ignored findings instead of the counted ones.
	 *
	 * [--format=<format>]
	 * : table, json or csv. Default table.
	 *
	 * @subcommand list
	 * @when after_wp_load
	 *
	 * @param array<int,string>    $args  Positional arguments (none).
	 * @param array<string,string> $assoc Flags.
	 */
	public function list_( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		self::guard( $assoc );
		$format = $assoc['format'] ?? 'table';
		$all    = array();
		$after  = array( 0, '', '' );
		$header = true;
		$comma  = '';
		if ( 'json' === $format ) {
			echo '[';
		}
		do {
			$batch = Cli\Rows::batch( $assoc, $after[0], $after[1], $after[2], self::BATCH );
			$rows  = array_map( array( Cli\Rows::class, 'present' ), $batch );
			if ( 'csv' === $format ) {
				\WP_CLI\Utils\write_csv( STDOUT, $rows, $header ? self::LIST_FIELDS : array() );
				$header = false;
			} elseif ( 'json' === $format ) {
				foreach ( $rows as $row ) {
					echo $comma . wp_json_encode( $row ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON for a terminal.
					$comma = ',';
				}
			} else {
				$all = array_merge( $all, $rows );
			}
			$read = count( $batch );
			$last = end( $batch );
			if ( $last ) {
				$after = array( (int) $last['page_id'], (string) $last['rule'], (string) $last['kind'] );
			}
		} while ( self::BATCH === $read );
		if ( 'json' === $format ) {
			echo "]\n";
		} elseif ( 'table' === $format && $all ) {
			\WP_CLI\Utils\format_items( 'table', $all, self::LIST_FIELDS );
		}
	}

	/**
	 * Removes the plugin's data from every site of a network, as uninstall would (SPEC §14).
	 *
	 * ## OPTIONS
	 *
	 * [--network]
	 * : Required. Multisite only.
	 *
	 * @when after_wp_load
	 *
	 * @param array<int,string>    $args  Positional arguments (none).
	 * @param array<string,string> $assoc Flags.
	 */
	public function cleanup( $args, $assoc ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter
		$error = Cli\Cleanup::error( $assoc );
		if ( null !== $error ) {
			\WP_CLI::error( $error, 2 );
		}
		$done = Cli\Cleanup::network();
		foreach ( $done['failed'] as $id => $why ) {
			\WP_CLI::warning( "Site {$id}: {$why}" );
		}
		if ( $done['failed'] ) {
			\WP_CLI::error( sprintf( '%1$d of %2$d sites could not be cleaned.', count( $done['failed'] ), count( $done['failed'] ) + count( $done['cleaned'] ) ), 1 );
		}
		\WP_CLI::success( sprintf( "Removed the plugin's data from %d sites.", count( $done['cleaned'] ) ) );
	}

	/**
	 * The argument check, then the tables: the exit code is 2 for a wrong argument, 1 for missing tables.
	 *
	 * @param array<string,mixed> $assoc The flags.
	 */
	private static function guard( array $assoc ): void {
		$error = self::check( $assoc );
		if ( null !== $error ) {
			\WP_CLI::error( $error, 2 );
		}
		self::require_tables();
	}

	/**
	 * Create the tables if this site predates the plugin (SPEC §11); exit 1 when they are missing.
	 */
	private static function require_tables(): void {
		if ( Lifecycle::ensure_tables() ) {
			return;
		}
		$state = Scan\State::get();
		$why   = ! empty( $state['table_error'] ) ? (string) $state['table_error'] : 'cleanup has run';
		\WP_CLI::error( "The plugin's tables are missing on this site: " . $why, 1 );
	}

	/**
	 * The error text for a wrong argument, or null when all are fine.
	 *
	 * @param array<string,mixed> $assoc The flags.
	 */
	public static function check( array $assoc ): ?string {
		$allowed = array(
			'status' => self::STATUSES,
			'rule'   => Rules::ids(),
			'impact' => self::IMPACTS,
			'kind'   => self::KINDS,
			'format' => self::FORMATS,
		);
		foreach ( $allowed as $flag => $values ) {
			if ( ! isset( $assoc[ $flag ] ) ) {
				continue;
			}
			$given = is_scalar( $assoc[ $flag ] ) ? (string) $assoc[ $flag ] : '';
			if ( ! in_array( $given, $values, true ) ) {
				$list = 'rule' === $flag ? 'the ids axe-core defines (see the Issues tab)' : implode( ', ', $values );
				return sprintf( 'Invalid --%1$s=%2$s. Allowed: %3$s.', $flag, $given, $list );
			}
		}
		return null;
	}

	/**
	 * The lines of `status`.
	 *
	 * @return array<string,string>
	 */
	public static function status_lines(): array {
		$n = Status::numbers();
		return array(
			'Phase'                => '' !== $n['phase'] ? $n['phase'] : 'none',
			'Last scan'            => $n['finished'] > 0 ? gmdate( 'Y-m-d H:i:s', $n['finished'] ) : 'never',
			'Width'                => $n['finished'] > 0 ? (string) $n['width'] : 'none',
			'Pages scanned'        => (string) $n['scanned'],
			'Issues'               => (string) $n['issues'],
			'Pages with issues'    => (string) $n['pages'],
			'To check by hand'     => (string) $n['reviews'],
			'Could not be scanned' => (string) $n['unscanned'],
			'axe-core'             => Rules::axe_version(),
		);
	}
}
