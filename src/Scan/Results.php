<?php
/**
 * Checking and storing one page's outcome (SPEC F3, §13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Scan;

use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Rules;
use WP_Error;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Everything in a result is untrusted text: it is checked, held to range and cut before it is stored.
 */
final class Results {

	private const OUTCOMES = array( 'ok', 'timeout', 'http', 'redirect', 'failed' );

	/**
	 * Check one page's outcome and store it.
	 *
	 * @param int                 $page_id The page row.
	 * @param array<string,mixed> $body    The decoded request body.
	 * @return array{scan_status:string,was_queued:bool,dropped:int,counters:array<string,int>}|WP_Error
	 */
	public static function store( int $page_id, array $body ) {
		$token = $body['token'] ?? null;
		if ( ! is_string( $token ) ) {
			return self::bad( 'perfa11y_bad_result', 400 );
		}
		if ( $page_id < 1 || Token::verify( $token ) !== $page_id ) {
			return self::bad( 'perfa11y_bad_token', 403 );
		}
		if ( null === Pages::find( $page_id ) ) {
			return self::bad( 'perfa11y_no_page', 404 );
		}
		$width = $body['width'] ?? State::WIDTHS[0];
		if ( ! State::valid_width( $width ) ) {
			return self::refused();
		}
		$checked = self::check( $body );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}

		global $wpdb;
		$pages      = Lifecycle::table( 'pages' );
		$was_queued = 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$pages} SET queued = 0 WHERE id = %d AND queued = 1", $page_id ) );
		$state      = State::get();
		if ( $was_queued && 'scanning' === ( $state['phase'] ?? '' ) ) {
			$width = State::width( $state );
		}
		$wpdb->update(
			$pages,
			array(
				'scan_status' => $checked['status'],
				'scan_detail' => $checked['detail'],
				'scanned'     => gmdate( 'Y-m-d H:i:s' ),
				'scan_width'  => (int) $width,
			),
			array( 'id' => $page_id )
		);
		Findings::replace( $page_id, $checked['findings'] );
		$counters = Findings::recount( $page_id );

		/**
		 * Fires after one page's outcome is stored.
		 *
		 * @param int                $page_id     The page row.
		 * @param string             $scan_status The row's new status.
		 * @param array<string,int>  $counters    issues, reviews, elements, worst.
		 */
		do_action( 'perfa11y_page_scanned', $page_id, $checked['status'], $counters );

		return array(
			'scan_status' => $checked['status'],
			'was_queued'  => $was_queued,
			'dropped'     => $checked['dropped'],
			'counters'    => $counters,
		);
	}

	/**
	 * Check the fields of a body.
	 *
	 * @param array<string,mixed> $body The decoded request body.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function check( array $body ) {
		$outcome = $body['outcome'] ?? null;
		if ( ! is_string( $outcome ) || ! in_array( $outcome, self::OUTCOMES, true ) ) {
			return self::refused();
		}
		$result = array(
			'status'   => $outcome,
			'detail'   => null,
			'findings' => array(),
			'dropped'  => 0,
		);
		switch ( $outcome ) {
			case 'http':
				$code = $body['status'] ?? null;
				if ( ! is_int( $code ) || $code < 100 || $code > 599 ) {
					return self::refused();
				}
				$result['detail'] = (string) $code;
				return $result;
			case 'redirect':
				return self::with_string( $result, $body, 'target', 255 );
			case 'failed':
				return self::with_string( $result, $body, 'message', 255 );
			case 'ok':
				$axe = self::text( $body['axe'] ?? null, 20 );
				if ( null === $axe || ! isset( $body['findings'] ) || ! is_array( $body['findings'] ) ) {
					return self::refused();
				}
				return self::with_findings( $result, array_values( $body['findings'] ) );
		}
		return $result;
	}

	/**
	 * Put a required, cut string in `detail`.
	 *
	 * @param array<string,mixed> $result The result so far.
	 * @param array<string,mixed> $body   The body.
	 * @param string              $field  The field.
	 * @param int                 $max    Longest, in characters.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function with_string( array $result, array $body, string $field, int $max ) {
		$text = self::text( $body[ $field ] ?? null, $max );
		if ( null === $text ) {
			return self::refused();
		}
		$result['detail'] = $text;
		return $result;
	}

	/**
	 * Check the findings of an `ok` result.
	 *
	 * @param array<string,mixed> $result   The result so far.
	 * @param array<int,mixed>    $findings The raw list.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function with_findings( array $result, array $findings ) {
		$seen = array();
		foreach ( $findings as $raw ) {
			$finding = self::finding( $raw );
			if ( null === $finding ) {
				return self::refused();
			}
			if ( ! Rules::has( $finding['rule'] ) ) {
				++$result['dropped'];
				continue;
			}
			$key = $finding['rule'] . '|' . $finding['kind'];
			if ( isset( $seen[ $key ] ) ) {
				return self::refused();
			}
			$seen[ $key ]         = true;
			$result['findings'][] = $finding;
		}
		return $result;
	}

	/**
	 * One finding, put right, or null when it must be refused.
	 *
	 * @param mixed $raw One entry of `findings`.
	 * @return array<string,mixed>|null
	 */
	private static function finding( $raw ): ?array {
		if ( ! is_array( $raw ) || ! is_string( $raw['rule'] ?? null ) || ! in_array( $raw['kind'] ?? null, array( 'issue', 'review' ), true ) ) {
			return null;
		}
		$impact   = $raw['impact'] ?? null;
		$elements = $raw['elements'] ?? null;
		if ( ! is_int( $impact ) || ! is_int( $elements ) || $impact < 0 || $elements < 1 ) {
			return null;
		}
		$samples = self::samples( $raw['samples'] ?? null );
		if ( null === $samples ) {
			return null;
		}
		return array(
			'rule'     => $raw['rule'],
			'kind'     => $raw['kind'],
			'impact'   => min( 4, $impact ),
			'elements' => min( 65535, $elements ),
			'samples'  => $samples,
		);
	}

	/**
	 * The first 5 samples with each field cut, or null when the shape is wrong.
	 *
	 * @param mixed $raw The `samples` field.
	 * @return array<int,array<string,string>>|null
	 */
	private static function samples( $raw ): ?array {
		if ( ! is_array( $raw ) ) {
			return null;
		}
		$out = array();
		foreach ( array_slice( array_values( $raw ), 0, 5 ) as $sample ) {
			if ( ! is_array( $sample ) ) {
				return null;
			}
			$row = array();
			foreach ( array(
				'target'  => 255,
				'html'    => 300,
				'summary' => 300,
			) as $field => $max ) {
				$text = self::text( $sample[ $field ] ?? '', $max );
				if ( null === $text ) {
					return null;
				}
				$row[ $field ] = $text;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * A string cut to a number of UTF-8 characters, or null when the value is not a string.
	 *
	 * @param mixed $value The value.
	 * @param int   $max   Longest, in characters.
	 */
	private static function text( $value, int $max ): ?string {
		return is_string( $value ) ? mb_substr( $value, 0, $max, 'UTF-8' ) : null;
	}

	/**
	 * A 400 for a body that must not be stored.
	 */
	private static function refused(): WP_Error {
		return self::bad( 'perfa11y_bad_result', 400 );
	}

	/**
	 * An error in CORE C4's shape.
	 *
	 * @param string $code   Error code.
	 * @param int    $status HTTP status.
	 */
	private static function bad( string $code, int $status ): WP_Error {
		return new WP_Error( $code, $code, array( 'status' => $status ) );
	}
}
