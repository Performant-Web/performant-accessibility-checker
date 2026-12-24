import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

// Tools → Accessibility Checker (SPEC F7, F4's Pages tab).
const SCREEN = '/wp-admin/tools.php?page=performant-accessibility-checker';
const LIMITS = 'Automated checks find only some accessibility problems. A scan with no issues does not mean the site meets WCAG or any law.';

function seed( rows: { path: string; status: string; issues?: number; scanned?: boolean }[] ): void {
	const list = rows
		.map( ( r ) => `array( "${ r.path }", "${ r.status }", ${ r.issues ?? 0 }, ${ r.scanned ? 'true' : 'false' } )` )
		.join( ', ' );
	wpCli(
		`eval 'global $wpdb; $t = $wpdb->prefix . "perfa11y_pages"; $wpdb->query( "DELETE FROM $t" ); foreach ( array( ${ list } ) as $r ) { $u = home_url( $r[0] ); $wpdb->insert( $t, array( "url_hash" => md5( $u ), "url" => $u, "scan_status" => $r[1], "issues" => $r[2], "scanned" => $r[3] ? gmdate( "Y-m-d H:i:s" ) : null ) ); }'`
	);
}

test.describe( 'Accessibility Checker screen', () => {
	test.beforeEach( () => {
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM " . $wpdb->prefix . "perfa11y_pages" ); $wpdb->query( "DELETE FROM " . $wpdb->prefix . "perfa11y_findings" ); delete_option( "perfa11y_state" );\'' );
	} );

	test( 'a fresh screen shows the grey line, the limits sentence and the empty state', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker' );
		await expect( page.locator( '.perfa11y-grey' ) ).toContainText( 'Nothing scanned yet.' );
		await expect( page.getByText( LIMITS, { exact: true } ) ).toBeVisible();
		await expect( page.getByText( 'No results yet.' ) ).toBeVisible();
	} );

	test( 'the Pages tab lists the seeded rows', async ( { admin, page } ) => {
		seed( [
			{ path: '/e2e-ok/', status: 'ok', issues: 2, scanned: true },
			{ path: '/e2e-timeout/', status: 'timeout' },
			{ path: '/e2e-new/', status: 'new' },
		] );
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker&tab=pages' );
		const rows = page.locator( '.wp-list-table tbody tr' );
		await expect( rows ).toHaveCount( 3 );
		await expect( rows.filter( { hasText: '/e2e-ok/' } ) ).toContainText( 'Scanned' );
		await expect( rows.filter( { hasText: '/e2e-timeout/' } ) ).toContainText( 'No answer' );
		await expect( rows.filter( { hasText: '/e2e-new/' } ) ).toContainText( 'Not scanned' );
		await expect( page.getByText( LIMITS, { exact: true } ) ).toBeVisible();
	} );

	test( 'Keep data saves and is still ticked after a reload', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker' );
		const box = page.getByLabel( 'Keep data when the plugin is deleted' );
		try {
			await expect( box ).not.toBeChecked();
			await box.check();
			await expect( page.getByText( 'Saved.' ) ).toBeVisible();
			await page.reload();
			await expect( box ).toBeChecked();
		} finally {
			wpCli( 'option delete perfa11y_keep_data' );
		}
	} );

	test( 'Copy diagnostics shows the block and copies it', async ( { admin, page, context } ) => {
		await context.grantPermissions( [ 'clipboard-read', 'clipboard-write' ] );
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker&diagnostics=1' );
		const box = page.locator( '#perfa11y-diagnostics' );
		await expect( box ).toBeVisible();
		expect( await box.inputValue() ).not.toBe( '' );
		await page.locator( '[data-perfa11y="copy-diagnostics"]' ).click();
		await expect( page.locator( '[data-perfa11y="foot-live"]' ) ).toHaveText( 'Copied.' );
	} );

	test( 'the stylesheet is not loaded on the Dashboard', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'index.php' );
		await expect( page.locator( 'link[href*="performant-accessibility-checker/assets/admin.css"]' ) ).toHaveCount( 0 );
	} );

	test( 'a subscriber is refused', async ( { browser } ) => {
		wpCli( 'user create e2e-sub e2e-sub@example.com --role=subscriber --user_pass=e2e-sub-pass' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, 'e2e-sub', 'e2e-sub-pass' );
			const response = await page.goto( SCREEN );
			expect( response?.status() ).toBe( 403 );
			await expect( page.getByText( LIMITS ) ).toHaveCount( 0 );
		} finally {
			await context.close();
			wpCli( 'user delete e2e-sub --yes' );
		}
	} );
} );
