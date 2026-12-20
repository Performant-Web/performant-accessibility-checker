<?php
/**
 * The status header and the limits sentence (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\Scan\State;

/**
 * Works out the one line above the tabs. Milestone 1 has the first match of four lines; the rest follow in milestone 2.
 */
final class Status {

	/**
	 * The limits sentence, shown on every tab.
	 */
	public static function limits(): string {
		return __( 'Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law.', 'performant-accessibility-checker' );
	}

	/**
	 * The header line, first match wins; null when no line applies yet.
	 *
	 * @return array{colour:string,text:string,fix:?string}|null
	 */
	public static function line(): ?array {
		$state = State::get();

		if ( get_site_option( Lifecycle::CLEANED_OPTION ) ) {
			return self::make( 'red', __( "The plugin's data was removed by cleanup. Deactivate and activate it to start again.", 'performant-accessibility-checker' ) );
		}
		if ( ! empty( $state['table_error'] ) ) {
			/* translators: %s: the database error. */
			return self::make( 'red', sprintf( __( "The plugin's tables could not be created: %s", 'performant-accessibility-checker' ), $state['table_error'] ) );
		}
		if ( State::running( $state ) ) {
			return null;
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
		if ( empty( $state['last']['finished'] ) ) {
			return self::make( 'grey', __( 'Nothing scanned yet. Scan site opens each public page in this browser and checks it with axe-core. It contacts only this site. Keep this tab open while it runs.', 'performant-accessibility-checker' ) );
		}
		return null;
	}

	/**
	 * One line of the header.
	 *
	 * @param string  $colour red, amber or grey.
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
