<?php
/**
 * The Fixes tab (SPEC F6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\FixesTab;
use Performant\AccessibilityChecker\Fixes\Registry;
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

	public function test_the_tab_has_seven_cards_and_no_switch_on_before_a_preview(): void {
		$html = $this->tab();
		$this->assertSame( 7, substr_count( $html, 'class="perfa11y-fix"' ) );
		$this->assertStringNotContainsString( 'Switch on', $html );
		$this->assertStringNotContainsString( 'data-on', $html );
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
