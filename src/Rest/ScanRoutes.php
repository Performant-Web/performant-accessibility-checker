<?php
/**
 * The scan routes (SPEC §9, F3).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Rest;

use Performant\AccessibilityChecker\Archives;
use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Inventory;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Rest;
use Performant\AccessibilityChecker\Scan\Results;
use Performant\AccessibilityChecker\Scan\State;
use Performant\AccessibilityChecker\Scan\Token;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

/**
 * The scan routes (SPEC F3): every one does one bounded step and answers.
 */
final class ScanRoutes {

	/**
	 * Register the scan routes.
	 */
	public static function register(): void {
		Rest::register_posts( self::class, self::definitions() );
	}

	/**
	 * Route => callback and arguments.
	 *
	 * @return array<non-falsy-string,array{0:string,1:array<string,mixed>}>
	 */
	private static function definitions(): array {
		$id    = Rest::required_arg( 'integer' );
		$width = array( 'type' => 'integer' );
		return array(
			'/scan'        => array(
				'scan_start',
				array(
					'scope' => array( 'enum' => array( 'all', 'changed' ) ) + Rest::required_arg( 'string' ),
					'width' => $width,
				),
			),
			'/scan/step'   => array( 'scan_step', array() ),
			'/scan/resume' => array( 'scan_resume', array() ),
			'/scan/cancel' => array( 'scan_cancel', array() ),
			'/scan/page'   => array(
				'scan_page',
				array(
					'id'    => $id,
					'width' => $width,
				),
			),
			'/scan/result' => array(
				'scan_result',
				array(
					'id'    => $id,
					'token' => array( 'type' => 'string' ),
					'width' => $width,
				),
			),
		);
	}

	/**
	 * POST /scan.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_start( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$width = self::width( $request );
		if ( is_wp_error( $width ) ) {
			return $width;
		}
		if ( State::running() ) {
			return Rest::error( 'perfa11y_busy', 409 );
		}
		return new WP_REST_Response( State::start( (string) $request['scope'], $width ) );
	}

	/**
	 * The `width` asked for: 1280 when absent, a 400 when it is not one of State::WIDTHS (SPEC F11).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return int|WP_Error
	 */
	private static function width( WP_REST_Request $request ) {
		$width = $request['width'] ?? State::WIDTHS[0];
		return State::valid_width( $width ) ? (int) $width : Rest::error( 'perfa11y_bad_width', 400 );
	}

	/**
	 * POST /scan/step: one batch of the inventory, or the next page.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_step() {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( ! State::running( $state ) ) {
			return Rest::error( 'perfa11y_no_scan', 409 );
		}
		if ( get_current_user_id() !== (int) $state['holder'] ) {
			return Rest::error( 'perfa11y_busy', 409 );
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
		if ( empty( $state['posts_finished'] ) ) {
			$batch                   = Inventory::batch( (int) $state['id'], (int) $state['inventory_done'] );
			$state['inventory_done'] = $batch['done'];
			if ( null !== $batch['public_total'] ) {
				$state['public_total'] = $batch['public_total'];
			}
			$state['posts_finished'] = $batch['finished'];
			State::save( $state );
			return self::inventory_response( $state );
		}

		$batch                  = Archives::batch( (int) $state['id'], (int) ( $state['archives_done'] ?? 0 ), (int) $state['inventory_done'] );
		$state['archives_done'] = $batch['done'];
		if ( null !== $batch['total'] ) {
			$state['public_total'] = (int) $state['public_total'] + $batch['total'];
		}
		$batch['queued'] = $batch['finished'] ? Inventory::finish( (int) $state['id'], (string) $state['scope'], State::width( $state ) ) : null;
		if ( $batch['finished'] ) {
			$state['total'] = (int) $batch['queued'];
			if ( 0 === $state['total'] ) {
				self::finish( $state );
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
		return self::inventory_response( $state );
	}

	/**
	 * The answer to an inventory call that did not end the inventory.
	 *
	 * @param array<string,mixed> $state The state.
	 */
	private static function inventory_response( array $state ): WP_REST_Response {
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
				'page'  => self::handout( $page, State::width( $state ) ),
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
	 * @param array<string,mixed> $page  The row.
	 * @param int                 $width The frame width the browser uses.
	 * @return array{id:int,url:string,token:string,width:int}
	 */
	private static function handout( array $page, int $width ): array {
		$token = Token::issue( (int) $page['id'] );
		return array(
			'id'    => (int) $page['id'],
			'url'   => add_query_arg( 'perfa11y_scan', $token, (string) $page['url'] ),
			'token' => $token,
			'width' => $width,
		);
	}

	/**
	 * POST /scan/resume.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_resume() {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( ! State::running( $state ) ) {
			return Rest::error( 'perfa11y_no_scan', 409 );
		}
		$me = get_current_user_id();
		if ( $me !== (int) $state['holder'] && ! State::stopped( $state ) ) {
			return Rest::error( 'perfa11y_busy', 409 );
		}
		return new WP_REST_Response( State::hold( $state, $me ) );
	}

	/**
	 * POST /scan/cancel.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_cancel() {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$state = State::get();
		if ( State::running( $state ) ) {
			global $wpdb;
			$state = State::end( $state, 'cancelled' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- fixed table name, no input.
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
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		$width = self::width( $request );
		if ( is_wp_error( $width ) ) {
			return $width;
		}
		if ( State::running() ) {
			return Rest::error( 'perfa11y_busy', 409 );
		}
		$page = Pages::find( (int) $request['id'] );
		if ( null === $page ) {
			return Rest::error( 'perfa11y_no_page', 404 );
		}
		return new WP_REST_Response( self::handout( $page, $width ) );
	}

	/**
	 * POST /scan/result.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function scan_result( WP_REST_Request $request ) {
		$gate = Rest::cleaned();
		if ( $gate ) {
			return $gate;
		}
		if ( strlen( (string) $request->get_body() ) > Rest::MAX_BODY ) {
			return Rest::error( 'perfa11y_too_large', 413 );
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
}
