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
}
