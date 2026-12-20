<?php
/**
 * The Alt text tab (SPEC F5).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\AltTextTab;
use Performant\AccessibilityChecker\AltText\Query;
use WP_UnitTestCase;

/**
 * Covers AltTextTab.
 */
class AltTextTabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * An image attachment.
	 *
	 * @param string $file   File name.
	 * @param string $date   Upload date.
	 * @param int    $post_parent Parent post.
	 */
	private function image( string $file = 'a.jpg', string $date = '2026-01-01 00:00:00', int $post_parent = 0 ): int {
		$id = self::factory()->attachment->create_object(
			array(
				'file'           => $file,
				'post_parent'    => $post_parent,
				'post_mime_type' => 'image/jpeg',
				'post_title'     => $file,
				'post_date'      => $date,
			)
		);
		return (int) $id;
	}

	/**
	 * The tab's HTML.
	 *
	 * @param array<string,string> $get Query arguments.
	 */
	private function html( array $get = array() ): string {
		$_GET = $get;
		ob_start();
		( new AltTextTab() )->render_tab();
		return (string) ob_get_clean();
	}

	public function test_rows_are_newest_upload_first_and_50_a_page(): void {
		$old  = $this->image( 'old.jpg', '2025-01-01 00:00:00' );
		$new  = $this->image( 'new.jpg', '2026-06-01 00:00:00' );
		$html = $this->html();
		$this->assertLessThan( strpos( $html, 'data-id="' . $old . '"' ), strpos( $html, 'data-id="' . $new . '"' ) );
		$this->assertStringContainsString( 'Missing <span class="count" data-perfa11y-count="missing">(2)', $html );

		for ( $i = 0; $i < 52; $i++ ) {
			$this->image( "b{$i}.jpg" );
		}
		$this->assertSame( 50, substr_count( $this->html(), 'data-name=' ) );
		$this->assertSame( 4, substr_count( $this->html( array( 'paged' => '2' ) ), 'data-name=' ) );
	}

	public function test_empty_states_and_the_sentence(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'Every image in the media library has alt text or is marked decorative.', $html );
		$this->assertStringContainsString( esc_html( AltTextTab::intro() ), $html );
		$this->assertStringContainsString( 'Alt text saved here is used wherever WordPress prints the image from the media library. An image already placed in a post keeps the alt text typed in that post; the fix on the Fixes tab can fill it in when it is empty.', AltTextTab::intro() );
		$this->assertStringContainsString( 'No image is marked decorative.', $this->html( array( 'view' => 'decorative' ) ) );
	}

	public function test_every_input_is_labelled_with_its_file(): void {
		$id   = $this->image( 'kettle.jpg' );
		$html = $this->html();
		$this->assertStringContainsString( '<label class="screen-reader-text" for="perfa11y-alt-' . $id . '">Alt text for kettle.jpg</label>', $html );
		$this->assertStringContainsString( 'id="perfa11y-alt-' . $id . '"', $html );
	}

	public function test_decorative_view_lists_marked_images_with_not_decorative(): void {
		$id = $this->image();
		update_post_meta( $id, Query::DECORATIVE, '1' );
		$html = $this->html( array( 'view' => 'decorative' ) );
		$this->assertStringContainsString( 'data-id="' . $id . '"', $html );
		$this->assertStringContainsString( 'Not decorative', $html );
		$this->assertStringNotContainsString( 'data-perfa11y-field', $html );
	}

	public function test_a_file_name_with_markup_is_escaped(): void {
		$this->image( '<script>x</script>.jpg' );
		$html = $this->html();
		$this->assertStringNotContainsString( '<script>x', $html );
		$this->assertStringContainsString( '&lt;script&gt;x', $html );
	}

	public function test_the_parent_is_linked_or_a_dash(): void {
		$post = self::factory()->post->create( array( 'post_title' => 'Kitchen' ) );
		$this->image( 'a.jpg', '2026-01-01 00:00:00', $post );
		$this->image( 'b.jpg' );
		$html = $this->html();
		$this->assertStringContainsString( '>Kitchen</a>', $html );
		$this->assertStringContainsString( '—', $html );
	}

	public function test_a_page_of_50_rows_takes_12_queries_or_fewer(): void {
		$post = self::factory()->post->create();
		for ( $i = 0; $i < 50; $i++ ) {
			$this->image( "c{$i}.jpg", '2026-01-01 00:00:00', $post );
		}
		$count   = 0;
		$counter = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		wp_cache_flush();
		add_filter( 'query', $counter );
		$html = $this->html();
		remove_filter( 'query', $counter );
		$this->assertSame( 50, substr_count( $html, 'data-name=' ) );
		$this->assertLessThanOrEqual( 12, $count );
	}
}
