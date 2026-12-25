<?php
/**
 * Upgrade to v0.2: the scan_width column (SPEC §14, F11).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Lifecycle;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.SchemaChange

/**
 * Covers Lifecycle::ensure_tables() on tables made by v0.1.
 */
class UpgradeTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Real tables: ALTER TABLE and SHOW COLUMNS need them.
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		$this->drop();
	}

	public function tear_down() {
		$this->drop();
		Lifecycle::ensure_tables();
		parent::tear_down();
	}

	private function drop(): void {
		global $wpdb;
		foreach ( Lifecycle::TABLES as $name ) {
			$wpdb->query( 'DROP TABLE IF EXISTS `' . Lifecycle::table( $name ) . '`' );
		}
		delete_option( 'perfa11y_db_version' );
	}

	/**
	 * The tables as v0.1 created them, with 3 pages and their findings.
	 */
	private function v01(): void {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		$pages   = Lifecycle::table( 'pages' );
		$finds   = Lifecycle::table( 'findings' );
		$wpdb->query(
			"CREATE TABLE {$pages} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  url_hash CHAR(32) NOT NULL,
  url TEXT NOT NULL,
  object_type VARCHAR(8) NOT NULL DEFAULT '',
  object_subtype VARCHAR(32) NOT NULL DEFAULT '',
  object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
  is_home TINYINT(1) NOT NULL DEFAULT 0,
  modified DATETIME NOT NULL DEFAULT '0000-00-00 00:00:00',
  seen INT UNSIGNED NOT NULL DEFAULT 0,
  queued TINYINT(1) NOT NULL DEFAULT 0,
  scan_status VARCHAR(8) NOT NULL DEFAULT 'new',
  scan_detail VARCHAR(255) NULL DEFAULT NULL,
  scanned DATETIME NULL DEFAULT NULL,
  issues SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  reviews SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  elements INT UNSIGNED NOT NULL DEFAULT 0,
  worst TINYINT NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY url_hash (url_hash),
  KEY home_modified (is_home,modified,object_id),
  KEY queue (queued,is_home,modified),
  KEY object (object_type,object_id),
  KEY subtype (object_subtype),
  KEY scan_status (scan_status),
  KEY issues (issues),
  KEY scanned (scanned)
) {$charset}"
		);
		$wpdb->query(
			"CREATE TABLE {$finds} (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  page_id BIGINT UNSIGNED NOT NULL,
  rule VARCHAR(64) NOT NULL,
  kind VARCHAR(6) NOT NULL,
  impact TINYINT NOT NULL DEFAULT 0,
  elements SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  samples TEXT NOT NULL,
  ignored TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY  (id),
  UNIQUE KEY page_rule_kind (page_id,rule,kind),
  KEY rule_kind (rule,kind,ignored),
  KEY ignored_kind (ignored,kind,impact)
) {$charset}"
		);
		for ( $i = 1; $i <= 3; $i++ ) {
			$wpdb->insert(
				$pages,
				array(
					'url_hash'    => md5( "p{$i}" ),
					'url'         => "https://example.org/p{$i}/",
					'object_type' => 'post',
					'object_id'   => $i,
					'modified'    => '2026-01-0' . $i . ' 00:00:00',
					'scan_status' => 'ok',
					'scanned'     => '2026-02-0' . $i . ' 00:00:00',
					'issues'      => 1,
					'elements'    => $i,
					'worst'       => 3,
				)
			);
			$wpdb->insert(
				$finds,
				array(
					'page_id'  => $wpdb->insert_id,
					'rule'     => 'image-alt',
					'kind'     => 'issue',
					'impact'   => 3,
					'elements' => $i,
					'samples'  => '[{"target":"img","html":"<img src=\"a.png\">","summary":"Ünïcode"}]',
				)
			);
		}
		update_option( 'perfa11y_db_version', 1 );
	}

	/**
	 * Every row of a table, without scan_width.
	 *
	 * @param string $name `pages` or `findings`.
	 */
	private function rows( string $name ): array {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . Lifecycle::table( $name ) . ' ORDER BY id', ARRAY_A );
		foreach ( $rows as &$row ) {
			unset( $row['scan_width'] );
		}
		return $rows;
	}

	public function test_v01_tables_gain_scan_width_and_keep_their_rows() {
		global $wpdb;
		$this->v01();
		$pages = $this->rows( 'pages' );
		$finds = $this->rows( 'findings' );
		$this->assertCount( 3, $pages );

		$this->assertTrue( Lifecycle::ensure_tables() );

		$table = Lifecycle::table( 'pages' );
		$this->assertContains( 'scan_width', $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`" ) );
		$this->assertSame( array( '1280', '1280', '1280' ), $wpdb->get_col( "SELECT scan_width FROM {$table} ORDER BY id" ) );
		$this->assertSame( $pages, $this->rows( 'pages' ) );
		$this->assertSame( $finds, $this->rows( 'findings' ) );
		$this->assertSame( 2, (int) get_option( 'perfa11y_db_version' ) );

		$columns = $wpdb->get_results( "SHOW CREATE TABLE `{$table}`", ARRAY_N );
		$this->assertTrue( Lifecycle::ensure_tables() );
		$this->assertSame( $columns, $wpdb->get_results( "SHOW CREATE TABLE `{$table}`", ARRAY_N ) );
		$this->assertSame( $pages, $this->rows( 'pages' ) );
		$this->assertSame( $finds, $this->rows( 'findings' ) );
	}
}
