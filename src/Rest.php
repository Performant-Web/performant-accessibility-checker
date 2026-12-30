<?php
/**
 * The REST routes for ignoring and status (SPEC §9, F4, F7); the scan and alt text routes are in Rest\ScanRoutes and Rest\AltRoutes.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\Rest\AltRoutes;
use Performant\AccessibilityChecker\Rest\EditorRoutes;
use Performant\AccessibilityChecker\Rest\FixRoutes;
use Performant\AccessibilityChecker\Rest\ScanRoutes;
use Performant\AccessibilityChecker\Scan\State;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Every route does one bounded step and answers. The permission callback is the capability; the REST cookie
 * nonce makes a request without it run as logged out (401).
 */
final class Rest {

	public const NAMESPACE_ = 'performant-a11y/v1';
	public const MAX_BODY   = 1048576;

	/**
	 * Hook the routes.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( self::class, 'register_routes' ) );
	}

	/**
	 * The capability every route needs.
	 */
	public static function capability(): string {
		/**
		 * Filters the capability that opens the plugin's screens and routes.
		 *
		 * @param string $capability Default `manage_options`.
		 */
		return (string) apply_filters( 'perfa11y_capability', 'manage_options' );
	}

	/**
	 * Permission for a route: the capability.
	 *
	 * @return true|WP_Error
	 */
	public static function permit() {
		return current_user_can( self::capability() )
			? true
			: new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'performant-accessibility-checker' ), array( 'status' => is_user_logged_in() ? 403 : 401 ) );
	}

	/**
	 * Register the routes.
	 */
	public static function register_routes(): void {
		ScanRoutes::register();
		AltRoutes::register();
		FixRoutes::register();
		EditorRoutes::register();
		$on     = self::required_arg( 'boolean' );
		$routes = array(
			'/findings/ignore' => array(
				'findings_ignore',
				array(
					'id' => self::required_arg( 'integer' ),
					'on' => $on,
				),
			),
			'/rules/ignore'    => array(
				'rules_ignore',
				array(
					'rule' => self::required_arg( 'string' ),
					'on'   => $on,
				),
			),
			'/settings'        => array(
				'settings',
				array( 'keep_data' => self::required_arg( 'boolean' ) ),
			),
		);
		self::register_posts( self::class, $routes );
		self::register_posts(
			IgnoreNotes::class,
			array(
				'/ignore-note' => array(
					'route',
					array( 'note' => self::required_arg( 'string' ) ) + array(
						'id'   => array( 'type' => 'integer' ),
						'rule' => array( 'type' => 'string' ),
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'status' ),
				'permission_callback' => array( self::class, 'permit' ),
			)
		);
	}

	/**
	 * Register POST routes behind the capability.
	 *
	 * @param class-string                                                  $owner  The class holding the callbacks.
	 * @param array<non-falsy-string,array{0:string,1:array<string,mixed>}> $routes Route => callback name and arguments.
	 */
	public static function register_posts( string $owner, array $routes ): void {
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NAMESPACE_,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( $owner, $def[0] ),
					'permission_callback' => array( self::class, 'permit' ),
					'args'                => $def[1],
				)
			);
		}
	}

	/**
	 * A required argument of one type.
	 *
	 * @param string $type The JSON type.
	 * @return array{type:string,required:bool}
	 */
	public static function required_arg( string $type ): array {
		return array(
			'type'     => $type,
			'required' => true,
		);
	}

	/**
	 * POST /rules/ignore: ignore a rule everywhere, or stop (SPEC F4).
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rules_ignore( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$rule = (string) $request['rule'];
		if ( ! Rules::has( $rule ) ) {
			return self::error( 'perfa11y_unknown_rule', 400, __( 'This rule is not one the checker knows.', 'performant-accessibility-checker' ) );
		}
		$on = (bool) $request['on'];
		return new WP_REST_Response(
			array(
				'rule'  => $rule,
				'on'    => $on,
				'pages' => Findings::ignore_rule( $rule, $on ),
			)
		);
	}

	/**
	 * POST /findings/ignore: ignore one finding on its page, or stop (SPEC F4).
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function findings_ignore( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$id      = (int) $request['id'];
		$finding = Findings::find( $id );
		if ( ! $finding ) {
			return self::error( 'perfa11y_no_finding', 404, __( 'This finding is no longer in the list.', 'performant-accessibility-checker' ) );
		}
		if ( in_array( $finding['rule'], Findings::ignored_rules(), true ) ) {
			return self::error( 'perfa11y_rule_ignored', 409, __( 'This rule is ignored everywhere. Stop ignoring it on the Issues tab.', 'performant-accessibility-checker' ) );
		}
		$on = (bool) $request['on'];
		return new WP_REST_Response(
			array(
				'id'       => $id,
				'on'       => $on,
				'counters' => Findings::ignore_one( $id, $on ),
			)
		);
	}

	/**
	 * POST /settings: the Keep data box (SPEC F7, §14).
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$keep = (bool) $request['keep_data'];
		if ( $keep ) {
			update_option( 'perfa11y_keep_data', 1, false );
		} else {
			delete_option( 'perfa11y_keep_data' );
		}
		return new WP_REST_Response( array( 'keep_data' => $keep ) );
	}

	/**
	 * GET /status.
	 */
	public static function status(): WP_REST_Response {
		$state  = State::get();
		$holder = (int) ( $state['holder'] ?? 0 );
		$user   = $holder ? get_userdata( $holder ) : false;
		return new WP_REST_Response(
			array(
				'phase'          => $state['phase'] ?? 'none',
				'scope'          => $state['scope'] ?? '',
				'done'           => (int) ( $state['done'] ?? 0 ),
				'total'          => (int) ( $state['total'] ?? 0 ),
				'inventory_done' => (int) ( $state['inventory_done'] ?? 0 ),
				'holder'         => array(
					'id'   => $holder,
					'name' => $user ? $user->display_name : '',
				),
				'stopped'        => State::stopped( $state ),
				'last'           => $state['last'] ?? null,
				'header'         => Status::line(),
			)
		);
	}

	/**
	 * A 409 once the plugin has cleaned up after itself.
	 */
	public static function cleaned(): ?WP_Error {
		return get_site_option( Lifecycle::CLEANED_OPTION ) ? self::error( 'perfa11y_cleaned', 409 ) : null;
	}

	/**
	 * An error in CORE C4's shape.
	 *
	 * @param string $code    Code.
	 * @param int    $status  HTTP status.
	 * @param string $message Shown to the user; the code when empty.
	 */
	public static function error( string $code, int $status, string $message = '' ): WP_Error {
		return new WP_Error( $code, '' === $message ? $code : $message, array( 'status' => $status ) );
	}
}
