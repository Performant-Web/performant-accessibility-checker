<?php
/**
 * The fix routes (SPEC §9, F6, F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Rest;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Fixes\AltFromLibrary;
use Performant\AccessibilityChecker\Fixes\PageFixes;
use Performant\AccessibilityChecker\Fixes\Preview;
use Performant\AccessibilityChecker\Fixes\Registry;
use Performant\AccessibilityChecker\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The preview of each fix and the switch for every fix.
 */
final class FixRoutes {

	/**
	 * Register the fix routes.
	 */
	public static function register(): void {
		register_rest_route(
			Rest::NAMESPACE_,
			'/fixes/(?P<slug>[a-z-]+)/preview',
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
	 * GET /fixes/<slug>/preview: what the fix would change; writes nothing.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function preview( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$slug = (string) $request['slug'];
		if ( ! isset( Registry::FIXES[ $slug ] ) ) {
			return Rest::error( 'perfa11y_unknown_fix', 404, __( 'This fix does not exist.', 'performant-accessibility-checker' ) );
		}
		if ( self::unavailable( $slug, true ) ) {
			return self::unavailable_error();
		}
		$answer = 'alt-from-library' === $slug ? AltFromLibrary::preview() : Preview::for( $slug );
		$extra  = array( 'on' => Registry::is_on( $slug ) );
		if ( PageFixes::class === Registry::FIXES[ $slug ] ) {
			$extra['available'] = true; // The unavailable case answered 409 above.
		}
		return new WP_REST_Response( $answer + $extra );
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
		if ( self::unavailable( $fix, $on ) ) {
			return self::unavailable_error();
		}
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

	/**
	 * Whether a page-wide fix is wanted on a site that cannot run it.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $on   Whether it is being switched on (or previewed).
	 */
	private static function unavailable( string $slug, bool $on ): bool {
		return $on && PageFixes::class === Registry::FIXES[ $slug ] && ! PageFixes::available();
	}

	/**
	 * The 409 for a page-wide fix without WordPress 6.9.
	 */
	private static function unavailable_error(): WP_Error {
		return Rest::error( 'perfa11y_fix_unavailable', 409, __( 'Needs WordPress 6.9.', 'performant-accessibility-checker' ) );
	}
}
