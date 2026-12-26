import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { accessibilityLab, labPages } from './utils/lab';

// SPEC §11, §15.2: the conflict run, nightly matrix only. It needs LiteSpeed Cache and Elementor
// installed in the site under test. Without them each case skips and says so, unless
// PERFA11Y_CONFLICTS_REQUIRED=1 (set it in the run that is meant to install them; bin/check forwards it into the container): then a missing plugin
// fails the run, so a conflict run can never pass for nothing.
const SCREEN = 'page=performant-accessibility-checker';
const CLEAR = 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'';

function installed( slug: string ): boolean {
	return wpCli( `plugin is-installed ${ slug } && echo yes` ).trim() === 'yes';
}

function requirePlugin( slug: string ): void {
	if ( installed( slug ) ) {
		return;
	}
	if ( process.env.PERFA11Y_CONFLICTS_REQUIRED === '1' ) {
		throw new Error( `${ slug } is required for the conflict run but is not installed in this site` );
	}
	test.skip( true, `${ slug } is not installed in this site` );
}

function statusOf( slug: string ): string {
	return wpCli( `eval 'global $wpdb; echo $wpdb->get_var( "SELECT scan_status FROM {$wpdb->prefix}perfa11y_pages WHERE url LIKE \\"%/${ slug }/%\\"" );'` ).trim();
}

async function scanSite( admin: any, page: any ): Promise< void > {
	await admin.visitAdminPage( 'tools.php', SCREEN );
	await page.getByRole( 'button', { name: 'Scan site' } ).click();
	await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 200_000 } ).toBe( 'finished' );
}

test.describe( 'conflict set (SPEC §11)', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( CLEAR );
	} );

	test.afterAll( () => {
		wpCli( 'eval \'update_option( "perfa11y_fixes", array() );\'' );
		wpCli( CLEAR );
		accessibilityLab( 'off' );
	} );

	test.describe( 'LiteSpeed Cache with page caching on', () => {
		test.beforeAll( () => {
			requirePlugin( 'litespeed-cache' );
			wpCli( 'plugin activate litespeed-cache' );
			wpCli( 'litespeed-option set cache true' );
		} );

		test.afterAll( () => {
			if ( installed( 'litespeed-cache' ) ) {
				wpCli( 'plugin deactivate litespeed-cache' );
			}
		} );

		test( 'a scan completes, and its request is neither served from nor stored in the page cache', async ( { admin, page, playwright } ) => {
			await scanSite( admin, page );
			expect( statusOf( 'lab-six' ) ).toBe( 'ok' );

			const visitor = await playwright.request.newContext( { storageState: { cookies: [], origins: [] } } );
			const url = labPages()[ 'lab-six' ];
			const token = wpCli( 'eval \'global $wpdb; $id = (int) $wpdb->get_var( "SELECT id FROM {$wpdb->prefix}perfa11y_pages WHERE url LIKE \\"%/lab-six/%\\"" ); echo \\Performant\\AccessibilityChecker\\Scan\\Token::issue( $id );\'' ).trim();
			const scan = await visitor.get( `${ url }?perfa11y_scan=${ token }` );
			const cacheControl = ( scan.headers()[ 'x-litespeed-cache-control' ] ?? '' ).toLowerCase();
			// Not stored: either no-cache is stated, or the plugin sent no "public" instruction at all.
			expect( cacheControl.includes( 'public' ) ).toBe( false );
			expect( scan.headers()[ 'cache-control' ] ).toMatch( /no-cache|no-store|max-age=0/ );

			const plain = await visitor.get( url );
			expect( await plain.text() ).not.toContain( 'perfa11y' );
			await visitor.dispose();
		} );

		test( 'a page given the fix is cached like any other HTML', async ( { request } ) => {
			wpCli( 'eval \'use Performant\\AccessibilityChecker\\Fixes\\Registry; Registry::set( "alt-from-library", true );\'' );
			const made = wpCli( 'eval \'$a = wp_insert_attachment( array( "post_title" => "kettle", "post_mime_type" => "image/jpeg", "post_status" => "inherit", "guid" => home_url( "/kettle.jpg" ) ), "kettle.jpg" ); update_post_meta( $a, "_wp_attachment_image_alt", "Red kettle" ); $p = wp_insert_post( array( "post_title" => "Kettle conflict", "post_status" => "publish", "post_content" => "<img class=\\"wp-image-$a\\" src=\\"http://x.test/k.jpg\\" alt=\\"\\">" ) ); echo "$a,$p";\'' ).trim();
			const [ attachment, post ] = made.split( ',' );
			try {
				const response = await request.get( '/?p=' + post );
				expect( await response.text() ).toContain( 'alt="Red kettle"' );
				expect( ( response.headers()[ 'x-litespeed-cache-control' ] ?? '' ).toLowerCase() ).toContain( 'public' );
			} finally {
				wpCli( `post delete ${ post } --force` );
				wpCli( `post delete ${ attachment } --force` );
			}
		} );
	} );

	test.describe( 'Elementor', () => {
		test.beforeAll( () => {
			requirePlugin( 'elementor' );
			wpCli( 'plugin activate elementor' );
		} );

		test.afterAll( () => {
			if ( installed( 'elementor' ) ) {
				wpCli( 'plugin deactivate elementor' );
			}
		} );

		test( 'a page built with Elementor is scanned like any other', async ( { admin, page } ) => {
			const id = wpCli( 'eval \'echo wp_insert_post( array( "post_title" => "Built with Elementor", "post_name" => "elementor-conflict", "post_type" => "page", "post_status" => "publish", "post_content" => "", "meta_input" => array( "_elementor_edit_mode" => "builder", "_elementor_data" => wp_json_encode( array( array( "id" => "a1b2c3d", "elType" => "section", "settings" => array(), "elements" => array( array( "id" => "e4f5a6b", "elType" => "column", "settings" => array( "_column_size" => 100 ), "elements" => array( array( "id" => "c7d8e9f", "elType" => "widget", "widgetType" => "heading", "settings" => array( "title" => "Hello" ), "elements" => array() ) ) ) ) ) ) ) ) ) ) );\'' ).trim();
			try {
				await scanSite( admin, page );
				expect( statusOf( 'elementor-conflict' ) ).toBe( 'ok' );
			} finally {
				wpCli( `post delete ${ id } --force` );
			}
		} );
	} );
} );
