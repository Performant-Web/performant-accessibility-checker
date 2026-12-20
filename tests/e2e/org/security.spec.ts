import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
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
	'/performant-a11y/v1/fixes/alt-from-library/preview',
	'/performant-a11y/v1/fixes',
	'/performant-a11y/v1/findings/ignore',
	'/performant-a11y/v1/rules/ignore',
	'/performant-a11y/v1/settings',
	'/performant-a11y/v1/status',
];
const AJAX: string[] = [];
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
		const calls = REST.filter( ( route ) => route !== '/performant-a11y/v1' && ! route.includes( '(?P<' ) ).map( ( route ) => ( {
			route,
			method: route.endsWith( '/status' ) || route.endsWith( '/preview' ) ? 'GET' : 'POST',
		} ) );
		const anonymous = await playwright.request.newContext( { baseURL } );
		for ( const { route, method } of calls ) {
			const options = { data: { scope: 'all', id: 1, alt: 'x', ids: [ 1 ], on: true, rule: 'x', keep_data: true, fix: 'alt-from-library' } };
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
} );
