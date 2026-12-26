<?php
/**
 * The preview of a content fix (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\Fixes;

use Performant\AccessibilityChecker\Fixes\Preview;
use WP_UnitTestCase;

/**
 * Covers Fixes\Preview.
 */
class PreviewTest extends WP_UnitTestCase {

	private const LINK = '<a href="/x" target="_blank">x</a>';

	public function test_empty_site(): void {
		$this->assertSame(
			array(
				'posts'    => 0,
				'changes'  => 0,
				'examples' => array(),
			),
			Preview::content( 'no-target' )
		);
	}

	public function test_counts_and_examples(): void {
		self::factory()->post->create( array( 'post_content' => 'plain' ) );
		$one = self::factory()->post->create(
			array(
				'post_content' => self::LINK,
				'post_title'   => 'One',
			)
		);
		self::factory()->post->create( array( 'post_content' => self::LINK ) );
		$before = get_post( $one )->post_content;
		$found  = Preview::content( 'no-target' );
		$this->assertSame( 3, $found['posts'] );
		$this->assertSame( 2, $found['changes'] );
		$this->assertCount( 2, $found['examples'] );
		$titles = wp_list_pluck( $found['examples'], 'title' );
		$this->assertContains( 'One', $titles );
		$this->assertSame( '<a href="/x" target="_blank">', $found['examples'][0]['before'] );
		$this->assertSame( '<a href="/x">', $found['examples'][0]['after'] );
		$this->assertSame( $before, get_post( $one )->post_content );
	}

	public function test_reads_100_posts_and_50_examples_in_few_queries(): void {
		self::factory()->post->create_many( 101, array( 'post_content' => 'nothing' ) );
		$this->assertSame( 100, Preview::content( 'no-target' )['posts'] );

		self::factory()->post->create_many( 30, array( 'post_content' => self::LINK . self::LINK ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		$found  = Preview::content( 'no-target' );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( 60, $found['changes'] );
		$this->assertCount( 50, $found['examples'] );
	}

	public function test_skips_drafts_and_protected(): void {
		self::factory()->post->create(
			array(
				'post_content' => self::LINK,
				'post_status'  => 'draft',
			)
		);
		self::factory()->post->create(
			array(
				'post_content'  => self::LINK,
				'post_password' => 'secret',
			)
		);
		$this->assertSame( 0, Preview::content( 'no-target' )['posts'] );
	}

	public function tear_down() {
		delete_option( 'perfa11y_fixes' );
		parent::tear_down();
	}

	public function test_search_label_preview(): void {
		add_theme_support( 'html5', array( 'search-form' ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		$found  = Preview::for( 'search-label' );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( 0, $found['posts'] );
		$this->assertSame( 1, $found['changes'] );
		$this->assertStringNotContainsString( 'aria-label', $found['examples'][0]['before'] );
		$this->assertStringContainsString( 'aria-label="Search"', $found['examples'][0]['after'] );
	}

	public function test_comment_labels_preview_empty_and_as_visitor(): void {
		$this->assertSame( 0, Preview::for( 'comment-labels' )['posts'] );
		self::factory()->post->create( array( 'comment_status' => 'closed' ) );
		$this->assertSame( 0, Preview::for( 'comment-labels' )['posts'] );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create(
			array(
				'comment_status' => 'open',
				'post_title'     => 'Open',
			)
		);
		// As an administrator the form has no author, email or url fields, so strip the labels from what a visitor gets.
		$strip_fields   = static fn( array $fields ): array => array_map( static fn( $html ) => preg_replace( '#<label[^>]*>.*?</label>#s', '', $html ), $fields );
		$strip_defaults = static fn( array $defaults ): array => array_merge( $defaults, array( 'comment_field' => preg_replace( '#<label[^>]*>.*?</label>#s', '', $defaults['comment_field'] ) ) );
		add_filter( 'comment_form_default_fields', $strip_fields );
		add_filter( 'comment_form_defaults', $strip_defaults );
		global $wpdb;
		$before = $wpdb->num_queries;
		$found  = Preview::for( 'comment-labels' );
		remove_filter( 'comment_form_default_fields', $strip_fields );
		remove_filter( 'comment_form_defaults', $strip_defaults );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( 1, $found['posts'] );
		$this->assertSame( 4, $found['changes'] );
		$this->assertStringContainsString( 'id="author"', $found['examples'][0]['before'] );
		$this->assertStringContainsString( 'aria-label="Name"', $found['examples'][0]['after'] );
		$this->assertGreaterThan( 0, get_current_user_id() );
	}

	public function test_comment_labels_preview_already_labelled(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		self::factory()->post->create(
			array(
				'comment_status' => 'open',
				'post_title'     => 'Open',
			)
		);
		$found = Preview::for( 'comment-labels' );
		$this->assertSame( 1, $found['posts'] );
		$this->assertSame( 0, $found['changes'] );
		$this->assertSame( array(), $found['examples'] );
	}

	public function test_read_more_preview(): void {
		$this->assertSame( 0, Preview::for( 'read-more-title' )['posts'] );
		self::factory()->post->create( array( 'post_content' => 'no tag' ) );
		$this->assertSame( 0, Preview::for( 'read-more-title' )['posts'] );

		$plain = static function () {
			return '<a href="/x" class="more-link">Read</a>';
		};
		add_filter( 'the_content_more_link', $plain );
		$id = self::factory()->post->create(
			array(
				'post_title'   => 'Teaser',
				'post_content' => 'Intro<!--more-->Rest',
			)
		);
		global $wpdb;
		$before = $wpdb->num_queries;
		$found  = Preview::for( 'read-more-title' );
		remove_filter( 'the_content_more_link', $plain );
		$this->assertLessThanOrEqual( 6, $wpdb->num_queries - $before );
		$this->assertSame( 1, $found['posts'] );
		$this->assertSame( 1, $found['changes'] );
		$this->assertSame( $id, $found['examples'][0]['post_id'] );
		$this->assertStringContainsString( 'aria-label="Continue reading Teaser"', $found['examples'][0]['after'] );
		$this->assertStringNotContainsString( 'aria-label', $found['examples'][0]['before'] );
	}
}
