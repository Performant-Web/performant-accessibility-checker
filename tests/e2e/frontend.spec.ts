import { request as playwrightRequest } from '@playwright/test';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// SPEC §12 P4 and Must never 1 and 5: with every fix off, and with the fix on, a visitor's page has no
// script, style or element of ours, and no cookie and no browser storage is written; a scan request
// carries exactly the two script tags and also writes no storage.
const FIX = 'alt-from-library';
const OURS = /performant-accessibility-checker|perfa11y/i;

async function setFix( requestUtils: { rest: ( o: object ) => Promise< unknown > }, fix: string, on: boolean ): Promise< void > {
	await requestUtils.rest( { method: 'POST', path: '/performant-a11y/v1/fixes', data: { fix, on } } );
}

test.describe( 'Must never 1 and 5: nothing of ours reaches a visitor', () => {
	let postUrl = '';
	let postId = 0;
	let mediaId = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		const media = ( await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/media',
			data: { title: 'frontend spec image', alt_text: 'A library alt text', status: 'publish' },
		} ).catch( () => null ) ) as { id: number } | null;
		mediaId = media?.id ?? 0;
		const content = mediaId ? `<!-- wp:image {"id":${ mediaId }} --><figure class="wp-block-image"><img class="wp-image-${ mediaId }" src="data:image/gif;base64,R0lGODlhAQABAAAAACw=" alt=""/></figure><!-- /wp:image -->` : '<p>Text only.</p>';
		const post = await requestUtils.createPost( { title: 'Frontend spec post', content, status: 'publish' } );
		postId = post.id;
		postUrl = new URL( post.link ).pathname + new URL( post.link ).search;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await setFix( requestUtils, FIX, false );
		// Only the row the scan test made for this post, and even when that test failed halfway.
		wpCli( `eval 'global $wpdb; $wpdb->delete( $wpdb->prefix . "perfa11y_pages", array( "url" => get_permalink( ${ postId } ) ) );'` );
		await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ postId }`, params: { force: true } } );
		if ( mediaId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/media/${ mediaId }`, params: { force: true } } );
		}
	} );

	test( 'all six new fixes on: still nothing of ours on the page', async ( { requestUtils, browser, baseURL } ) => {
		for ( const fix of [ 'no-target', 'no-redundant-title', 'no-positive-tabindex', 'search-label', 'comment-labels', 'read-more-title' ] ) {
			await requestUtils.rest( { method: 'POST', path: '/performant-a11y/v1/fixes', data: { fix, on: true } } );
		}
		try {
			const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
			const page = await context.newPage();
			expect( ( await page.goto( postUrl ) )?.status() ).toBe( 200 );
			const found = await page.evaluate( ( source ) => {
				const re = new RegExp( source, 'i' );
				return {
					assets: [ ...document.querySelectorAll( 'script, link, style' ) ].filter( ( el ) => re.test( el.getAttribute( 'src' ) ?? el.getAttribute( 'href' ) ?? '' ) || re.test( el.id ) || re.test( el.className ) ).length,
					elements: [ ...document.querySelectorAll( '[id], [class], [data-perfa11y]' ) ].filter( ( el ) => re.test( el.id ) || re.test( el.getAttribute( 'class' ) ?? '' ) || el.hasAttribute( 'data-perfa11y' ) ).length,
					storage: [ ...Object.keys( localStorage ), ...Object.keys( sessionStorage ) ].filter( ( k ) => re.test( k ) ).length,
				};
			}, OURS.source );
			expect( found ).toEqual( { assets: 0, elements: 0, storage: 0 } );
			expect( await context.cookies(), 'cookies set' ).toEqual( [] );
			await context.close();
		} finally {
			wpCli( `eval 'update_option( "perfa11y_fixes", array() );'` );
		}
	} );

	for ( const on of [ false, true ] ) {
		test( `the fix ${ on ? 'on' : 'off' }: no script, style or element of ours, no cookie, no storage`, async ( { requestUtils, browser, baseURL } ) => {
			await setFix( requestUtils, FIX, on );
			const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
			const page = await context.newPage();
			const response = await page.goto( postUrl );
			expect( response?.status() ).toBe( 200 );
			const found = await page.evaluate( ( source ) => {
				const re = new RegExp( source, 'i' );
				const tags = [ ...document.querySelectorAll( 'script, link, style' ) ] as HTMLElement[];
				return {
					assets: tags.filter( ( el ) => re.test( el.getAttribute( 'src' ) ?? el.getAttribute( 'href' ) ?? '' ) || re.test( el.id ) || re.test( el.className ) ).map( ( el ) => el.outerHTML.slice( 0, 120 ) ),
					elements: [ ...document.querySelectorAll( '[id], [class], [data-perfa11y]' ) ]
						.filter( ( el ) => re.test( el.id ) || re.test( el.getAttribute( 'class' ) ?? '' ) || el.hasAttribute( 'data-perfa11y' ) )
						.map( ( el ) => el.outerHTML.slice( 0, 120 ) ),
					local: Object.keys( localStorage ).filter( ( k ) => re.test( k ) ),
					session: Object.keys( sessionStorage ).filter( ( k ) => re.test( k ) ),
				};
			}, OURS.source );
			expect( found.assets, 'scripts, links and styles of ours' ).toEqual( [] );
			expect( found.elements, 'elements of ours' ).toEqual( [] );
			expect( found.local, 'localStorage keys of ours' ).toEqual( [] );
			// WordPress's own emoji check writes one sessionStorage key; only ours count.
			expect( found.session, 'sessionStorage keys of ours' ).toEqual( [] );
			expect( await context.cookies(), 'cookies set' ).toEqual( [] );
			await context.close();
		} );
	}

	test( 'a scan request has exactly two script tags and writes no cookie and no storage', async ( { browser, baseURL } ) => {
		const link = wpCli(
			`eval 'global $wpdb; $u = get_permalink( ${ postId } ); $wpdb->replace( $wpdb->prefix . "perfa11y_pages", array( "url_hash" => \\Performant\\AccessibilityChecker\\Pages::hash( $u ), "url" => $u ) ); $id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$wpdb->prefix}perfa11y_pages WHERE url_hash = %s", \\Performant\\AccessibilityChecker\\Pages::hash( $u ) ) ); echo add_query_arg( "perfa11y_scan", \\Performant\\AccessibilityChecker\\Scan\\Token::issue( $id ), $u );'`
		).trim();
		expect( link, 'a scan link' ).toContain( 'perfa11y_scan=' );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const html = await ( await visitor.get( new URL( link ).pathname + new URL( link ).search ) ).text();
		await visitor.dispose();
		const ours = ( html.match( /<script\b[^>]*(axe\.min\.js|runner\.js)[^>]*>/g ) ?? [] );
		expect( ours, 'the two script tags of the scan' ).toHaveLength( 2 );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
		const page = await context.newPage();
		await page.goto( link );
		expect( await page.evaluate( () => [ ...Object.keys( localStorage ), ...Object.keys( sessionStorage ) ].filter( ( k ) => /perfa11y/i.test( k ) ) ), 'browser storage of ours' ).toEqual( [] );
		expect( ( await context.cookies() ).filter( ( c ) => OURS.test( c.name ) ), 'cookies of ours' ).toEqual( [] );
		await context.close();
	} );
} );

