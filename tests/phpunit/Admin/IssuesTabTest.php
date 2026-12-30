<?php
/**
 * The Issues tab (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\IssuesTab;
use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Scan\State;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.Security.NonceVerification

/**
 * Covers IssuesTab.
 */
class IssuesTabTest extends WP_UnitTestCase {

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
		delete_option( State::OPTION );
		delete_option( 'perfa11y_ignored_rules' );
		delete_option( 'perfa11y_ignore_notes' );
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
	}

	/**
	 * An `ok` page row.
	 *
	 * @param string $path The path.
	 */
	private function page( string $path ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash'    => md5( $path ),
				'url'         => 'https://example.org' . $path,
				'scan_status' => 'ok',
				'scanned'     => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * One finding row.
	 *
	 * @param int    $page     The page row.
	 * @param string $rule     Rule id.
	 * @param string $kind     issue or review.
	 * @param int    $impact   0 to 4.
	 * @param int    $elements Elements.
	 * @param int    $ignored  0 or 1.
	 */
	private function finding( int $page, string $rule, string $kind = 'issue', int $impact = 2, int $elements = 1, int $ignored = 0 ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id'  => $page,
				'rule'     => $rule,
				'kind'     => $kind,
				'impact'   => $impact,
				'elements' => $elements,
				'samples'  => '[]',
				'ignored'  => $ignored,
			)
		);
	}

	/**
	 * The tab's HTML.
	 *
	 * @param array<string,string> $get Query arguments.
	 */
	private function html( array $get = array() ): string {
		$_GET = $get;
		ob_start();
		IssuesTab::render();
		return (string) ob_get_clean();
	}

	/**
	 * The rule ids of one section, in order.
	 *
	 * @param string $html    The tab.
	 * @param string $section issue or review.
	 * @return string[]
	 */
	private function rules( string $html, string $section ): array {
		preg_match( '/<table[^>]*data-kind="' . $section . '".*?<\/table>/s', $html, $table );
		preg_match_all( '/<tr data-rule="([^"]+)"/', $table[0] ?? '', $ids );
		return $ids[1];
	}

	public function test_lines_are_ordered_by_impact_then_pages_then_rule(): void {
		$a = $this->page( '/a/' );
		$b = $this->page( '/b/' );
		$this->finding( $a, 'label', 'issue', 2 );
		$this->finding( $a, 'image-alt', 'issue', 4, 2 );
		$this->finding( $b, 'image-alt', 'issue', 4, 300 );
		$this->finding( $a, 'link-name', 'issue', 4 );
		$this->finding( $a, 'button-name', 'issue', 4 );
		$this->finding( $a, 'color-contrast', 'issue', 3 );
		$html = $this->html();
		$this->assertSame( array( 'image-alt', 'button-name', 'link-name', 'color-contrast', 'label' ), $this->rules( $html, 'issue' ) );
		$this->assertStringContainsString( '302', $html );
		$this->assertStringContainsString( 'tab=pages&#038;rule=image-alt', $html );
	}

	public function test_a_rule_outside_the_written_list_shows_axe_help_and_its_link(): void {
		$this->finding( $this->page( '/a/' ), 'area-alt' );
		$html = $this->html();
		$this->assertStringContainsString( 'Active &lt;area&gt; elements must have alternative text', $html );
		$this->assertStringContainsString( 'axe-core&#039;s explanation', $html );
		$this->assertStringContainsString( 'rel="noopener noreferrer"', $html );
		$this->assertStringNotContainsString( 'perfa11y-cause', $html );
		$this->assertStringNotContainsString( 'perfa11y-fix', $html );
	}

	public function test_a_review_finding_stays_out_of_the_issues_section(): void {
		$a = $this->page( '/a/' );
		$this->finding( $a, 'image-alt', 'issue', 4, 3 );
		$this->finding( $a, 'color-contrast', 'review', 3, 7 );
		$html = $this->html();
		$this->assertSame( array( 'image-alt' ), $this->rules( $html, 'issue' ) );
		$this->assertSame( array( 'color-contrast' ), $this->rules( $html, 'review' ) );
		$this->assertStringContainsString( 'Needs a person to check', $html );
	}

	public function test_no_results_yet_before_any_scan(): void {
		$html = $this->html();
		$this->assertStringContainsString( 'No results yet.', $html );
		$this->assertStringNotContainsString( 'Needs a person to check', $html );
		$this->assertStringNotContainsString( 'Ignored (', $html );
	}

	public function test_no_issues_sentence_counts_the_ok_pages(): void {
		$this->page( '/a/' );
		$this->page( '/b/' );
		$html = $this->html();
		$this->assertStringContainsString( 'The automated checks found no issues on the 2 pages scanned.', $html );
		$this->assertStringNotContainsString( 'No results yet.', $html );
	}

	public function test_the_ignored_link_and_view(): void {
		$a = $this->page( '/a/' );
		$this->finding( $a, 'image-alt', 'issue', 4, 1, 1 );
		$this->finding( $a, 'label', 'issue', 2, 1, 1 );
		update_option( 'perfa11y_ignored_rules', array( 'image-alt' ), false );
		$html = $this->html();
		$this->assertStringContainsString( 'Ignored (2)', $html );
		$this->assertSame( array(), $this->rules( $html, 'issue' ) );

		$view = $this->html( array( 'view' => 'ignored' ) );
		$this->assertSame( array( 'image-alt', 'label' ), $this->rules( $view, 'issue' ) );
		$this->assertStringContainsString( 'Stop ignoring', $view );
		$this->assertStringContainsString( 'Ignored on 1 pages', $view );
	}

	public function test_the_ignored_view_shows_each_rules_note_and_its_button(): void {
		$a = $this->page( '/a/' );
		$this->finding( $a, 'image-alt', 'issue', 4, 1, 1 );
		$this->finding( $a, 'label', 'issue', 2, 1, 1 );
		update_option( 'perfa11y_ignored_rules', array( 'image-alt' ), false );
		$notes = array(
			'rule:image-alt' => array(
				'note' => 'Decorative site-wide',
				'user' => 999999,
				'time' => time(),
			),
		);
		update_option( 'perfa11y_ignore_notes', $notes, false );
		$view = $this->html( array( 'view' => 'ignored' ) );
		$this->assertStringContainsString( 'Note: Decorative site-wide — a deleted user, ', $view );
		$this->assertSame( 1, substr_count( $view, 'perfa11y-note-button' ) );
		$this->assertStringContainsString( 'Edit note', $view );
	}

	public function test_rendering_2000_pages_and_40000_findings_takes_8_queries_or_fewer(): void {
		global $wpdb;
		$pages = Lifecycle::table( 'pages' );
		$finds = Lifecycle::table( 'findings' );
		$rules = array_slice( \Performant\AccessibilityChecker\Rules::WRITTEN, 0, 20 );
		for ( $chunk = 0; $chunk < 20; $chunk++ ) {
			$values = array();
			for ( $i = 1; $i <= 100; $i++ ) {
				$n        = $chunk * 100 + $i;
				$values[] = $wpdb->prepare( '(%s, %s, %s)', md5( "p{$n}" ), "https://example.org/p{$n}/", 'ok' );
			}
			$wpdb->query( "INSERT INTO {$pages} (url_hash, url, scan_status) VALUES " . implode( ', ', $values ) );
		}
		$first = (int) $wpdb->get_var( "SELECT MIN(id) FROM {$pages}" );
		for ( $chunk = 0; $chunk < 40; $chunk++ ) {
			$values = array();
			for ( $i = 0; $i < 1000; $i++ ) {
				$n        = $chunk * 1000 + $i;
				$values[] = $wpdb->prepare( '(%d, %s, %s, %d, %d, %s)', $first + intdiv( $n, 20 ), $rules[ $n % 20 ], 'issue', 1 + $n % 4, 2, '[]' );
			}
			$wpdb->query( "INSERT INTO {$finds} (page_id, rule, kind, impact, elements, samples) VALUES " . implode( ', ', $values ) );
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
		$this->assertCount( 20, $this->rules( $html, 'issue' ) );
		$this->assertLessThanOrEqual( 8, $count );
	}
}
