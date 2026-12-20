import { test, expect, type Page } from '@wordpress/e2e-test-utils-playwright';
import { wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// F4 the Issues tab, after a scan of the accessibility lab.
const SCREEN = 'page=performant-accessibility-checker';
const WRITTEN = [ 'image-alt', 'link-name', 'button-name', 'label', 'select-name', 'input-image-alt', 'color-contrast', 'link-in-text-block', 'html-has-lang', 'document-title', 'heading-order', 'empty-heading', 'page-has-heading-one', 'bypass', 'skip-link', 'region', 'landmark-one-main', 'list', 'listitem', 'duplicate-id-aria', 'frame-title', 'meta-viewport', 'target-size', 'aria-hidden-focus', 'image-redundant-alt', 'tabindex' ];
const RESET = 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" ); delete_option( "perfa11y_ignored_rules" );\'';

function issueRow( page: Page, rule: string ) {
	return page.locator( `table[data-kind="issue"] tr[data-rule="${ rule }"]` );
}

async function cells( page: Page, rule: string ): Promise< string[] > {
	return ( await issueRow( page, rule ).locator( 'td' ).allInnerTexts() ).map( ( t ) => t.trim() );
}

test.describe( 'F4 the Issues tab', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( RESET );
	} );

	test.afterAll( () => {
		wpCli( RESET );
		accessibilityLab( 'off' );
	} );

	test( 'lists the lab, ignores image-alt everywhere and brings it back', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', SCREEN );
		await expect( page.getByText( 'No results yet.' ) ).toBeVisible();
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 240_000 } ).toBe( 'finished' );
		// The screen reloads itself when the scan ends.
		await expect( page.locator( 'table[data-kind="issue"]' ) ).toBeVisible( { timeout: 30_000 } );
		await page.waitForLoadState( 'load' );

		const order = await page.locator( 'table[data-kind="issue"] tbody tr' ).evaluateAll( ( rows ) => rows.map( ( r ) => r.getAttribute( 'data-rule' ) ) );
		expect( order.indexOf( 'image-alt' ) ).toBeGreaterThanOrEqual( 0 );
		expect( order.indexOf( 'image-alt' ) ).toBeLessThan( order.indexOf( 'color-contrast' ) );
		expect( ( await cells( page, 'image-alt' ) ).slice( 3 ) ).toEqual( [ '2', '302' ] );
		expect( ( await cells( page, 'color-contrast' ) ).slice( 1 ) ).toEqual( [ 'Serious', '1.4.3', '1', '1' ] );
		for ( const rule of order.filter( ( r ) => WRITTEN.includes( r as string ) ) ) {
			await expect( issueRow( page, rule as string ).locator( '.perfa11y-cause' ) ).not.toBeEmpty();
			await expect( issueRow( page, rule as string ).locator( '.perfa11y-fix' ) ).not.toBeEmpty();
		}
		await expect( page.getByRole( 'heading', { name: 'Needs a person to check' } ) ).toBeVisible();
		await expect( page.locator( 'table[data-kind="review"] tr[data-rule="color-contrast"]' ) ).toHaveCount( 1 );

		await issueRow( page, 'image-alt' ).getByRole( 'button', { name: 'Ignore everywhere' } ).click();
		await expect( issueRow( page, 'image-alt' ) ).toHaveCount( 0 );
		await page.getByRole( 'link', { name: 'Ignored (1)' } ).click();
		await issueRow( page, 'image-alt' ).getByRole( 'button', { name: 'Stop ignoring' } ).click();
		await expect( page.getByText( 'Nothing is ignored.' ) ).toBeVisible();

		await admin.visitAdminPage( 'tools.php', SCREEN );
		expect( ( await cells( page, 'image-alt' ) ).slice( 3 ) ).toEqual( [ '2', '302' ] );
		await expect( page.getByRole( 'link', { name: /^Ignored \(/ } ) ).toHaveCount( 0 );
	} );
} );
