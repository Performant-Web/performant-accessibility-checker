<?php
/**
 * Saving alt text and the decorative mark (SPEC F5, §13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Tests\AltText;

use Performant\AccessibilityChecker\AltText\Editor;
use Performant\AccessibilityChecker\AltText\Query;
use WP_UnitTestCase;

/**
 * Covers AltText\Editor.
 */
class EditorTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	private function image(): int {
		return self::factory()->attachment->create( array( 'post_mime_type' => 'image/png' ) );
	}

	private function code( $result ): array {
		$this->assertWPError( $result );
		return array( $result->get_error_code(), $result->get_error_data()['status'] );
	}

	public function test_save_and_undo(): void {
		$id  = $this->image();
		$out = Editor::save( $id, 'Red kettle on a stove' );
		$this->assertSame( 'Red kettle on a stove', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 0, $out['counts']['missing'] );
		$undo = Editor::undo( $id );
		$this->assertSame( '', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertSame( 1, $undo['counts']['missing'] );
	}

	public function test_bad_text_changes_nothing(): void {
		$id = $this->image();
		update_post_meta( $id, '_wp_attachment_image_alt', 'Before' );
		$this->assertSame( array( 'perfa11y_empty_alt', 400 ), $this->code( Editor::save( $id, '  ' ) ) );
		$this->assertSame( array( 'perfa11y_alt_too_long', 400 ), $this->code( Editor::save( $id, str_repeat( 'é', 501 ) ) ) );
		$this->assertSame( 'Before', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
		$this->assertIsArray( Editor::save( $id, str_repeat( 'a', 500 ) ) );
	}

	public function test_markup_is_stripped(): void {
		$id = $this->image();
		Editor::save( $id, '<b>Kettle</b>' );
		$this->assertSame( 'Kettle', get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	public function test_no_edit_post_is_403_and_a_pdf_is_404(): void {
		$id  = $this->image();
		$pdf = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$this->assertSame( array( 'perfa11y_cannot_edit', 403 ), $this->code( Editor::save( $id, 'x' ) ) );
		$this->assertSame( array( 'perfa11y_cannot_edit', 403 ), $this->code( Editor::undo( $id ) ) );
		$this->assertSame( array( 'perfa11y_no_image', 404 ), $this->code( Editor::save( $pdf, 'x' ) ) );
		$this->assertSame( array( 'perfa11y_no_image', 404 ), $this->code( Editor::undo( 999999 ) ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) );
	}

	public function test_decorative_marks_and_unmarks(): void {
		$a = $this->image();
		$b = $this->image();
		update_post_meta( $a, '_wp_attachment_image_alt', '' );
		$out = Editor::decorative( array( $a, $b ), true );
		$this->assertSame( array( $a, $b ), $out['done'] );
		$this->assertSame( '1', get_post_meta( $a, '_perfa11y_decorative', true ) );
		$this->assertSame( 0, $out['counts']['missing'] );
		$this->assertSame( 2, $out['counts']['decorative'] );
		$this->assertSame( '', get_post_meta( $a, '_wp_attachment_image_alt', true ) );
		$off = Editor::decorative( array( $a ), false );
		$this->assertSame( '', (string) get_post_meta( $a, '_perfa11y_decorative', true ) );
		$this->assertSame( 1, $off['counts']['decorative'] );
	}

	public function test_too_many_marks_nothing(): void {
		$id  = $this->image();
		$ids = array_merge( array( $id ), range( 900001, 900050 ) );
		$this->assertSame( array( 'perfa11y_too_many', 400 ), $this->code( Editor::decorative( $ids, true ) ) );
		$this->assertSame( '', (string) get_post_meta( $id, '_perfa11y_decorative', true ) );
	}

	public function test_skipped_ids_are_named(): void {
		$pdf    = self::factory()->attachment->create( array( 'post_mime_type' => 'application/pdf' ) );
		$author = self::factory()->user->create( array( 'role' => 'author' ) );
		$mine   = self::factory()->attachment->create(
			array(
				'post_mime_type' => 'image/png',
				'post_author'    => $author,
			)
		);
		$theirs = $this->image();
		wp_set_current_user( $author );
		$out = Editor::decorative( array( $mine, $pdf, $theirs ), true );
		$this->assertSame( array( $mine ), $out['done'] );
		$this->assertSame(
			array(
				array(
					'id'     => $pdf,
					'reason' => 'not_image',
				),
				array(
					'id'     => $theirs,
					'reason' => 'cannot_edit',
				),
			),
			$out['skipped']
		);
		$this->assertSame( 1, Query::counts()['decorative'] );
	}
}
