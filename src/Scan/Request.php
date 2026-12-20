<?php
/**
 * The front-end side of a scan request (SPEC F2).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Scan;

use Performant\AccessibilityChecker\Pages;

/**
 * Acts only on a front-end request carrying a valid `perfa11y_scan` token: makes it a logged-out,
 * uncached, noindex request and prints the scanner (or a one-line report) at the footer. Without the
 * argument, or with a bad token, it does nothing at all.
 */
final class Request {

	/**
	 * The query argument that carries the token.
	 */
	public const ARG = 'perfa11y_scan';

	/**
	 * The page row id the valid token is for, or 0.
	 *
	 * @var int
	 */
	private static int $page_id = 0;

	/**
	 * The token being served.
	 *
	 * @var string
	 */
	private static string $token = '';

	/**
	 * Look for the argument; hook up only when the token is valid.
	 */
	public static function init(): void {
		self::$page_id = 0;
		self::$token   = '';
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || defined( 'WP_CLI' ) || defined( 'REST_REQUEST' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed token is the check.
		$token = isset( $_GET[ self::ARG ] ) && is_string( $_GET[ self::ARG ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::ARG ] ) ) : null;
		if ( null === $token ) {
			return;
		}
		$page_id = Token::verify( $token );
		if ( 0 === $page_id ) {
			return;
		}
		self::$page_id = $page_id;
		self::$token   = $token;

		add_filter( 'determine_current_user', '__return_false', 9999 );
		if ( isset( $GLOBALS['current_user'] ) && $GLOBALS['current_user'] instanceof \WP_User && $GLOBALS['current_user']->ID ) {
			wp_set_current_user( 0 );
		}
		add_action( 'send_headers', array( self::class, 'send_headers' ) );
		add_action( 'wp_footer', array( self::class, 'print_footer' ), 9999 );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- The name page-cache plugins read.
		}
	}

	/**
	 * Keep the response out of caches and search results.
	 */
	public static function send_headers(): void {
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
	}

	/**
	 * Print the first matching line of F2's table.
	 */
	public static function print_footer(): void {
		if ( 0 === self::$page_id ) {
			return;
		}
		/**
		 * The response status the scan request reports on. Exists so a test can stand in for the web server's status line (CLI cannot set one after output).
		 *
		 * @param bool|int $status The status code, or false when PHP has none.
		 */
		$status = (int) apply_filters( 'perfa11y_scan_response_status', http_response_code() );
		if ( $status && 200 !== $status ) {
			self::print_message(
				array(
					'outcome' => 'http',
					'status'  => $status,
				)
			);
			return;
		}

		$row     = Pages::find( self::$page_id );
		$request = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared and JSON-encoded.
		if ( null === $row || self::comparable( $request ) !== self::comparable( (string) $row['url'] ) ) {
			self::print_message(
				array(
					'outcome' => 'redirect',
					'target'  => self::answered_address( $request ),
				)
			);
			return;
		}

		// Written directly: a scan request is the one place the scanner appears, and it must not be queued or filtered by other code.
		$axe    = plugins_url( 'assets/vendor/axe/axe.min.js', PERFA11Y_FILE ) . '?ver=4.14.1';
		$runner = plugins_url( 'assets/runner.js', PERFA11Y_FILE ) . '?ver=' . PERFA11Y_VERSION;
		echo '<script src="' . esc_url( $axe ) . '"></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
		echo '<script src="' . esc_url( $runner ) . '" data-token="' . esc_attr( self::$token ) . '" data-page="' . esc_attr( (string) self::$page_id ) . '" data-origin="' . esc_attr( self::admin_origin() ) . '"></script>' . "\n"; // phpcs:ignore WordPress.WP.EnqueuedResources.NonEnqueuedScript
	}

	/**
	 * An address as compared by line 2: the path without one trailing slash, then the query string with
	 * every `perfa11y_scan` pair removed. The host is not compared.
	 *
	 * @param string $url An address or a request URI.
	 */
	public static function comparable( string $url ): string {
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( str_ends_with( $path, '/' ) ) {
			$path = substr( $path, 0, -1 );
		}
		$query = self::strip_arg( (string) wp_parse_url( $url, PHP_URL_QUERY ) );
		return $path . ( '' === $query ? '' : '?' . $query );
	}

	/**
	 * A query string without the scan argument, the other pairs kept in order.
	 *
	 * @param string $query A raw query string.
	 */
	private static function strip_arg( string $query ): string {
		$pairs = array_filter(
			'' === $query ? array() : explode( '&', $query ),
			static fn( string $pair ): bool => ! str_starts_with( $pair, self::ARG . '=' )
		);
		return implode( '&', $pairs );
	}

	/**
	 * The address that answered: the home URL's scheme, host and port, then the request without the argument.
	 *
	 * @param string $request The request URI.
	 */
	private static function answered_address( string $request ): string {
		$path  = (string) wp_parse_url( $request, PHP_URL_PATH );
		$query = self::strip_arg( (string) wp_parse_url( $request, PHP_URL_QUERY ) );
		return self::origin_of( home_url() ) . $path . ( '' === $query ? '' : '?' . $query );
	}

	/**
	 * The admin's origin, the only one the report is posted to.
	 */
	private static function admin_origin(): string {
		return self::origin_of( admin_url() );
	}

	/**
	 * Scheme, host and port of an address.
	 *
	 * @param string $url An address.
	 */
	private static function origin_of( string $url ): string {
		$parts = (array) wp_parse_url( $url );
		return ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * A one-line script that reports to the admin window.
	 *
	 * @param array<string,mixed> $message The message without its token.
	 */
	private static function print_message( array $message ): void {
		$flags = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
		$json  = wp_json_encode( array( 'token' => self::$token ) + $message, $flags );
		$to    = wp_json_encode( self::admin_origin(), $flags );
		echo '<script>window.parent.postMessage(' . $json . ',' . $to . ');</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with the tag-safe flags.
	}
}
