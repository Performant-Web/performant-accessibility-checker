import path from 'node:path';
import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// Org pain suite, a11y (QUALITY §3): axe-core on each of our screens finds no serious or critical violation.
// It uses the axe-core build the plugin itself ships (assets/vendor/axe/axe.min.js).
const AXE = path.join( process.cwd(), 'assets/vendor/axe/axe.min.js' );
const TABS = [ '', 'issues', 'pages', 'alt', 'fixes' ];

for ( const tab of TABS ) {
	test( `Org pain suite: no serious or critical axe violation on the ${ tab || 'default' } tab`, async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', `page=performant-accessibility-checker${ tab ? `&tab=${ tab }` : '' }` );
		await expect( page.locator( '.perfa11y h1' ) ).toBeVisible();
		await page.addScriptTag( { path: AXE } );
		const violations = await page.evaluate( async () => {
			// @ts-expect-error axe is added to the page by the script tag above.
			const results = await window.axe.run( '.perfa11y', { resultTypes: [ 'violations' ] } );
			return results.violations
				.filter( ( v: { impact: string } ) => v.impact === 'serious' || v.impact === 'critical' )
				.map( ( v: { id: string; impact: string; nodes: { target: string[] }[] } ) => `${ v.impact } ${ v.id }: ${ v.nodes.map( ( n ) => n.target.join( ' ' ) ).join( ', ' ) }` );
		} );
		expect( violations ).toEqual( [] );
	} );
}
