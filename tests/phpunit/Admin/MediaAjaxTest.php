<?php
/**
 * The media search of the grid view and the media modal, through core's real query-attachments handler (SPEC F12, §15 Q5).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\MediaColumns;
use WP_Ajax_UnitTestCase;
use WPAjaxDieContinueException;

/**
 * Runs core's wp_ajax_query_attachments() with _handleAjax(), with our hooks registered as in production.
 */
class MediaAjaxTest extends WP_Ajax_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'upload' );
		require_once ABSPATH . 'wp-admin/includes/ajax-actions.php';
		// admin-ajax.php registers core's handler on this action at priority 1; the test process never runs that file.
		add_action( 'wp_ajax_query-attachments', 'wp_ajax_query_attachments', 1 );
		MediaColumns::init();
	}

	public function tear_down(): void {
		remove_action( 'wp_ajax_query-attachments', 'wp_ajax_query_attachments', 1 );
		remove_action( 'wp_ajax_query-attachments', array( MediaColumns::class, 'on_ajax' ), 0 );
		$_POST    = array();
		$_REQUEST = array();
		remove_all_filters( 'posts_search' );
		remove_all_filters( 'posts_join' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function image( string $title, ?string $alt = null ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_title'     => $title,
				'post_mime_type' => 'image/jpeg',
			)
		);
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return $id;
	}

	/**
	 * Send the query the grid view or the media modal sends, through core's handler, as the current user.
	 *
	 * @param array<string,mixed> $query The query the browser sends.
	 * @return array<int,array<string,mixed>> The attachments core returned.
	 */
	private function request( array $query ): array {
		// The request core reads; the test sets it up as admin-ajax would receive it.
		$request = array(
			'action' => 'query-attachments',
			'query'  => $query,
		);

		$_POST    = $request; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Core checks the capability, not a nonce.
		$_REQUEST = $request;

		$this->_last_response = ''; // The base class appends each response; this request's JSON must stand alone.
		try {
			$this->_handleAjax( 'query-attachments' );
		} catch ( WPAjaxDieContinueException $stop ) {
			unset( $stop ); // Core ends the response with wp_die(); the test harness throws here.
		}
		$response = json_decode( $this->_last_response, true );
		$this->assertTrue( (bool) ( $response['success'] ?? false ), 'Core returned an error: ' . $this->_last_response );
		return $response['data'];
	}

	/**
	 * The ids of the attachments core returned.
	 *
	 * @param array<int,array<string,mixed>> $attachments The attachments core returned.
	 * @return int[]
	 */
	private function ids( array $attachments ): array {
		return array_map(
			static function ( $attachment ) {
				return (int) $attachment['id'];
			},
			$attachments
		);
	}

	/**
	 * The SQL of the attachment query core ran for this request.
	 *
	 * @param array<string,mixed> $query The query the browser sends.
	 */
	private function sql_of( array $query ): string {
		$sql     = '';
		$capture = static function ( $request ) use ( &$sql ) {
			$sql = (string) $request;
			return $request;
		};
		add_filter( 'posts_request', $capture );
		$this->request( $query );
		remove_filter( 'posts_request', $capture );
		return $sql;
	}

	public function test_admin_finds_attachment_by_alt_text_through_core_handler(): void {
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$other = $this->image( 'two', 'A hat' );
		$ids   = $this->ids(
			$this->request(
				array(
					's'              => 'kettle',
					'post_type'      => 'attachment',
					'posts_per_page' => 50,
				)
			)
		);
		$this->assertContains( $alt, $ids );
		$this->assertContains( $title, $ids );
		$this->assertNotContains( $other, $ids );
	}

	public function test_user_with_upload_files_but_not_the_screen_capability_does_not_get_alt_match(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$ids   = $this->ids(
			$this->request(
				array(
					's'              => 'kettle',
					'post_type'      => 'attachment',
					'posts_per_page' => 50,
				)
			)
		);
		$this->assertContains( $title, $ids );
		$this->assertNotContains( $alt, $ids );
	}

	public function test_query_without_search_has_the_same_sql_with_our_hooks(): void {
		$this->image( 'one', 'Red kettle' );
		$this->image( 'Kettle' );
		$query = array(
			'post_type'      => 'attachment',
			'post_mime_type' => 'image',
			'posts_per_page' => 50,
		);

		$with_hooks = $this->sql_of( $query );
		remove_action( 'wp_ajax_query-attachments', array( MediaColumns::class, 'on_ajax' ), 0 );
		$without_hooks = $this->sql_of( $query );

		$this->assertNotSame( '', $with_hooks, 'Core ran no attachment query.' );
		$this->assertSame( $without_hooks, $with_hooks );
	}
}
