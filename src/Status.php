<?php
/**
 * The status header and the limits sentence (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\Scan\State;

/**
 * Works out the one line above the tabs. The first matching line wins, in the order of SPEC F7.
 */
final class Status {

	/**
	 * The limits sentence, shown on every tab.
	 */
	public static function limits(): string {
		return __( 'Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law.', 'performant-accessibility-checker' );
	}

	/**
	 * The header line, first match wins; the last line always applies.
	 *
	 * `figures` is the part of a running line the script changes in place; `stopped` asks for Resume and Cancel.
	 *
	 * @return array{colour:string,text:string,fix:?string,figures?:string,phase?:string,stopped?:bool}
	 */
	public static function line(): array {
		$state = State::get();

		if ( get_site_option( Lifecycle::CLEANED_OPTION ) ) {
			return self::make( 'red', __( "The plugin's data was removed by cleanup. Deactivate and activate it to start again.", 'performant-accessibility-checker' ) );
		}
		if ( ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database error. */
			return self::make( 'red', sprintf( __( "The plugin's tables could not be created: %s", 'performant-accessibility-checker' ), $state['table_error'] ) );
		}
		if ( State::running( $state ) ) {
			return State::stopped( $state ) ? self::stopped( $state ) : self::running( $state );
		}
		$last = ! empty( $state['last']['finished'] );
		if ( $last && self::no_answer( (int) ( $state['last']['started'] ?? 0 ) ) ) {
			return self::make( 'amber', __( 'The scanner got no answer from any page.', 'performant-accessibility-checker' ), Admin\PagesTable::fix( 'timeout' ) );
		}
		$total = (int) ( $state['public_total'] ?? 0 );
		if ( $total > Pages::cap() ) {
			return self::make(
				'amber',
				/* translators: 1: pages in the list, 2: public pages. */
				sprintf( __( '%1$d of %2$d pages are in the list', 'performant-accessibility-checker' ), Pages::count(), $total ),
				__( 'To list more pages, raise the limit with the perfa11y_max_pages filter.', 'performant-accessibility-checker' )
			);
		}
		if ( $last ) {
			return self::last_scan( (int) $state['last']['finished'] );
		}
		return self::make( 'grey', __( 'Nothing scanned yet. Scan site opens each public page in this browser and checks it with axe-core. It contacts only this site. Keep this tab open while it runs.', 'performant-accessibility-checker' ) );
	}

	/**
	 * The amber line for a scan whose holder went silent.
	 *
	 * @param array<string,mixed> $state The state.
	 * @return array{colour:string,text:string,fix:?string,stopped:bool}
	 */
	private static function stopped( array $state ): array {
		if ( 'inventory' === $state['phase'] ) {
			/* translators: %d: pages read so far. */
			$text = sprintf( __( 'The scan stopped while listing pages: %d read.', 'performant-accessibility-checker' ), (int) ( $state['inventory_done'] ?? 0 ) );
		} else {
			/* translators: 1: pages done, 2: pages in the scan. */
			$text = sprintf( __( 'The scan stopped at %1$d of %2$d pages.', 'performant-accessibility-checker' ), (int) ( $state['done'] ?? 0 ), (int) ( $state['total'] ?? 0 ) );
		}
		return self::make( 'amber', $text ) + array( 'stopped' => true );
	}

	/**
	 * The grey line for a scan another administrator (or this one) is running.
	 *
	 * @param array<string,mixed> $state The state.
	 * @return array{colour:string,text:string,fix:?string,figures:string,phase:string}
	 */
	private static function running( array $state ): array {
		$user = get_userdata( (int) ( $state['holder'] ?? 0 ) );
		$name = $user ? $user->display_name : __( 'another administrator', 'performant-accessibility-checker' );
		if ( 'inventory' === $state['phase'] ) {
			/* translators: %d: pages read so far. */
			$figures = sprintf( __( '%d read', 'performant-accessibility-checker' ), (int) ( $state['inventory_done'] ?? 0 ) );
			/* translators: 1: who started the scan, 2: the figures, such as "12 read". */
			$text = __( 'A scan started by %1$s is listing pages: %2$s.', 'performant-accessibility-checker' );
		} else {
			/* translators: 1: pages done, 2: pages in the scan. */
			$figures = sprintf( __( '%1$d of %2$d pages', 'performant-accessibility-checker' ), (int) ( $state['done'] ?? 0 ), (int) ( $state['total'] ?? 0 ) );
			/* translators: 1: who started the scan, 2: the figures, such as "4 of 6 pages". */
			$text = __( 'A scan started by %1$s is running: %2$s.', 'performant-accessibility-checker' );
		}
		return self::make( 'grey', sprintf( $text, $name, $figures ) ) + array(
			'figures' => $figures,
			'phase'   => $state['phase'],
		);
	}

