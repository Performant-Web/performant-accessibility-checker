import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F12 the media library's list view: the Alt text column and the search.
const RESET = 'eval \'foreach ( get_posts( array( "post_type" => "attachment", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $i ) { wp_delete_attachment( $i, true ); }\'';
const MAKE = 'eval \'$a = wp_insert_attachment( array( "post_title" => "plain-1", "post_mime_type" => "image/jpeg", "post_status" => "inherit", "guid" => home_url( "/plain-1.jpg" ) ), "plain-1.jpg" ); update_post_meta( $a, "_wp_attachment_image_alt", "Red teapot" ); wp_insert_attachment( array( "post_title" => "plain-2", "post_mime_type" => "image/jpeg", "post_status" => "inherit", "guid" => home_url( "/plain-2.jpg" ) ), "plain-2.jpg" );\'';

test.describe( 'F12 media list view', () => {
	test.beforeAll( () => {
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( RESET );
		wpCli( MAKE );
	} );
	test.afterAll( () => {
		wpCli( RESET );
	} );

	test( 'shows the Alt text column and searches alt text', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'upload.php', 'mode=list' );
		await expect( page.locator( 'thead' ).getByRole( 'columnheader', { name: 'Alt text' } ) ).toBeVisible();
		await expect( page.getByRole( 'link', { name: 'Add on the Alt text tab' } ) ).toHaveCount( 1 );
		await expect( page.locator( 'td.perfa11y_alt', { hasText: 'Red teapot' } ) ).toHaveCount( 1 );

		await admin.visitAdminPage( 'upload.php', 'mode=list&s=teapot' );
		await expect( page.locator( '#the-list tr' ) ).toHaveCount( 1 );
		await expect( page.locator( '#the-list' ) ).toContainText( 'Red teapot' );
	} );
} );
