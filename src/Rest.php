<?php
/**
 * The REST routes for scans and ignoring (SPEC §9, F3, F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

use Performant\AccessibilityChecker\AltText\Editor;
use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Scan\Results;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Scan\Token;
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
		$routes = array(
			'/scan'            => array(
				'scan_start',
				array(
					'scope' => array(
						'type'     => 'string',
						'enum'     => array( 'all', 'changed' ),
						'required' => true,
					),
				),
			),
			'/scan/step'       => array( 'scan_step', array() ),
			'/scan/resume'     => array( 'scan_resume', array() ),
			'/scan/cancel'     => array( 'scan_cancel', array() ),
			'/scan/page'       => array(
				'scan_page',
				array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			),
			'/scan/result'     => array(
				'scan_result',
				array(
					'id'    => array(
						'type'     => 'integer',
						'required' => true,
					),
					'token' => array( 'type' => 'string' ),
				),
			),
			'/findings/ignore' => array(
				'findings_ignore',
				array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
					'on' => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			),
			'/rules/ignore'    => array(
				'rules_ignore',
				array(
					'rule' => array(
						'type'     => 'string',
						'required' => true,
					),
					'on'   => array(
						'type'     => 'boolean',
						'required' => true,
					),
				),
			),
		);
		foreach ( $routes as $route => $def ) {
			register_rest_route(
				self::NAMESPACE_,
				$route,
				array(
					'methods'             => 'POST',
					'callback'            => array( self::class, $def[0] ),
					'permission_callback' => array( self::class, 'permit' ),
					'args'                => $def[1],
				)
			);
		}
		self::register_alt_routes();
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
	 * The alt text routes (SPEC F5).
	 */
	private static function register_alt_routes(): void {
		$common = array( 'permission_callback' => array( self::class, 'permit' ) );
		register_rest_route(
			self::NAMESPACE_,
			'/alt',
			$common + array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'alt_save' ),
				'args'     => array(
					'id'  => array(
						'type'     => 'integer',
						'required' => true,
					),
					'alt' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/alt/(?P<id>\d+)',
			$common + array(
				'methods'  => 'DELETE',
				'callback' => array( self::class, 'alt_undo' ),
			)
		);
		register_rest_route(
			self::NAMESPACE_,
			'/alt/decorative',
			$common + array(
				'methods'  => 'POST',
				'callback' => array( self::class, 'alt_decorative' ),
				'args'     => array(
					'ids' => array(
						'type'     => 'array',
						'items'    => array( 'type' => 'integer' ),
						'minItems' => 1,
						'required' => true,
					),
					'on'  => array(
						'type'     => 'boolean',
						'required' => true,
					),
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
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$answer = $run();
		return is_wp_error( $answer ) ? $answer : new WP_REST_Response( $answer );
	}

	/**
	 * POST /scan.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_start( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		if ( State::running() ) {
			return self::error( 'perfa11y_busy', 409 );
		}
		return new WP_REST_Response( State::start( (string) $request['scope'] ) );
	}

	/**
	 * POST /scan/step: one batch of the inventory, or the next page.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_step() {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( ! State::running( $state ) ) {
			return self::error( 'perfa11y_no_scan', 409 );
		}
		if ( get_current_user_id() !== (int) $state['holder'] ) {
			return self::error( 'perfa11y_busy', 409 );
		}
		$state['heartbeat'] = time();
		if ( 'inventory' === $state['phase'] ) {
			return self::inventory_step( $state );
		}
		return self::page_step( $state );
	}

	/**
	 * One inventory batch.
	 *
	 * @param array<string,mixed> $state The state.
	 */
	private static function inventory_step( array $state ): WP_REST_Response {
		$batch                   = Inventory::batch( (int) $state['id'], (string) $state['scope'], (int) $state['inventory_done'] );
		$state['inventory_done'] = $batch['done'];
		if ( null !== $batch['public_total'] ) {
			$state['public_total'] = $batch['public_total'];
		}
		if ( $batch['finished'] ) {
			$state['total'] = (int) $batch['queued'];
			if ( 0 === $state['total'] ) {
				$state = self::finish( $state );
				return new WP_REST_Response(
					array(
						'phase'           => 'finished',
						'nothing_changed' => true,
					)
				);
			}
			$state['phase'] = 'scanning';
		}
		State::save( $state );
		return new WP_REST_Response(
			array(
				'phase'          => $state['phase'],
				'inventory_done' => $state['inventory_done'],
				'public_total'   => $state['public_total'],
			)
		);
	}

	/**
	 * Hand out the next queued page, or finish.
	 *
	 * @param array<string,mixed> $state The state.
	 */
	private static function page_step( array $state ): WP_REST_Response {
		$page = Pages::next_queued();
		if ( null === $page ) {
			$state = self::finish( $state );
			return new WP_REST_Response(
				array(
					'phase'   => 'finished',
					'summary' => $state['outcomes'] + array( 'dropped' => $state['dropped'] ),
				)
			);
		}
		State::save( $state );
		return new WP_REST_Response(
			array(
				'phase' => 'scanning',
				'page'  => self::handout( $page ),
				'done'  => $state['done'],
				'total' => $state['total'],
			)
		);
	}

	/**
	 * End the scan and log its summary.
	 *
	 * @param array<string,mixed> $state The state.
	 * @return array<string,mixed>
	 */
	private static function finish( array $state ): array {
		$state = State::end( $state, 'finished' );
		Events::record( 'scan', $state['outcomes'] + array( 'dropped' => (int) $state['dropped'] ) );
		return $state;
	}

	/**
	 * A page with its address carrying a fresh token.
	 *
	 * @param array<string,mixed> $page The row.
	 * @return array{id:int,url:string,token:string}
	 */
	private static function handout( array $page ): array {
		$token = Token::issue( (int) $page['id'] );
		return array(
			'id'    => (int) $page['id'],
			'url'   => add_query_arg( 'perfa11y_scan', $token, (string) $page['url'] ),
			'token' => $token,
		);
	}

	/**
	 * POST /scan/resume.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_resume() {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( ! State::running( $state ) ) {
			return self::error( 'perfa11y_no_scan', 409 );
		}
		$me = get_current_user_id();
		if ( $me !== (int) $state['holder'] && ! State::stopped( $state ) ) {
			return self::error( 'perfa11y_busy', 409 );
		}
		return new WP_REST_Response( State::hold( $state, $me ) );
	}

	/**
	 * POST /scan/cancel.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_cancel() {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( State::running( $state ) ) {
			global $wpdb;
			$state = State::end( $state, 'cancelled' );
			$wpdb->query( 'UPDATE ' . Lifecycle::table( 'pages' ) . ' SET queued = 0 WHERE queued = 1' );
		}
		return new WP_REST_Response( $state );
	}

	/**
	 * POST /scan/page: a token for one page; the scan's state is not touched.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_page( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		if ( State::running() ) {
			return self::error( 'perfa11y_busy', 409 );
		}
		$page = Pages::find( (int) $request['id'] );
		if ( null === $page ) {
			return self::error( 'perfa11y_no_page', 404 );
		}
		return new WP_REST_Response( self::handout( $page ) );
	}

	/**
	 * POST /scan/result.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_result( WP_REST_Request $request ) {
		$gate = self::cleaned();
		if ( $gate ) {
			return $gate;
		}
		if ( strlen( (string) $request->get_body() ) > self::MAX_BODY ) {
			return self::error( 'perfa11y_too_large', 413 );
		}
		$body = $request->get_json_params();
		$body = is_array( $body ) ? $body : $request->get_params();
		$out  = Results::store( (int) $request['id'], $body );
		if ( is_wp_error( $out ) ) {
			return $out;
		}
		$state = State::get();
		if ( $out['was_queued'] && State::running( $state ) ) {
			++$state['done'];
			++$state['outcomes'][ $out['scan_status'] ];
			$state['dropped'] += $out['dropped'];
			if ( get_current_user_id() === (int) $state['holder'] ) {
				$state['heartbeat'] = time();
			}
			State::save( $state );
		}
		return new WP_REST_Response(
			array(
				'scan_status' => $out['scan_status'],
				'counters'    => $out['counters'],
				'done'        => (int) ( $state['done'] ?? 0 ),
				'total'       => (int) ( $state['total'] ?? 0 ),
			)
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
	private static function cleaned(): ?WP_Error {
		return get_site_option( Lifecycle::CLEANED_OPTION ) ? self::error( 'perfa11y_cleaned', 409 ) : null;
	}

	/**
	 * An error in CORE C4's shape.
	 *
	 * @param string $code    Code.
	 * @param int    $status  HTTP status.
	 * @param string $message Shown to the user; the code when empty.
	 */
	private static function error( string $code, int $status, string $message = '' ): WP_Error {
		return new WP_Error( $code, '' === $message ? $code : $message, array( 'status' => $status ) );
	}
}
