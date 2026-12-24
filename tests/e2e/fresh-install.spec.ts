import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';

// Pain P1 (SPEC §12): no wizard, no connect step; one button, and it starts the scan.
test.describe( 'fresh install', () => {
	test.beforeEach( () => {
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM " . $wpdb->prefix . "perfa11y_pages" ); delete_option( "perfa11y_state" );\'' );
	} );

	// The scan is started against real site pages (the lab is off here), so cancel it and clear what it wrote.
	test.afterEach( async ( { requestUtils } ) => {
		await requestUtils.rest( { method: 'POST', path: '/performant-a11y/v1/scan/cancel' } );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'' );
	} );

	test( 'the screen shows the grey line and one Scan site button, which starts a scan', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker' );
		await expect( page.locator( '.perfa11y-grey' ) ).toContainText( 'Nothing scanned yet.' );
		await expect( page.locator( '.perfa11y-actions button:visible' ) ).toHaveCount( 1 );
		const button = page.getByRole( 'button', { name: 'Scan site' } );
		await expect( button ).toBeVisible();
		await button.click();
		// The id is 1 only because beforeEach deleted perfa11y_state, so this is the first scan.
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) || '{}' ).id ).toBe( 1 );
	} );
} );
