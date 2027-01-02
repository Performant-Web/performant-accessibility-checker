<?php
/**
 * The Fixes tab (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\FixesTab;
use Performant\AccessibilityChecker\Fixes\Registry;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

/**
 * Covers FixesTab.
 */
class FixesTabTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down() {
		$_GET = array();
		remove_all_filters( 'perfa11y_page_fixes_available' );
		delete_option( Registry::OPTION );
		parent::tear_down();
	}

	private function tab(): string {
		ob_start();
		FixesTab::render();
		return (string) ob_get_clean();
	}

	private function post_with_images( int $count, string $title = 'Kettles' ): void {
		$content = '';
		for ( $i = 0; $i < $count; $i++ ) {
			$id = self::factory()->attachment->create_object(
				array(
					'post_mime_type' => 'image/jpeg',
					'file'           => "k$i.jpg",
				)
			);
			update_post_meta( $id, '_wp_attachment_image_alt', '5" <b>pipe</b>' );
			$content .= '<img class="wp-image-' . $id . '" src="x.jpg" alt="">';
		}
		self::factory()->post->create(
			array(
				'post_title'   => $title,
				'post_content' => $content,
			)
		);
	}

	public function test_before_any_preview_nothing_switches_the_fix_on(): void {
		$html = $this->tab();
		$this->assertStringContainsString( 'Preview', $html );
		$this->assertStringNotContainsString( 'Switch on', $html );
		$this->assertStringNotContainsString( 'data-on', $html );
	}

	public function test_preview_with_changes_has_switch_on(): void {
		self::factory()->post->create_many( 2 );
		$this->post_with_images( 2 );
		$_GET['preview'] = '1';
		$html            = $this->tab();
		$this->assertStringContainsString( '3 posts read, 2 images would change', $html );
		$this->assertSame( 2, substr_count( $html, '<tr><td>' ) );
		$this->assertStringContainsString( 'Switch on', $html );
	}

	public function test_preview_without_changes_has_no_switch(): void {
		$_GET['preview'] = '1';
		$html            = $this->tab();
		$this->assertStringContainsString( 'None of the 100 most recently changed posts has an image this fix would change.', $html );
		$this->assertStringNotContainsString( 'Switch on', $html );
	}

	public function test_fix_on_shows_switch_off_and_cache_line(): void {
		Registry::set( 'alt-from-library', true );
		$html = $this->tab();
		$this->assertStringContainsString( 'This fix is on.', $html );
		$this->assertStringContainsString( 'Switch off', $html );
		$this->assertStringContainsString( 'If the site uses a page cache, clear it to see the change.', $html );
		$this->post_with_images( 1 );
		$_GET['preview'] = '1';
		$this->assertStringNotContainsString( 'Switch on', $this->tab() );
	}

	public function test_titles_and_alt_text_are_printed_as_text(): void {
		$this->post_with_images( 1, '<script>x</script>' );
		$_GET['preview'] = '1';
		$html            = $this->tab();
		$this->assertStringNotContainsString( '<script>x</script>', $html );
		$this->assertStringNotContainsString( '<b>pipe</b>', $html );
		$this->assertStringContainsString( '5&quot; &lt;b&gt;pipe&lt;/b&gt;', $html );
	}

	public function test_the_tab_has_nine_cards_and_no_switch_on_before_a_preview(): void {
		$html = $this->tab();
		$this->assertSame( 9, substr_count( $html, 'class="perfa11y-fix"' ) );
		$this->assertStringNotContainsString( 'Switch on', $html );
		$this->assertStringNotContainsString( 'data-on', $html );
	}

	public function test_cards_follow_registry_order_and_the_page_fixes_come_last(): void {
		preg_match_all( '/class="perfa11y-fix" data-fix="([^"]+)"/', $this->tab(), $m );
		$this->assertSame( array_keys( Registry::FIXES ), $m[1] );
		$this->assertSame( array( 'lang-dir', 'scalable-viewport' ), array_slice( $m[1], -2 ) );
	}

	public function test_without_wordpress_69_page_fix_cards_say_needs_69_and_have_no_switch(): void {
		add_filter( 'perfa11y_page_fixes_available', '__return_false' );
		$html = $this->tab();
		$this->assertSame( 2, substr_count( $html, 'Needs WordPress 6.9.' ) );
		$this->assertStringNotContainsString( 'preview=lang-dir', $html );
		$this->assertStringNotContainsString( 'preview=scalable-viewport', $html );
		$this->assertStringNotContainsString( 'data-fix="lang-dir" data-on="1"', $html );
		$this->assertStringNotContainsString( 'data-fix="scalable-viewport" data-on="1"', $html );
		remove_filter( 'perfa11y_page_fixes_available', '__return_false' );
	}

	public function test_without_wordpress_69_a_page_fix_left_on_shows_switch_off(): void {
		add_filter( 'perfa11y_page_fixes_available', '__return_false' );
		Registry::set( 'lang-dir', true );
		$html = $this->tab();
		$this->assertStringContainsString( 'data-fix="lang-dir" data-on="0"', $html );
		$this->assertStringContainsString( 'Needs WordPress 6.9.', $html );
		remove_filter( 'perfa11y_page_fixes_available', '__return_false' );
	}

	public function test_page_fix_preview_shows_escaped_before_and_after_with_switch_on(): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( '/kettles/' ),
				'url'      => 'https://example.org/kettles/',
				'scanned'  => '2026-03-01 00:00:00',
			)
		);
		$page = (int) $wpdb->insert_id;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => 'html-has-lang',
				'kind'    => 'issue',
				'samples' => wp_json_encode( array( array( 'html' => '<html class="<b>x</b>">' ) ) ),
				'ignored' => 0,
			)
		);
		// The preview and its switch exist only where core can run the fix (6.9+); the nightly also runs 6.8.
		add_filter( 'perfa11y_page_fixes_available', '__return_true' );
		$_GET['preview'] = 'lang-dir';
		$html            = $this->tab();
		$this->assertStringContainsString( '1 page would change', $html );
		$this->assertStringContainsString( '&lt;html class=&quot;&lt;b&gt;x&lt;/b&gt;&quot;&gt;', $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( 'view=page', $html );
		$this->assertSame( 1, substr_count( $html, 'Switch on' ) );
		$this->assertSame( 1, substr_count( $html, 'class="perfa11y-preview"' ) );
	}

	public function test_page_fix_preview_before_any_scan_says_to_scan_first(): void {
		add_filter( 'perfa11y_page_fixes_available', '__return_true' );
		$_GET['preview'] = 'scalable-viewport';
		$html            = $this->tab();
		$this->assertStringContainsString( 'Scan the site first: this preview uses the scan&#039;s findings.', $html );
		$this->assertStringNotContainsString( 'Switch on', $html );
	}

	public function test_content_fix_preview_shows_counts_and_escaped_tags(): void {
		self::factory()->post->create( array( 'post_content' => '<p>Plain</p>' ) );
		foreach ( array( 'One', 'Two' ) as $title ) {
			self::factory()->post->create(
				array(
					'post_title'   => $title,
					'post_content' => '<a href="/x" target="_blank">link</a>',
				)
			);
		}
		$_GET['preview'] = 'no-target';
		$html            = $this->tab();
		$this->assertStringContainsString( '3 posts read, 2 tags would change', $html );
		$this->assertSame( 2, substr_count( $html, '<tr><td>' ) );
		$this->assertStringContainsString( '<code>&lt;a href=&quot;/x&quot; target=&quot;_blank&quot;&gt;</code>', $html );
		$this->assertSame( 1, substr_count( $html, 'Switch on' ) );
		$this->assertSame( 1, substr_count( $html, 'class="perfa11y-preview"' ) );
	}

	public function test_search_label_preview_when_the_form_is_labelled(): void {
		add_filter( 'get_search_form', static fn() => '<form role="search"><label for="s">Search</label><input id="s" type="search"></form>' );
		$_GET['preview'] = 'search-label';
		$html            = $this->tab();
		$this->assertStringContainsString( 'This site&#039;s search form already has a label.', $html );
		$this->assertStringNotContainsString( 'Switch on', $html );
	}

	public function test_unknown_preview_opens_no_panel(): void {
		$_GET['preview'] = 'nope';
		$this->assertStringNotContainsString( 'perfa11y-preview', $this->tab() );
	}

	public function test_content_fix_on_shows_switch_off_and_prints_the_tag_as_text(): void {
		Registry::set( 'no-target', true );
		self::factory()->post->create( array( 'post_content' => '<a href="/x" target="_blank">x</a>' ) );
		$html = $this->tab();
		$this->assertStringContainsString( 'This fix is on.', $html );
		$this->assertStringContainsString( 'Switch off', $html );
		$this->assertStringContainsString( 'If the site uses a page cache, clear it to see the change.', $html );
		$_GET['preview'] = 'no-target';
		$html            = $this->tab();
		$this->assertStringContainsString( '&lt;a href=&quot;/x&quot;', $html );
		$this->assertStringNotContainsString( '<a href="/x"', $html );
		$this->assertStringNotContainsString( 'Switch on', $html );
	}
}
