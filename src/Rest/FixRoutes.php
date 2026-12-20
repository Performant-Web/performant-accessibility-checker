<?php
/**
 * The fix routes (SPEC §9, F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Rest;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Fixes\AltFromLibrary;
use Performant\AccessibilityChecker\Fixes\Registry;
use Performant\AccessibilityChecker\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The preview of the alt-from-library fix and the switch for every fix.
 */
final class FixRoutes {

	/**
	 * Register the fix routes.
	 */
	public static function register(): void {
		register_rest_route(
			Rest::NAMESPACE_,
			'/fixes/alt-from-library/preview',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'preview' ),
				'permission_callback' => array( Rest::class, 'permit' ),
			)
		);
		Rest::register_posts(
			self::class,
			array(
				'/fixes' => array(
					'fix',
					array(
						'fix' => Rest::required_arg( 'string' ),
						'on'  => Rest::required_arg( 'boolean' ),
					),
				),
			)
		);
	}

	/**
	 * GET /fixes/alt-from-library/preview.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview() {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		return new WP_REST_Response( AltFromLibrary::preview() + array( 'on' => Registry::is_on( 'alt-from-library' ) ) );
	}

	/**
	 * POST /fixes: switch a fix on or off; the log gets an entry only when the state changes.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function fix( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$fix = (string) $request['fix'];
		if ( ! isset( Registry::FIXES[ $fix ] ) ) {
			return Rest::error( 'perfa11y_unknown_fix', 400, __( 'This fix does not exist.', 'performant-accessibility-checker' ) );
		}
		$on = (bool) $request['on'];
		if ( Registry::is_on( $fix ) !== $on ) {
			Registry::set( $fix, $on );
			Events::record(
				'fix',
				array(
					'fix' => $fix,
					'on'  => $on,
				)
			);
		}
		return new WP_REST_Response(
			array(
				'fix' => $fix,
				'on'  => $on,
			)
		);
	}
}
