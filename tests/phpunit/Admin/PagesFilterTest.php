<?php
/**
 * The Pages tab's filter form (SPEC F4, F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\PagesFilter;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification

/**
 * Covers PagesFilter.
 */
class PagesFilterTest extends WP_UnitTestCase {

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
		foreach ( array( 'pages', 'findings' ) as $name ) {
			$table = Lifecycle::table( $name );
			$wpdb->query( "DELETE FROM {$table}" );
		}
	}

	/**
	 * Insert a page row and return its id.
	 *
	 * @param string              $url   The address.
	 * @param array<string,mixed> $extra Columns.
	 */
	private function row( string $url, array $extra = array() ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array_merge(
				array(
					'url_hash' => Pages::hash( $url ),
					'url'      => $url,
				),
				$extra
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Print the filter form and return its markup.
	 *
	 * @param array<string,string> $current Current values.
	 */
	private function html( array $current = array() ): string {
		ob_start();
		PagesFilter::render( $current );
		return (string) ob_get_clean();
	}

	public function test_prints_four_selects_with_their_ids(): void {
		$html = $this->html();
		$this->assertSame( 4, substr_count( $html, '<select ' ) );
		foreach ( array( 'status', 'rule', 'post_type', 'width' ) as $name ) {
			$this->assertStringContainsString( 'id="perfa11y-f-' . $name . '"', $html );
		}
	}

	public function test_status_dropdown_has_the_six_labels(): void {
		$html = $this->html();
		foreach ( array( 'Not scanned', 'No answer', 'Error page', 'Redirects', 'Scanner error', 'Scanned' ) as $label ) {
			$this->assertStringContainsString( '>' . $label . '</option>', $html );
		}
	}

	public function test_current_status_is_selected(): void {
		$this->assertStringContainsString( 'value="http" selected', $this->html( array( 'status' => 'http' ) ) );
		$this->assertStringNotContainsString( 'selected', $this->html() );
	}

	public function test_a_rule_only_on_ignored_findings_is_not_offered(): void {
		global $wpdb;
		$page = $this->row( 'http://e.test/a/' );
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => 'quiet-rule',
				'kind'    => 'issue',
				'samples' => '[]',
				'ignored' => 1,
			)
		);
		$this->assertStringNotContainsString( 'quiet-rule', $this->html() );
	}

	public function test_a_rule_value_is_printed_escaped(): void {
		global $wpdb;
		$page = $this->row( 'http://e.test/a/' );
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => '<b>x</b>',
				'kind'    => 'issue',
				'samples' => '[]',
			)
		);
		$html = $this->html();
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( '&lt;b&gt;x&lt;/b&gt;', $html );
	}

	public function test_post_types_offer_home_and_the_stored_subtypes(): void {
		$this->row(
			'http://e.test/a/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'page',
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'value="home"', $html );
		$this->assertStringContainsString( 'value="page"', $html );
	}

	public function test_type_dropdown_names_the_archive_types_and_hides_taxonomies(): void {
		$this->row( 'http://e.test/', array( 'is_home' => 1 ) );
		$this->row(
			'http://e.test/a/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'post',
			)
		);
		$this->row(
			'http://e.test/b/',
			array(
				'object_type'    => 'post',
				'object_subtype' => 'page',
			)
		);
		$this->row(
			'http://e.test/c1/',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => 3,
			)
		);
		$this->row(
			'http://e.test/c2/',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => 4,
			)
		);
		$this->row(
			'http://e.test/book/',
			array(
				'object_type'    => 'archive',
				'object_subtype' => 'book',
			)
		);
		$html = $this->html();
		$this->assertStringContainsString( 'value="home"', $html );
		$this->assertStringContainsString( 'value="page"', $html );
		$this->assertStringContainsString( 'value="post"', $html );
		$this->assertStringContainsString( 'value="term"', $html );
		$this->assertStringContainsString( 'value="archive"', $html );
		$this->assertStringContainsString( 'value="author"', $html );
		$this->assertStringContainsString( 'Author archive', $html );
		$this->assertStringNotContainsString( 'value="category"', $html );
		$this->assertStringNotContainsString( 'value="book"', $html );
	}
}
