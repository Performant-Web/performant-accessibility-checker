<?php
/**
 * The scan's state: phases, the holder and the heartbeat (SPEC F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Scan;

use Performant\AccessibilityChecker\Rules;

/**
 * One JSON object in the option `perfa11y_state`. Nothing here runs by itself: every change is made by a REST call.
 */
final class State {

	public const OPTION = 'perfa11y_state';

	/**
	 * Seconds without a call from the holder before a running scan counts as stopped.
	 */
	public const STALE_AFTER = 120;

	public const OUTCOMES = array( 'ok', 'timeout', 'http', 'redirect', 'failed' );

	/**
	 * The frame widths a scan can use (SPEC F11); the first is the default.
	 */
	public const WIDTHS = array( 1280, 390 );

	/**
	 * The stored state; keys Lifecycle keeps (`table_error`) are included.
	 *
	 * @return array<string,mixed>
	 */
	public static function get(): array {
		$state = json_decode( (string) get_option( self::OPTION, '' ), true );
		return is_array( $state ) ? $state : array();
	}

	/**
	 * The width of a state, or of its `last`; a state written before v0.2 has none and reads as 1280.
	 *
	 * @param array<string,mixed> $state The state, or its `last`.
	 */
	public static function width( array $state ): int {
		$width = (int) ( $state['width'] ?? 0 );
		return in_array( $width, self::WIDTHS, true ) ? $width : self::WIDTHS[0];
	}

	/**
	 * Whether a value is one of the widths a scan can use.
	 *
	 * @param mixed $width The value.
	 */
	public static function valid_width( $width ): bool {
		return in_array( $width, self::WIDTHS, true );
	}

	/**
	 * Store the state.
	 *
	 * @param array<string,mixed> $state The whole state.
	 */
	public static function save( array $state ): void {
		update_option( self::OPTION, wp_json_encode( $state ), false );
	}

	/**
	 * Whether a scan is in phase `inventory` or `scanning`.
	 *
	 * @param array<string,mixed>|null $state The state; read when null.
	 */
	public static function running( ?array $state = null ): bool {
		$state = $state ?? self::get();
		return in_array( $state['phase'] ?? '', array( 'inventory', 'scanning' ), true );
	}

	/**
	 * Whether the scan is running and its holder has been silent too long.
	 *
	 * @param array<string,mixed> $state The state.
	 * @param int|null            $now   Unix time; now when null.
	 */
	public static function stopped( array $state, ?int $now = null ): bool {
		return self::running( $state ) && ( $now ?? time() ) - (int) ( $state['heartbeat'] ?? 0 ) > self::STALE_AFTER;
	}

	/**
	 * Start a scan held by the current user.
	 *
	 * @param string $scope `all` or `changed`.
	 * @param int    $width The frame width, one of WIDTHS.
	 * @return array<string,mixed>
	 */
	public static function start( string $scope, int $width = 1280 ): array {
		$old   = self::get();
		$now   = time();
		$state = array(
			'id'             => (int) ( $old['id'] ?? 0 ) + 1,
			'scope'          => $scope,
			'width'          => $width,
			'phase'          => 'inventory',
			'holder'         => get_current_user_id(),
			'heartbeat'      => $now,
			'started'        => $now,
			'finished'       => 0,
			'inventory_done' => 0,
			'posts_finished' => false,
			'archives_done'  => 0,
			'total'          => 0,
			'done'           => 0,
			'outcomes'       => array_fill_keys( self::OUTCOMES, 0 ),
			'dropped'        => 0,
			'public_total'   => 0,
			'axe'            => Rules::axe_version(),
			'last'           => $old['last'] ?? array(
				'started'  => 0,
				'finished' => 0,
				'phase'    => '',
			),
		);
		if ( isset( $old['table_error'] ) ) {
			$state['table_error'] = $old['table_error'];
		}
		self::save( $state );
		return $state;
	}

	/**
	 * Mark a scan ended and remember it in `last`.
	 *
	 * @param array<string,mixed> $state The state.
	 * @param string              $phase `finished` or `cancelled`.
	 * @return array<string,mixed>
	 */
	public static function end( array $state, string $phase ): array {
		$state['phase']    = $phase;
		$state['finished'] = time();
		$state['last']     = array(
			'started'  => (int) $state['started'],
			'finished' => $state['finished'],
			'phase'    => $phase,
			'width'    => self::width( $state ),
		);
		self::save( $state );
		return $state;
	}

	/**
	 * Make a user the holder with a fresh heartbeat.
	 *
	 * @param array<string,mixed> $state The state.
	 * @param int                 $user  The user id.
	 * @return array<string,mixed>
	 */
	public static function hold( array $state, int $user ): array {
		$state['holder']    = $user;
		$state['heartbeat'] = time();
		self::save( $state );
		return $state;
	}
}
