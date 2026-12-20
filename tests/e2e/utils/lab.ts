import { testsCli, wpCli } from './debug-log';

// The accessibility lab (SPEC §12, tests/e2e/fixtures/a11y-lab.php).
const LAB_META = '_e2e_a11y_lab';
const LAB_FILE = 'wp-content/mu-plugins/perfa11y-a11y-lab.php';

/**
 * `on` copies the lab into the tests site's mu-plugins and runs WP-CLI once, so its `init` creates the
 * eight pages before the spec asks for them. `off` removes the file first (otherwise WP-CLI's own `init`
 * would make the pages again), then deletes every post carrying the lab's meta.
 */
export function accessibilityLab( action: 'on' | 'off' ): void {
	if ( action === 'on' ) {
		testsCli(
			`mkdir -p wp-content/mu-plugins && cp wp-content/plugins/performant-accessibility-checker/tests/e2e/fixtures/a11y-lab.php ${ LAB_FILE }`
		);
		wpCli( 'eval "echo 1;"' );
		return;
	}
	testsCli( `rm -f ${ LAB_FILE }` );
	wpCli( `post delete $(wp post list --post_type=any --post_status=any --meta_key=${ LAB_META } --format=ids) --force` );
}

/** The lab pages' addresses, keyed by slug, as WordPress gives them. */
export function labPages(): Record< string, string > {
	const pages: { post_name: string; url: string }[] = JSON.parse(
		wpCli( `post list --post_type=page --post_status=publish --meta_key=${ LAB_META } --fields=post_name,url --format=json` ) || '[]'
	);
	return Object.fromEntries( pages.map( ( page ) => [ page.post_name, page.url ] ) );
}

/** How many posts carry the lab's meta, whatever their type or status. */
export function labPostCount(): number {
	const ids = wpCli( `post list --post_type=any --post_status=any --meta_key=${ LAB_META } --format=ids` ).trim();
	return ids ? ids.split( /\s+/ ).length : 0;
}
