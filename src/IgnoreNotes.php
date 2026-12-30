<?php
/**
 * Notes on ignored findings: who wrote them and when (SPEC F4, §9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\Core\Events;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * One autoload-off option holding at most 2,000 notes. A finding's key is the findings table's unique key,
 * so a note survives "Scan this page", which replaces the rows but keeps the ignore.
 */
final class IgnoreNotes {

	public const OPTION = 'perfa11y_ignore_notes';

	public const MAX_NOTES = 2000;

	public const MAX_LENGTH = 200;

	/**
	 * Every note, by key: note, user, time.
	 *
	 * @return array<string,array{note:string,user:int,time:int}>
	 */
	public static function all(): array {
		$notes = get_option( self::OPTION, array() );
		return is_array( $notes ) ? $notes : array();
	}

	/**
	 * The key of a rule ignored everywhere.
	 *
	 * @param string $rule Rule id.
	 */
	public static function rule_key( string $rule ): string {
		return 'rule:' . $rule;
	}

	/**
	 * The key of one finding on its page.
	 *
	 * @param int    $page_id The page row.
	 * @param string $rule    Rule id.
	 * @param string $kind    issue or review.
	 */
	public static function finding_key( int $page_id, string $rule, string $kind ): string {
		return 'finding:' . $page_id . ':' . $rule . ':' . $kind;
	}

	/**
	 * One note, or null.
	 *
	 * @param string $key A key from rule_key() or finding_key().
	 * @return array{note:string,user:int,time:int}|null
	 */
	public static function read( string $key ): ?array {
		return self::all()[ $key ] ?? null;
	}

	/**
	 * Delete a note, when an ignore stops.
	 *
	 * @param string $key A key from rule_key() or finding_key().
	 */
	public static function forget( string $key ): void {
		$notes = self::all();
		if ( isset( $notes[ $key ] ) ) {
			unset( $notes[ $key ] );
			update_option( self::OPTION, $notes, false );
		}
	}

	/**
	 * The notes whose rule is still ignored everywhere or whose finding still exists ignored (one query).
	 *
	 * @param array<string,array{note:string,user:int,time:int}> $notes The notes.
	 * @return array<string,array{note:string,user:int,time:int}>
	 */
	public static function pruned( array $notes ): array {
		global $wpdb;
		$table = Lifecycle::table( 'findings' );
		$keep  = array();
		foreach ( Findings::ignored_rules() as $rule ) {
			$keep[ self::rule_key( $rule ) ] = true;
		}
		foreach ( (array) $wpdb->get_results( "SELECT page_id, rule, kind FROM {$table} WHERE ignored = 1", ARRAY_A ) as $row ) {
			$keep[ self::finding_key( (int) $row['page_id'], (string) $row['rule'], (string) $row['kind'] ) ] = true;
		}
		return array_intersect_key( $notes, $keep );
	}

	/**
	 * POST /ignore-note: write, change or delete a note (SPEC F4).
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function route( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$has_id   = null !== $request->get_param( 'id' );
		$has_rule = null !== $request->get_param( 'rule' );
		if ( $has_id === $has_rule ) {
			return Rest::error( 'perfa11y_bad_note', 400, __( 'Say which finding or which rule the note is for.', 'performant-accessibility-checker' ) );
		}
		$note = trim( sanitize_text_field( (string) $request['note'] ) );
		if ( mb_strlen( $note ) > self::MAX_LENGTH ) {
			return Rest::error( 'perfa11y_note_too_long', 400, __( 'A note can have at most 200 characters.', 'performant-accessibility-checker' ) );
		}
		$target = $has_id ? self::finding_target( (int) $request['id'] ) : self::rule_target( (string) $request['rule'] );
		if ( $target instanceof WP_Error ) {
			return $target;
		}
		return self::store( $target['key'], $note, $target['data'] );
	}

	/**
	 * The key and event data for a finding, or the refusal.
	 *
	 * @param int $id The finding row.
	 * @return array{key:string,data:array<string,mixed>}|WP_Error
	 */
	private static function finding_target( int $id ) {
		$finding = Findings::find( $id );
		if ( ! $finding ) {
			return Rest::error( 'perfa11y_no_finding', 404, __( 'This finding is no longer in the list.', 'performant-accessibility-checker' ) );
		}
		if ( 1 !== (int) $finding['ignored'] ) {
			return Rest::error( 'perfa11y_not_ignored', 409, __( 'Ignore this finding before adding a note.', 'performant-accessibility-checker' ) );
		}
		if ( in_array( $finding['rule'], Findings::ignored_rules(), true ) ) {
			return Rest::error( 'perfa11y_rule_ignored', 409, __( 'This rule is ignored everywhere. Add the note to the rule on the Issues tab.', 'performant-accessibility-checker' ) );
		}
		return array(
			'key'  => self::finding_key( (int) $finding['page_id'], (string) $finding['rule'], (string) $finding['kind'] ),
			'data' => array(
				'rule' => (string) $finding['rule'],
				'page' => (int) $finding['page_id'],
			),
		);
	}

	/**
	 * The key and event data for a rule ignored everywhere, or the refusal.
	 *
	 * @param string $rule Rule id.
	 * @return array{key:string,data:array<string,mixed>}|WP_Error
	 */
	private static function rule_target( string $rule ) {
		if ( ! Rules::has( $rule ) ) {
			return Rest::error( 'perfa11y_unknown_rule', 400, __( 'This rule is not one the checker knows.', 'performant-accessibility-checker' ) );
		}
		if ( ! in_array( $rule, Findings::ignored_rules(), true ) ) {
			return Rest::error( 'perfa11y_not_ignored', 409, __( 'Ignore this rule everywhere before adding a note.', 'performant-accessibility-checker' ) );
		}
		return array(
			'key'  => self::rule_key( $rule ),
			'data' => array( 'rule' => $rule ),
		);
	}

	/**
	 * Prune, apply the cap, store and log.
	 *
	 * @param string              $key  The note's key.
	 * @param string              $note The sanitized note; empty deletes.
	 * @param array<string,mixed> $data The event's rule and page.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function store( string $key, string $note, array $data ) {
		$notes  = self::pruned( self::all() );
		$before = $notes[ $key ]['note'] ?? null;
		if ( '' === $note ) {
			unset( $notes[ $key ] );
		} elseif ( null === $before && count( $notes ) >= self::MAX_NOTES ) {
			return Rest::error( 'perfa11y_too_many_notes', 409, __( 'There are too many notes. Delete one first.', 'performant-accessibility-checker' ) );
		}
		$entry = array(
			'note' => $note,
			'user' => get_current_user_id(),
			'time' => time(),
		);
		if ( '' !== $note ) {
			$notes[ $key ] = $entry;
		}
		update_option( self::OPTION, $notes, false );
		if ( $note !== (string) $before ) {
			$data['note'] = '' === $note ? 'removed' : ( null === $before ? 'added' : 'changed' );
			Events::record( 'note', $data );
		}
		return new WP_REST_Response( array( 'key' => $key ) + $entry );
	}
}
