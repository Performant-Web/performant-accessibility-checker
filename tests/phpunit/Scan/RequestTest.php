<?php
/**
 * The scan request (SPEC F2).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Scan;

use Performant\AccessibilityChecker\Lifecycle;
use Performant\AccessibilityChecker\Pages;
use Performant\AccessibilityChecker\Scan\Request;
use Performant\AccessibilityChecker\Scan\Token;
use WP_UnitTestCase;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

/**
 * Covers Request, with pretty and with plain permalinks.
 */
class RequestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		remove_filter( 'query', array( $this, '_create_temporary_tables' ) );
		remove_filter( 'query', array( $this, '_drop_temporary_tables' ) );
		Lifecycle::ensure_tables();
		$this->clear();
	}

	public function tear_down() {
		$this->clear();
		unset( $_GET[ Request::ARG ], $_SERVER['REQUEST_URI'] );
		remove_all_filters( 'determine_current_user' );
		remove_all_actions( 'send_headers' );
		parent::tear_down();
	}

	private function clear(): void {
		global $wpdb;
		$table = Lifecycle::table( 'pages' );
		$wpdb->query( "DELETE FROM {$table}" );
	}

	private function row( string $url ): int {
		global $wpdb;
		$wpdb->insert(
			Lifecycle::table( 'pages' ),
			array(
				'url_hash' => Pages::hash( $url ),
				'url'      => $url,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/**
	 * Make a request: set the argument and URI, run init(), and return what our footer prints.
	 *
	 * @param string      $uri   The request URI.
	 * @param string|null $token The token, or null for none.
	 */
	private function serve( string $uri, ?string $token ): string {
		$_SERVER['REQUEST_URI'] = $uri;
		unset( $_GET[ Request::ARG ] );
		if ( null !== $token ) {
			$_GET[ Request::ARG ] = $token;
		}
		Request::init();
		ob_start();
		Request::print_footer();
		return (string) ob_get_clean();
	}

	/**
	 * Permalink structures.
	 *
	 * @return array<string,array{0:string}>
	 */
	public function permalinks(): array {
		return array(
			'pretty' => array( '/%postname%/' ),
			'plain'  => array( '' ),
		);
	}

	/**
	 * Nothing happens without the argument.
	 *
	 * @dataProvider permalinks
	 * @param string $structure Permalink structure.
	 */
	public function test_without_the_argument_nothing_runs( string $structure ) {
		$this->set_permalink_structure( $structure );
		$before = get_num_queries();
		$out    = $this->serve( '/hello/', null );
		$this->assertSame( '', $out );
		$this->assertFalse( has_action( 'wp_footer', array( Request::class, 'print_footer' ) ) );
		$this->assertFalse( has_action( 'send_headers', array( Request::class, 'send_headers' ) ) );
		$this->assertFalse( has_filter( 'determine_current_user', '__return_false' ) );
		$this->assertSame( $before, get_num_queries() );
	}

	public function test_a_wrong_or_expired_token_changes_nothing() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$id = $this->row( home_url( '/hello/' ) );
		$this->assertSame( '', $this->serve( '/hello/', Token::issue( $id ) . 'x' ) );
		$this->assertSame( '', $this->serve( '/hello/', Token::issue( $id, time() - 1000 ) ) );
		$this->assertFalse( has_action( 'wp_footer', array( Request::class, 'print_footer' ) ) );
		$this->assertFalse( has_filter( 'determine_current_user', '__return_false' ) );
		$this->assertSame( $admin, get_current_user_id() );
	}

	public function test_a_valid_token_logs_out_and_prints_axe_then_the_runner() {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $admin );
		$id    = $this->row( home_url( '/hello/' ) );
		$token = Token::issue( $id );
		$out   = $this->serve( '/hello/?' . Request::ARG . '=' . $token, $token );

		$this->assertSame( 0, get_current_user_id() );
		$this->assertSame( 2, substr_count( $out, '<script' ) );
		$this->assertLessThan( strpos( $out, 'runner.js' ), strpos( $out, 'axe.min.js' ) );
		$this->assertStringContainsString( 'data-token="' . $token . '"', $out );
		$this->assertStringContainsString( 'data-page="' . $id . '"', $out );
		$this->assertStringContainsString( 'data-origin="' . esc_attr( preg_replace( '#^(https?://[^/]+).*#', '$1', admin_url() ) ) . '"', $out );
		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
	}

	public function test_a_valid_token_costs_one_query() {
		$id                     = $this->row( home_url( '/hello/' ) );
		$token                  = Token::issue( $id );
		$_GET[ Request::ARG ]   = $token;
		$_SERVER['REQUEST_URI'] = '/hello/?' . Request::ARG . '=' . $token;
		$before                 = get_num_queries();
		Request::init();
		ob_start();
		Request::print_footer();
		ob_end_clean();
		$this->assertSame( 1, get_num_queries() - $before );
	}

	public function test_a_token_used_on_another_plain_address_prints_only_the_redirect() {
		$this->set_permalink_structure( '' );
		$id    = $this->row( home_url( '/?p=5' ) );
		$token = Token::issue( $id );
		$out   = $this->serve( '/?p=7&' . Request::ARG . '=' . $token, $token );

		$this->assertStringNotContainsString( 'axe.min.js', $out );
		$this->assertStringNotContainsString( 'runner.js', $out );
		$this->assertSame( 1, substr_count( $out, '<script' ) );
		$this->assertStringContainsString( '"outcome":"redirect"', $out );
		$this->assertStringContainsString( wp_json_encode( home_url( '/?p=7' ), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ), $out );
	}

	public function test_a_term_row_is_scanned_on_its_own_address_only() {
		$this->set_permalink_structure( '/%postname%/' );
		$a     = home_url( '/category/alpha/' );
		$b     = home_url( '/category/beta/' );
		$id    = $this->row( $a );
		$token = Token::issue( $id );

		$own = $this->serve( wp_parse_url( $a, PHP_URL_PATH ) . '?' . Request::ARG . '=' . $token, $token );
		$this->assertStringContainsString( 'runner.js', $own );

		$other = $this->serve( wp_parse_url( $b, PHP_URL_PATH ) . '?' . Request::ARG . '=' . $token, $token );
		$this->assertStringNotContainsString( 'runner.js', $other );
		$this->assertStringContainsString( '"outcome":"redirect"', $other );
	}

	public function test_the_same_plain_address_is_scanned() {
		$this->set_permalink_structure( '' );
		$id    = $this->row( home_url( '/?p=5' ) );
		$token = Token::issue( $id );
		$out   = $this->serve( '/?p=5&' . Request::ARG . '=' . $token, $token );
		$this->assertStringContainsString( 'runner.js', $out );
	}

	public function test_a_missing_row_takes_the_redirect_line() {
		$token = Token::issue( 999999 );
		$out   = $this->serve( '/hello/?' . Request::ARG . '=' . $token, $token );
		$this->assertStringContainsString( '"outcome":"redirect"', $out );
	}

	public function test_a_404_prints_only_the_http_script() {
		$id       = $this->row( home_url( '/private/' ) );
		$token    = Token::issue( $id );
		$stand_in = static fn() => 404;
		add_filter( 'perfa11y_scan_response_status', $stand_in );

		$out = $this->serve( '/private/?' . Request::ARG . '=' . $token, $token );
		remove_filter( 'perfa11y_scan_response_status', $stand_in );
		$this->assertSame( 1, substr_count( $out, '<script' ) );
		$this->assertStringContainsString( '"outcome":"http","status":404', $out );
		$this->assertStringNotContainsString( 'runner.js', $out );
	}

	public function test_comparable_ignores_the_argument_and_one_trailing_slash() {
		$this->assertSame( '/a/b', Request::comparable( 'https://x.test/a/b/?' . Request::ARG . '=t' ) );
		$this->assertSame( '/a/b?x=1&y=2', Request::comparable( '/a/b?x=1&' . Request::ARG . '=t&y=2' ) );
		$this->assertSame( '?p=7', Request::comparable( '/?p=7&' . Request::ARG . '=t' ) );
	}

	public function test_the_runner_is_small_enough() {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file.
		$source = (string) file_get_contents( PERFA11Y_DIR . '/assets/runner.js' );
		$this->assertLessThanOrEqual( 3072, strlen( (string) gzencode( $source, 9 ) ) );
	}

	public function test_a_site_in_a_subdirectory_scans_its_own_address() {
		$this->set_permalink_structure( '/%postname%/' );
		$home = 'http://example.org/blog';
		$set  = static fn() => $home;
		add_filter( 'pre_option_home', $set );
		add_filter( 'pre_option_siteurl', $set );
		try {
			$id    = $this->row( home_url( '/hello/' ) );
			$token = Token::issue( $id );
			$out   = $this->serve( '/blog/hello/?' . Request::ARG . '=' . $token, $token );
			$this->assertSame( 'http://example.org/blog/hello/', home_url( '/hello/' ) );
			$this->assertStringContainsString( 'runner.js', $out );
			$this->assertSame( 2, substr_count( $out, '<script' ) );
			$this->assertStringContainsString( 'data-page="' . $id . '"', $out );
		} finally {
			remove_filter( 'pre_option_home', $set );
			remove_filter( 'pre_option_siteurl', $set );
		}
	}

	public function test_a_non_ascii_address_is_scanned_as_wordpress_returns_it() {
		$this->set_permalink_structure( '/%postname%/' );
		// WordPress returns a non-ASCII slug percent-encoded; the row and the request both carry that form.
		$path  = '/caf%C3%A9-m%C3%BCnchen/';
		$id    = $this->row( home_url( $path ) );
		$token = Token::issue( $id );
		$out   = $this->serve( $path . '?' . Request::ARG . '=' . $token, $token );
		$this->assertStringContainsString( 'runner.js', $out );
		$this->assertStringNotContainsString( '"outcome":"redirect"', $out );
	}
}
