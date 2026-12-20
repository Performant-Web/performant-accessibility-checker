<?php
/**
 * The event log: scan summaries, ignores and fix switches (CORE C6, SPEC §9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Core;

/**
 * One autoload-off option holding at most 500 entries, each kept for 30 days. Entries hold no visitor data:
 * `user` is the id of the administrator who acted.
 */
final class Events {

	/**
	 * The option that holds the log, oldest entry first.
	 */
	public const OPTION = 'perfa11y_log';

	/**
	 * The most entries kept.
	 */
	public const MAX_ENTRIES = 500;

	/**
	 * How many days an entry is kept.
	 */
	public const KEEP_DAYS = 30;

	/**
	 * Append an entry, then drop what is too old or beyond the cap.
	 *
	 * @param string               $kind One of "scan", "ignore", "unignore", "fix".
	 * @param array<string, mixed> $data Only ints, strings and lists of them.
	 */
	public static function record( string $kind, array $data = array() ): void {
		$now     = time();
		$entries = self::load();

		$entries[] = array(
			't'    => $now,
			'kind' => $kind,
			'user' => get_current_user_id(),
			'data' => $data,
		);

		update_option( self::OPTION, self::prune( $entries, $now ), false );
	}

	/**
	 * The newest entries, newest first. For equal times, the later-recorded one comes first.
	 *
	 * @param int $limit How many to return.
	 * @return array<int, array{t: int, kind: string, user: int, data: array<string, mixed>}>
	 */
	public static function recent( int $limit = 20 ): array {
		$entries = array_reverse( self::load() );
		// PHP 8's sort is stable, so equal times keep the reversed (later-recorded first) order.
		usort(
			$entries,
			static function ( array $a, array $b ): int {
				return $b['t'] <=> $a['t'];
			}
		);
		return array_slice( $entries, 0, max( 0, $limit ) );
	}

	/**
	 * Remove the log, for uninstall and tests.
	 */
	public static function clear(): void {
		delete_option( self::OPTION );
	}

	/**
	 * The stored entries, oldest first.
	 *
	 * @return array<int, array{t: int, kind: string, user: int, data: array<string, mixed>}>
	 */
	private static function load(): array {
		$value = get_option( self::OPTION, array() );
		return is_array( $value ) ? array_values( $value ) : array();
	}

	/**
	 * Drop entries older than KEEP_DAYS, then the oldest beyond MAX_ENTRIES. Oldest by time; ties keep record order.
	 *
	 * @param array<int, array<string, mixed>> $entries Entries in record order.
	 * @param int                              $now     The current time.
	 * @return array<int, array<string, mixed>>
	 */
	private static function prune( array $entries, int $now ): array {
		$cutoff = $now - self::KEEP_DAYS * DAY_IN_SECONDS;
		$kept   = array_values(
			array_filter(
				$entries,
				static function ( array $entry ) use ( $cutoff ): bool {
					return $entry['t'] >= $cutoff;
				}
			)
		);

		usort(
			$kept,
			static function ( array $a, array $b ): int {
				return $a['t'] <=> $b['t'];
			}
		);
		return array_slice( $kept, -self::MAX_ENTRIES );
	}
}
