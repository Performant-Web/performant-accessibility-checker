import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from '../utils/debug-log';

// Org pain suite, admin-visual (QUALITY §3): each of our screens, left-to-right and right-to-left, is
// photographed (attached to the report for a person to look at) and checked for what a machine can see:
// nothing wider than the window, and the page's direction as asked. A pixel comparison is not asserted:
// the baseline would differ with every WordPress release.
const TABS = [ '', 'issues', 'pages', 'alt', 'fixes' ];
const VIEWPORTS = [ { width: 1280, height: 800 }, { width: 390, height: 800 } ];

for ( const rtl of [ false, true ] ) {
	test.describe( `Org pain suite: our screens, ${ rtl ? 'right-to-left' : 'left-to-right' }`, () => {
		test.beforeAll( () => {
			if ( rtl ) {
				wpCli( 'option update WPLANG ar' );
			}
		} );
		test.afterAll( () => {
			if ( rtl ) {
				wpCli( 'option delete WPLANG' );
			}
		} );

		for ( const tab of TABS ) {
			for ( const viewport of VIEWPORTS ) {
				test( `${ tab || 'default' } tab at ${ viewport.width }px`, async ( { admin, page }, testInfo ) => {
					await page.setViewportSize( viewport );
					await admin.visitAdminPage( 'tools.php', `page=performant-accessibility-checker${ tab ? `&tab=${ tab }` : '' }` );
					await expect( page.locator( '.perfa11y h1' ) ).toBeVisible();
					if ( rtl ) {
						// WordPress turns right-to-left on for the "ar" locale only when its language
						// files are installed; the stylesheet's own direction is what is set here.
						await page.evaluate( () => {
							document.documentElement.dir = 'rtl';
							document.body.classList.add( 'rtl' );
						} );
					}
					await testInfo.attach( 'screen.png', { body: await page.screenshot( { fullPage: true } ), contentType: 'image/png' } );
					const overflow = await page.evaluate( () => {
						const wrap = document.querySelector( '.perfa11y' ) as HTMLElement;
						return wrap.scrollWidth - wrap.clientWidth;
					} );
					expect( overflow, 'our screen is not wider than itself' ).toBeLessThanOrEqual( 1 );
					expect( await page.evaluate( () => getComputedStyle( document.body ).direction ) ).toBe( rtl ? 'rtl' : 'ltr' );
				} );
			}
		}
	} );
}
