<?php
/**
 * The rule list read from data/rules.json.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Rules;
use WP_UnitTestCase;

/**
 * Covers Rules and the generated data file.
 */
class RulesTest extends WP_UnitTestCase {

	private function read( string $relative ): string {
		return (string) file_get_contents( PERFA11Y_DIR . '/' . $relative ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_data_file_parses() {
		$data = json_decode( $this->read( 'data/rules.json' ), true );
		$this->assertIsArray( $data );
		$this->assertNotEmpty( $data['rules'] );
	}

	public function test_axe_version_matches_the_bundled_file() {
		$data = json_decode( $this->read( 'data/rules.json' ), true );
		$this->assertSame( 1, preg_match( '/^\/\*! axe v(\S+)/', $this->read( 'assets/vendor/axe/axe.min.js' ), $m ) );
		$this->assertSame( $m[1], $data['axe'] );
		$this->assertSame( $m[1], Rules::axe_version() );
	}

	public function test_recorded_gzip_size_matches_the_file() {
		$data = json_decode( $this->read( 'data/rules.json' ), true );
		// Node's zlib (the build) and PHP's differ by a few dozen bytes at level 9, so allow 0.5%; any real change to the file is larger.
		$php_size = strlen( (string) gzencode( $this->read( 'assets/vendor/axe/axe.min.js' ), 9 ) );
		$this->assertEqualsWithDelta( $php_size, $data['axe_gzip_bytes'], $php_size * 0.005 );
	}

	public function test_has() {
		foreach ( array( 'image-alt', 'color-contrast', 'html-has-lang', 'target-size' ) as $id ) {
			$this->assertTrue( Rules::has( $id ), $id );
		}
		$this->assertFalse( Rules::has( 'not-a-rule' ) );
		$this->assertNull( Rules::get( 'not-a-rule' ) );
		$this->assertContains( 'image-alt', Rules::ids() );
	}

	public function test_wcag_numbers() {
		$this->assertSame( array( '1.1.1' ), Rules::get( 'image-alt' )['wcag'] );
		$this->assertSame( array( '1.4.3' ), Rules::get( 'color-contrast' )['wcag'] );
		$this->assertSame( array( '2.5.8' ), Rules::get( 'target-size' )['wcag'] );
		$this->assertSame( array(), Rules::get( 'region' )['wcag'] );
	}

	public function test_help_and_link_are_present() {
		$rule = Rules::get( 'image-alt' );
		$this->assertNotSame( '', $rule['help'] );
		$this->assertStringStartsWith( 'https://', $rule['help_url'] );
	}

	public function test_license_is_shipped() {
		$this->assertFileExists( PERFA11Y_DIR . '/assets/vendor/axe/LICENSE' );
	}
}
