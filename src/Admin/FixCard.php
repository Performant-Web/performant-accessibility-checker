<?php
/**
 * One fix's card on the Fixes tab: name, state, Preview, and the preview panel with its switch (SPEC F6, F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Admin;

use Performant\AccessibilityChecker\Fixes\AltFromLibrary;
use Performant\AccessibilityChecker\Fixes\ContentFixes;
use Performant\AccessibilityChecker\Fixes\PageFixes;
use Performant\AccessibilityChecker\Fixes\Preview;
use Performant\AccessibilityChecker\Fixes\Registry;

/**
 * Rendering only.
 */
final class FixCard {

	public const FIRST = 'alt-from-library';

	/**
	 * Print one card.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $open Whether its preview panel is open.
	 */
	public static function render( string $slug, bool $open ): void {
		$on = Registry::is_on( $slug );
		echo '<div class="perfa11y-fix" data-fix="' . esc_attr( $slug ) . '"><h2>' . esc_html( self::name( $slug ) ) . '</h2>';
		echo '<p class="perfa11y-alt-intro">' . esc_html( self::about( $slug ) . ' ' . __( 'Your posts are not changed, and switching the fix off undoes it at once.', 'performant-accessibility-checker' ) ) . '</p>';
		if ( $on ) {
			echo '<p><strong>' . esc_html__( 'This fix is on.', 'performant-accessibility-checker' ) . '</strong> ';
			echo self::button( $slug, false ); // phpcs:ignore WordPress.Security.EscapeOutput -- Built with esc_attr and esc_html.
			echo '</p><p>' . esc_html__( 'If the site uses a page cache, clear it to see the change.', 'performant-accessibility-checker' ) . '</p>';
		}
		if ( self::needs_69( $slug ) ) {
			echo '<p>' . esc_html__( 'Needs WordPress 6.9.', 'performant-accessibility-checker' ) . '</p>';
		} elseif ( $open ) {
			self::panel( $slug, $on );
		} else {
			$url = add_query_arg(
				array(
					'page'    => Screen::SLUG,
					'tab'     => 'fixes',
					'preview' => $slug,
				),
				admin_url( 'tools.php' )
			);
			echo '<p><a class="button button-primary" href="' . esc_url( $url ) . '">' . esc_html__( 'Preview', 'performant-accessibility-checker' ) . '</a></p>';
		}
		echo '</div>';
	}

	/**
	 * A switch button with its error line.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $to   The state it switches to.
	 */
	private static function button( string $slug, bool $to ): string {
		$class = $to ? 'button button-primary' : 'button';
		$label = $to ? __( 'Switch on', 'performant-accessibility-checker' ) : __( 'Switch off', 'performant-accessibility-checker' );
		return '<button type="button" class="' . $class . '" data-perfa11y="fix-switch" data-fix="' . esc_attr( $slug ) . '" data-on="' . ( $to ? '1' : '0' ) . '">' . esc_html( $label ) . '</button> '
			. '<span class="perfa11y-fix-error" data-perfa11y="fix-error" role="alert"></span>';
	}

	/**
	 * The fix's name.
	 *
	 * @param string $slug Fix slug.
	 */
	private static function name( string $slug ): string {
		$names = array(
			'alt-from-library'     => __( 'Fill in missing alt text from the media library', 'performant-accessibility-checker' ),
			'no-target'            => __( 'Open content links in the same tab', 'performant-accessibility-checker' ),
			'no-redundant-title'   => __( 'Remove titles that repeat the link text or alt text', 'performant-accessibility-checker' ),
			'no-positive-tabindex' => __( 'Remove positive tabindex values in content', 'performant-accessibility-checker' ),
			'search-label'         => __( 'Label the search field', 'performant-accessibility-checker' ),
			'comment-labels'       => __( "Label the comment form's fields", 'performant-accessibility-checker' ),
			'read-more-title'      => __( 'Name the post in "read more" links', 'performant-accessibility-checker' ),
			'lang-dir'             => __( "Add the page's language", 'performant-accessibility-checker' ),
			'scalable-viewport'    => __( 'Let visitors zoom the page', 'performant-accessibility-checker' ),
		);
		return $names[ $slug ] ?? $slug;
	}

	/**
	 * Whether a page-wide fix is listed but this WordPress cannot run it (before 6.9).
	 *
	 * @param string $slug Fix slug.
	 */
	private static function needs_69( string $slug ): bool {
		return PageFixes::class === Registry::FIXES[ $slug ] && ! PageFixes::available();
	}

