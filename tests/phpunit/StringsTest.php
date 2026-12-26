<?php
/**
 * Must never 2: no word that says or implies the site is compliant (SPEC §6.2, §12 P6).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use WP_UnitTestCase;

/**
 * Reads every PHP file under src/, assets/admin*.js and readme.txt for the banned words.
 */
class StringsTest extends WP_UnitTestCase {

	/**
	 * The banned words, matched as parts of words in any letter case.
	 */
	const BANNED = array( 'compliant', 'compliance', 'certif', 'guarantee', 'lawsuit' );

	/**
	 * The banned words found in a text, one entry per line that has one.
	 *
	 * @param string $text  The text to read.
	 * @param string $label Where it came from, for the report.
	 * @return string[]
	 */
	public static function banned_words_in( string $text, string $label ): array {
		$found   = array();
		$pattern = '/' . implode( '|', array_map( 'preg_quote', self::BANNED ) ) . '/i';
		foreach ( preg_split( '/\R/', $text ) as $number => $line ) {
			if ( preg_match( $pattern, $line, $match ) ) {
				$found[] = sprintf( '%s:%d "%s"', $label, $number + 1, $match[0] );
			}
		}
		return $found;
	}

	/**
	 * The files the test reads, relative to the plugin folder.
	 *
	 * @return string[]
	 */
	private function files(): array {
		$files = array();
		$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( PERFA11Y_DIR . '/src', RecursiveDirectoryIterator::SKIP_DOTS ) );
		foreach ( $it as $file ) {
			if ( 'php' === $file->getExtension() ) {
				$files[] = substr( $file->getPathname(), strlen( PERFA11Y_DIR ) + 1 );
			}
		}
		$scripts = array_map(
			static fn( $path ) => 'assets/' . basename( $path ),
			array_merge( (array) glob( PERFA11Y_DIR . '/assets/admin*.js' ), (array) glob( PERFA11Y_DIR . '/assets/editor*.js' ) )
		);
		foreach ( array_merge( $scripts, array( 'readme.txt' ) ) as $relative ) {
			if ( is_readable( PERFA11Y_DIR . '/' . $relative ) ) {
				$files[] = $relative;
			}
		}
		return $files;
	}

	public function test_the_tree_has_no_banned_word() {
		$files = $this->files();
		$this->assertContains( 'src/RulesCopy.php', $files );
		$this->assertContains( 'readme.txt', $files );
		$this->assertContains( 'assets/editor-classic.js', $files );
		$this->assertContains( 'assets/editor-scan.js', $files );
		$found = array();
		foreach ( $files as $relative ) {
			$text  = (string) file_get_contents( PERFA11Y_DIR . '/' . $relative ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			$found = array_merge( $found, self::banned_words_in( $text, $relative ) );
		}
		$this->assertSame( array(), $found );
	}

	public function test_the_checker_reports_a_banned_word() {
		$this->assertSame( array( 'fixture:2 "compliant"' ), self::banned_words_in( "Scan done.\nYour site is WCAG compliant.", 'fixture' ) );
		$this->assertCount( 4, self::banned_words_in( "COMPLIANCE\nCertified\nGuaranteed\nno Lawsuit", 'fixture' ) );
		$this->assertSame( array(), self::banned_words_in( 'This does not mean the site meets WCAG or any law.', 'fixture' ) );
	}
}
