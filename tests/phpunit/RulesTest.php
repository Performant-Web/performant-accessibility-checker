<?php
/**
 * The rule list read from data/rules.json.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests;

use Performant\AccessibilityChecker\Rules;
use Performant\AccessibilityChecker\RulesCopy;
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

	public function test_written_list_is_spec_f4() {
		$this->assertSame(
			array( 'image-alt', 'link-name', 'button-name', 'label', 'select-name', 'input-image-alt', 'color-contrast', 'link-in-text-block', 'html-has-lang', 'document-title', 'heading-order', 'empty-heading', 'page-has-heading-one', 'bypass', 'skip-link', 'region', 'landmark-one-main', 'list', 'listitem', 'duplicate-id-aria', 'frame-title', 'meta-viewport', 'target-size', 'aria-hidden-focus', 'image-redundant-alt', 'tabindex' ),
			Rules::WRITTEN
		);
	}

	public function test_every_written_rule_has_title_cause_and_fix() {
		$copy = RulesCopy::all();
		$this->assertSame( count( Rules::WRITTEN ), count( $copy ), 'RulesCopy has exactly the written list' );
		foreach ( Rules::WRITTEN as $id ) {
			$this->assertTrue( Rules::has( $id ), "$id is in data/rules.json" );
			$this->assertNotSame( '', trim( Rules::title( $id ) ), "$id title" );
			$this->assertNotSame( '', trim( (string) Rules::cause( $id ) ), "$id cause" );
			$this->assertNotSame( '', trim( (string) Rules::fix( $id ) ), "$id fix" );
			$this->assertNotSame( Rules::get( $id )['help'], Rules::title( $id ), "$id has our own title" );
		}
	}

	public function test_page_language_and_zoom_fixes_point_to_the_fixes_tab() {
		$this->assertStringContainsString( 'switch on the fix "Add the page\'s language" on the Fixes tab (WordPress 6.9 and later)', (string) Rules::fix( 'html-has-lang' ) );
		$this->assertStringContainsString( 'update or change the theme', (string) Rules::fix( 'html-has-lang' ) );
		$this->assertStringContainsString( 'switch on the fix "Let visitors zoom the page" on the Fixes tab (WordPress 6.9 and later)', (string) Rules::fix( 'meta-viewport' ) );
		$this->assertStringContainsString( 'update or change the theme', (string) Rules::fix( 'meta-viewport' ) );
	}

	public function test_short_forms_of_f4() {
		$short = array(
			'color-contrast' => array( 'Text is too pale against its background.', "Change the colour in the block's or the theme's settings until the ratio is at least 4.5 to 1 (3 to 1 for large text)" ),
			'image-alt'      => array( 'An image has no alt attribute, so a screen reader reads its file name or nothing.', 'Add alt text in the image block, or in the media library and switch on the fix' ),
			'label'          => array( 'A form field has no label, so nobody using a screen reader knows what to type.', "Add a label in the form plugin's field settings; a placeholder is not a label" ),
			'link-name'      => array( 'A link has no text, often an icon or an image without alt text.', 'Give the image alt text, or add text to the link' ),
			'button-name'    => array( 'A button has no text, often an icon.', "Add text or an aria-label in the block's or the theme's settings" ),
			'html-has-lang'  => array( "The page doesn't say what language it is in.", "The theme's header.php lacks language_attributes(): update or change the theme" ),
		);
		foreach ( $short as $id => $parts ) {
			$this->assertStringContainsString( $parts[0], (string) Rules::cause( $id ), "$id cause" );
			$this->assertStringContainsString( $parts[1], (string) Rules::fix( $id ), "$id fix" );
		}
	}

	public function test_guides_are_on_performantweb() {
		$this->assertIsArray( Rules::GUIDES );
		foreach ( Rules::GUIDES as $id => $url ) {
			$this->assertContains( $id, Rules::WRITTEN );
			$this->assertStringStartsWith( 'https://performantweb.com/', $url );
		}
	}

	public function test_written_rule_has_no_axe_link_and_no_guide_yet() {
		$this->assertSame( array(), Rules::links( 'image-alt' ) );
	}

	public function test_rule_outside_the_written_list() {
		$rule = Rules::get( 'aria-allowed-attr' );
		$this->assertSame( $rule['help'], Rules::title( 'aria-allowed-attr' ) );
		$this->assertNull( Rules::cause( 'aria-allowed-attr' ) );
		$this->assertNull( Rules::fix( 'aria-allowed-attr' ) );
		$this->assertSame(
			array(
				array(
					'label' => "axe-core's explanation",
					'url'   => $rule['help_url'],
				),
			),
			Rules::links( 'aria-allowed-attr' )
		);
	}

	public function test_unknown_rule() {
		$this->assertSame( 'not-a-rule', Rules::title( 'not-a-rule' ) );
		$this->assertNull( Rules::cause( 'not-a-rule' ) );
		$this->assertNull( Rules::fix( 'not-a-rule' ) );
		$this->assertSame( array(), Rules::links( 'not-a-rule' ) );
		$this->assertSame( 'Best practice', Rules::wcag_label( 'not-a-rule' ) );
	}

	public function test_wcag_label() {
		$this->assertSame( '2.4.4, 4.1.2', Rules::wcag_label( 'link-name' ) );
		$this->assertSame( '1.1.1', Rules::wcag_label( 'image-alt' ) );
		$this->assertSame( 'Best practice', Rules::wcag_label( 'region' ) );
	}

	public function test_impact_label() {
		$this->assertSame( 'Critical', Rules::impact_label( 4 ) );
		$this->assertSame( 'Serious', Rules::impact_label( 3 ) );
		$this->assertSame( 'Moderate', Rules::impact_label( 2 ) );
		$this->assertSame( 'Minor', Rules::impact_label( 1 ) );
		$this->assertSame( '—', Rules::impact_label( 0 ) );
		$this->assertSame( '—', Rules::impact_label( 9 ) );
	}
}
