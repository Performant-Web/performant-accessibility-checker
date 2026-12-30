<?php
/**
 * The scan routes (SPEC F3, §9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Scan\State;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Rest and Scan\State through rest_do_request.
 */
class RestTest extends WP_UnitTestCase {

	/**
	 * Administrators.
	 *
	 * @var int
	 */
	private int $admin_a;

	/**
	 * Administrators.
	 *
	 * @var int
	 */
	private int $admin_b;

	public function set_up() {
		parent::set_up();
		add_filter( 'perfa11y_author_archives', '__return_false' ); // Author archives have their own test.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
		update_option( 'show_on_front', 'posts' );
		add_filter( 'perfa11y_taxonomies', '__return_empty_array' ); // Uncategorized would add an archive row.
		$this->admin_a = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->admin_b = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin_a );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
	}

	public function tear_down() {
		$this->clear();
		delete_option( State::OPTION );
		delete_site_option( Lifecycle::CLEANED_OPTION );
		delete_option( 'perfa11y_ignored_rules' );
		Events::clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function call( string $method, string $route, array $params = array(), ?string $json = null ) {
		$request = new WP_REST_Request( $method, '/performant-a11y/v1' . $route );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		if ( null !== $json ) {
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body( $json );
		}
		return rest_do_request( $request );
	}

	private function fixture( string $name ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local fixture.
		return json_decode( (string) file_get_contents( __DIR__ . '/../fixtures/messages/' . $name . '.json' ), true );
	}

	private function make_posts( int $n ): void {
		for ( $i = 0; $i < $n; $i++ ) {
			self::factory()->post->create( array( 'post_status' => 'publish' ) );
		}
	}

	private function step_until_page(): array {
		for ( $i = 0; $i < 10; $i++ ) {
			$data = $this->call( 'POST', '/scan/step' )->get_data();
			if ( isset( $data['page'] ) || 'finished' === $data['phase'] ) {
				return $data;
			}
		}
		$this->fail( 'no page handed out' );
	}

	private function result( array $page, array $message ) {
		$body = array( 'token' => $page['token'] ) + $message;
		return $this->call( 'POST', '/scan/result', array( 'id' => $page['id'] ), wp_json_encode( $body ) );
	}

	private function start_scanning( int $posts = 5 ): void {
		$this->make_posts( $posts );
		$this->call( 'POST', '/scan', array( 'scope' => 'all' ) );
		$this->assertSame( 'inventory', $this->call( 'POST', '/scan/step' )->get_data()['phase'], 'the posts batch' );
		$this->assertSame( 'scanning', $this->call( 'POST', '/scan/step' )->get_data()['phase'], 'the archives batch' );
	}

	private function age_heartbeat( int $seconds ): void {
		$state              = State::get();
		$state['heartbeat'] = time() - $seconds;
		State::save( $state );
	}

	public function test_a_whole_scan_finishes_with_one_event(): void {
		$this->start_scanning( 5 );
		$before = count( Events::recent( 100 ) );
		$loops  = 0;
		do {
			$data = $this->call( 'POST', '/scan/step' )->get_data();
			if ( isset( $data['page'] ) ) {
				$this->assertSame( 200, $this->result( $data['page'], $this->fixture( 'lab-clean' ) )->get_status() );
			}
		} while ( 'finished' !== $data['phase'] && ++$loops < 20 );
		$state = State::get();
		$this->assertSame( 'finished', $state['phase'] );
		$this->assertSame( 6, $state['total'] );
		$this->assertSame( 6, $state['done'] );
		global $wpdb;
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . ' WHERE queued = 1 OR scanned IS NULL' ) );
		$this->assertSame( $before + 1, count( Events::recent( 100 ) ) );
	}

	public function test_a_second_holder_is_refused_until_the_heartbeat_is_stale(): void {
		$this->start_scanning();
		$this->age_heartbeat( 30 );
		wp_set_current_user( $this->admin_b );
		$routes = array(
			'/scan'        => array( 'scope' => 'all' ),
			'/scan/step'   => array(),
			'/scan/resume' => array(),
		);
		foreach ( $routes as $route => $params ) {
			$response = $this->call( 'POST', $route, $params );
			$this->assertSame( 409, $response->get_status(), $route );
			$this->assertSame( 'perfa11y_busy', $response->as_error()->get_error_code() );
		}
		$this->age_heartbeat( 121 );
		$this->assertSame( 200, $this->call( 'POST', '/scan/resume' )->get_status() );
		$this->assertArrayHasKey( 'page', $this->call( 'POST', '/scan/step' )->get_data() );
	}

	public function test_cancel_clears_the_queue_and_ends_the_scan(): void {
		$this->start_scanning( 6 );
		global $wpdb;
		$per_page = 0;
		for ( $i = 0; $i < 4; $i++ ) {
			$page = $this->call( 'POST', '/scan/step' )->get_data()['page'];
			$this->result( $page, $this->fixture( 'lab-six' ) );
			if ( 0 === $i ) {
				$per_page = (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) );
			}
		}
		$this->assertGreaterThan( 0, $per_page );
		$this->assertSame( 200, $this->call( 'POST', '/scan/cancel' )->get_status() );
		$this->assertSame( 'cancelled', State::get()['phase'] );
		$this->assertSame( 0, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'pages' ) . ' WHERE queued = 1' ), 'no page stays queued' );
		$this->assertSame( 4 * $per_page, (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Lifecycle::table( 'findings' ) ), 'the 4 scanned pages keep their findings' );
		$this->assertSame( 4, (int) $wpdb->get_var( 'SELECT COUNT(DISTINCT page_id) FROM ' . Lifecycle::table( 'findings' ) ) );
		$this->assertSame( 409, $this->call( 'POST', '/scan/step' )->get_status() );
		$this->assertSame( 'perfa11y_no_scan', $this->call( 'POST', '/scan/step' )->as_error()->get_error_code() );
		$this->assertSame( 200, $this->call( 'POST', '/scan/cancel' )->get_status() );
	}

	public function test_a_step_without_a_result_hands_out_the_same_page(): void {
		$this->start_scanning( 2 );
		$first  = $this->call( 'POST', '/scan/step' )->get_data()['page'];
		$second = $this->call( 'POST', '/scan/step' )->get_data()['page'];
		$this->assertSame( $first['id'], $second['id'] );
		$this->assertStringContainsString( 'perfa11y_scan=', $second['url'] );

		$data = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$data = $this->call( 'POST', '/scan/step' )->get_data();
			if ( 'finished' === $data['phase'] ) {
				break;
			}
			$this->result( $data['page'], $this->fixture( 'lab-clean' ) );
		}
		$this->assertSame( 'finished', $data['phase'] );
		$state = State::get();
		$this->assertSame( $state['total'], $state['done'] );
	}

	public function test_bad_token_and_large_body_store_nothing(): void {
		$this->start_scanning( 2 );
		$data  = $this->call( 'POST', '/scan/step' )->get_data()['page'];
		$other = (int) $data['id'] + 1;
		$bad   = $this->call( 'POST', '/scan/result', array( 'id' => $other ), wp_json_encode( array( 'token' => $data['token'] ) + $this->fixture( 'lab-six' ) ) );
		$this->assertSame( 403, $bad->get_status() );
		$this->assertSame( 'perfa11y_bad_token', $bad->as_error()->get_error_code() );
		$big = $this->call( 'POST', '/scan/result', array( 'id' => $data['id'] ), '{"x":"' . str_repeat( 'a', 1048577 ) . '"}' );
		$this->assertSame( 413, $big->get_status() );
		$this->assertSame( 'perfa11y_too_large', $big->as_error()->get_error_code() );
		$this->assertSame( 0, State::get()['done'] );
		$this->assertNull( Pages::find( (int) $data['id'] )['scanned'] );
	}

	public function test_an_unknown_rule_is_counted_as_dropped_in_the_summary(): void {
		$this->start_scanning( 0 );
		$page                  = $this->call( 'POST', '/scan/step' )->get_data()['page'];
		$message               = $this->fixture( 'lab-clean' );
		$message['findings'][] = array(
			'rule'     => 'not-a-rule',
			'kind'     => 'issue',
			'impact'   => 1,
			'elements' => 1,
			'samples'  => array(),
		);
		$this->result( $page, $message );
		$this->call( 'POST', '/scan/step' );
		$this->assertSame( 1, Events::recent( 1 )[0]['data']['dropped'] );
	}

	public function test_scan_page_is_refused_while_running_and_leaves_state_alone(): void {
		$this->start_scanning( 1 );
		$id = (int) $this->call( 'POST', '/scan/step' )->get_data()['page']['id'];
		$this->assertSame( 409, $this->call( 'POST', '/scan/page', array( 'id' => $id ) )->get_status() );
		$this->call( 'POST', '/scan/cancel' );
		$state    = State::get();
		$response = $this->call( 'POST', '/scan/page', array( 'id' => $id ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( $id, $response->get_data()['id'] );
		$this->assertSame( $state, State::get() );
		$this->assertSame( 404, $this->call( 'POST', '/scan/page', array( 'id' => 999999 ) )->get_status() );
	}

	public function test_nothing_to_scan_finishes_at_once(): void {
		$this->make_posts( 1 );
		$this->call( 'POST', '/scan', array( 'scope' => 'all' ) );
		$this->call( 'POST', '/scan/step' );
		$this->call( 'POST', '/scan/cancel' );
		global $wpdb;
		$wpdb->query( 'UPDATE ' . Lifecycle::table( 'pages' ) . " SET scan_status = 'ok', scanned = '2999-01-01 00:00:00'" );
		$this->call( 'POST', '/scan', array( 'scope' => 'changed' ) );
		$this->call( 'POST', '/scan/step' ); // The posts.
		$data = $this->call( 'POST', '/scan/step' )->get_data(); // The archives, then nothing is queued.
		$this->assertSame( 'finished', $data['phase'] );
		$this->assertTrue( $data['nothing_changed'] );
		$this->assertSame( 'scan', Events::recent( 1 )[0]['kind'] );
	}

	public function test_an_unknown_scope_is_a_400(): void {
		$this->assertSame( 400, $this->call( 'POST', '/scan', array( 'scope' => 'x' ) )->get_status() );
	}

	public function test_cleaned_blocks_everything_but_status(): void {
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$response = $this->call( 'POST', '/scan', array( 'scope' => 'all' ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfa11y_cleaned', $response->as_error()->get_error_code() );
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
	}

	public function test_cleaned_blocks_the_alt_routes_and_writes_nothing(): void {
		$id = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$calls = array(
			array(
				'POST',
				'/alt',
				array(
					'id'  => $id,
					'alt' => 'Kettle',
				),
			),
			array( 'DELETE', '/alt/' . $id, array() ),
			array(
				'POST',
				'/alt/decorative',
				array(
					'ids' => array( $id ),
					'on'  => true,
				),
			),
		);
		foreach ( $calls as $c ) {
			$response = $this->call( ...$c );
			$this->assertSame( 409, $response->get_status(), $c[1] );
			$this->assertSame( 'perfa11y_cleaned', $response->as_error()->get_error_code() );
		}
		$this->assertSame( '', (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_perfa11y_decorative', true ) );
	}

	public function test_capability_and_logged_out(): void {
		$ignore = array(
			'rule' => 'image-alt',
			'on'   => true,
		);
		$routes = array(
			array( 'POST', '/scan', array( 'scope' => 'all' ) ),
			array( 'POST', '/scan/step', array() ),
			array( 'POST', '/scan/resume', array() ),
			array( 'POST', '/scan/cancel', array() ),
			array( 'POST', '/scan/page', array( 'id' => 1 ) ),
			array( 'POST', '/scan/result', array( 'id' => 1 ) ),
			array( 'GET', '/status', array() ),
			array(
				'POST',
				'/alt',
				array(
					'id'  => 1,
					'alt' => 'x',
				),
			),
			array( 'DELETE', '/alt/1', array() ),
			array(
				'POST',
				'/alt/decorative',
				array(
					'ids' => array( 1 ),
					'on'  => true,
				),
			),
			array( 'POST', '/rules/ignore', $ignore ),
			array( 'POST', '/settings', array( 'keep_data' => true ) ),
			array(
				'POST',
				'/findings/ignore',
				array(
					'id' => 1,
					'on' => true,
				),
			),
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		foreach ( $routes as $r ) {
			$this->assertSame( 403, $this->call( ...$r )->get_status(), $r[1] );
		}
		wp_set_current_user( 0 );
		foreach ( $routes as $r ) {
			$this->assertSame( 401, $this->call( ...$r )->get_status(), $r[1] );
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		add_filter( 'perfa11y_capability', static fn() => 'edit_posts' );
		$this->assertSame( 200, $this->call( 'GET', '/status' )->get_status() );
	}

	private function wide( array $params, int $width ): array {
		$params['width'] = $width;
		return $params;
	}

	public function test_a_bad_width_is_a_400_and_nothing_starts(): void {
		$this->make_posts( 1 );
		$before   = get_option( State::OPTION );
		$response = $this->call( 'POST', '/scan', $this->wide( array( 'scope' => 'all' ), 500 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfa11y_bad_width', $response->get_data()['code'] );
		$this->assertSame( $before, get_option( State::OPTION ) );
		$response = $this->call( 'POST', '/scan/page', $this->wide( array( 'id' => 1 ), 500 ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfa11y_bad_width', $response->get_data()['code'] );
	}

	public function test_the_width_goes_with_the_scan_and_its_pages(): void {
		$this->make_posts( 1 );
		$this->call( 'POST', '/scan', array( 'scope' => 'all' ) );
		$this->assertSame( 1280, State::get()['width'] );
		$this->call( 'POST', '/scan/cancel' );
		$this->call( 'POST', '/scan', $this->wide( array( 'scope' => 'all' ), 390 ) );
		$this->assertSame( 390, State::get()['width'] );
		$page = $this->step_until_page()['page'];
		$this->assertSame( 390, $page['width'] );
		$this->assertSame( 200, $this->result( $page, array( 'outcome' => 'timeout' ) )->get_status() );
		$this->assertSame( 390, $this->step_until_page()['page']['width'] );
		$this->call( 'POST', '/scan/cancel' );
		$this->assertSame( 390, $this->call( 'POST', '/scan/page', $this->wide( array( 'id' => $page['id'] ), 390 ) )->get_data()['width'] );
		$this->assertSame( 1280, $this->call( 'POST', '/scan/page', array( 'id' => $page['id'] ) )->get_data()['width'] );
	}

	public function test_query_budgets(): void {
		$this->make_posts( 500 );
		$this->call( 'POST', '/scan', array( 'scope' => 'all' ) );
		$count = 0;
		global $wpdb;
		$tally = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		// SPEC §10: queries of ours, those naming our tables or options (not WordPress's own reads).
		$ours_count = 0;
		$ours       = static function ( $sql ) use ( &$ours_count, $wpdb ) {
			if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) || false !== strpos( $sql, 'perfa11y_state' ) || false !== strpos( $sql, 'perfa11y_log' ) ) {
				++$ours_count;
			}
			return $sql;
		};
		add_filter( 'query', $ours );
		$this->call( 'POST', '/scan/step' );
		remove_filter( 'query', $ours );
		$this->assertLessThanOrEqual( 8, $ours_count, 'inventory step, queries of ours' );
		$this->call( 'POST', '/scan/step' );

		$count = 0;
		add_filter( 'query', $tally );
		$page = $this->call( 'POST', '/scan/step' )->get_data()['page'];
		remove_filter( 'query', $tally );
		$this->assertLessThanOrEqual( 5, $count, 'hand out a page' );

		$message = $this->fixture( 'lab-many' );
		$count   = 0;
		add_filter( 'query', $tally );
		$this->result( $page, $message );
		remove_filter( 'query', $tally );
		$this->assertLessThanOrEqual( 10, $count, 'store a result' );
	}

	/**
	 * POST /rules/ignore's parameters.
	 *
	 * @param string $rule Rule id.
	 * @param bool   $on   Ignore, or stop.
	 */
	private function ignore( string $rule, bool $on ): array {
		return array(
			'rule' => $rule,
			'on'   => $on,
		);
	}

	public function test_rules_ignore_refuses_an_unknown_rule_and_ignores_a_known_one(): void {
		$bad = $this->call( 'POST', '/rules/ignore', $this->ignore( 'not-a-rule', true ) );
		$this->assertSame( 400, $bad->get_status() );
		$this->assertSame( 'perfa11y_unknown_rule', $bad->as_error()->get_error_code() );
		$this->assertFalse( get_option( 'perfa11y_ignored_rules' ) );

		$ok = $this->call( 'POST', '/rules/ignore', $this->ignore( 'image-alt', true ) );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame(
			array(
				'rule'  => 'image-alt',
				'on'    => true,
				'pages' => 0,
			),
			$ok->get_data()
		);
		$this->assertSame( array( 'image-alt' ), get_option( 'perfa11y_ignored_rules' ) );

		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$this->assertSame( 409, $this->call( 'POST', '/rules/ignore', $this->ignore( 'image-alt', false ) )->get_status() );
	}

	public function test_findings_ignore_answers_404_409_and_200(): void {
		global $wpdb;
		$none = $this->call(
			'POST',
			'/findings/ignore',
			array(
				'id' => 999999,
				'on' => true,
			)
		);
		$this->assertSame( 404, $none->get_status() );
		$this->assertSame( 'perfa11y_no_finding', $none->as_error()->get_error_code() );

		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( 'fi' ),
				'url'      => 'https://example.org/fi',
			)
		);
		$page = (int) $wpdb->insert_id;
		\Performant\AccessibilityChecker\Findings::replace(
			$page,
			array(
				array(
					'rule'     => 'label',
					'kind'     => 'issue',
					'impact'   => 2,
					'elements' => 1,
					'samples'  => array(),
				),
			)
		);
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d', $page ) );
		$ok = $this->call(
			'POST',
			'/findings/ignore',
			array(
				'id' => $id,
				'on' => true,
			)
		);
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( 0, $ok->get_data()['counters']['issues'] );

		update_option( 'perfa11y_ignored_rules', array( 'label' ) );
		foreach ( array( true, false ) as $on ) {
			$blocked = $this->call(
				'POST',
				'/findings/ignore',
				array(
					'id' => $id,
					'on' => $on,
				)
			);
			$this->assertSame( 409, $blocked->get_status() );
			$this->assertSame( 'perfa11y_rule_ignored', $blocked->as_error()->get_error_code() );
		}
		delete_option( 'perfa11y_ignored_rules' );
	}

	public function test_settings_sets_and_clears_keep_data(): void {
		delete_option( 'perfa11y_keep_data' );
		$on = $this->call( 'POST', '/settings', array( 'keep_data' => true ) );
		$this->assertSame( 200, $on->get_status() );
		$this->assertSame( array( 'keep_data' => true ), $on->get_data() );
		$this->assertEquals( 1, get_option( 'perfa11y_keep_data' ) );
		$this->assertArrayNotHasKey( 'perfa11y_keep_data', wp_load_alloptions( true ) );

		$off = $this->call( 'POST', '/settings', array( 'keep_data' => false ) );
		$this->assertSame( array( 'keep_data' => false ), $off->get_data() );
		$this->assertFalse( get_option( 'perfa11y_keep_data' ) );
	}

	public function test_settings_refuses_a_bad_value_and_changes_nothing(): void {
		update_option( 'perfa11y_keep_data', 1, false );
		$this->assertSame( 400, $this->call( 'POST', '/settings', array( 'keep_data' => 'maybe' ) )->get_status() );
		$this->assertSame( 400, $this->call( 'POST', '/settings' )->get_status() );
		$this->assertEquals( 1, get_option( 'perfa11y_keep_data' ) );
		delete_option( 'perfa11y_keep_data' );
	}

	public function test_settings_is_refused_once_cleaned(): void {
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$response = $this->call( 'POST', '/settings', array( 'keep_data' => true ) );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfa11y_cleaned', $response->as_error()->get_error_code() );
		$this->assertFalse( get_option( 'perfa11y_keep_data' ) );
	}

	public function test_editor_route(): void {
		$post   = self::factory()->post->create( array( 'post_author' => $this->admin_a ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$other  = self::factory()->post->create( array( 'post_author' => $author ) );
		$ok     = $this->call( 'GET', '/editor/' . $post );
		$this->assertSame( 200, $ok->get_status() );
		$this->assertSame( $post, $ok->get_data()['post_id'] );

		$this->assertSame( 404, $this->call( 'GET', '/editor/999999' )->get_status() );
		$this->assertSame( 'perfa11y_no_post', $this->call( 'GET', '/editor/999999' )->as_error()->get_error_code() );
		register_post_type( 'perfa11y_hidden', array( 'public' => false ) );
		$hidden = self::factory()->post->create( array( 'post_type' => 'perfa11y_hidden' ) );
		$this->assertSame( 404, $this->call( 'GET', '/editor/' . $hidden )->get_status() );

		add_filter(
			'map_meta_cap',
			static fn( $caps, $cap ) => 'edit_post' === $cap ? array( 'do_not_allow' ) : $caps,
			10,
			2
		);
		$denied = $this->call( 'GET', '/editor/' . $other );
		$this->assertSame( 403, $denied->get_status() );
		$this->assertSame( 'perfa11y_cannot_edit', $denied->as_error()->get_error_code() );
		remove_all_filters( 'map_meta_cap' );

		wp_set_current_user( $author );
		$this->assertSame( 403, $this->call( 'GET', '/editor/' . $other )->get_status() );
		$this->assertSame( 'rest_forbidden', $this->call( 'GET', '/editor/' . $other )->as_error()->get_error_code() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->call( 'GET', '/editor/' . $post )->get_status() );
	}

	public function test_editor_route_is_blocked_once_cleaned(): void {
		$post = self::factory()->post->create();
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$response = $this->call( 'GET', '/editor/' . $post );
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfa11y_cleaned', $response->as_error()->get_error_code() );
	}

	public function test_editor_route_says_no_post_for_an_attachment(): void {
		$att      = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$response = $this->call( 'GET', '/editor/' . $att );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfa11y_no_post', $response->as_error()->get_error_code() );
	}

	/**
	 * A scanned page for the post, with one issue and one review finding, so both queries of ours run.
	 *
	 * @param int $post_id The post.
	 */
	private function scanned_page_with_findings( int $post_id ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => md5( (string) $post_id ),
				'url'         => get_permalink( $post_id ),
				'object_type' => 'post',
				'object_id'   => $post_id,
				'scan_status' => 'ok',
				'scanned'     => '2030-01-01 00:00:00',
			)
		);
		$page = (int) $wpdb->insert_id;
		$rows = array(
			array( 'image-alt', 'issue', 3, 2 ),
			array( 'color-contrast', 'review', 2, 1 ),
		);
		foreach ( $rows as [ $rule, $kind, $impact, $elements ] ) {
			$wpdb->insert(
				Lifecycle::table( 'findings' ),
				array(
					'page_id'  => $page,
					'rule'     => $rule,
					'kind'     => $kind,
					'impact'   => $impact,
					'elements' => $elements,
					'ignored'  => 0,
					'samples'  => '[]',
				)
			);
		}
	}

	public function test_editor_route_query_budget(): void {
		$post = self::factory()->post->create( array( 'post_content' => '<img src="a.jpg">' ) );
		$this->scanned_page_with_findings( $post );
		$this->call( 'GET', '/editor/' . $post ); // Warm WordPress's own caches.
		global $wpdb;
		$ours  = 0;
		$count = static function ( $sql ) use ( &$ours, $wpdb ) {
			if ( false !== strpos( $sql, $wpdb->prefix . 'perfa11y_' ) ) {
				++$ours;
			}
			return $sql;
		};
		add_filter( 'query', $count );
		$response = $this->call( 'GET', '/editor/' . $post );
		remove_filter( 'query', $count );
		$this->assertLessThanOrEqual( 4, $ours );
		$this->assertCount( 2, $response->get_data()['findings'] );
	}
}
