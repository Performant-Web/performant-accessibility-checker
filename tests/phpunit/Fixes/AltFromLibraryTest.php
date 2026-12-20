<?php
/**
 * The alt-from-library fix (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\AltFromLibrary;
use Performant\AccessibilityChecker\Fixes\Registry;
use WP_HTML_Tag_Processor;
use WP_UnitTestCase;

/**
 * Covers Fixes\AltFromLibrary.
 */
class AltFromLibraryTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_all_filters( 'wp_content_img_tag' );
		delete_option( 'perfa11y_fixes' );
		parent::tear_down();
	}

	private function image( string $alt = 'Red kettle' ): int {
		$id = self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		return $id;
	}

	private function render( string $content ): string {
		$post = self::factory()->post->create( array( 'post_content' => $content ) );
		$this->go_to( get_permalink( $post ) );
		return apply_filters( 'the_content', get_post( $post )->post_content );
	}

	private function on(): void {
		Registry::set( 'alt-from-library', true );
		wp_cache_delete( 'alloptions', 'options' );
		Registry::boot();
	}

	public function test_off_by_default(): void {
		$id  = $this->image();
		$out = $this->render( '<img class="wp-image-' . $id . '" alt="">' );
		$this->assertStringContainsString( 'alt=""', $out );
		$this->assertFalse( has_filter( 'wp_content_img_tag', array( 'Performant\AccessibilityChecker\Fixes\AltFromLibrary', 'filter' ) ) );
	}

	public function test_on_fills_alt_and_keeps_post_content(): void {
		$id      = $this->image();
		$content = '<img class="wp-image-' . $id . '" alt="">';
		$post    = self::factory()->post->create( array( 'post_content' => $content ) );
		$stored  = get_post( $post )->post_content;
		$this->on();
		$this->go_to( get_permalink( $post ) );
		$out = apply_filters( 'the_content', get_post( $post )->post_content );
		$this->assertStringContainsString( 'alt="Red kettle"', $out );
		clean_post_cache( $post );
		$this->assertSame( $stored, get_post( $post )->post_content );
	}

	/**
	 * Each condition on its own sends the tag unchanged.
	 *
	 * @dataProvider unchanged
	 * @param string $attrs      Other attributes.
	 * @param bool   $has_class  Whether the wp-image class is present.
	 * @param string $library    Library alt text.
	 * @param bool   $decorative Whether the attachment is marked decorative.
	 */
	public function test_unchanged( string $attrs, bool $has_class, string $library, bool $decorative ): void {
		$id = $this->image( $library );
		if ( $decorative ) {
			update_post_meta( $id, '_perfa11y_decorative', '1' );
		}
		$this->on();
		$class = $has_class ? 'class="wp-image-' . $id . '" ' : '';
		$out   = $this->render( '<img ' . $class . $attrs . '>' );
		$this->assertStringNotContainsString( 'Red kettle', $out );
		$this->assertStringNotContainsString( 'alt=" "', $out );
	}

	public static function unchanged(): array {
		return array(
			'typed alt'    => array( 'alt="Typed in the post"', true, 'Red kettle', false ),
			'no class'     => array( 'alt=""', false, 'Red kettle', false ),
			'presentation' => array( 'alt="" role="presentation"', true, 'Red kettle', false ),
			'aria-hidden'  => array( 'alt="" aria-hidden="true"', true, 'Red kettle', false ),
			'decorative'   => array( 'alt=""', true, 'Red kettle', true ),
			'spaces only'  => array( 'alt=""', true, '   ', false ),
		);
	}

	public function test_escaping_round_trips(): void {
		$id = $this->image( '5" <b>pipe</b>' );
		$this->on();
		$out = $this->render( '<img class="wp-image-' . $id . '" alt="">' );
		$p   = new WP_HTML_Tag_Processor( $out );
		$p->next_tag( 'img' );
		$this->assertSame( '5" <b>pipe</b>', $p->get_attribute( 'alt' ) );
		$this->assertStringNotContainsString( '<b>', $out );
	}

	public function test_off_again_after_set_false(): void {
		$id = $this->image();
		$this->on();
		Registry::set( 'alt-from-library', false );
		remove_all_filters( 'wp_content_img_tag' );
		wp_cache_delete( 'alloptions', 'options' );
		Registry::boot();
		$out = $this->render( '<img class="wp-image-' . $id . '" alt="">' );
		$this->assertStringContainsString( 'alt=""', $out );
	}

	/**
	 * Count postmeta reads started while our callback runs.
	 *
	 * @param int $images How many library images the post holds.
	 */
	private function our_queries( int $images ): int {
		$ids = array();
		for ( $i = 0; $i < $images; $i++ ) {
			$ids[] = $this->image();
		}
		$content = '';
		foreach ( $ids as $id ) {
			$content .= '<img class="wp-image-' . $id . '" alt="">';
		}
		$post = self::factory()->post->create( array( 'post_content' => $content ) );
		$this->on();
		$this->go_to( get_permalink( $post ) );
		$count = 0;
		$open  = false;
		$start = static function ( $tag ) use ( &$open ) {
			$open = true;
			return $tag;
		};
		$stop  = static function ( $tag ) use ( &$open ) {
			$open = false;
			return $tag;
		};
		add_filter( 'wp_content_img_tag', $start, 9 );
		add_filter( 'wp_content_img_tag', $stop, 11 );
		$counter = static function ( $sql ) use ( &$open, &$count ) {
			if ( $open && false !== stripos( $sql, 'postmeta' ) ) {
				++$count;
			}
			return $sql;
		};
		add_filter( 'query', $counter );
		apply_filters( 'the_content', get_post( $post )->post_content );
		remove_filter( 'query', $counter );
		return $count;
	}

	public function test_three_images_cost_nothing_of_ours(): void {
		$this->assertSame( 0, $this->our_queries( 3 ) );
	}

	public function test_one_image_costs_at_most_one(): void {
		$this->assertLessThanOrEqual( 1, $this->our_queries( 1 ) );
	}

	private function post_with( string $content, string $modified = '', array $extra = array() ): int {
		global $wpdb;
		$id = self::factory()->post->create( array_merge( array( 'post_content' => $content ), $extra ) );
		if ( '' !== $modified ) {
			$wpdb->update( $wpdb->posts, array( 'post_modified_gmt' => $modified ), array( 'ID' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		return $id;
	}

	private function img( int $id, string $attrs = 'alt=""' ): string {
		return '<img class="wp-image-' . $id . '" ' . $attrs . '>';
	}

	public function test_preview_counts_posts_and_images(): void {
		$id = $this->image();
		$a  = $this->post_with( $this->img( $id ), '2026-01-03 00:00:00', array( 'post_title' => 'A' ) );
		$this->post_with( $this->img( $id ), '2026-01-02 00:00:00' );
		$this->post_with( '<p>none</p>', '2026-01-01 00:00:00' );
		$out = AltFromLibrary::preview();
		$this->assertSame( 3, $out['posts'] );
		$this->assertSame( 2, $out['images'] );
		$this->assertCount( 2, $out['changes'] );
		$this->assertSame( $a, $out['changes'][0]['post_id'] );
		$this->assertSame( 'A', $out['changes'][0]['title'] );
		$this->assertSame( 'Red kettle', $out['changes'][0]['alt'] );
	}

	public function test_preview_limits(): void {
		$id = $this->image();
		for ( $i = 0; $i < 101; $i++ ) {
			$this->post_with( $this->img( $id ), gmdate( 'Y-m-d H:i:s', 1700000000 + $i * 60 ) );
		}
		$this->post_with( $this->img( $id ), '', array( 'post_status' => 'draft' ) );
		$this->post_with( $this->img( $id ), '', array( 'post_password' => 'x' ) );
		$out = AltFromLibrary::preview();
		$this->assertSame( 100, $out['posts'] );
		$this->assertSame( 100, $out['images'] );
		$this->assertCount( 50, $out['changes'] );
	}

	public function test_preview_conditions(): void {
		$id   = $this->image();
		$deco = $this->image();
		update_post_meta( $deco, '_perfa11y_decorative', '1' );
		$blank = $this->image( '   ' );
		$this->post_with(
			'<img class="wp-image-' . $id . ' wp-image-' . $blank . '" alt="">'
			. $this->img( $id, 'alt="typed"' )
			. '<img alt="">'
			. $this->img( $id, 'alt="" role="presentation"' )
			. $this->img( $deco )
			. $this->img( $blank )
		);
		$out = AltFromLibrary::preview();
		$this->assertSame( 1, $out['images'] );
		$this->assertSame( $id, $out['changes'][0]['attachment_id'] );
	}

	public function test_preview_query_budget(): void {
		$ids = array( $this->image(), $this->image() );
		for ( $i = 0; $i < 100; $i++ ) {
			$this->post_with( $this->img( $ids[ $i % 2 ] ) );
		}
		wp_cache_flush();
		$count         = 0;
		$count_queries = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $count_queries );
		AltFromLibrary::preview();
		remove_filter( 'query', $count_queries );
		$this->assertLessThanOrEqual( 6, $count );
	}
}
