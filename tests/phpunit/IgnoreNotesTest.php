<?php
/**
 * Notes on ignored findings (SPEC F4).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Core\Events;
use Performant\AccessibilityChecker\Findings;
use Performant\AccessibilityChecker\IgnoreNotes;
use Performant\AccessibilityChecker\Lifecycle;
use WP_REST_Request;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers IgnoreNotes and POST /ignore-note.
 */
class IgnoreNotesTest extends WP_UnitTestCase {

	/**
	 * The page row.
	 *
	 * @var int
	 */
	private int $page = 0;

	/**
	 * The administrator.
	 *
	 * @var int
	 */
	private int $user = 0;

	public function set_up() {
		parent::set_up();
		global $wpdb;
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => md5( 'notes' ),
				'url'      => 'https://example.org/notes',
			)
		);
		$this->page = (int) $wpdb->insert_id;
		$this->user = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $this->user );
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's hook.
	}

	public function tear_down() {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'pages' ) );
		$wpdb->query( 'DELETE FROM ' . Lifecycle::table( 'findings' ) );
		delete_option( IgnoreNotes::OPTION );
		delete_option( Findings::IGNORED_OPTION );
		delete_site_option( Lifecycle::CLEANED_OPTION );
		Events::clear();
		parent::tear_down();
	}

	private function replace( string $rule = 'label' ): int {
		global $wpdb;
		Findings::replace(
			$this->page,
			array(
				array(
					'rule'     => $rule,
					'kind'     => 'issue',
					'impact'   => 2,
					'elements' => 1,
					'samples'  => array(),
				),
			)
		);
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Lifecycle::table( 'findings' ) . ' WHERE page_id = %d AND rule = %s', $this->page, $rule ) );
	}

	private function post( string $route, array $params ) {
		$request = new WP_REST_Request( 'POST', '/performant-a11y/v1' . $route );
		foreach ( $params as $k => $v ) {
			$request->set_param( $k, $v );
		}
		return rest_do_request( $request );
	}

	private function ignored_finding(): int {
		$id = $this->replace();
		$this->post(
			'/findings/ignore',
			array(
				'id' => $id,
				'on' => true,
			)
		);
		return $id;
	}

	private function key(): string {
		return IgnoreNotes::finding_key( $this->page, 'label', 'issue' );
	}

	public function test_a_note_on_a_finding_is_stored_and_survives_a_rescan(): void {
		$id  = $this->ignored_finding();
		$res = $this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => ' Theme bug, reported ',
			)
		);
		$this->assertSame( 200, $res->get_status() );
		$note = IgnoreNotes::read( $this->key() );
		$this->assertSame( 'Theme bug, reported', $note['note'] );
		$this->assertSame( $this->user, $note['user'] );
		$this->assertEqualsWithDelta( time(), $note['time'], 5 );
		$this->assertSame( $this->key(), $res->get_data()['key'] );

		$this->replace(); // "Scan this page": new rows, same unique key.
		$this->assertSame( 'Theme bug, reported', IgnoreNotes::read( $this->key() )['note'] );
		$event = Events::recent( 1 )[0];
		$this->assertSame( 'note', $event['kind'] );
		$this->assertSame( 'added', $event['data']['note'] );
		$this->assertArrayNotHasKey( 'text', $event['data'] );
	}

	public function test_a_rule_note_and_stopping_an_ignore_delete_notes(): void {
		$this->post(
			'/rules/ignore',
			array(
				'rule' => 'image-alt',
				'on'   => true,
			)
		);
		$res = $this->post(
			'/ignore-note',
			array(
				'rule' => 'image-alt',
				'note' => 'Fixed in theme 2',
			)
		);
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( 'Fixed in theme 2', IgnoreNotes::read( 'rule:image-alt' )['note'] );
		$this->post(
			'/rules/ignore',
			array(
				'rule' => 'image-alt',
				'on'   => false,
			)
		);
		$this->assertNull( IgnoreNotes::read( 'rule:image-alt' ) );

		$id = $this->ignored_finding();
		$this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => 'x',
			)
		);
		$this->post(
			'/findings/ignore',
			array(
				'id' => $id,
				'on' => false,
			)
		);
		$this->assertNull( IgnoreNotes::read( $this->key() ) );
	}

	public function test_refusals_store_nothing(): void {
		$id    = $this->replace();
		$cases = array(
			array( array( 'note' => 'x' ), 400, 'perfa11y_bad_note' ),
			array(
				array(
					'id'   => $id,
					'rule' => 'label',
					'note' => 'x',
				),
				400,
				'perfa11y_bad_note',
			),
			array(
				array(
					'id'   => $id,
					'note' => str_repeat( 'a', 201 ),
				),
				400,
				'perfa11y_note_too_long',
			),
			array(
				array(
					'id'   => 999999,
					'note' => 'x',
				),
				404,
				'perfa11y_no_finding',
			),
			array(
				array(
					'rule' => 'nope',
					'note' => 'x',
				),
				400,
				'perfa11y_unknown_rule',
			),
			array(
				array(
					'id'   => $id,
					'note' => 'x',
				),
				409,
				'perfa11y_not_ignored',
			),
			array(
				array(
					'rule' => 'label',
					'note' => 'x',
				),
				409,
				'perfa11y_not_ignored',
			),
		);
		foreach ( $cases as $case ) {
			$res = $this->post( '/ignore-note', $case[0] );
			$this->assertSame( $case[1], $res->get_status(), $case[2] );
			$this->assertSame( $case[2], $res->as_error()->get_error_code() );
		}
		update_option( Findings::IGNORED_OPTION, array( 'label' ) );
		$id  = $this->replace();
		$res = $this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => 'x',
			)
		);
		$this->assertSame( 'perfa11y_rule_ignored', $res->as_error()->get_error_code() );
		update_site_option( Lifecycle::CLEANED_OPTION, 1 );
		$res = $this->post(
			'/ignore-note',
			array(
				'rule' => 'label',
				'note' => 'x',
			)
		);
		$this->assertSame( 'perfa11y_cleaned', $res->as_error()->get_error_code() );
		$this->assertFalse( get_option( IgnoreNotes::OPTION ) );
	}

	public function test_a_200_character_note_and_an_empty_one(): void {
		$id = $this->ignored_finding();
		$this->assertSame(
			200,
			$this->post(
				'/ignore-note',
				array(
					'id'   => $id,
					'note' => str_repeat( 'é', 200 ),
				)
			)->get_status()
		);
		$res = $this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => '  ',
			)
		);
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( '', $res->get_data()['note'] );
		$this->assertNull( IgnoreNotes::read( $this->key() ) );
		$this->assertSame( 'removed', Events::recent( 1 )[0]['data']['note'] );
	}

	public function test_the_cap_refuses_a_new_key_but_allows_an_edit(): void {
		$id   = $this->ignored_finding();
		$kept = array();
		for ( $i = 0; $i < IgnoreNotes::MAX_NOTES - 1; $i++ ) {
			$kept[ 'rule:r' . $i ] = array(
				'note' => 'n',
				'user' => 1,
				'time' => 1,
			);
		}
		$rules = array_map(
			static function ( int $i ): string {
				return 'r' . $i;
			},
			range( 0, IgnoreNotes::MAX_NOTES - 1 )
		);
		update_option( Findings::IGNORED_OPTION, $rules );
		$kept[ $this->key() ] = array(
			'note' => 'old',
			'user' => 1,
			'time' => 1,
		);
		update_option( IgnoreNotes::OPTION, $kept, false );
		$this->assertCount( IgnoreNotes::MAX_NOTES, $kept );

		$res = $this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => 'edited',
			)
		);
		$this->assertSame( 200, $res->get_status() );
		$this->assertSame( 'edited', IgnoreNotes::read( $this->key() )['note'] );
		$this->assertSame( 'changed', Events::recent( 1 )[0]['data']['note'] );
	}

	public function test_a_new_key_over_the_cap_is_refused(): void {
		$id    = $this->ignored_finding();
		$rules = array();
		$kept  = array();
		for ( $i = 0; $i < IgnoreNotes::MAX_NOTES; $i++ ) {
			$rules[]               = 'r' . $i;
			$kept[ 'rule:r' . $i ] = array(
				'note' => 'n',
				'user' => 1,
				'time' => 1,
			);
		}
		update_option( Findings::IGNORED_OPTION, $rules );
		update_option( IgnoreNotes::OPTION, $kept, false );
		$res = $this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => 'new',
			)
		);
		$this->assertSame( 409, $res->get_status() );
		$this->assertSame( 'perfa11y_too_many_notes', $res->as_error()->get_error_code() );
		$this->assertSame( $kept, get_option( IgnoreNotes::OPTION ) );
	}

	public function test_a_write_prunes_notes_of_removed_pages(): void {
		global $wpdb;
		$id = $this->ignored_finding();
		update_option(
			IgnoreNotes::OPTION,
			array(
				IgnoreNotes::finding_key( $this->page + 500, 'label', 'issue' ) => array(
					'note' => 'gone',
					'user' => 1,
					'time' => 1,
				),
				'rule:image-alt' => array(
					'note' => 'gone',
					'user' => 1,
					'time' => 1,
				),
			),
			false
		);
		$before = $wpdb->num_queries;
		$this->post(
			'/ignore-note',
			array(
				'id'   => $id,
				'note' => 'kept',
			)
		);
		$this->assertSame( array( $this->key() ), array_keys( IgnoreNotes::all() ) );
		$this->assertGreaterThan( $before, $wpdb->num_queries );
	}
}
