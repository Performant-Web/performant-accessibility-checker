<?php
/**
 * The editor panel's route (SPEC §9, F9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Rest;

use Performant\AccessibilityChecker\Editor\PostReport;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Rest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * GET /editor/<post id>.
 */
final class EditorRoutes {

	/**
	 * Register the route.
	 */
	public static function register(): void {
		register_rest_route(
			Rest::NAMESPACE_,
			'/editor/(?P<id>\d+)',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'report' ),
				'permission_callback' => array( Rest::class, 'permit' ),
			)
		);
	}

	/**
	 * GET /editor/<id>.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function report( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$id   = (int) $request['id'];
		$post = get_post( $id );
		if ( ! $post || 'attachment' === $post->post_type || ! in_array( $post->post_type, Inventory::post_types(), true ) ) {
			return Rest::error( 'perfa11y_no_post', 404, __( 'This post does not exist.', 'performant-accessibility-checker' ) );
		}
		if ( ! current_user_can( 'edit_post', $id ) ) {
			return Rest::error( 'perfa11y_cannot_edit', 403, __( 'You are not allowed to edit this post.', 'performant-accessibility-checker' ) );
		}
		return new WP_REST_Response( PostReport::for_post( $post ) );
	}
}
