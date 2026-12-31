<?php
/**
 * Test-only: the accessibility lab of SPEC §12. tests/ never ships (.distignore).
 *
 * `accessibilityLab( 'on' )` in tests/e2e/utils/lab.ts copies this file into the tests site's
 * mu-plugins as perfa11y-a11y-lab.php; `off` removes it and deletes the lab pages. It uses no plugin
 * code, so it loads with the plugin inactive too.
 *
 * - On `init` it creates the nine lab pages (published, post meta `_e2e_a11y_lab` = 1) when missing.
 *   The meta key carries no `perfa11y`, so the org leftover scan never takes a lab page for our data.
 * - On `template_redirect` (priority 1, before canonical redirects) a lab page is printed by the lab's
 *   own bare template, from the markup below (never `post_content`, so no filter changes it).
 * - It makes `lab-clean` the static front page through `pre_option_*` filters, writing no option, so
 *   removing the file restores the site's settings.
 * - It narrows a scan to the lab (`perfa11y_skip_url`) and sets `perfa11y_frame_timeout` to 2 s.
 *
 * Every image is the same 1×1 PNG `data:` URI: the lab makes no request at all (Must never 4).
 *
 * @package Performant\AccessibilityChecker
 */

const PERFA11Y_LAB_META = '_e2e_a11y_lab';
const PERFA11Y_LAB_PNG  = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

/**
 * The lab pages: slug => title.
 *
 * @return array<string,string>
 */
function perfa11y_lab_titles(): array {
	return array(
		'lab-clean'    => 'Lab clean',
		'lab-six'      => 'Lab six',
		'lab-review'   => 'Lab review',
		'lab-many'     => 'Lab many',
		'lab-nofooter' => 'Lab no footer',
		'lab-500'      => 'Lab 500',
		'lab-redirect' => 'Lab redirect',
		'lab-throw'    => 'Lab throw',
		'lab-narrow'   => 'Lab narrow',
	);
}

/**
 * The markup inside `<main>` after the `<h1>`, for one lab page.
 *
 * @param string $slug A lab page's slug.
 */
function perfa11y_lab_markup( string $slug ): string {
	$img   = '<img src="' . PERFA11Y_LAB_PNG . '" width="20" height="20">';
	$clean = '<p style="color:#000000;background:#ffffff">A paragraph of black text on white.</p>';
	switch ( $slug ) {
		case 'lab-six':
			return $img . $img
				. '<p><input type="text" name="lab-six-input"></p>'
				. '<p><a href="#lab-six"></a></p>'
				. '<p><button type="button"></button></p>'
				. '<p style="color:#999999;background:#ffffff">A paragraph in grey on white.</p>';
		case 'lab-review':
			return '<div style="background-image:url(' . PERFA11Y_LAB_PNG . ');background-size:cover;padding:1em">'
				. '<p style="color:#777777">A paragraph over a background image.</p></div>';
		case 'lab-narrow': // Grey only under 600 px: reported at 390, not at 1,280 (F11).
			return '<style>@media (max-width: 600px) { p { color: #999999 } }</style><p>A paragraph of black text on white.</p>';
		case 'lab-many':
			return str_repeat( $img, 300 );
		default:
			return $clean;
	}
}

/**
 * The lab pages that exist: slug => post id. One query per request.
 *
 * @param bool $refresh Read the database again.
 * @return array<string,int>
 */
function perfa11y_lab_pages( bool $refresh = false ): array {
	static $pages = null;
	if ( null === $pages || $refresh ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- test-only; WP_Query would read page_on_front, which the lab filters.
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.ID, p.post_name FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
				WHERE m.meta_key = %s AND p.post_type = 'page' AND p.post_status = 'publish'",
				PERFA11Y_LAB_META
			)
		);
		$pages = array();
		foreach ( (array) $rows as $row ) {
			$pages[ (string) $row->post_name ] = (int) $row->ID;
		}
	}
	return $pages;
}

