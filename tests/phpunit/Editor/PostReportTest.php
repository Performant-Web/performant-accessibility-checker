<?php
/**
 * The editor panel's data (SPEC F9).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Editor;

use Performant\AccessibilityChecker\Editor\PostReport;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Editor\PostReport.
 */
class PostReportTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function page_for( int $post_id, string $scanned, string $type = 'post' ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => md5( $type . $post_id ),
				'url'         => get_permalink( $post_id ),
				'object_type' => $type,
				'object_id'   => $post_id,
				'scan_status' => 'ok',
				'scanned'     => $scanned,
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function finding( int $page, string $rule, string $kind, int $impact, int $elements, int $ignored = 0 ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			compact( 'rule', 'kind', 'impact', 'elements', 'ignored' ) + array(
				'page_id' => $page,
				'samples' => '[]',
			)
		);
	}

	private function post( string $content = '', array $args = array() ): \WP_Post {
		return get_post( self::factory()->post->create( $args + array( 'post_content' => $content ) ) );
	}

	public function test_findings_not_ignored_highest_impact_first(): void {
		$post = $this->post();
		$page = $this->page_for( $post->ID, '2030-01-01 00:00:00' );
		$this->finding( $page, 'image-alt', 'issue', 3, 2 );
		$this->finding( $page, 'color-contrast', 'issue', 4, 1 );
		$this->finding( $page, 'label', 'issue', 4, 5, 1 );
		$report = PostReport::for_post( $post );
		$this->assertSame( array( 'color-contrast', 'image-alt' ), array_column( $report['findings'], 'rule' ) );
		$this->assertSame( 3, $report['findings'][1]['impact'] );
		$this->assertSame( 2, $report['findings'][1]['elements'] );
		$this->assertSame( 'ok', $report['page']['scan_status'] );
		$this->assertStringContainsString( 'view=page&id=' . $page, $report['page']['view_url'] );
		$this->assertFalse( $report['page']['changed'] );
	}

	public function test_images(): void {
		$img     = '<img src="a.jpg">';
		$content = str_repeat( $img, 3 ) . '<img src="b.jpg" alt="" role="presentation"><img src="c.jpg" alt="Kettle"><img src="d.jpg" alt="  " aria-hidden="true">';
		$report  = PostReport::for_post( $this->post( $content ) );
		$this->assertCount( 3, $report['images'] );
		$this->assertSame( 'a.jpg', $report['images'][0]['src'] );
		$this->assertCount( 50, PostReport::for_post( $this->post( str_repeat( $img, 60 ) ) )['images'] );
	}

	public function test_library_image_links_to_alt_tab(): void {
		$att     = self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg' );
		$content = '<img src="x.jpg" class="wp-image-' . $att . '"><img src="y.jpg" class="wp-image-999999">';
		$images  = PostReport::for_post( $this->post( $content ) )['images'];
		$this->assertSame( $att, $images[0]['attachment_id'] );
		$this->assertStringContainsString( 'tab=alt', $images[0]['alt_tab_url'] );
		$this->assertSame( 0, $images[1]['attachment_id'] );
		$this->assertSame( '', $images[1]['alt_tab_url'] );
	}

	public function test_public_changed_and_unscanned(): void {
		$draft = $this->post( '', array( 'post_status' => 'draft' ) );
		$this->assertFalse( PostReport::for_post( $draft )['public'] );
		$post = $this->post();
		$this->assertTrue( PostReport::for_post( $post )['public'] );
		$this->assertNull( PostReport::for_post( $post )['page'] );
		$this->page_for( $post->ID, '2000-01-01 00:00:00' );
		$this->assertTrue( PostReport::for_post( $post )['page']['changed'] );
	}

	public function test_a_password_protected_or_future_post_is_not_public(): void {
		$protected = $this->post( '', array( 'post_password' => 'secret' ) );
		$this->assertFalse( PostReport::for_post( $protected )['public'] );
		$future = $this->post(
			'',
			array(
				'post_status'   => 'future',
				'post_date'     => '2099-01-01 00:00:00',
				'post_date_gmt' => '2099-01-01 00:00:00',
			)
		);
		$this->assertFalse( PostReport::for_post( $future )['public'] );
	}

	public function test_a_static_front_page_reads_the_home_row(): void {
		update_option( 'show_on_front', 'page' );
		$front = $this->post( '', array( 'post_type' => 'page' ) );
		update_option( 'page_on_front', $front->ID );
		$home   = $this->page_for( $front->ID, '2030-01-01 00:00:00', 'home' );
		$report = PostReport::for_post( $front );
		$this->assertNotNull( $report['page'] );
		$this->assertSame( $home, $report['page']['id'] );
	}
}
