<?php
/**
 * The scan token (SPEC F2).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Scan;

/**
 * Issues and verifies `<page id>.<expiry>.<signature>`. The signature ties a token to one site of a
 * network, one page row and one expiry; it signs nobody in.
 */
final class Token {

	/**
	 * Seconds a token lives.
	 */
	public const LIFETIME = 300;

	/**
	 * Make a token for one pages-table row.
	 *
	 * @param int      $page_id The row's id.
	 * @param int|null $now     Unix time; the current time when null.
	 */
	public static function issue( int $page_id, ?int $now = null ): string {
		$expiry = ( $now ?? time() ) + self::LIFETIME;
		return $page_id . '.' . $expiry . '.' . self::sign( $page_id, $expiry );
	}

	/**
	 * The row a token is for.
	 *
	 * @param string   $token A token.
	 * @param int|null $now   Unix time; the current time when null.
	 * @return int The page id, or 0 when the token is malformed, forged or past its expiry.
	 */
	public static function verify( string $token, ?int $now = null ): int {
		if ( ! preg_match( '/^([1-9][0-9]{0,18})\.([0-9]{1,12})\.([0-9a-f]{64})$/', $token, $parts ) ) {
			return 0;
		}
		$page_id = (int) $parts[1];
		$expiry  = (int) $parts[2];
		if ( $page_id < 1 || ! hash_equals( self::sign( $page_id, $expiry ), $parts[3] ) ) {
			return 0;
		}
		return ( $now ?? time() ) > $expiry ? 0 : $page_id;
	}

	/**
	 * The signature for a page id and an expiry on the current site.
	 *
	 * @param int $page_id The row's id.
	 * @param int $expiry  Unix time.
	 */
	private static function sign( int $page_id, int $expiry ): string {
		return hash_hmac( 'sha256', get_current_blog_id() . '|' . $page_id . '|' . $expiry, wp_salt( 'nonce' ) );
	}
}
