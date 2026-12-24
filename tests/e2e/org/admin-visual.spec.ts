import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli } from '../utils/debug-log';

// Org pain suite, admin-visual (QUALITY §3): each of our screens, left-to-right and right-to-left, is
// photographed (attached to the report for a person to look at) and checked for what a machine can see:
// nothing wider than the window, and WordPress's own right-to-left switch on (see MU below). A pixel comparison is not asserted:
// the baseline would differ with every WordPress release.
// Test-only: WordPress reads the direction from the locale's translation files; with no language pack
// installed the mu-plugin sets it, early enough that is_rtl(), the html tag and the styles all follow.
const MU = 'wp-content/mu-plugins/perfa11y-force-rtl.php';
const SOURCE = '<?php add_action( "init", static function () { $GLOBALS["wp_locale"]->text_direction = "rtl"; }, 0 );';
const TABS = [ '', 'issues', 'pages', 'alt', 'fixes' ];
const VIEWPORTS = [ { width: 1280, height: 800 }, { width: 390, height: 800 } ];

for ( const rtl of [ false, true ] ) {
	test.describe( `Org pain suite: our screens, ${ rtl ? 'right-to-left' : 'left-to-right' }`, () => {
		test.beforeAll( () => {
			if ( rtl ) {
				// No language pack is installed, so WordPress would not turn right-to-left on for "ar".
				// A test-only mu-plugin sets the locale's direction, and WordPress itself then
				// writes dir="rtl", the body class and loads the -rtl stylesheets.
				testsCli( `mkdir -p wp-content/mu-plugins && cat > ${ MU } <<'EOPHP'\n${ SOURCE }\nEOPHP` );
			}
		} );
		test.afterAll( () => {
			if ( rtl ) {
				testsCli( `rm -f ${ MU }` );
			}
		} );

		for ( const tab of TABS ) {
			for ( const viewport of VIEWPORTS ) {
				test( `${ tab || 'default' } tab at ${ viewport.width }px`, async ( { admin, page }, testInfo ) => {
					await page.setViewportSize( viewport );
					await admin.visitAdminPage( 'tools.php', `page=performant-accessibility-checker${ tab ? `&tab=${ tab }` : '' }` );
					await expect( page.locator( '.perfa11y h1' ) ).toBeVisible();
					if ( rtl ) {
						expect( await page.locator( 'html' ).getAttribute( 'dir' ), 'WordPress itself is right-to-left' ).toBe( 'rtl' );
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
