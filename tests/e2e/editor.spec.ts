import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';
import { accessibilityLab } from './utils/lab';

// F9 the classic editor's box: the last scan, Open in Accessibility Checker, Changed since scan, Scan this page.
const MU = 'wp-content/mu-plugins/perfa11y-classic-editor.php';
const RESET = 'eval \'global $wpdb; $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_pages" ); $wpdb->query( "DELETE FROM {$wpdb->prefix}perfa11y_findings" ); delete_option( "perfa11y_state" );\'';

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
		await page.goto( `/wp-admin/post.php?post=${ id }&action=edit` );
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
