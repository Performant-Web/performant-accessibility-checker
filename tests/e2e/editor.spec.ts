import type { Page } from '@playwright/test';
import { test, expect, Editor } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// F9 the classic editor's box: the last scan, Open in Accessibility Checker, Changed since scan, Scan this page.
const MU = 'wp-content/mu-plugins/perfa11y-classic-editor.php';
const RESET = 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'';

// The Pages tab reloads itself when the scan ends, which can interrupt the next navigation: try again until it lands.
async function gotoEditor( page: Page, id: string ): Promise< void > {
	await expect( async () => {
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
	} ).toPass( { timeout: 30_000 } );
}

test.describe( 'F9 the classic editor box', () => {
	test.describe.configure( { timeout: 300_000 } );

	test.beforeAll( () => {
		accessibilityLab( 'on' );
		testsCli( `mkdir -p wp-content/mu-plugins && printf '<?php add_filter( "use_block_editor_for_post", "__return_false" );' > ${ MU }` );
		wpCli( 'plugin activate performant-accessibility-checker' );
		wpCli( RESET );
	} );

	test.afterAll( () => {
		wpCli( RESET );
		testsCli( `rm -f ${ MU }` );
		accessibilityLab( 'off' );
	} );

	test( 'shows the last scan, notices a change and scans again', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker&tab=pages' );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 240_000 } ).toBe( 'finished' );

		const id = wpCli( 'post list --post_type=page --name=lab-six --meta_key=_e2e_a11y_lab --field=ID' ).trim();
		await gotoEditor( page, id );
		const box = page.locator( '#perfa11y-editor' );
		await expect( box.getByRole( 'link', { name: 'Open in Accessibility Checker' } ) ).toBeVisible();
		await expect( box.locator( 'ul' ).first().locator( 'li' ).first() ).toContainText( 'element' );
		await expect( box ).not.toContainText( 'Changed since scan' );

		await box.getByRole( 'link', { name: 'Open in Accessibility Checker' } ).click();
		await expect( page ).toHaveURL( /view=page/ );

		wpCli( `eval 'sleep( 1 ); wp_update_post( array( "ID" => ${ id }, "post_excerpt" => "edited" ) );'` );
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
		await expect( box ).toContainText( 'Changed since scan' );

		await box.getByRole( 'button', { name: 'Scan this page' } ).click();
		await expect( box ).not.toContainText( 'Changed since scan', { timeout: 60_000 } );
		await expect( box.getByRole( 'button', { name: 'Scan this page' } ) ).toBeEnabled();
	} );
} );

// F9 the block editor's panel: nothing is requested until it opens; "Changed since scan" after a save.
test.describe( 'F9 the block editor panel', () => {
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

	// Opens the post with the welcome guide and the starter-pattern dialog switched off.
	async function openPost( page: Page, editor: Editor, id: string, beforeReload = () => {} ): Promise< void > {
		wpCli( 'user meta delete 1 wp_persisted_preferences' );
		await gotoEditor( page, id );
		await editor.setPreferences( 'core/edit-post', { welcomeGuide: false } );
		await editor.setPreferences( 'core', { enableChoosePatternModal: false, fullscreenMode: false, openPanels: [ 'post-status' ] } );
		beforeReload();
		await page.reload();
		await editor.openDocumentSettingsSidebar();
	}

	async function openPanel( page: Page ): Promise< void > {
		const toggle = page.getByRole( 'button', { name: 'Accessibility Checker', exact: true } );
		await expect( toggle ).toBeVisible();
		if ( ( await toggle.getAttribute( 'aria-expanded' ) ) !== 'true' ) {
			await toggle.click();
		}
	}

	test( 'opens on demand, lists the issues, notices a change and scans again', async ( { admin, editor, page } ) => {
		await admin.visitAdminPage( 'tools.php', 'page=performant-accessibility-checker&tab=pages' );
		await page.getByRole( 'button', { name: 'Scan site' } ).click();
		await expect.poll( () => JSON.parse( wpCli( 'option get perfa11y_state' ) ).phase, { timeout: 240_000 } ).toBe( 'finished' );

		const id = wpCli( 'post list --post_type=page --name=lab-six --meta_key=_e2e_a11y_lab --field=ID' ).trim();
		const requests: string[] = [];
		page.on( 'request', ( r ) => {
			if ( decodeURIComponent( r.url() ).includes( '/performant-a11y/v1/editor/' ) ) {
				requests.push( r.url() );
			}
		} );
		// Only the load with the panel closed counts: the first one may still have it open from an earlier run.
		await openPost( page, editor, id, () => ( requests.length = 0 ) );
		await expect( page.getByRole( 'button', { name: 'Accessibility Checker', exact: true } ) ).toBeVisible();
		expect( requests ).toHaveLength( 0 );

		await openPanel( page );
		const link = page.getByRole( 'link', { name: 'Open in Accessibility Checker' } );
		await expect( link ).toBeVisible();
		expect( requests ).toHaveLength( 1 );
		const panel = link.locator( 'xpath=ancestor::div[contains(@class,"components-panel__body")][1]' );
		await expect( panel.locator( 'ul' ).first().locator( 'li' ) ).toHaveCount( 6 ); // lab-six: six checks fail (tests/e2e/fixtures/a11y-lab.php).
		await expect( panel.locator( 'ul' ).first().locator( 'li' ).first() ).toContainText( /\(.+, \d+ elements?\)/ );
		await expect( page.getByText( 'Changed since scan' ) ).toHaveCount( 0 );
		expect( await link.getAttribute( 'href' ) ).toMatch( /view=page/ );

		// A real save through the editor: the panel reloads once saving ends (WordPress 7 calls the button "Save").
		await page.evaluate( () => ( window as any ).wp.data.dispatch( 'core/editor' ).editPost( { excerpt: 'edited' } ) );
		await page.getByRole( 'region', { name: 'Editor top bar' } ).getByRole( 'button', { name: /^(Save|Update)$/ } ).click();
		await expect( page.getByText( 'Changed since scan' ) ).toBeVisible( { timeout: 30_000 } );

		await page.getByRole( 'button', { name: 'Scan this page' } ).click();
		await expect( page.getByText( 'Changed since scan' ) ).toHaveCount( 0, { timeout: 60_000 } );

		await link.click();
		await expect( page ).toHaveURL( /view=page/ );
	} );

	test( 'a draft asks to be published and offers no scan', async ( { editor, page } ) => {
		const id = wpCli( 'post create --post_type=page --post_status=draft --post_title="Draft for F9" --porcelain' ).trim();
		try {
			await openPost( page, editor, id );
			await openPanel( page );
			await expect( page.getByText( 'Publish this post to scan it.' ) ).toBeVisible();
			await expect( page.getByRole( 'button', { name: 'Scan this page' } ) ).toHaveCount( 0 );
		} finally {
			wpCli( `post delete ${ id } --force` );
		}
	} );
} );
