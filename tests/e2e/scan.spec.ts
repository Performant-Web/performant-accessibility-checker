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
		await expect( page.locator( '.notice-success' ) ).toContainText( '5 pages scanned' );
		await expect( page.locator( '.notice-success' ) ).toContainText( '4 pages could not be scanned' );
		const frames = await page.evaluate( () => JSON.parse( sessionStorage.getItem( 'perfa11yFrames' ) || '{}' ) );
		expect( frames ).toEqual( { created: 9, max: 1 } );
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

	test( 'F11 Scan this page on lab-narrow: color-contrast only at Phone, in a 390 px frame', async ( { admin, page } ) => {
		await page.addInitScript( () => {
			const saved = JSON.parse( sessionStorage.getItem( 'perfa11yWidths' ) || '{"widths":[],"max":0}' );
			const seen = new Set< Node >();
			new MutationObserver( () => {
				document.querySelectorAll( 'iframe' ).forEach( ( f ) => {
					if ( ! seen.has( f ) ) {
						seen.add( f );
						saved.widths.push( parseInt( f.style.width, 10 ) );
					}
				} );
				saved.max = Math.max( saved.max, document.querySelectorAll( 'iframe' ).length );
				sessionStorage.setItem( 'perfa11yWidths', JSON.stringify( saved ) );
			} ).observe( document, { childList: true, subtree: true } );
		} );
		const scanNarrow = async ( label: string ) => {
			await admin.visitAdminPage( 'tools.php', SCREEN + '&tab=pages' );
			wpCli( 'eval \'global $wpdb; $u = home_url( "/lab-narrow/" ); $wpdb->replace( $wpdb->prefix . "perfa11y_pages", array( "url_hash" => \\Performant\\AccessibilityChecker\\Pages::hash( $u ), "url" => $u ) );\'' );
			await page.reload();
			if ( label ) {
				await page.getByLabel( label ).check();
			}
			const row = page.locator( '.wp-list-table tbody tr' ).filter( { hasText: 'lab-narrow' } );
			await row.hover();
			await page.evaluate( () => ( ( window as any ).beforeReload = true ) );
			await row.getByRole( 'link', { name: 'Scan this page' } ).click();
		};
		const reloaded = () => expect.poll( () => page.evaluate( () => ( window as any ).beforeReload ?? false ).catch( () => false ), { timeout: 60_000 } ).toBe( false );
		const stored = () => JSON.parse( wpCli( 'eval \'global $wpdb; echo wp_json_encode( $wpdb->get_results( "SELECT p.scan_status, p.scan_width, ( SELECT COUNT(*) FROM " . $wpdb->prefix . "perfa11y_findings f WHERE f.page_id = p.id AND f.rule = \\"color-contrast\\" ) AS contrast FROM " . $wpdb->prefix . "perfa11y_pages p WHERE p.url LIKE \\"%lab-narrow%\\"", ARRAY_A ) );\'' ) )[ 0 ];

		await scanNarrow( '' );
		await expect.poll( () => stored()?.scan_status, { timeout: 60_000 } ).toBe( 'ok' );
		expect( Number( stored().scan_width ) ).toBe( 1280 );
		expect( Number( stored().contrast ) ).toBe( 0 );

		await reloaded();
		await page.waitForLoadState( 'load' );
		await scanNarrow( 'Phone (390 px)' );
		await expect.poll( () => Number( stored()?.scan_width ), { timeout: 60_000 } ).toBe( 390 );
		expect( Number( stored().contrast ) ).toBe( 1 );
		await reloaded();
		await page.waitForLoadState( 'load' );
		const frames = await page.evaluate( () => JSON.parse( sessionStorage.getItem( 'perfa11yWidths' ) || '{}' ) );
		expect( frames.widths.slice( -1 ) ).toEqual( [ 390 ] );
		expect( frames.max ).toBe( 1 );
	} );
} );