	/**
	 * Whether every page scanned since the last scan began gave no answer (and there was at least one).
	 *
	 * @param int $started Unix time the last scan began.
	 */
	private static function no_answer( int $started ): bool {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT COUNT(*) AS n, SUM(scan_status = 'timeout') AS timeouts FROM {$table} WHERE scanned >= %s", gmdate( 'Y-m-d H:i:s', $started ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; one aggregate.
		return $row && (int) $row['n'] > 0 && (int) $row['n'] === (int) $row['timeouts'];
	}

	/**
	 * The green line, worked out from the pages table on every load.
	 *
	 * @param int $finished Unix time the last scan ended.
	 * @return array{colour:string,text:string,fix:?string}
	 */
	private static function last_scan( int $finished ): array {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$sums  = $wpdb->get_row( "SELECT COALESCE(SUM(scan_status = 'ok'),0) AS scanned, COALESCE(SUM(issues),0) AS issues, COALESCE(SUM(reviews),0) AS reviews, COALESCE(SUM(issues > 0),0) AS pages, COALESCE(SUM(scan_status IN ('timeout','http','redirect','failed')),0) AS unscanned FROM {$table}", ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Our table; one aggregate.
		$sums  = array_map( 'intval', $sums ? $sums : array() ) + array_fill_keys( array( 'scanned', 'issues', 'reviews', 'pages', 'unscanned' ), 0 );
		$n     = static fn( int $count ): string => number_format_i18n( $count );
		/* translators: 1: date, 2: pages scanned, 3: issues, 4: pages with issues, 5: reviews, 6: the "could not be scanned" part, empty or starting with a comma. */
		$text = __( 'Last scan %1$s: %2$s, %3$s on %4$s, %5$s to check by hand%6$s.', 'performant-accessibility-checker' );
		/* translators: %s: a number of pages. */
		$scanned = sprintf( _n( '%s page scanned', '%s pages scanned', $sums['scanned'], 'performant-accessibility-checker' ), $n( $sums['scanned'] ) );
		/* translators: %s: a number of issues. */
		$issues = sprintf( _n( '%s issue', '%s issues', $sums['issues'], 'performant-accessibility-checker' ), $n( $sums['issues'] ) );
		/* translators: %s: a number of pages. */
		$pages = sprintf( _n( '%s page', '%s pages', $sums['pages'], 'performant-accessibility-checker' ), $n( $sums['pages'] ) );
		$cut   = '';
		if ( $sums['unscanned'] > 0 ) {
			/* translators: %s: a number of pages. */
			$cut = ', ' . sprintf( _n( '%s page could not be scanned', '%s pages could not be scanned', $sums['unscanned'], 'performant-accessibility-checker' ), $n( $sums['unscanned'] ) );
		}
		$date = wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $finished );
		return self::make( 'green', sprintf( $text, $date, $scanned, $issues, $pages, $n( $sums['reviews'] ), $cut ) );
	}

	/**
	 * One line of the header.
	 *
	 * @param string  $colour red, amber, grey or green.
	 * @param string  $text   The line.
	 * @param ?string $fix    What to do, if anything.
	 * @return array{colour:string,text:string,fix:?string}
	 */
	private static function make( string $colour, string $text, ?string $fix = null ): array {
		return array(
			'colour' => $colour,
			'text'   => $text,
			'fix'    => $fix,
		);
	}
}
