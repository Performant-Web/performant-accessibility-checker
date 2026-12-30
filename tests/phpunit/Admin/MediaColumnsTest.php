<?php
/**
 * The media library's Alt text column and search (SPEC F12).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Admin;

use Performant\AccessibilityChecker\Admin\MediaColumns;
use WP_Query;
use WP_UnitTestCase;

/**
 * Covers Admin\MediaColumns.
 */
class MediaColumnsTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		set_current_screen( 'upload' );
	}

	public function tear_down(): void {
		remove_all_filters( 'posts_search' );
		remove_all_filters( 'posts_join' );
		remove_all_filters( 'manage_media_columns' );
		remove_all_actions( 'manage_media_custom_column' );
		set_current_screen( 'front' );
		parent::tear_down();
	}

	private function image( string $title, ?string $alt = null, string $mime = 'image/jpeg' ): int {
		$id = self::factory()->attachment->create(
			array(
				'post_title'     => $title,
				'post_mime_type' => $mime,
			)
		);
		if ( null !== $alt ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		}
		return $id;
	}

	private function cell( int $id ): string {
		ob_start();
		MediaColumns::cell( MediaColumns::COLUMN, $id );
		return (string) ob_get_clean();
	}

	public function test_cells(): void {
		$red  = $this->image( 'a', 'Red kettle' );
		$none = $this->image( 'b' );
		$deco = $this->image( 'c' );
		update_post_meta( $deco, '_perfa11y_decorative', '1' );
		$pdf = $this->image( 'd', null, 'application/pdf' );

		$this->assertSame( 'Red kettle', $this->cell( $red ) );
		$this->assertStringContainsString( 'Missing', $this->cell( $none ) );
		$this->assertStringContainsString( 'tab=alt', $this->cell( $none ) );
		$this->assertSame( 'Decorative', $this->cell( $deco ) );
		$this->assertSame( '—', $this->cell( $pdf ) );
	}

	public function test_alt_is_escaped_and_cut(): void {
		$this->assertSame( '5&quot; &lt;b&gt;pipe&lt;/b&gt;', $this->cell( $this->image( 'a', '5" <b>pipe</b>' ) ) );
		$this->assertSame( str_repeat( 'x', 80 ) . '…', $this->cell( $this->image( 'b', str_repeat( 'x', 100 ) ) ) );
	}

	public function test_column_follows_title(): void {
		$given   = array(
			'cb'    => '',
			'title' => 'File',
			'date'  => 'Date',
		);
		$columns = MediaColumns::columns( $given );
		$this->assertSame( array( 'cb', 'title', 'perfa11y_alt', 'date' ), array_keys( $columns ) );
	}

	/**
	 * Run the main attachment search with our hooks on.
	 *
	 * @param string $term The search.
	 * @return int[]
	 */
	private function search( string $term ): array {
		MediaColumns::on_load();
		$query                   = new WP_Query();
		$GLOBALS['wp_the_query'] = $query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		return $query->query(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				's'           => $term,
				'fields'      => 'ids',
			)
		);
	}

	public function test_search_matches_alt_and_title(): void {
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$other = $this->image( 'two', 'A hat' );
		$found = $this->search( 'kettle' );
		$this->assertContains( $alt, $found );
		$this->assertContains( $title, $found );
		$this->assertNotContains( $other, $found );
		$this->assertCount( 2, $found );
	}

	public function test_no_search_leaves_sql_alone(): void {
		MediaColumns::on_load();
		$query = new WP_Query( array( 'post_type' => 'attachment' ) );
		$this->assertSame( 'x', MediaColumns::join( 'x', $query ) );
		$this->assertSame( ' AND y', MediaColumns::search( ' AND y', $query ) );
	}

	public function test_user_without_capability_gets_nothing(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		MediaColumns::on_load();
		$this->assertFalse( has_filter( 'manage_media_columns' ) );
		$this->assertFalse( has_filter( 'posts_search' ) );
	}

	/**
	 * Run the attachment query the grid view and the media modal send, inside the query-attachments action.
	 *
	 * The browser's request goes through core's handler, which runs the same WP_Query. Here the query is
	 * run from a callback on that action, so it is the one our hooks see (doing_action), and the test
	 * reads the ids directly instead of parsing a JSON response.
	 *
	 * @param array<string,mixed> $args       The query arguments.
	 * @param bool                $with_hooks Whether our hooks are on for this request.
	 * @return int[]
	 */
	private function ajax_query( array $args, bool $with_hooks = true ): array {
		if ( $with_hooks ) {
			MediaColumns::init();
		}
		$found = array();
		$run   = static function () use ( $args, &$found ) {
			$query = new WP_Query(
				$args + array(
					'post_type'   => 'attachment',
					'post_status' => 'inherit',
					'fields'      => 'ids',
				)
			);
			$found = array_map( 'intval', $query->posts );
		};
		add_action( 'wp_ajax_query-attachments', $run, 2 );
		do_action( 'wp_ajax_query-attachments' ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores, WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's action name.
		remove_action( 'wp_ajax_query-attachments', $run, 2 );
		return $found;
	}

	public function test_ajax_search_matches_alt_and_title(): void {
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$other = $this->image( 'two', 'A hat' );
		$found = $this->ajax_query( array( 's' => 'kettle' ) );
		$this->assertContains( $alt, $found );
		$this->assertContains( $title, $found );
		$this->assertNotContains( $other, $found );
		$this->assertCount( 2, $found );
	}

	public function test_ajax_user_without_capability_gets_title_match_only(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$found = $this->ajax_query( array( 's' => 'kettle' ) );
		$this->assertContains( $title, $found );
		$this->assertNotContains( $alt, $found );
	}

	public function test_ajax_query_without_search_is_unchanged(): void {
		$this->image( 'one', 'Red kettle' );
		$this->image( 'Kettle' );
		$with = $this->ajax_query( array( 'post_mime_type' => 'image' ) );

		remove_action( 'wp_ajax_query-attachments', array( MediaColumns::class, 'on_ajax' ), 0 );
		remove_all_filters( 'posts_search' );
		remove_all_filters( 'posts_join' );
		$without = $this->ajax_query( array( 'post_mime_type' => 'image' ), false );

		$this->assertSame( $without, $with );
		$this->assertCount( 2, $with );
	}

	public function test_attachment_search_outside_the_ajax_action_is_unchanged(): void {
		MediaColumns::init();
		$alt   = $this->image( 'one', 'Red kettle' );
		$title = $this->image( 'Kettle' );
		$query = new WP_Query(
			array(
				'post_type'   => 'attachment',
				'post_status' => 'inherit',
				's'           => 'kettle',
				'fields'      => 'ids',
			)
		);
		$this->assertContains( $title, $query->posts );
		$this->assertNotContains( $alt, $query->posts );
	}

	public function test_cells_make_no_queries_of_ours(): void {
		$ids = array();
		for ( $i = 0; $i < 20; $i++ ) {
			$ids[] = $this->image( "i$i", $i % 2 ? "alt $i" : null );
		}
		_prime_post_caches( $ids );
		update_meta_cache( 'post', $ids );
		$seen = array();
		$spy  = static function ( $sql ) use ( &$seen ) {
			$seen[] = $sql;
			return $sql;
		};
		add_filter( 'query', $spy );
		foreach ( $ids as $id ) {
			$this->cell( $id );
		}
		remove_filter( 'query', $spy );
		$this->assertSame( array(), $seen, 'No query while rendering cells.' );
	}
}