/** Create the lab pages that are missing. */
function perfa11y_lab_create_pages(): void {
	$existing = perfa11y_lab_pages();
	$created  = false;
	foreach ( perfa11y_lab_titles() as $slug => $title ) {
		if ( isset( $existing[ $slug ] ) || get_page_by_path( $slug ) ) {
			continue;
		}
		wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $slug,
				'post_title'   => $title,
				'post_content' => '',
				'meta_input'   => array( PERFA11Y_LAB_META => 1 ),
			)
		);
		$created = true;
	}
	if ( $created ) {
		perfa11y_lab_pages( true );
	}
}
add_action( 'init', 'perfa11y_lab_create_pages' );

add_filter( 'pre_option_show_on_front', static fn() => isset( perfa11y_lab_pages()['lab-clean'] ) ? 'page' : false );
add_filter( 'pre_option_page_on_front', static fn() => perfa11y_lab_pages()['lab-clean'] ?? false );
add_filter( 'perfa11y_frame_timeout', static fn() => 2000 );

/**
 * Leave out of a scan every address that is not the home URL or a lab page.
 *
 * @param bool   $skip True to leave the address out.
 * @param string $url  The address.
 */
function perfa11y_lab_skip_url( $skip, $url ): bool {
	$keep = array( untrailingslashit( home_url( '/' ) ) );
	foreach ( perfa11y_lab_pages() as $id ) {
		$keep[] = untrailingslashit( (string) get_permalink( $id ) );
	}
	return (bool) $skip || ! in_array( untrailingslashit( (string) $url ), $keep, true );
}
add_filter( 'perfa11y_skip_url', 'perfa11y_lab_skip_url', 10, 2 );

/** The lab page this request is for, or ''. */
function perfa11y_lab_current_slug(): string {
	if ( ! is_page() ) {
		return '';
	}
	$id   = (int) get_queried_object_id();
	$slug = array_search( $id, perfa11y_lab_pages(), true );
	return is_string( $slug ) ? $slug : '';
}

/** Serve a lab page through the lab's own template, and end the request. */
function perfa11y_lab_template(): void {
	$slug = perfa11y_lab_current_slug();
	if ( '' === $slug ) {
		return;
	}
	if ( 'lab-redirect' === $slug ) {
		$query = isset( $_SERVER['QUERY_STRING'] ) ? (string) wp_unslash( $_SERVER['QUERY_STRING'] ) : ''; // phpcs:ignore WordPress.Security
		wp_safe_redirect( home_url( '/' ) . ( '' === $query ? '' : '?' . $query ), 302 );
		exit;
	}
	if ( 'lab-500' === $slug ) {
		status_header( 500 );
	}
	// Core starts its template output buffer just before a theme's template is included, which a lab
	// page never does; start it here so a lab page gets the page-wide fixes of SPEC F13 as a theme's does.
	if ( function_exists( 'wp_start_template_enhancement_output_buffer' ) ) {
		wp_start_template_enhancement_output_buffer();
	}
	perfa11y_lab_print( $slug );
	exit;
}
add_action( 'template_redirect', 'perfa11y_lab_template', 1 );

/**
 * Print one lab page.
 *
 * @param string $slug A lab page's slug.
 */
function perfa11y_lab_print( string $slug ): void {
	$title = perfa11y_lab_titles()[ $slug ];
	// The lab prints its own title; emoji detection could fetch images from another host.
	remove_action( 'wp_head', '_wp_render_title_tag', 1 );
	remove_action( 'wp_head', 'print_emoji_detection_script', 7 );
	add_action( 'wp_footer', static fn() => print( "<!-- a11y-lab footer -->\n" ), 999 );

	echo "<!DOCTYPE html>\n";
	echo 'lab-six' === $slug ? "<html>\n" : "<html lang=\"en\">\n";
	echo "<head>\n<meta charset=\"utf-8\">\n<title>" . esc_html( $title ) . "</title>\n";
	if ( 'lab-throw' === $slug ) {
		echo "<script>Object.defineProperty( window, 'axe', { configurable: false, get: function () { throw new Error( 'lab-throw: reading axe failed' ); }, set: function () {} } );</script>\n";
	}
	wp_head();
	echo "</head>\n<body>\n<main>\n<h1>" . esc_html( $title ) . "</h1>\n";
	echo perfa11y_lab_markup( $slug ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- the lab's own constant markup.
	echo "</main>\n";
	if ( 'lab-nofooter' !== $slug ) {
		wp_footer();
	}
	echo "</body>\n</html>\n";
}
