<?php
/**
 * The fix routes (SPEC F6, §9).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

namespace Performant\AccessibilityChecker\Tests\Rest;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers Rest\FixRoutes through rest_do_request.
 */
class FixRoutesTest extends WP_UnitTestCase {

	/**
	 * Administrator id.
	 *
	 * @var int
	 */
	private int $admin;

	public function set_up() {
		parent::set_up();
		$this->admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->admin );
		do_action( 'rest_api_init' );
	}

	public function tear_down() {
		delete_option( 'perfa11y_fixes' );
		delete_option( 'perfa11y_log' );
		delete_site_option( Lifecycle::CLEANED_OPTION );
		parent::tear_down();
	}

	private function post( array $body ) {
		$request = new WP_REST_Request( 'POST', '/performant-a11y/v1/fixes' );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	}

	private function fix_entries(): int {
		return count(
			array_filter(
				Events::recent( 50 ),
				static fn( array $e ): bool => 'fix' === $e['kind']
			)
		);
	}

	public function test_unknown_fix(): void {
		$response = $this->post(
			array(
				'fix' => 'nope',
				'on'  => true,
			)
		);
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfa11y_unknown_fix', $response->as_error()->get_error_code() );
		$this->assertFalse( get_option( 'perfa11y_fixes' ) );
	}

	public function test_on_logs_once(): void {
		$body = array(
			'fix' => 'alt-from-library',
			'on'  => true,
		);
		$this->assertSame( 200, $this->post( $body )->get_status() );
		$this->assertContains( 'alt-from-library', get_option( 'perfa11y_fixes' ) );
		$this->assertSame( 1, $this->fix_entries() );
		$this->assertSame( $this->admin, Events::recent( 1 )[0]['user'] );
		$this->assertSame( 200, $this->post( $body )->get_status() );
		$this->assertSame( 1, $this->fix_entries() );
	}

	public function test_permissions(): void {
		$body = array(
			'fix' => 'alt-from-library',
			'on'  => true,
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->post( $body )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->post( $body )->get_status() );
		$this->assertSame( 401, rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/alt-from-library/preview' ) )->get_status() );
	}

	public function test_cleaned(): void {
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$response = $this->post(
			array(
				'fix' => 'alt-from-library',
				'on'  => true,
			)
		);
		$this->assertSame( 409, $response->get_status() );
		$this->assertSame( 'perfa11y_cleaned', $response->as_error()->get_error_code() );
		$preview = rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/alt-from-library/preview' ) );
		$this->assertSame( 409, $preview->get_status() );
	}

	public function test_preview_answer(): void {
		$response = rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/alt-from-library/preview' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame(
			array(
				'posts'   => 0,
				'images'  => 0,
				'changes' => array(),
				'on'      => false,
			),
			$response->get_data()
		);
	}

	private function preview( string $slug ) {
		return rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/' . $slug . '/preview' ) );
	}

	public function test_content_preview_permissions_and_unknown(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->preview( 'no-target' )->get_status() );
		wp_set_current_user( 0 );
		$this->assertSame( 401, $this->preview( 'no-target' )->get_status() );
		wp_set_current_user( $this->admin );
		$response = $this->preview( 'nope' );
		$this->assertSame( 404, $response->get_status() );
		$this->assertSame( 'perfa11y_unknown_fix', $response->as_error()->get_error_code() );
	}

	public function test_content_preview_answer(): void {
		self::factory()->post->create( array( 'post_content' => '<a href="/x" target="_blank">x</a>' ) );
		$response = $this->preview( 'no-target' );
		$this->assertSame( 200, $response->get_status() );
		$data = $response->get_data();
		$this->assertSame( 1, $data['posts'] );
		$this->assertSame( 1, $data['changes'] );
		$this->assertCount( 1, $data['examples'] );
		$this->assertFalse( $data['on'] );
	}

	public function test_label_previews_and_switch(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( 403, $this->preview( 'search-label' )->get_status() );
		wp_set_current_user( $this->admin );
		foreach ( array( 'search-label', 'comment-labels', 'read-more-title' ) as $slug ) {
			$this->assertSame( 200, $this->preview( $slug )->get_status() );
			$request = new WP_REST_Request( 'POST', '/performant-a11y/v1/fixes' );
			$request->set_body_params(
				array(
					'fix' => $slug,
					'on'  => true,
				)
			);
			$this->assertSame( 200, rest_do_request( $request )->get_status() );
		}
		delete_option( 'perfa11y_fixes' );
	}

	public function test_content_preview_cleaned(): void {
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$this->assertSame( 409, $this->preview( 'no-target' )->get_status() );
	}

	public function test_content_fix_on_logs(): void {
		$response = $this->post(
			array(
				'fix' => 'no-target',
				'on'  => true,
			)
		);
		$this->assertSame( 200, $response->get_status() );
		$this->assertContains( 'no-target', get_option( 'perfa11y_fixes' ) );
		$this->assertSame( 1, $this->fix_entries() );
		$this->assertTrue( $this->preview( 'no-target' )->get_data()['on'] );
	}

	public function test_page_fixes_need_core_support_to_switch_on(): void {
		add_filter( 'perfa11y_page_fixes_available', '__return_false' );
		$get = rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/lang-dir/preview' ) );
		$this->assertSame( 409, $get->get_status() );
		$this->assertSame( 'perfa11y_fix_unavailable', $get->as_error()->get_error_code() );
		$on = $this->post(
			array(
				'fix' => 'lang-dir',
				'on'  => true,
			)
		);
		$this->assertSame( 409, $on->get_status() );
		$this->assertSame( 'perfa11y_fix_unavailable', $on->as_error()->get_error_code() );
		$this->assertFalse( get_option( 'perfa11y_fixes' ) );
		$off = $this->post(
			array(
				'fix' => 'lang-dir',
				'on'  => false,
			)
		);
		$this->assertSame( 200, $off->get_status() );
		remove_all_filters( 'perfa11y_page_fixes_available' );
	}

	public function test_subscriber_cannot_preview_page_fixes(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$response = rest_do_request( new WP_REST_Request( 'GET', '/performant-a11y/v1/fixes/scalable-viewport/preview' ) );
		$this->assertSame( 403, $response->get_status() );
	}
}
