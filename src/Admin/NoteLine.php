<?php
/**
 * The note line and its button under an ignored finding or rule (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Performant\AccessibilityChecker\IgnoreNotes;

/**
 * Reads the notes once per request (IgnoreNotes::all()) and the authors with one user query.
 */
final class NoteLine {

	/**
	 * Notes of this request, or null before the first read.
	 *
	 * @var array<string,array{note:string,user:int,time:int}>|null
	 */
	private static ?array $notes = null;

	/**
	 * Read the notes and prime the user cache for the authors of the given keys.
	 *
	 * @param string[] $keys The keys about to be shown.
	 */
	public static function prime( array $keys ): void {
		self::$notes = IgnoreNotes::all();
		$ids         = array();
		foreach ( $keys as $key ) {
			if ( isset( self::$notes[ $key ]['user'] ) ) {
				$ids[] = (int) self::$notes[ $key ]['user'];
			}
		}
		$ids = array_values( array_unique( array_filter( $ids ) ) );
		if ( $ids ) {
			get_users(
				array(
					'include' => $ids,
					'fields'  => 'all',
				)
			);
		}
	}

	/**
	 * The "Note: …" line, or an empty string when the key has no note. Escaped.
	 *
	 * @param string $key A key from IgnoreNotes.
	 */
	public static function line( string $key ): string {
		if ( null === self::$notes ) {
			self::prime( array( $key ) );
		}
		$entry = self::$notes[ $key ] ?? null;
		if ( ! $entry || '' === (string) $entry['note'] ) {
			return '';
		}
		$user = (int) $entry['user'] ? get_userdata( (int) $entry['user'] ) : false;
		$name = $user ? $user->display_name : __( 'a deleted user', 'performant-accessibility-checker' );
		$date = wp_date( (string) get_option( 'date_format' ), (int) $entry['time'] );
		/* translators: 1: the note, 2: who wrote it, 3: the date. */
		$text = __( 'Note: %1$s — %2$s, %3$s', 'performant-accessibility-checker' );
		return '<span class="perfa11y-note">' . esc_html( sprintf( $text, $entry['note'], $name, (string) $date ) ) . '</span>';
	}

	/**
	 * The Add note or Edit note button. Escaped.
	 *
	 * @param string                   $key   A key from IgnoreNotes.
	 * @param array<string,string|int> $field One data attribute: id or rule, and its value.
	 * @param string                   $title The rule's title, for the accessible name.
	 */
	public static function button( string $key, array $field, string $title ): string {
		if ( null === self::$notes ) {
			self::prime( array( $key ) );
		}
		$entry = self::$notes[ $key ] ?? null;
		$label = $entry ? __( 'Edit note', 'performant-accessibility-checker' ) : __( 'Add note', 'performant-accessibility-checker' );
		$attrs = '';
		foreach ( $field as $name => $value ) {
			$attrs .= ' data-' . esc_attr( $name ) . '="' . esc_attr( (string) $value ) . '"';
		}
		return '<button type="button" class="button button-small perfa11y-note-button"' . $attrs
			. ' data-note="' . esc_attr( $entry ? (string) $entry['note'] : '' ) . '">'
			. esc_html( $label ) . '<span class="screen-reader-text">: ' . esc_html( $title ) . '</span></button>';
	}
}
