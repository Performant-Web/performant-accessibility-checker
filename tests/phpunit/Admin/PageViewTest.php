<?php
/**
 * The page view (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\PageView;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Scan\State;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers PageView.
 */
class PageViewTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		$_GET = array();
		delete_option( 'perfa11y_ignored_rules' );
		delete_option( 'perfa11y_ignore_notes' );
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	private function page( string $status = 'ok', string $detail = '' ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => md5( $status . $detail ),
				'url'         => 'https://example.org/' . $status,
				'scan_status' => $status,
				'scan_detail' => $detail,
				'scanned'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	private function finding( int $page, string $rule, string $kind = 'issue', int $impact = 2, int $ignored = 0, string $samples = '[]' ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id'  => $page,
				'rule'     => $rule,
				'kind'     => $kind,
				'impact'   => $impact,
				'elements' => 1,
				'samples'  => $samples,
				'ignored'  => $ignored,
			)
		);
	}

	private function html( int $id ): string {
		$_GET = array(
			'view' => 'page',
			'id'   => (string) $id,
		);
		ob_start();
		PageView::render();
		return (string) ob_get_clean();
	}

	public function test_a_sample_is_printed_as_text(): void {
		$page    = $this->page();
		$samples = wp_json_encode(
			array(
				array(
					'target'  => 'img',
					'html'    => '<img src=x onerror=alert(1)>',
					'summary' => 'Fix it',
				),
			)
		);
		$this->finding( $page, 'image-alt', 'issue', 3, 0, $samples );
		$html = $this->html( $page );
		$this->assertStringContainsString( '&lt;img src=x onerror=alert(1)&gt;', $html );
		$this->assertStringNotContainsString( '<img', $html );
	}

	private function sample_json(): string {
		$samples = array(
			array(
				'target'  => 'img[src="a\'b"]',
				'html'    => '<img>',
				'summary' => 's',
			),
		);
		return (string) wp_json_encode( $samples );
	}

	public function test_an_ok_row_with_findings_shows_the_button_and_each_sample_its_target(): void {
		$page = $this->page();
		$this->finding( $page, 'image-alt', 'issue', 3, 0, $this->sample_json() );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'Show on page', $html );
		$this->assertStringContainsString( 'data-perfa11y-target="img[src=&quot;a&#039;b&quot;]"', $html );
	}

	public function test_no_button_for_a_row_that_is_not_ok_or_has_only_ignored_findings(): void {
		$this->assertStringNotContainsString( 'Show on page', $this->html( $this->page( 'timeout' ) ) );
		$page = $this->page();
		$this->finding( $page, 'image-alt', 'issue', 3, 1, $this->sample_json() );
		$this->assertStringNotContainsString( 'Show on page', $this->html( $page ) );
	}

	public function test_the_button_is_disabled_while_a_scan_is_running(): void {
		$page = $this->page();
		$this->finding( $page, 'image-alt', 'issue', 3, 0, $this->sample_json() );
		update_option( State::OPTION, (string) wp_json_encode( array( 'phase' => 'scanning' ) ) );
		$html = $this->html( $page );
		delete_option( 'perfa11y_state' );
		$this->assertStringContainsString( 'A scan is running', $html );
		$this->assertMatchesRegularExpression( '/data-perfa11y="show-page"[^>]*disabled/', $html );
	}

	public function test_a_timeout_row_shows_the_reason_and_no_findings(): void {
		$page = $this->page( 'timeout' );
		$this->finding( $page, 'image-alt' );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'No answer', $html );
		$this->assertStringContainsString( 'Common causes', $html );
		$this->assertStringNotContainsString( 'perfa11y-finding', $html );
	}

	public function test_the_width_is_shown_for_a_scanned_row_only(): void {
		global $wpdb;
		$id = $this->page( 'ok' );
		$wpdb->update( Lifecycle::table( 'pages' ), array( 'scan_width' => 390 ), array( 'id' => $id ) );
		$this->assertStringContainsString( 'Scanned at 390 pixels wide.', $this->html( $id ) );
		$this->assertStringNotContainsString( 'pixels wide', $this->html( $this->page( 'new' ) ) );
	}

	public function test_an_ok_row_without_findings_says_so(): void {
		$this->assertStringContainsString( 'The automated checks found nothing on this page.', $this->html( $this->page() ) );
	}

	public function test_findings_are_ordered_issues_first_then_impact_then_rule(): void {
		$page = $this->page();
		$this->finding( $page, 'color-contrast', 'review', 4 );
		$this->finding( $page, 'label', 'issue', 2 );
		$this->finding( $page, 'link-name', 'issue', 3 );
		$this->finding( $page, 'image-alt', 'issue', 3 );
		preg_match_all( '/<section class="perfa11y-finding" data-rule="([^"]+)"/', $this->html( $page ), $m );
		$this->assertSame( array( 'image-alt', 'link-name', 'label', 'color-contrast' ), $m[1] );
	}

	public function test_a_rule_ignored_everywhere_has_no_button(): void {
		update_option( 'perfa11y_ignored_rules', array( 'label' ) );
		$page = $this->page();
		$this->finding( $page, 'label', 'issue', 2, 1 );
		$this->finding( $page, 'image-alt', 'issue', 3, 1 );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'Ignored (2)', $html );
		$this->assertStringContainsString( 'Ignored everywhere', $html );
		$this->assertSame( 1, substr_count( $html, 'perfa11y-ignore-finding' ) );
		$this->assertStringContainsString( 'Stop ignoring', $html );
	}

	/**
	 * Store a note for a key.
	 *
	 * @param string $key  The key.
	 * @param string $note The note.
	 * @param int    $user The author's id.
	 */
	private function note( string $key, string $note, int $user ): void {
		$notes = array(
			$key => array(
				'note' => $note,
				'user' => $user,
				'time' => time(),
			),
		);
		update_option( 'perfa11y_ignore_notes', $notes, false );
	}

	public function test_an_ignored_finding_shows_its_note_escaped_and_a_button(): void {
		$user = self::factory()->user->create( array( 'display_name' => 'Ada Admin' ) );
		$page = $this->page();
		$this->finding( $page, 'label', 'issue', 2, 1 );
		$this->note( 'finding:' . $page . ':label:issue', '<b>x</b> Theme bug, reported', $user );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'Note: &lt;b&gt;x&lt;/b&gt; Theme bug, reported — Ada Admin, ' . wp_date( get_option( 'date_format' ) ), $html );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( 'Edit note', $html );
	}

	public function test_a_finding_without_a_note_has_only_add_note(): void {
		$page = $this->page();
		$this->finding( $page, 'label', 'issue', 2, 1 );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'Add note', $html );
		$this->assertStringNotContainsString( 'Note:', $html );
	}

	public function test_a_rule_ignored_everywhere_shows_the_rules_note_and_no_note_button(): void {
		update_option( 'perfa11y_ignored_rules', array( 'label' ) );
		$this->note( 'rule:label', 'Whole site', 999999 );
		$page = $this->page();
		$this->finding( $page, 'label', 'issue', 2, 1 );
		$html = $this->html( $page );
		$this->assertStringContainsString( 'Note: Whole site — a deleted user, ', $html );
		$this->assertStringNotContainsString( 'perfa11y-note-button', $html );
	}

	public function test_an_unknown_id(): void {
		$this->assertStringContainsString( 'This page is no longer in the list.', $this->html( 999999 ) );
	}

	public function test_rendering_stays_within_ten_queries(): void {
		$page = $this->page();
		$this->finding( $page, 'label' );
		$this->finding( $page, 'image-alt', 'issue', 3, 1 );
		$count = 0;
		$tally = static function ( $sql ) use ( &$count ) {
			++$count;
			return $sql;
		};
		add_filter( 'query', $tally );
		$this->html( $page );
		remove_filter( 'query', $tally );
		$this->assertLessThanOrEqual( 10, $count );
	}

	private function archive_row( string $type, string $subtype, int $object_id ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'       => md5( $type . $subtype . $object_id ),
				'url'            => 'https://example.org/' . $subtype . '/',
				'object_type'    => $type,
				'object_subtype' => $subtype,
				'object_id'      => $object_id,
				'scan_status'    => 'ok',
			)
		);
		return (int) $wpdb->insert_id;
	}

	public function test_a_term_row_heading_is_the_term_and_its_taxonomy(): void {
		$term = self::factory()->category->create_and_get( array( 'name' => 'News' ) );
		$html = $this->html( $this->archive_row( 'term', 'category', $term->term_id ) );
		$this->assertStringContainsString( '<h2>News (Category)</h2>', $html );
	}

	public function test_an_author_row_heading_is_author_archive_and_the_name(): void {
		$user = self::factory()->user->create_and_get( array( 'display_name' => 'Ada Writer' ) );
		$html = $this->html( $this->archive_row( 'author', '', $user->ID ) );
		$this->assertStringContainsString( '<h2>Author archive: Ada Writer</h2>', $html );
	}

	public function test_an_archive_row_heading_is_the_archives_label(): void {
		$html = $this->html( $this->archive_row( 'archive', 'post', 0 ) );
		$this->assertStringContainsString( '<h2>' . get_post_type_object( 'post' )->labels->archives . '</h2>', $html );
	}
}
