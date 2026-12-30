import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe, wpCli } from '../utils/debug-log';
import { submitLoginForm } from '../utils/login';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [
	'/performant-a11y/v1', // WordPress's own index of the namespace
	'/performant-a11y/v1/scan',
	'/performant-a11y/v1/scan/step',
	'/performant-a11y/v1/scan/resume',
	'/performant-a11y/v1/scan/cancel',
	'/performant-a11y/v1/scan/page',
	'/performant-a11y/v1/scan/result',
	'/performant-a11y/v1/alt',
	'/performant-a11y/v1/alt/(?P<id>\\d+)',
	'/performant-a11y/v1/alt/decorative',
	'/performant-a11y/v1/fixes/(?P<slug>[a-z-]+)/preview',
	'/performant-a11y/v1/fixes',
	'/performant-a11y/v1/editor/(?P<id>\\d+)',
	'/performant-a11y/v1/findings/ignore',
	'/performant-a11y/v1/rules/ignore',
	'/performant-a11y/v1/settings',
	'/performant-a11y/v1/ignore-note',
	'/performant-a11y/v1/status',
];
// Routes with a pattern are probed through one concrete path where one exists.
const CONCRETE: Record< string, string > = {
	'/performant-a11y/v1/fixes/(?P<slug>[a-z-]+)/preview': '/performant-a11y/v1/fixes/no-target/preview',
};
const probed = (): string[] =>
	REST.map( ( route ) => CONCRETE[ route ] ?? route ).filter( ( route ) => route !== '/performant-a11y/v1' && ! route.includes( '(?P<' ) );
// Not ours to register: MediaColumns hooks core's own query-attachments action (priority 0) to add the
// alt-text search to the grid view and the media modal (#177). It only adds query filters and writes
// nothing; core's handler refuses a user without upload_files and checks no nonce, since it only reads.
const AJAX: string[] = [ 'wp_ajax_query-attachments' ];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	test( 'refuse a request with no login, and a login with no nonce', async ( { page, playwright, baseURL } ) => {
		const rest = ( route: string ) => `/?rest_route=${ encodeURIComponent( route ) }`;
		const calls = probed().map( ( route ) => ( {
			route,
			method: route.endsWith( '/status' ) || route.endsWith( '/preview' ) ? 'GET' : 'POST',
		} ) );
		const anonymous = await playwright.request.newContext( { baseURL } );
		for ( const { route, method } of calls ) {
			const options = { data: { scope: 'all', id: 1, alt: 'x', ids: [ 1 ], on: true, rule: 'x', keep_data: true, fix: 'alt-from-library', note: 'x' } };
			const anon = await anonymous.fetch( rest( route ), { method, ...options } );
			expect( anon.status(), `${ method } ${ route } logged out` ).toBe( 401 );
			// The administrator's cookie without X-WP-Nonce runs as logged out.
			const noNonce = await page.request.fetch( rest( route ), { method, ...options } );
			expect( noNonce.status(), `${ method } ${ route } without a nonce` ).toBe( 401 );
			const wrong = await page.request.fetch( rest( route ), { method, headers: { 'X-WP-Nonce': 'abc123' }, ...options } );
			expect( wrong.status(), `${ method } ${ route } with a wrong nonce` ).toBe( 403 );
		}
		await anonymous.dispose();
	} );
	test( 'refuse a subscriber with a valid nonce of their own, and change nothing', async ( { browser, baseURL } ) => {
		// An aborted earlier run can leave the user behind; delete it first (no user is not an error here).
		wpCli( 'user delete e2e-sec-sub --yes' );
		wpCli( 'user create e2e-sec-sub e2e-sec-sub@example.com --role=subscriber --user_pass=e2e-sec-sub-pass' );
		const stored = () =>
			wpCli(
				'eval \'global $wpdb; $p = $wpdb->prefix . "perfa11y_"; echo wp_json_encode( array( $wpdb->get_results( "SELECT * FROM {$p}pages", ARRAY_A ), $wpdb->get_results( "SELECT * FROM {$p}findings", ARRAY_A ), $wpdb->get_results( "SELECT option_name, option_value FROM $wpdb->options WHERE option_name LIKE \\"perfa11y\\\\_%\\" ORDER BY option_name", ARRAY_A ) ) );\''
			);
		const before = stored();
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, 'e2e-sec-sub', 'e2e-sec-sub-pass' );
			await page.goto( '/wp-admin/profile.php' );
			const nonce = await page.evaluate( async () => ( await fetch( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() );
			expect( nonce, 'the subscriber has a REST nonce' ).toMatch( /^[a-f0-9]{10}$/ );
			const calls = probed();
			for ( const route of calls ) {
				const method = route.endsWith( '/status' ) || route.endsWith( '/preview' ) ? 'GET' : 'POST';
				const data = { scope: 'all', id: 1, alt: 'x', ids: [ 1 ], on: true, rule: 'x', keep_data: true, fix: 'alt-from-library', note: 'x' };
				const response = await page.request.fetch( `/?rest_route=${ encodeURIComponent( route ) }`, { method, headers: { 'X-WP-Nonce': nonce }, data } );
				expect( response.status(), `${ method } ${ route } as a subscriber with a valid nonce` ).toBe( 403 );
			}
		} finally {
			await context.close();
			wpCli( 'user delete e2e-sec-sub --yes' );
		}
		expect( stored() ).toBe( before );
	} );

	test( 'refuse the attachment query to a visitor and to a subscriber', async ( { browser, baseURL, playwright } ) => {
		const query = { action: 'query-attachments', 'query[s]': 'x', 'query[posts_per_page]': '5' };
		// admin-ajax reads the login cookie itself, so this context must not inherit the administrator's.
		const anonymous = await playwright.request.newContext( { baseURL, storageState: { cookies: [], origins: [] } } );
		const anon = await anonymous.post( '/wp-admin/admin-ajax.php', { form: query } );
		expect( anon.status(), 'query-attachments logged out' ).toBe( 400 );
		expect( await anon.text(), 'query-attachments logged out returns no data' ).toBe( '0' );
		await anonymous.dispose();

		wpCli( 'user delete e2e-sec-sub --yes' );
		wpCli( 'user create e2e-sec-sub e2e-sec-sub@example.com --role=subscriber --user_pass=e2e-sec-sub-pass' );
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] }, baseURL } );
		try {
			const page = await context.newPage();
			await submitLoginForm( page, 'e2e-sec-sub', 'e2e-sec-sub-pass' );
			const response = await page.request.post( '/wp-admin/admin-ajax.php', { form: query } );
			const body = await response.json();
			expect( body.success, 'query-attachments as a subscriber is refused' ).toBe( false );
			expect( body.data ?? null, 'and returns no attachments' ).not.toBeInstanceOf( Array );
		} finally {
			await context.close();
			wpCli( 'user delete e2e-sec-sub --yes' );
		}
	} );
} );
