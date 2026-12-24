import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// F3, F7: the scan in the browser, against the accessibility lab.
const SCREEN = 'page=performant-accessibility-checker';

type Row = { url: string; scan_status: string; issues: string };

// Keyed by the last path segment; the home page (lab-clean, the static front page) has none.
function rows(): Record< string, Row > {
	const list: Row[] = JSON.parse( wpCli( 'eval \'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT * FROM " . $wpdb->prefix . "perfa11y_pages", ARRAY_A ) );\'' ) );
	return Object.fromEntries(
		list.map( ( r ) => [ new URL( r.url ).pathname.replace( /\/$/, '' ).split( '/' ).pop() || 'lab-clean', r ] )
	);
}

test.describe( 'F3 the scan in the browser', () => {
	test.describe.configure( { timeout: 240_000 } );

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		wpCli( 'plugin activate performant-accessibility-checker' );
		outboundLogger( 'on' );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'' );
		accessibilityLab( 'off' );
	} );

	test.beforeEach( () => {
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'' );
	} );

	test( 'Scan site scans the lab one frame at a time and reloads', async ( { admin, page } ) => {
		await page.addInitScript( () => {
			// Kept in sessionStorage: the screen reloads when the scan ends.
			const saved = JSON.parse( sessionStorage.getItem( 'perfa11yFrames' ) || '{"created":0,"max":0}' );
			const seen = new Set< Node >();
			new MutationObserver( () => {
				document.querySelectorAll( 'iframe' ).forEach( ( f ) => {
					if ( ! seen.has( f ) ) {
						seen.add( f );
						saved.created++;
					}
				} );
				saved.max = Math.max( saved.max, document.querySelectorAll( 'iframe' ).length );
				sessionStorage.setItem( 'perfa11yFrames', JSON.stringify( saved ) );
			} ).observe( document, { childList: true, subtree: true } );
		} );
		const hosts = new Set< string >();
		page.on( 'request', ( request ) => request.url().startsWith( 'http' ) && hosts.add( new URL( request.url() ).host ) );
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect( page.locator( '.perfa11y-actions' ) ).toBeVisible();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 200_000 } ).toBe( 'finished' );

		const r = rows();
		expect( r[ 'lab-clean' ].scan_status ).toBe( 'ok' );
		expect( r[ 'lab-six' ].scan_status ).toBe( 'ok' );
		expect( Number( r[ 'lab-six' ].issues ) ).toBe( 6 );
		expect( r[ 'lab-review' ].scan_status ).toBe( 'ok' );
		expect( r[ 'lab-many' ].scan_status ).toBe( 'ok' );
		expect( r[ 'lab-nofooter' ].scan_status ).toBe( 'timeout' );
		expect( r[ 'lab-500' ].scan_status ).toBe( 'http' );
		expect( r[ 'lab-redirect' ].scan_status ).toBe( 'redirect' );
		expect( r[ 'lab-throw' ].scan_status ).toBe( 'failed' );

		await page.waitForLoadState( 'load' );
		await expect( page.locator( '.perfa11y-actions' ) ).toBeVisible();
		await expect( page.locator( '.notice-success' ) ).toContainText( '4 pages scanned' );
		await expect( page.locator( '.notice-success' ) ).toContainText( '4 pages could not be scanned' );
		const frames = await page.evaluate( () => JSON.parse( sessionStorage.getItem( 'perfa11yFrames' ) || '{}' ) );
		expect( frames ).toEqual( { created: 8, max: 1 } );
		const own = new URL( page.url() ).host;
		// The admin bar's avatar (gravatar) is WordPress core's, not ours.
		expect( [ ...hosts ].filter( ( h ) => h !== own && h !== 'secure.gravatar.com' ) ).toEqual( [] );
		expect( outboundRequests().filter( ( o ) => ! o.loopback ) ).toEqual( [] );
	} );

	test( 'Cancel leaves no page queued', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await page.getByRole( 'button', { name: 'Cancel' } ).click();
		await page.waitForLoadState( 'load' );
		await expect.poll( () => wpCli( 'eval \'global $wpdb; echo (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}perfa11y_pages WHERE queued = 1" );\'' ) ).toBe( '0' );
	} );

	test( 'reloading in the middle of a scan continues it without a click', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect( page.locator( '[data-perfa11y="progress"]' ) ).not.toBeEmpty();
		await page.reload();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 200_000 } ).toBe( 'finished' );
		const state = JSON.parse( wpCli( 'option get perfa11y_state' ) );
		expect( state.done ).toBe( state.total );
	} );

	test( 'Scan this page on lab-six stores its result and leaves the state alone', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN + '&tab=pages' );
		wpCli( 'eval \'global $wpdb; $u = home_url( "/lab-six/" ); $wpdb->replace( $wpdb->prefix . "perfa11y_pages", array( "url_hash" => \\Performant\\AccessibilityChecker\\Pages::hash( $u ), "url" => $u ) );\'' );
		await page.reload();
		const before = wpCli( 'option get perfa11y_state' );
		const row = page.locator( '.wp-list-table tbody tr' ).filter( { hasText: 'lab-six' } );
		await row.hover();
		await row.getByRole( 'link', { name: 'Scan this page' } ).click();
		await expect.poll( () => rows()[ 'lab-six' ]?.scan_status, { timeout: 60_000 } ).toBe( 'ok' );
		expect( wpCli( 'option get perfa11y_state' ) ).toBe( before );
	} );
} );
