<?php
/**
 * Scan token (SPEC F2).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Scan;

use Performant\AccessibilityChecker\Scan\Token;
use WP_UnitTestCase;

/**
 * Covers Token.
 */
class TokenTest extends WP_UnitTestCase {

	public function test_a_fresh_token_verifies_to_its_page_id() {
		$this->assertSame( 42, Token::verify( Token::issue( 42 ) ) );
	}

	public function test_it_expires_after_300_seconds() {
		$token = Token::issue( 42, 1000 );
		$this->assertSame( 42, Token::verify( $token, 1300 ) );
		$this->assertSame( 0, Token::verify( $token, 1301 ) );
	}

	public function test_a_changed_part_fails() {
		list( $id, $expiry, $signature ) = explode( '.', Token::issue( 42, 1000 ) );
		$this->assertSame( 0, Token::verify( '43.' . $expiry . '.' . $signature, 1000 ) );
		$this->assertSame( 0, Token::verify( $id . '.' . ( $expiry + 100 ) . '.' . $signature, 1000 ) );
		$flipped = ( 'a' === $signature[0] ? 'b' : 'a' ) . substr( $signature, 1 );
		$this->assertSame( 0, Token::verify( $id . '.' . $expiry . '.' . $flipped, 1000 ) );
		$this->assertSame( 0, Token::verify( 'junk' ) );
		$this->assertSame( 0, Token::verify( '' ) );
	}

	public function test_a_token_from_another_site_fails() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Needs multisite (bin/check runs the multisite pass).' );
		}
		$_SERVER['REQUEST_URI'] ??= '/';
		$token                    = Token::issue( 42 );
		$site_id                  = self::factory()->blog->create();
		switch_to_blog( $site_id );
		$this->assertSame( 0, Token::verify( $token ) );
		restore_current_blog();
		$this->assertSame( 42, Token::verify( $token ) );
	}
}
