import { test, expect } from '@playwright/test';
import type { APIRequestContext } from '@playwright/test';
import { wpCli } from './utils/debug-log';
import { accessibilityLab, labPages, labPostCount } from './utils/lab';

// The accessibility lab (SPEC §12): the pages every runner and scan test runs against. Plain HTTP
// requests as a logged-out visitor, no screen.
const SLUGS = [ 'lab-clean', 'lab-six', 'lab-review', 'lab-many', 'lab-nofooter', 'lab-500', 'lab-redirect', 'lab-throw', 'lab-narrow' ];
const FOOTER = '<!-- a11y-lab footer -->';

/** Every absolute or protocol-relative `src` and `href` in a document. */
function linkedAddresses( html: string ): string[] {
	return [ ...html.matchAll( /\b(?:src|href)=["']((?:https?:)?\/\/[^"']+)["']/gi ) ].map( ( match ) => match[ 1 ] );
}

function withQuery( url: string, query: string ): string {
	return url + ( url.includes( '?' ) ? '&' : '?' ) + query;
}

test.describe( 'accessibility lab', () => {
	let visitor: APIRequestContext;
	let showOnFront: string;
	let home: string;

	test.beforeAll( async ( { playwright } ) => {
		showOnFront = wpCli( 'option get show_on_front' ).trim();
		home = wpCli( 'option get home' ).trim();
		accessibilityLab( 'on' );
		visitor = await playwright.request.newContext( { storageState: { cookies: [], origins: [] } } );
	} );

	test.afterAll( async () => {
		await visitor?.dispose();
		accessibilityLab( 'off' );
	} );

	test( 'serves the nine pages as SPEC §12 describes, from the site’s own host only', async () => {
		const pages = labPages();
		expect( Object.keys( pages ).sort() ).toEqual( [ ...SLUGS ].sort() );
		const homeHost = new URL( home ).host;
		const bodies: Record< string, string > = {};

		const front = await visitor.get( home + '/' );
		expect( front.status() ).toBe( 200 );
		bodies.home = await front.text();
		expect( bodies.home ).toContain( '<h1>Lab clean</h1>' );

		for ( const slug of SLUGS.filter( ( name ) => name !== 'lab-redirect' ) ) {
			const response = await visitor.get( pages[ slug ], { maxRedirects: 0 } );
			expect( response.status(), slug ).toBe( slug === 'lab-500' ? 500 : 200 );
			bodies[ slug ] = await response.text();
			expect( ( bodies[ slug ].match( /<html[^>]*>/ ) ?? [ '' ] )[ 0 ], slug ).toBe( slug === 'lab-six' ? '<html>' : '<html lang="en">' );
		}

		const redirect = await visitor.get( withQuery( pages[ 'lab-redirect' ], 'keep=1' ), { maxRedirects: 0 } );
		expect( redirect.status() ).toBe( 302 );
		const location = new URL( redirect.headers().location, home );
		expect( location.origin + location.pathname ).toBe( new URL( home + '/' ).href );
		expect( location.searchParams.get( 'keep' ) ).toBe( '1' );

		expect( bodies[ 'lab-many' ].match( /<img/g ) ).toHaveLength( 300 );
		expect( bodies[ 'lab-nofooter' ] ).not.toContain( FOOTER );
		expect( bodies[ 'lab-clean' ] ).toContain( FOOTER );

		for ( const [ name, html ] of Object.entries( bodies ) ) {
			const elsewhere = linkedAddresses( html ).filter( ( address ) => new URL( address, home ).host !== homeHost );
			expect( elsewhere, name ).toEqual( [] );
		}
	} );

	test( 'off removes every lab page and leaves the front page setting as it was', async () => {
		accessibilityLab( 'off' );
		expect( labPostCount() ).toBe( 0 );
		expect( wpCli( 'option get show_on_front' ).trim() ).toBe( showOnFront );
	} );
} );