// SPEC F13 and §10: the page-wide lang fix reaches the lab's own page through core's template output
// buffer, so the real request gets `lang` on `<html>` (the "Reported, not seen" part of #196).
test.describe( 'F13: lang-dir on a lab page', () => {
	test.beforeAll( () => {
		accessibilityLab( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await setFix( requestUtils, 'lang-dir', false );
		accessibilityLab( 'off' );
		// The stored list is the enabled slugs; empty output means the option is absent, so nothing is on.
		const stored = wpCli( 'option get perfa11y_fixes --format=json' ).trim();
		const enabled: string[] = stored ? JSON.parse( stored ) : [];
		expect( enabled, 'fixes still on after the F13 cleanup' ).not.toContain( 'lang-dir' );
	} );

	test( '/lab-six/ with lang-dir on: the first <html> tag has lang="en-US", logged out', async ( { requestUtils, baseURL } ) => {
		await setFix( requestUtils, 'lang-dir', true );
		const visitor = await playwrightRequest.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		try {
			const response = await visitor.get( '/lab-six/' );
			expect( response.status() ).toBe( 200 );
			const body = await response.text();
			expect( body.match( /<html[^>]*>/ )?.[ 0 ] ).toBe( '<html lang="en-US">' );
		} finally {
			await visitor.dispose();
		}
	} );
} );
