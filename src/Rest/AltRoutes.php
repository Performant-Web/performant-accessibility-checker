<?php
/**
 * The alt text routes (SPEC §9, F5).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Rest;

use Performant\AccessibilityChecker\AltText\Editor;
use Performant\AccessibilityChecker\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;


/**
 * The alt text routes (SPEC F5).
 */
final class AltRoutes {

	/**
	 * Register the alt text routes.
	 */
	public static function register(): void {
		$common = array( 'permission_callback' => array( Rest::class, 'permit' ) );
		register_rest_route(
			Rest::NAMESPACE_,
			'/alt',
			$common + array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'alt_save' ),
				'args'     => array(
					'id'  => Rest::required_arg( 'integer' ),
					'alt' => Rest::required_arg( 'string' ),
				),
			)
		);
		register_rest_route(
			Rest::NAMESPACE_,
			'/alt/(?P<id>\d+)',
			$common + array(
				'methods'  => 'DELETE',
				'callback' => array( self::class, 'alt_undo' ),
			)
		);
		register_rest_route(
			Rest::NAMESPACE_,
			'/alt/decorative',
			$common + array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'alt_decorative' ),
				'args'     => array(
					'ids' => array(
						'items'    => array( 'type' => 'integer' ),
						'minItems' => 1,
					) + Rest::required_arg( 'array' ),
					'on'  => Rest::required_arg( 'boolean' ),
				),
			)
		);
	}

	/**
	 * POST /alt.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function alt_save( WP_REST_Request $request ) {
		return self::alt_answer( static fn() => Editor::save( (int) $request['id'], (string) $request['alt'] ) );
	}

	/**
	 * DELETE /alt/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function alt_undo( WP_REST_Request $request ) {
		return self::alt_answer( static fn() => Editor::undo( (int) $request['id'] ) );
	}

	/**
	 * POST /alt/decorative.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function alt_decorative( WP_REST_Request $request ) {
		return self::alt_answer( static fn() => Editor::decorative( (array) $request['ids'], (bool) $request['on'] ) );
	}

	/**
	 * The cleaned rule, then the editor's answer.
	 *
	 * @param callable $run The Editor call; not made once the plugin has cleaned up.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	private static function alt_answer( callable $run ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$answer = $run();
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer );
	}
}