	/**
	 * One sentence on what the fix changes.
	 *
	 * @param string $slug Fix slug.
	 */
	private static function about( string $slug ): string {
		$about = array(
			'alt-from-library'     => __( "WordPress copies an image's alt text into a post only when the image is inserted. An image inserted before its alt text was written stays without one. While this fix is on, an empty alt attribute is filled from the media library as the page is sent.", 'performant-accessibility-checker' ),
			'no-target'            => __( 'While this fix is on, a link in post content that opens a new window loses its target attribute as the page is sent.', 'performant-accessibility-checker' ),
			'no-redundant-title'   => __( 'While this fix is on, a title attribute that only repeats the link text or the alt text is left out as the page is sent.', 'performant-accessibility-checker' ),
			'no-positive-tabindex' => __( 'While this fix is on, a tabindex above zero in post content is left out as the page is sent, so the tab order follows the page.', 'performant-accessibility-checker' ),
			'search-label'         => __( "While this fix is on, the search form gets a label for its field if the theme's form has none.", 'performant-accessibility-checker' ),
			'comment-labels'       => __( "While this fix is on, the comment form's fields get a label each if the theme's form has none.", 'performant-accessibility-checker' ),
			'read-more-title'      => __( 'While this fix is on, a "read more" link says which post it belongs to.', 'performant-accessibility-checker' ),
			'lang-dir'             => __( "While this fix is on, a page whose theme leaves out the language gets the site's language (and right-to-left direction where the site's language needs it) as the page is sent.", 'performant-accessibility-checker' ),
			'scalable-viewport'    => __( 'While this fix is on, a viewport tag that stops visitors from zooming loses those settings as the page is sent.', 'performant-accessibility-checker' ),
		);
		return $about[ $slug ] ?? '';
	}

