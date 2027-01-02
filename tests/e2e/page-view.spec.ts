import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// F4 the page view, after a scan of the accessibility lab.
const SCREEN = 'page=performant-accessibility-checker&tab=pages';
const RESET = 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" ); delete_option( "perfa11y_ignored_rules" ); delete_option( "perfa11y_ignore_notes" );\'';

test.describe( 'F4 the page view', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( RESET );
	} );

	test.afterAll( () => {
		wpCli( RESET );
		accessibilityLab( 'off' );
	} );

	test( 'ignores a finding on one page, keeps it across a rescan and brings it back', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 240_000 } ).toBe( 'finished' );
		const row = () => page.locator( '.wp-list-table tbody tr' ).filter( { hasText: 'lab-six' } );
		// The screen reloads itself when the scan ends.
		await expect( row() ).toBeVisible( { timeout: 30_000 } );
		await page.waitForLoadState( 'load' );
		await row().hover();
		await row().getByRole( 'link', { name: 'View findings' } ).click();

		const rules = () => page.locator( 'section.perfa11y-finding[data-kind="issue"]' ).evaluateAll( ( s ) => s.filter( ( e ) => ! e.closest( 'details' ) ).map( ( e ) => e.getAttribute( 'data-rule' ) ) );
		const open = page.locator( 'details.perfa11y-ignored' );
		expect( await rules() ).toHaveLength( 6 );
		// image-alt and button-name are both critical: highest impact first, then rule id.
		expect( ( await rules() ).slice( 0, 2 ) ).toEqual( [ 'button-name', 'image-alt' ] );

		await page.locator( 'section.perfa11y-finding[data-rule="label"]' ).first().getByRole( 'button', { name: 'Ignore on this page' } ).click();
		await expect( page.getByText( 'Ignored (1)' ) ).toBeVisible();
		await expect( page.locator( 'section.perfa11y-finding[data-rule="label"]' ) ).toHaveCount( 1 );
		await expect( open.locator( 'section[data-rule="label"]' ) ).toHaveCount( 1 );
		expect( await rules() ).toHaveLength( 5 );

		await page.getByRole( 'link', { name: 'Back to pages' } ).click();
		await expect( row().locator( 'td.issues' ) ).toHaveText( '5' );

		await row().hover();
		await row().getByRole( 'link', { name: 'Scan this page' } ).click();
		await expect.poll( () => wpCli( 'eval \'global $wpdb; echo $wpdb->get_var( "SELECT issues FROM {$wpdb->prefix}perfa11y_pages WHERE url LIKE \\"%lab-six%\\"" );\'' ), { timeout: 60_000 } ).toBe( '5' );
		await page.reload();
		await expect( row().locator( 'td.issues' ) ).toHaveText( '5' );

		await row().hover();
		await row().getByRole( 'link', { name: 'View findings' } ).click();
		await page.getByText( 'Ignored (1)' ).click();
		await open.getByRole( 'button', { name: 'Add note' } ).click();
		await expect( page.getByLabel( 'Note', { exact: true } ) ).toBeFocused();
		await page.getByLabel( 'Note', { exact: true } ).fill( 'Theme bug, reported' );
		// Saving reloads the page: wait for it, or the next click can land on the old page.
		const reloaded = page.waitForEvent( 'load' );
		await page.getByRole( 'button', { name: 'Save note' } ).click();
		await reloaded;
		await page.getByText( 'Ignored (1)' ).click();
		await expect( open.getByText( /Note: Theme bug, reported — .+, / ) ).toBeVisible();
		await open.getByRole( 'button', { name: 'Edit note' } ).click();
		await page.getByLabel( 'Note', { exact: true } ).fill( '' );
		const reloadedAgain = page.waitForEvent( 'load' );
		await page.getByRole( 'button', { name: 'Save note' } ).click();
		await reloadedAgain;
		await page.getByText( 'Ignored (1)' ).click();
		await expect( open.getByText( /^Note: / ) ).toHaveCount( 0 );
		await open.getByRole( 'button', { name: 'Stop ignoring' } ).click();
		await expect( page.getByText( 'Ignored (1)' ) ).toHaveCount( 0 );
		expect( await rules() ).toHaveLength( 6 );
		await page.getByRole( 'link', { name: 'Back to pages' } ).click();
		await expect( row().locator( 'td.issues' ) ).toHaveText( '6' );
	} );
	test( 'Show on page outlines the samples in a frame and stores nothing', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 240_000 } ).toBe( 'finished' );
		const row = () => page.locator( '.wp-list-table tbody tr' ).filter( { hasText: 'lab-six' } );
		await expect( row() ).toBeVisible( { timeout: 30_000 } );
		await page.waitForLoadState( 'load' );
		await row().hover();
		await row().getByRole( 'link', { name: 'View findings' } ).click();
		const scanned = await page.locator( '.perfa11y-page-status' ).innerText();
		const posts: string[] = [];
		page.on( 'request', ( r ) => {
			if ( r.method() === 'POST' && r.url().includes( 'scan' ) && r.url().includes( 'result' ) ) {
				posts.push( r.url() );
			}
		} );
		await page.getByRole( 'button', { name: 'Show on page' } ).click();
		const frame = page.locator( '.perfa11y-show iframe' );
		await expect( frame ).toBeVisible();
		const status = page.locator( '.perfa11y-show [role="status"]' );
		await expect( status ).toHaveText( /Outlined (\d+) of \1 samples\./ );
		const outlined = page.frameLocator( '.perfa11y-show iframe' ).locator( 'img:not([alt])[style*="outline"]' );
		expect( await outlined.count() ).toBeGreaterThan( 0 );
		expect( posts ).toHaveLength( 0 );
		await page.reload();
		expect( await page.locator( '.perfa11y-page-status' ).innerText() ).toBe( scanned );
	} );
} );
