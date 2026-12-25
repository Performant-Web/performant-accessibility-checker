<?php
/**
 * The search and comment label fixes (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\Labels;
use WP_UnitTestCase;

/**
 * Covers Fixes\Labels.
 */
class LabelsTest extends WP_UnitTestCase {

	public function tear_down() {
		remove_filter( 'get_search_form', array( Labels::class, 'search' ), 20 );
		remove_filter( 'comment_form_fields', array( Labels::class, 'comments' ), 20 );
		remove_theme_support( 'html5' );
		parent::tear_down();
	}

	public function test_search_form_gets_label_only_when_on(): void {
		add_theme_support( 'html5', array( 'search-form' ) );
		$plain = get_search_form( array( 'echo' => false ) );
		$this->assertStringNotContainsString( 'aria-label', $plain );
		Labels::hook( 'search-label' );
		$this->assertStringContainsString( 'type="search"', $plain );
		$this->assertStringContainsString( 'aria-label="Search"', get_search_form( array( 'echo' => false ) ) );
	}

	public function test_labelled_search_form_is_unchanged(): void {
		$html = '<form><label for="s">Find</label><input type="SEARCH" id="s"></form>';
		$this->assertSame( $html, Labels::search( $html ) );
		$twice = '<input type="search"><input type="search" aria-labelledby="x"><input type="text">';
		$this->assertSame( '<input aria-label="Search" type="search"><input type="search" aria-labelledby="x"><input type="text">', Labels::search( $twice ) );
	}

	public function test_comment_fields(): void {
		$fields = array(
			'comment' => '<p><textarea id="comment"></textarea></p>',
			'author'  => '<p><input id="author"></p>',
			'email'   => '<p><input id="email"></p>',
			'url'     => '<p><input id="url"></p>',
			'cookies' => '<p><input id="cookies"></p>',
		);
		$done   = Labels::comments( $fields );
		$this->assertStringContainsString( 'aria-label="Comment"', $done['comment'] );
		$this->assertStringContainsString( 'aria-label="Name"', $done['author'] );
		$this->assertStringContainsString( 'aria-label="Email"', $done['email'] );
		$this->assertStringContainsString( 'aria-label="Website"', $done['url'] );
		$this->assertSame( $fields['cookies'], $done['cookies'] );

		unset( $fields['author'] );
		$done = Labels::comments( $fields );
		$this->assertArrayNotHasKey( 'author', $done );
		$this->assertStringContainsString( 'aria-label="Email"', $done['email'] );
	}

	public function test_labelled_comment_fields_unchanged(): void {
		$fields = array( 'comment' => '<label for="comment">C</label><textarea id="comment"></textarea>' );
		$this->assertSame( $fields, Labels::comments( $fields ) );
	}
}
