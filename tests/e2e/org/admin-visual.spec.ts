import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// Org pain suite, admin-visual (QUALITY §3): each of our screens is photographed (attached to the report
// for a person to look at) and checked for what a machine can see: nothing wider than the window.
// A pixel comparison is not asserted: the baseline would differ with every WordPress release.
// Right-to-left is not verified here: WordPress turns it on only for an installed right-to-left language
// pack, and the test site can't download one (no outside host). Setting the direction from the spec
// would only check what the spec itself set (#90), so tests/e2e/org/README.md marks it "not verified".
const TABS = [ '', 'issues', 'pages', 'alt', 'fixes' ];
const VIEWPORTS = [ { width: 1280, height: 800 }, { width: 390, height: 800 } ];

test.describe( 'Org pain suite: our screens, left-to-right', () => {
	for ( const tab of TABS ) {
		for ( const viewport of VIEWPORTS ) {
			test( `${ tab || 'default' } tab at ${ viewport.width }px`, async ( { admin, page }, testInfo ) => {
				await page.setViewportSize( viewport );
				await admin.visitAdminPage( 'tools.php', `page=performant-accessibility-checker${ tab ? `&tab=${ tab }` : '' }` );
				await expect( page.locator( '.perfa11y h1' ) ).toBeVisible();
				await testInfo.attach( 'screen.png', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );
				const overflow = await page.evaluate( () => {
					const wrap = document.querySelector( '.perfa11y' ) as HTMLElement;
					return wrap.scrollWidth - wrap.clientWidth;
				} );
				expect( overflow, 'our screen is not wider than itself' ).toBeLessThanOrEqual( 1 );
			} );
		}
	}
} );