// SPEC §12 edge cases (#54, #90), on pages this describe makes and deletes itself, without the lab.
test.describe( 'F3 the scan in the browser: edge cases', () => {
	test.describe.configure( { timeout: 240_000 } );
	const made: number[] = [];

	// A page of raw HTML (an HTML block, so WordPress leaves the script and the markup as they are).
	async function htmlPage( requestUtils: any, slug: string, html: string ): Promise< string > {
		const post = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: slug, slug, status: 'publish', content: `<!-- wp:html -->\n${ html }\n<!-- /wp:html -->` },
		} );
		made.push( post.id );
		return post.link;
	}

	const reset = () =>
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'' );

	test.beforeEach( reset );

	test.afterAll( async ( { requestUtils } ) => {
		reset();
		for ( const id of made ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } );
		}
	} );

	const finished = () =>
		expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) || '{}' ).phase, { timeout: 200_000 } ).toBe( 'finished' );

	test( 'a page with 50,000 elements finishes or times out, and the scan goes on to the next page', async ( { admin, page, requestUtils } ) => {
		await htmlPage(
			requestUtils,
			'edge-huge',
			'<div id="huge"></div><script>( function () { var h = document.getElementById( "huge" ); for ( var i = 0; i !== 50000; i++ ) { h.appendChild( document.createElement( "span" ) ); } } )();</script>'
		);
		await htmlPage( requestUtils, 'edge-after', '<p>The page after the huge one.</p>' );
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await finished();
		const r = rows();
		expect( [ 'ok', 'timeout' ], 'the huge page ends' ).toContain( r[ 'edge-huge' ].scan_status );
		expect( r[ 'edge-after' ].scan_status, 'the scan went on' ).toBe( 'ok' );
		const state = JSON.parse( wpCli( 'option get perfa11y_state' ) );
		expect( state.done ).toBe( state.total );
	} );

	test( 'a page that posts its own message to the parent is ignored', async ( { admin, page, requestUtils } ) => {
		// The forged answer claims a clean page; the real one has an image with no text alternative.
		const url = await htmlPage(
			requestUtils,
			'edge-forger',
			'<img src="/wp-includes/images/w-logo-blue.png"><script>window.parent.postMessage( { token: "forged", outcome: "ok", violations: [], incomplete: [] }, "*" );</script>'
		);
		wpCli( `eval 'global $wpdb; $u = "${ url }"; $wpdb->replace( $wpdb->prefix . "perfa11y_pages", array( "url_hash" => \\Performant\\AccessibilityChecker\\Pages::hash( $u ), "url" => $u ) );'` );
		await admin.visitAdminPage( 'tools.php', SCREEN + '&tab=pages' );
		const row = page.locator( '.wp-list-table tbody tr' ).filter( { hasText: 'edge-forger' } );
		await row.hover();
		await row.getByRole( 'link', { name: 'Scan this page' } ).click();
		await expect.poll( () => rows()[ 'edge-forger' ]?.scan_status, { timeout: 60_000 } ).toBe( 'ok' );
		expect( Number( rows()[ 'edge-forger' ].issues ), 'the real result, not the forged one' ).toBeGreaterThanOrEqual( 1 );
	} );

	test( 'two holder tabs at once: each page stored whole and done never above total', async ( { admin, page, context, requestUtils } ) => {
		await htmlPage( requestUtils, 'edge-tabs', '<img src="/wp-includes/images/w-logo-blue.png"><p>Two tabs.</p>' );
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		const second = await context.newPage();
		await second.goto( page.url() );
		const seen: { done: number; total: number }[] = [];
		await expect
			.poll(
				() => {
					const state = JSON.parse( wpCli( 'option get perfa11y_state' ) || '{}' );
					seen.push( { done: state.done, total: state.total } );
					return state.phase;
				},
				{ timeout: 200_000 }
			)
			.toBe( 'finished' );
		await second.close();
		expect( seen.filter( ( s ) => s.done > s.total ), 'done never exceeds total' ).toEqual( [] );
		const r = rows();
		expect( r[ 'edge-tabs' ].scan_status ).toBe( 'ok' );
		const stored = wpCli( `eval 'global $wpdb; echo (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->prefix}perfa11y_findings f JOIN {$wpdb->prefix}perfa11y_pages p ON p.id = f.page_id WHERE p.url = %s AND f.kind = %s AND f.ignored = 0", "${ r[ 'edge-tabs' ].url }", "issue" ) );'` );
		expect( Number( r[ 'edge-tabs' ].issues ), 'the page count matches its stored findings' ).toBeGreaterThanOrEqual( 1 );
		expect( Number( stored ), 'findings stored whole' ).toBe( Number( r[ 'edge-tabs' ].issues ) );
	} );
} );
