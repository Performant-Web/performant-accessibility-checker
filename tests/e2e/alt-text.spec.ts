import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F5 the Alt text tab: Save, Undo and Decorative in place.
const TAB = 'page=performant-accessibility-checker&tab=alt';
const RESET = 'eval \'foreach ( get_posts( array( "post_type" => "attachment", "post_status" => "any", "numberposts" => -1, "fields" => "ids" ) ) as $i ) { wp_delete_attachment( $i, true ); }\'';
const MAKE = 'eval \'for ( $i = 1; $i <= 3; $i++ ) { wp_insert_attachment( array( "post_title" => "kettle-$i", "post_mime_type" => "image/jpeg", "post_status" => "inherit", "post_date" => "2026-01-0$i 00:00:00", "guid" => home_url( "/kettle-$i.jpg" ) ) , "kettle-$i.jpg" ); }\'';

test.describe( 'F5 the Alt text tab', () => {
	test.beforeAll( () => {
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( RESET );
		wpCli( MAKE );
	} );
	test.afterAll( () => {
		wpCli( RESET );
	} );

	test( 'saves, undoes and marks decorative in place', async ( { admin, page } ) => {
		const hosts = new Set< string >();
		// Core's own avatar images are not ours; every script, style and call is.
		page.on( 'request', ( r ) => {
			if ( r.url().startsWith( 'http' ) && r.resourceType() !== 'image' ) {
				hosts.add( new URL( r.url() ).host );
			}
		} );
		await admin.visitAdminPage( 'tools.php', TAB );
		const missing = page.getByRole( 'link', { name: /^Missing/ } );
		await expect( missing ).toHaveText( 'Missing (3)' );

		const first = page.locator( 'tbody tr' ).first();
		await first.getByRole( 'textbox' ).fill( 'Red kettle on a stove' );
		await first.getByRole( 'button', { name: 'Save' } ).click();
		await expect( first ).toContainText( 'Saved.' );
		await expect( missing ).toHaveText( 'Missing (2)' );

		await first.getByRole( 'button', { name: 'Undo' } ).click();
		await expect( first.getByRole( 'textbox' ) ).toHaveValue( '' );
		await expect( missing ).toHaveText( 'Missing (3)' );

		const rows = page.locator( 'tbody tr' );
		await rows.nth( 0 ).getByRole( 'checkbox' ).check();
		await rows.nth( 1 ).getByRole( 'checkbox' ).check();
		await page.locator( '#bulk-action-selector-top' ).selectOption( 'decorative' );
		await page.locator( '#doaction' ).click();
		await expect( rows ).toHaveCount( 1 );
		await expect( missing ).toHaveText( 'Missing (1)' );
		await expect( page.getByRole( 'link', { name: /^Decorative/ } ) ).toHaveText( 'Decorative (2)' );

		const own = new URL( page.url() ).host;
		expect( [ ...hosts ] ).toEqual( [ own ] );
	} );
} );
