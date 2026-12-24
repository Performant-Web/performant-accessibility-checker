import fs from 'node:fs';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import type { Page } from '@playwright/test';
import { outboundLogger, outboundRequests, wpCli } from './utils/debug-log';
import { accessibilityLab, labPages } from './utils/lab';

// F2: the scan request and the runner, run against the accessibility lab in the browser of a logged-in
// administrator. Rows of the pages table and tokens are made with WP-CLI; the runner's message is caught
// with an init script (the page is its own parent, so the message arrives at its own window).
const RULES: string[] = Object.keys( JSON.parse( fs.readFileSync( 'data/rules.json', 'utf8' ) ).rules );
const TAGS = [ 'wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22aa', 'best-practice' ];

type Finding = { rule: string; kind: string; impact: number; elements: number; samples: { target: string; html: string; summary: string }[] };
type Message = { token: string; outcome: string; status?: number; target?: string; message?: string; axe?: string; findings?: Finding[] };

/** Insert a pages row for each lab page and return the page address with a fresh token. */
function scanAddresses( pages: Record< string, string > ): Record< string, string > {
	const urls = JSON.stringify( pages ).replace( /'/g, '' );
	const eval_ = `global $wpdb; $urls = json_decode( '${ urls }', true ); $out = array(); foreach ( $urls as $slug => $url ) { $wpdb->replace( $wpdb->prefix . "perfa11y_pages", array( "url_hash" => \\Performant\\AccessibilityChecker\\Pages::hash( $url ), "url" => $url ) ); $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}perfa11y_pages WHERE url_hash = %s", \\Performant\\AccessibilityChecker\\Pages::hash( $url ) ) ); $out[ $slug ] = add_query_arg( "perfa11y_scan", \\Performant\\AccessibilityChecker\\Scan\\Token::issue( $id ), $url ); } echo wp_json_encode( $out );`;
	return JSON.parse( wpCli( `eval '${ eval_.replace( /'/g, `'\\''` ) }'` ) );
}

async function listen( page: Page ): Promise< void > {
	await page.addInitScript( () => {
		( window as unknown as { __messages: unknown[] } ).__messages = [];
		window.addEventListener( 'message', ( event ) => ( window as unknown as { __messages: unknown[] } ).__messages.push( event.data ) );
	} );
}

async function messages( page: Page, wait = true ): Promise< Message[] > {
	if ( wait ) {
		await page.waitForFunction( () => ( window as unknown as { __messages: unknown[] } ).__messages.length > 0, undefined, { timeout: 20_000 } );
	}
	return page.evaluate( () => ( window as unknown as { __messages: Message[] } ).__messages );
}

test.describe( 'F2 the runner', () => {
	test.describe.configure( { timeout: 180_000 } );
	let addresses: Record< string, string >;

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		wpCli( 'plugin activate performant-accessibility-checker' );
		outboundLogger( 'on' );
	} );

	test.afterAll( () => {
		outboundLogger( 'off' );
		wpCli( 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" );\'' );
		accessibilityLab( 'off' );
	} );

	test.beforeEach( () => {
		addresses = scanAddresses( labPages() );
	} );

	test( 'lab-clean: ok with no findings, no admin bar, noindex and no-cache headers', async ( { page } ) => {
		await listen( page );
		const response = await page.goto( addresses[ 'lab-clean' ] );
		const headers = response!.headers();
		expect( headers[ 'x-robots-tag' ] ).toBe( 'noindex' );
		expect( headers[ 'cache-control' ] ).toContain( 'no-cache' );
		expect( await page.locator( '#wpadminbar' ).count() ).toBe( 0 );
		const [ message ] = await messages( page );
		expect( message.outcome ).toBe( 'ok' );
		expect( message.findings ).toEqual( [] );

		// Every rule of F2's tags, target-size included, is the set of data/rules.json.
		const ids = await page.evaluate( ( tags ) => ( window as unknown as { axe: { getRules: ( t: string[] ) => { ruleId: string }[] } } ).axe.getRules( tags ).map( ( r ) => r.ruleId ), TAGS );
		expect( [ ...ids ].sort() ).toEqual( [ ...RULES ].sort() );
		expect( ids ).toContain( 'target-size' );
	} );

	test( 'lab-six: exactly the six issues', async ( { page } ) => {
		await listen( page );
		await page.goto( addresses[ 'lab-six' ] );
		const [ message ] = await messages( page );
		expect( message.outcome ).toBe( 'ok' );
		const found = Object.fromEntries( message.findings!.map( ( f ) => [ `${ f.kind }:${ f.rule }`, f.elements ] ) );
		expect( found ).toEqual( { 'issue:image-alt': 2, 'issue:label': 1, 'issue:link-name': 1, 'issue:button-name': 1, 'issue:color-contrast': 1, 'issue:html-has-lang': 1 } );
	} );

	test( 'lab-many: 300 elements, 5 samples', async ( { page } ) => {
		await listen( page );
		await page.goto( addresses[ 'lab-many' ] );
		const [ message ] = await messages( page );
		const finding = message.findings!.find( ( f ) => f.rule === 'image-alt' )!;
		expect( finding.elements ).toBe( 300 );
		expect( finding.samples ).toHaveLength( 5 );
		expect( finding.samples[ 0 ].html.length ).toBeLessThanOrEqual( 300 );
	} );

	test( 'lab-review: one review finding', async ( { page } ) => {
		await listen( page );
		await page.goto( addresses[ 'lab-review' ] );
		const [ message ] = await messages( page );
		expect( message.findings!.map( ( f ) => `${ f.kind }:${ f.rule }` ) ).toHaveLength( 1 );
		expect( message.findings![ 0 ].kind ).toBe( 'review' );
	} );

	test( 'lab-throw: failed; lab-500: http 500; lab-nofooter: nothing', async ( { page } ) => {
		await listen( page );
		await page.goto( addresses[ 'lab-throw' ] );
		expect( ( await messages( page ) )[ 0 ] ).toMatchObject( { outcome: 'failed', message: 'lab-throw: reading axe failed' } );

		await page.goto( addresses[ 'lab-500' ] );
		expect( ( await messages( page ) )[ 0 ] ).toMatchObject( { outcome: 'http', status: 500 } );

		// Nothing is printed after load, so one turn of the page's own event loop is enough to see that
		// no message is coming; the missing scripts show why.
		await page.goto( addresses[ 'lab-nofooter' ] );
		await page.evaluate( () => new Promise( ( r ) => setTimeout( r, 0 ) ) );
		expect( await page.locator( 'script[src*="runner.js"]' ).count() ).toBe( 0 );
		expect( await page.locator( 'script[src*="axe.min.js"]' ).count() ).toBe( 0 );
		expect( await messages( page, false ) ).toEqual( [] );
	} );

	test( 'every request of the browser and of the server stays on the site', async ( { page, baseURL } ) => {
		const host = new URL( baseURL! ).host;
		const hosts: string[] = [];
		page.on( 'request', ( request ) => {
			const url = new URL( request.url() );
			if ( /^https?:$/.test( url.protocol ) ) {
				hosts.push( url.host );
			}
		} );
		await listen( page );
		outboundRequests();
		await page.goto( addresses[ 'lab-six' ] );
		await messages( page );
		expect( hosts.filter( ( h ) => h !== host ) ).toEqual( [] );
		expect( outboundRequests().filter( ( r ) => ! r.loopback ) ).toEqual( [] );
	} );
} );
