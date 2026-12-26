import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// F6: no control switches a fix on before its preview; switching off restores the HTML.
const TAB = 'page=performant-accessibility-checker&tab=fixes';
const MAKE = 'eval \'$a = wp_insert_attachment( array( "post_title" => "kettle", "post_mime_type" => "image/jpeg", "post_status" => "inherit", "guid" => home_url( "/kettle.jpg" ) ), "kettle.jpg" ); update_post_meta( $a, "_wp_attachment_image_alt", "Red kettle" ); $p = wp_insert_post( array( "post_title" => "Kettle post", "post_status" => "publish", "post_content" => "<img class=\\"wp-image-$a\\" src=\\"http://x.test/k.jpg\\" alt=\\"\\">" ) ); update_option( "perfa11y_e2e_fix", array( $a, $p ) ); echo $p;\'';
// Deleting perfa11y_fixes turns every fix off; each describe's afterAll runs CLEAN, so no later spec sees a fix on.
const CLEAN = 'eval \'$i = get_option( "perfa11y_e2e_fix" ); if ( $i ) { wp_delete_post( $i[1], true ); wp_delete_attachment( $i[0], true ); } delete_option( "perfa11y_e2e_fix" ); delete_option( "perfa11y_fixes" );\'';

test.describe( 'F6 the Fixes tab', () => {
	let postId = '';
	test.beforeAll( () => {
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( CLEAN );
		postId = String( wpCli( MAKE ) ).trim();
	} );
	test.afterAll( () => {
		wpCli( CLEAN );
	} );

	test( 'previews, switches on and off', async ( { admin, page, request } ) => {
		await admin.visitAdminPage( 'tools.php', TAB );
		await expect( page.getByRole( 'button', { name: 'Switch on' } ) ).toHaveCount( 0 );
		await page.locator( '[data-fix="alt-from-library"]' ).getByRole( 'link', { name: 'Preview' } ).click();
		await expect( page.getByText( 'Kettle post' ) ).toBeVisible();
		await expect( page.getByRole( 'cell', { name: 'Red kettle' } ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Switch on' } ).click();
		await expect( page.getByText( 'This fix is on.' ) ).toBeVisible();
		let html = await ( await request.get( '/?p=' + postId ) ).text();
		expect( html ).toContain( 'alt="Red kettle"' );
		await page.getByRole( 'button', { name: 'Switch off' } ).click();
		await expect( page.getByRole( 'button', { name: 'Switch off' } ) ).toHaveCount( 0 );
		html = await ( await request.get( '/?p=' + postId ) ).text();
		expect( html ).toContain( 'alt=""' );
		expect( html ).not.toContain( 'Red kettle' );
	} );

	test( 'a 403 from the fix route shows the session-ended sentence', async ( { admin, page } ) => {
		await page.route( '**/*fixes*', ( route ) => {
			if ( route.request().method() !== 'POST' ) {
				return route.continue();
			}
			return route.fulfill( {
				status: 403,
				contentType: 'application/json',
				body: JSON.stringify( {
					code: 'rest_forbidden',
					message: 'Sorry, you are not allowed to do that.',
					data: { status: 403 },
				} ),
			} );
		} );
		await admin.visitAdminPage( 'tools.php', TAB + '&preview=1' );
		await page.getByRole( 'button', { name: 'Switch on' } ).click();
		await expect( page.locator( '[data-perfa11y="fix-error"]' ) ).toHaveText(
			'Your session has ended. Reload this page to continue.'
		);
		await expect( page.getByRole( 'button', { name: 'Switch on' } ) ).toBeEnabled();
	} );
} );

// F8 criterion 10: preview no-target, switch on, the link has no target, switch off, it has again.
test.describe( 'F8 a content fix has its own preview and switch', () => {
	let id = '';
	test.beforeAll( () => {
		wpCli( CLEAN );
		id = String(
			wpCli(
				'eval \'$p = wp_insert_post( array( "post_title" => "Target post", "post_status" => "publish", "post_content" => "<p><a href=\\"https://example.org/out\\" target=\\"_blank\\">Out</a></p>" ) ); update_option( "perfa11y_e2e_fix", array( 0, $p ) ); echo $p;\''
			)
		).trim();
	} );
	test.afterAll( () => {
		wpCli( CLEAN );
	} );

	test( 'no-target: preview, on, off', async ( { admin, page, request } ) => {
		await admin.visitAdminPage( 'tools.php', TAB );
		await expect( page.getByRole( 'button', { name: 'Switch on' } ) ).toHaveCount( 0 );
		await page.locator( '[data-fix="no-target"]' ).getByRole( 'link', { name: 'Preview' } ).click();
		await expect( page.getByText( 'Target post' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Switch on' } ).click();
		await expect( page.getByText( 'This fix is on.' ) ).toBeVisible();
		let html = await ( await request.get( '/?p=' + id ) ).text();
		expect( html ).toContain( 'href="https://example.org/out"' );
		expect( html ).not.toContain( 'target="_blank"' );
		await page.getByRole( 'button', { name: 'Switch off' } ).click();
		await expect( page.getByRole( 'button', { name: 'Switch off' } ) ).toHaveCount( 0 );
		html = await ( await request.get( '/?p=' + id ) ).text();
		expect( html ).toContain( 'target="_blank"' );
	} );
} );
