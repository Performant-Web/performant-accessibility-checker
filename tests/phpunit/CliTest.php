<?php
/**
 * The WP-CLI commands' rows and argument checks (SPEC F7).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Cli;
use Performant\AccessibilityChecker\Cli\Cleanup;
use Performant\AccessibilityChecker\Cli\Rows;
use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Cli's static core.
 */
class CliTest extends WP_UnitTestCase {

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

	private function page( string $slug, array $extra = array() ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( $slug ),
				'url'      => 'https://example.org/' . $slug . '/',
			) + $extra
		);
		return (int) $wpdb->insert_id;
	}

	private function finding( int $page, string $rule, array $extra = array() ): void {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'findings' ),
			array(
				'page_id' => $page,
				'rule'    => $rule,
				'kind'    => 'issue',
				'impact'  => 3,
				'samples' => '[]',
			) + $extra
		);
	}

	public function test_list_rows_filters_by_rule_in_page_order_with_eight_keys(): void {
		$six  = $this->page( 'lab-six' );
		$many = $this->page( 'lab-many' );
		$this->finding( $many, 'image-alt' );
		$this->finding( $six, 'image-alt' );
		$this->finding( $six, 'label' );
		$rows = Rows::list_rows( array( 'rule' => 'image-alt' ), 0, '', '', 1000 );
		$this->assertCount( 2, $rows );
		$this->assertSame( array( 'url', 'rule', 'kind', 'impact', 'wcag', 'elements', 'ignored', 'scanned' ), array_keys( $rows[0] ) );
		$this->assertStringContainsString( 'lab-six', $rows[0]['url'] );
		$this->assertSame( 'serious', $rows[0]['impact'] );
	}

	public function test_ignored_findings_are_listed_only_with_the_flag(): void {
		$six  = $this->page( 'lab-six' );
		$many = $this->page( 'lab-many' );
		$this->finding( $six, 'image-alt' );
		$this->finding( $many, 'image-alt', array( 'ignored' => 1 ) );
		$default      = Rows::list_rows( array( 'rule' => 'image-alt' ), 0, '', '', 1000 );
		$ignored_flag = array(
			'rule'    => 'image-alt',
			'ignored' => true,
		);
		$ignored      = Rows::list_rows( $ignored_flag, 0, '', '', 1000 );
		$this->assertCount( 1, $default );
		$this->assertStringContainsString( 'lab-six', $default[0]['url'] );
		$this->assertCount( 1, $ignored );
		$this->assertStringContainsString( 'lab-many', $ignored[0]['url'] );
		$this->assertSame( '1', $ignored[0]['ignored'] );
	}

	public function test_check_rejects_wrong_values_and_accepts_right_ones(): void {
		foreach ( array(
			array( 'impact' => 'huge' ),
			array( 'rule' => 'nope' ),
			array( 'kind' => 'x' ),
			array( 'status' => 'done' ),
			array( 'format' => 'xml' ),
		) as $assoc ) {
			$this->assertIsString( Cli::check( $assoc ), wp_json_encode( $assoc ) );
		}
		$this->assertStringContainsString( 'huge', (string) Cli::check( array( 'impact' => 'huge' ) ) );
		$valid = array(
			'impact' => 'serious',
			'rule'   => 'image-alt',
			'kind'   => 'review',
			'status' => 'ok',
			'format' => 'csv',
		);
		$this->assertNull( Cli::check( $valid ) );
		$this->assertNull( Cli::check( array() ) );
	}

	public function test_status_prints_the_width(): void {
		\Performant\AccessibilityChecker\Scan\State::save( array() );
		$this->assertSame( 'none', Cli::status_lines()['Width'] );
		\Performant\AccessibilityChecker\Scan\State::save(
			array(
				'last' => array(
					'started'  => 1,
					'finished' => 2,
					'phase'    => 'finished',
					'width'    => 390,
				),
			)
		);
		$this->assertSame( '390', Cli::status_lines()['Width'] );
		$this->assertSame( 'Phase', array_key_first( Cli::status_lines() ) );
	}

	public function test_pages_rows_type_names_terms_and_archives(): void {
		$this->page(
			'cat',
			array(
				'object_type'    => 'term',
				'object_subtype' => 'category',
				'object_id'      => 5,
				'modified'       => '2024-01-01 00:00:00',
			)
		);
		$this->page(
			'book',
			array(
				'object_type'    => 'archive',
				'object_subtype' => 'book',
				'modified'       => '2023-01-01 00:00:00',
			)
		);
		$this->assertSame( array( 'category', 'archive:book' ), array_column( Rows::pages_rows( array() ), 'type' ) );
	}

	public function test_pages_rows_type_names_an_author_archive(): void {
		$this->page(
			'writer',
			array(
				'object_type' => 'author',
				'object_id'   => 3,
				'modified'    => '2024-01-01 00:00:00',
			)
		);
		$this->assertSame( array( 'author' ), array_column( Rows::pages_rows( array() ), 'type' ) );
	}

	public function test_pages_rows_rank_and_filter(): void {
		$this->page(
			'old',
			array(
				'modified'       => '2020-01-01 00:00:00',
				'object_type'    => 'post',
				'object_subtype' => 'post',
				'scan_status'    => 'ok',
			)
		);
		$this->page(
			'new',
			array(
				'modified'       => '2024-01-01 00:00:00',
				'object_type'    => 'post',
				'object_subtype' => 'page',
				'scan_status'    => 'timeout',
				'scan_detail'    => 'slow',
			)
		);
		$this->page(
			'home',
			array(
				'modified' => '2000-01-01 00:00:00',
				'is_home'  => 1,
			)
		);
		$rows = Rows::pages_rows( array() );
		$this->assertSame( array( 'home', 'page', 'post' ), array_column( $rows, 'type' ) );
		$this->assertSame( 'slow', $rows[1]['scan_detail'] );
		$this->assertSame( 'width', array_key_last( $rows[0] ) );
		$this->assertSame( '', $rows[0]['width'] );
		$this->assertSame( '1280', $rows[2]['width'] );
		$ok = Rows::pages_rows( array( 'status' => 'ok' ) );
		$this->assertCount( 1, $ok );
		$this->assertStringContainsString( '/old/', $ok[0]['url'] );
	}

	public function test_list_rows_in_batches_return_every_finding_once_in_order(): void {
		global $wpdb;
		$ids   = array();
		$rules = array( 'image-alt', 'label', 'region', 'list', 'bypass' );
		for ( $i = 0; $i < 500; $i++ ) {
			$ids[] = $this->page( 'p' . $i );
		}
		$values = array();
		foreach ( $ids as $id ) {
			foreach ( $rules as $rule ) {
				$values[] = $wpdb->prepare( "(%d, %s, 'issue', 2, 1, '[]')", $id, $rule );
			}
		}
		$wpdb->query( 'INSERT INTO ' . Lifecycle::table( 'findings' ) . ' (page_id, rule, kind, impact, elements, samples) VALUES ' . implode( ',', $values ) );

		$seen  = array();
		$after = array( 0, '', '' );
		do {
			$raw = new \ReflectionMethod( Rows::class, 'batch' );
			$raw->setAccessible( true );
			$batch = $raw->invoke( null, array(), $after[0], $after[1], $after[2], 1000 );
			foreach ( $batch as $row ) {
				$seen[] = $row['page_id'] . '|' . $row['rule'] . '|' . $row['kind'];
			}
			$read = count( $batch );
			$last = end( $batch );
			if ( $last ) {
				$after = array( (int) $last['page_id'], $last['rule'], $last['kind'] );
			}
		} while ( 1000 === $read );

		$this->assertCount( 2500, $seen );
		$this->assertCount( 2500, array_unique( $seen ) );
		$sorted = $seen;
		usort(
			$sorted,
			static function ( $a, $b ) {
				$a = explode( '|', $a );
				$b = explode( '|', $b );
				return array( (int) $a[0], $a[1], $a[2] ) <=> array( (int) $b[0], $b[1], $b[2] );
			}
		);
		$this->assertSame( $sorted, $seen );
	}

	public function test_list_json_prints_one_object_per_finding_with_the_eight_keys(): void {
		$six  = $this->page( 'lab-six' );
		$many = $this->page( 'lab-many' );
		$this->finding( $many, 'image-alt' );
		$this->finding( $six, 'image-alt' );
		ob_start();
		( new Cli() )->list_(
			array(),
			array(
				'rule'   => 'image-alt',
				'format' => 'json',
			)
		);
		$out  = (string) ob_get_clean();
		$data = json_decode( $out, true );
		$this->assertIsArray( $data, $out );
		$this->assertCount( 2, $data );
		foreach ( $data as $row ) {
			$this->assertSame( array( 'url', 'rule', 'kind', 'impact', 'wcag', 'elements', 'ignored', 'scanned' ), array_keys( $row ) );
		}
		$this->assertStringContainsString( 'lab-six', $data[0]['url'] );
	}

	public function test_list_json_with_no_findings_prints_an_empty_array(): void {
		ob_start();
		( new Cli() )->list_(
			array(),
			array(
				'rule'   => 'image-alt',
				'format' => 'json',
			)
		);
		$this->assertSame( "[]\n", ob_get_clean() );
	}

	public function test_cleanup_without_network_flag_is_an_argument_error(): void {
		$this->assertIsString( Cleanup::error( array() ) );
	}

	public function test_cleanup_on_a_single_site_is_an_argument_error(): void {
		if ( is_multisite() ) {
			$this->markTestSkipped( 'Single site only: this run is multisite.' );
		}
		$this->assertIsString( Cleanup::error( array( 'network' => true ) ) );
	}
}
