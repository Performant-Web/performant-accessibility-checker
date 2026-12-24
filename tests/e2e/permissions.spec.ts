import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { submitLoginForm } from './utils/login';

// SPEC F7: a subscriber or a logged-out request gets 403 or 401 from the screen, every REST route and every
// action, and nothing stored changes. (security.spec.ts adds the missing and wrong nonce.)
const SCREEN = '/wp-admin/tools.php?page=performant-accessibility-checker';
const TABS = [ '', 'issues', 'pages', 'alt', 'fixes' ];
const POSTS = [ '/scan', '/scan/step', '/scan/resume', '/scan/cancel', '/scan/page', '/scan/result', '/alt', '/alt/decorative', '/fixes', '/findings/ignore', '/rules/ignore', '/settings' ];
const GETS = [ '/status', '/fixes/alt-from-library/preview' ];
const BODY = { scope: 'all', id: 1, alt: 'x', ids: [ 1 ], on: true, rule: 'x', keep_data: true, fix: 'alt-from-library' };

/** What is stored of ours, as one string. */
function snapshot(): string {
	return wpCli(
		'eval \'global $wpdb; $p = $wpdb->prefix . "perfa11y_"; echo wp_json_encode( array( $wpdb->get_results( "SELECT * FROM {$p}pages", ARRAY_A ), $wpdb->get_results( "SELECT * FROM {$p}findings", ARRAY_A ), $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE \\"perfa11y\\\\_%\\" ORDER BY option_name", ARRAY_A ) ) );\''
	);
}

test.describe( 'F7 permissions', () => {
	test.beforeAll( () => {
		wpCli( 'user create e2e-perm e2e-perm@example.com --role=subscriber --user_pass=e2e-perm-pass' );
	} );
	test.afterAll( () => {
		wpCli( 'user delete e2e-perm --yes' );
	} );

	test( 'logged out: the screen goes to the login, every route answers 401, nothing changes', async ( { playwright, baseURL } ) => {
		const before = snapshot();
		const anonymous = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		for ( const tab of TABS ) {
			const response = await anonymous.get( `${ SCREEN }${ tab ? `&tab=${ tab }` : '' }`, { maxRedirects: 0 } );
			expect( response.status(), `tab ${ tab || 'default' } logged out` ).toBe( 302 );
			expect( response.headers().location ).toContain( 'wp-login.php' );
		}
		const rest = ( route: string ) => `/?rest_route=${ encodeURIComponent( '/performant-a11y/v1' + route ) }`;
		for ( const route of POSTS ) {
			expect( ( await anonymous.post( rest( route ), { data: BODY } ) ).status(), `POST ${ route }` ).toBe( 401 );
		}
		for ( const route of GETS ) {
			expect( ( await anonymous.get( rest( route ) ) ).status(), `GET ${ route }` ).toBe( 401 );
		}
		await anonymous.dispose();
		expect( snapshot() ).toBe( before );
	} );

	test( 'a subscriber with a valid REST nonce: the screen 403, every route 403, nothing changes', async ( { browser, baseURL } ) => {
		const before = snapshot();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, 'e2e-perm', 'e2e-perm-pass' );
			for ( const tab of TABS ) {
				const response = await page.goto( `${ SCREEN }${ tab ? `&tab=${ tab }` : '' }` );
				expect( response?.status(), `tab ${ tab || 'default' } as a subscriber` ).toBe( 403 );
			}
			await page.goto( '/wp-admin/profile.php' );
			const nonce = await page.evaluate( async () => {
				const response = await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' );
				return response.text();
			} );
			expect( nonce, 'the subscriber has a REST nonce' ).toMatch( /^[a-f0-9]{10}$/ );
			const headers = { 'X-WP-Nonce': nonce };
			const rest = ( route: string ) => `/?rest_route=${ encodeURIComponent( '/performant-a11y/v1' + route ) }`;
			for ( const route of POSTS ) {
				expect( ( await page.request.post( rest( route ), { headers, data: BODY } ) ).status(), `POST ${ route }` ).toBe( 403 );
			}
			for ( const route of GETS ) {
				expect( ( await page.request.get( rest( route ), { headers } ) ).status(), `GET ${ route }` ).toBe( 403 );
			}
		} finally {
			await context.close();
		}
		expect( snapshot() ).toBe( before );
	} );
} );
