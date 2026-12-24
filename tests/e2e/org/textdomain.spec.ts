import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { clearDebugLog, readDebugLog, testsCli, wpCli } from '../utils/debug-log';

// Org pain suite, textdomain (QUALITY §3, SPEC §12 P3): every string of ours is translatable and no feature
// depends on the locale. A test-only mu-plugin marks every string asked for in our text domain through
// the `gettext` filters, and a non-English locale is set; no language pack is needed.
const MU = 'wp-content/mu-plugins/perfa11y-mark-strings.php';
const MARK = '[[T]] ';
const SOURCE = [
	'<?php',
	'foreach ( array( "gettext", "gettext_with_context" ) as $f ) {',
	'add_filter( $f, static function ( $t, $x, $c, $d = null ) { $d = "gettext" === current_filter() ? $c : $d; return "performant-accessibility-checker" === $d ? "' + MARK + '" . $t : $t; }, 10, 4 );',
	'}',
].join( '\n' );

test.describe( 'Org pain suite: text domain', () => {
	test.beforeAll( () => {
		testsCli( `mkdir -p wp-content/mu-plugins && cat > ${ MU } <<'EOPHP'\n${ SOURCE }\nEOPHP` );
		wpCli( 'option update WPLANG de_DE' );
		clearDebugLog();
	} );
	test.afterAll( () => {
		testsCli( `rm -f ${ MU }` );
		wpCli( 'option delete WPLANG' );
	} );

	test( 'the heading and the tabs go through translation, and no text-domain notice is logged', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker' );
		await expect( page.locator( '.perfa11y h1' ) ).toHaveText( MARK + 'Accessibility Checker' );
		const tabs = await page.locator( '.nav-tab-wrapper a' ).allTextContents();
		expect( tabs.length ).toBeGreaterThan( 0 );
		for ( const tab of tabs ) {
			expect( tab, 'every tab label is translatable' ).toContain( MARK );
		}
		await expect( page.locator( '.perfa11y-limits' ) ).toContainText( MARK );
		expect( readDebugLog(), 'no early text-domain loading notice' ).not.toMatch( /_load_textdomain_just_in_time/ );
	} );

	test( 'no feature depends on the locale: the other tabs load and the REST status answers', async ( { admin, page, requestUtils } ) => {
		for ( const tab of [ 'pages', 'alt', 'fixes' ] ) {
			await admin.visitAdminPage( 'tools.php', `page=performant-accessibility-checker&tab=${ tab }` );
			await expect( page.locator( '.perfa11y h1' ) ).toBeVisible();
		}
		const status = ( await requestUtils.rest( { path: '/performant-a11y/v1/status' } ) ) as Record< string, unknown >;
		expect( status, 'the status answers with its state' ).toHaveProperty( 'phase' );
	} );
} );