	/**
	 * The preview panel; Switch on is inside it, and only when there is something to change.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $on   Whether the fix is on.
	 */
	private static function panel( string $slug, bool $on ): void {
		echo '<div class="perfa11y-preview"><h3>' . esc_html__( 'Preview', 'performant-accessibility-checker' ) . '</h3>';
		if ( self::FIRST === $slug ) {
			self::alt_panel( $on );
			echo '</div>';
			return;
		}
		if ( PageFixes::class === Registry::FIXES[ $slug ] ) {
			self::page_panel( $slug, $on );
			echo '</div>';
			return;
		}
		$preview = Preview::for( $slug );
		$changes = (int) $preview['changes'];
		if ( 0 === $changes ) {
			echo '<p>' . esc_html( self::empty_text( $slug, (int) $preview['posts'] ) ) . '</p></div>';
			return;
		}
		if ( in_array( $slug, ContentFixes::SLUGS, true ) ) {
			/* translators: %d: number of posts. */
			$posts = sprintf( _n( '%d post read', '%d posts read', (int) $preview['posts'], 'performant-accessibility-checker' ), (int) $preview['posts'] );
			/* translators: %d: number of tags. */
			$tags = sprintf( _n( '%d tag would change', '%d tags would change', $changes, 'performant-accessibility-checker' ), $changes );
			echo '<p>' . esc_html( $posts . ', ' . $tags ) . '</p>';
		}
		self::examples( $preview['examples'] );
		if ( ! $on ) {
			echo '<p>' . self::button( $slug, true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Built with esc_attr and esc_html.
		}
		echo '</div>';
	}

	/**
	 * What the panel says when the fix would change nothing.
	 *
	 * @param string $slug  Fix slug.
	 * @param int    $posts Posts looked at.
	 */
	private static function empty_text( string $slug, int $posts ): string {
		switch ( $slug ) {
			case 'search-label':
				return __( "This site's search form already has a label.", 'performant-accessibility-checker' );
			case 'comment-labels':
				return $posts > 0
					? __( "The comment form's fields already have labels.", 'performant-accessibility-checker' )
					: __( 'No post accepts comments, so there is nothing to show.', 'performant-accessibility-checker' );
			case 'read-more-title':
				return $posts > 0
					? __( 'The "read more" link already names the post.', 'performant-accessibility-checker' )
					: __( 'No post has a "read more" link.', 'performant-accessibility-checker' );
			default:
				return __( 'None of the 100 most recently changed posts has a tag this fix would change.', 'performant-accessibility-checker' );
		}
	}

	/**
	 * The examples: post, before and after, each as text.
	 *
	 * @param array<int,array{post_id:int,title:string,before:string,after:string}> $examples The examples.
	 */
	private static function examples( array $examples ): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Post', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Before', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'After', 'performant-accessibility-checker' ) . '</th></tr></thead><tbody>';
		foreach ( $examples as $row ) {
			$title = '' === $row['title'] ? __( '(no title)', 'performant-accessibility-checker' ) : $row['title'];
			$link  = $row['post_id'] ? get_edit_post_link( $row['post_id'], 'raw' ) : '';
			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</td>';
			echo '<td><code>' . esc_html( $row['before'] ) . '</code></td><td><code>' . esc_html( $row['after'] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The panel of a page-wide fix: what the stored findings would change, with Switch on when there is something.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $on   Whether the fix is on.
	 */
	private static function page_panel( string $slug, bool $on ): void {
		$preview = Preview::for( $slug );
		$changes = (int) $preview['changes'];
		if ( 0 === $changes ) {
			echo '<p>' . esc_html( (string) ( $preview['message'] ?? __( 'None of the scanned pages has a tag this fix would change.', 'performant-accessibility-checker' ) ) ) . '</p>';
			return;
		}
		/* translators: %d: number of pages. */
		$line = sprintf( _n( '%d page would change', '%d pages would change', $changes, 'performant-accessibility-checker' ), $changes );
		echo '<p>' . esc_html( $line ) . '</p>';
		self::page_examples( $preview['examples'] );
		if ( ! $on ) {
			echo '<p>' . self::button( $slug, true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Built with esc_attr and esc_html.
		}
	}

	/**
	 * The examples of a page-wide fix: the page, linked to its findings, and before and after as text.
	 *
	 * @param array<int,array{page_id:int,url:string,title:string,before:string,after:string}> $examples The examples.
	 */
	private static function page_examples( array $examples ): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Before', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'After', 'performant-accessibility-checker' ) . '</th></tr></thead><tbody>';
		foreach ( $examples as $row ) {
			$link = add_query_arg(
				array(
					'page' => Screen::SLUG,
					'tab'  => 'pages',
					'view' => 'page',
					'id'   => $row['page_id'],
				),
				admin_url( 'tools.php' )
			);
			echo '<tr><td><a href="' . esc_url( $link ) . '">' . esc_html( $row['title'] ) . '</a></td>';
			echo '<td><code>' . esc_html( $row['before'] ) . '</code></td><td><code>' . esc_html( $row['after'] ) . '</code></td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * F6's panel body.
	 *
	 * @param bool $on Whether the fix is on.
	 */
	private static function alt_panel( bool $on ): void {
		$preview = AltFromLibrary::preview();
		if ( 0 === $preview['images'] ) {
			echo '<p>' . esc_html__( 'None of the 100 most recently changed posts has an image this fix would change.', 'performant-accessibility-checker' ) . '</p>';
			return;
		}
		/* translators: %d: number of posts. */
		$posts = sprintf( _n( '%d post read', '%d posts read', $preview['posts'], 'performant-accessibility-checker' ), $preview['posts'] );
		/* translators: %d: number of images. */
		$images = sprintf( _n( '%d image would change', '%d images would change', $preview['images'], 'performant-accessibility-checker' ), $preview['images'] );
		echo '<p>' . esc_html( $posts . ', ' . $images ) . '</p>';
		self::table( $preview['changes'] );
		if ( ! $on ) {
			echo '<p>' . self::button( self::FIRST, true ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- Built with esc_attr and esc_html.
		}
	}

	/**
	 * The alt-text changes as a table.
	 *
	 * @param array<int,array{post_id:int,title:string,attachment_id:int,thumbnail:string,alt:string}> $changes The changes.
	 */
	private static function table( array $changes ): void {
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Post', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Image', 'performant-accessibility-checker' ) . '</th><th>' . esc_html__( 'Alt text that would be added', 'performant-accessibility-checker' ) . '</th></tr></thead><tbody>';
		foreach ( $changes as $change ) {
			$title = '' === $change['title'] ? __( '(no title)', 'performant-accessibility-checker' ) : $change['title'];
			$link  = get_edit_post_link( $change['post_id'], 'raw' );
			echo '<tr><td>' . ( $link ? '<a href="' . esc_url( $link ) . '">' . esc_html( $title ) . '</a>' : esc_html( $title ) ) . '</td><td>';
			echo '' === $change['thumbnail'] ? '&mdash;' : '<img src="' . esc_url( $change['thumbnail'] ) . '" alt="" width="60">';
			echo '</td><td>' . esc_html( $change['alt'] ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
}
