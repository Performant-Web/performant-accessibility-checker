<?php
/**
 * Fixes on the whole page: lang and dir on html, a scalable viewport (SPEC F13).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use WP_HTML_Tag_Processor;

/**
 * Edits the head of the page through core's template output buffer (WordPress 6.9+).
 */
final class PageFixes {

	public const LANG_DIR = 'lang-dir';
	public const VIEWPORT = 'scalable-viewport';

	/**
	 * Slugs that are on for this request.
	 *
	 * @var string[]
	 */
	private static array $slugs = array();

	/**
	 * Whether core can run our callback: the function that starts its buffer exists.
	 * Filterable so a test can simulate an older WordPress.
	 */
	public static function available(): bool {
		$has = function_exists( 'wp_start_template_enhancement_output_buffer' );
		return (bool) apply_filters( 'perfa11y_page_fixes_available', $has );
	}

	/**
	 * Hook the output filter for a slug; with none on, nothing is hooked.
	 *
	 * @param string $slug Fix slug.
	 */
	public static function hook( string $slug = '' ): void {
		if ( ! in_array( $slug, array( self::LANG_DIR, self::VIEWPORT ), true ) || ! self::available() ) {
			return;
		}
		if ( ! in_array( $slug, self::$slugs, true ) ) {
			self::$slugs[] = $slug;
		}
		if ( ! has_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'filter' ) ) ) {
			add_filter( 'wp_template_enhancement_output_buffer', array( self::class, 'filter' ), 20 );
		}
	}

	/**
	 * The buffer filter.
	 *
	 * @param mixed $html The template output.
	 * @return mixed
	 */
	public static function filter( $html ) {
		if ( ! is_string( $html ) ) {
			return $html;
		}
		return self::apply( $html, self::$slugs )['html'];
	}

	/**
	 * Apply the fixes to a document; reads tags only up to the body.
	 *
	 * @param string   $html  The document.
	 * @param string[] $slugs Fixes to apply.
	 * @return array{html:string,changed:list<array{before:string,after:string}>}
	 */
	public static function apply( string $html, array $slugs ): array {
		$tags    = new WP_HTML_Tag_Processor( $html );
		$changed = array(); // Tag before and after, for each edit.
		$first   = true;
		while ( $tags->next_tag() ) {
			$name = $tags->get_tag();
			if ( 'BODY' === $name ) {
				break;
			}
			if ( $first ) {
				$first = false;
				if ( 'HTML' === $name && in_array( self::LANG_DIR, $slugs, true ) ) {
					self::fix_html( $tags, $changed );
				}
			}
			if ( 'META' === $name && in_array( self::VIEWPORT, $slugs, true ) ) {
				self::fix_viewport( $tags, $changed );
			}
		}
		return array(
			'html'    => $changed ? $tags->get_updated_html() : $html,
			'changed' => $changed,
		);
	}

	/**
	 * Set lang and dir on the html tag when missing.
	 *
	 * @param WP_HTML_Tag_Processor                   $tags    Processor on the html tag.
	 * @param list<array{before:string,after:string}> $changed Change list.
	 */
	private static function fix_html( WP_HTML_Tag_Processor $tags, array &$changed ): void {
		$before = self::open_tag( $tags );
		$lang   = $tags->get_attribute( 'lang' );
		$dir    = $tags->get_attribute( 'dir' );
		$set    = array();
		if ( ! is_string( $lang ) || '' === trim( $lang ) ) {
			$set['lang'] = get_bloginfo( 'language' );
		}
		if ( null === $dir && is_rtl() ) {
			$set['dir'] = 'rtl';
		}
		foreach ( $set as $name => $value ) {
			$tags->set_attribute( $name, $value );
		}
		if ( $set ) {
			$changed[] = array(
				'before' => $before,
				'after'  => self::open_tag( $tags, $set ),
			);
		}
	}

	/**
	 * Drop the entries of a viewport meta that stop zooming.
	 *
	 * @param WP_HTML_Tag_Processor                   $tags    Processor on a meta tag.
	 * @param list<array{before:string,after:string}> $changed Change list.
	 */
	private static function fix_viewport( WP_HTML_Tag_Processor $tags, array &$changed ): void {
		$name    = $tags->get_attribute( 'name' );
		$content = $tags->get_attribute( 'content' );
		if ( ! is_string( $name ) || 'viewport' !== strtolower( trim( $name ) ) || ! is_string( $content ) ) {
			return;
		}
		$keep = array();
		$drop = false;
		foreach ( explode( ',', $content ) as $entry ) {
			$entry = trim( $entry );
			if ( '' === $entry ) {
				continue;
			}
			$parts = array_map( 'trim', explode( '=', $entry, 2 ) );
			$key   = strtolower( $parts[0] );
			$value = strtolower( $parts[1] ?? '' );
			if ( ( 'user-scalable' === $key && in_array( $value, array( 'no', '0' ), true ) )
				|| ( 'maximum-scale' === $key && is_numeric( $value ) && (float) $value < 5 ) ) {
				$drop = true;
				continue;
			}
			$keep[] = $entry;
		}
		if ( ! $drop ) {
			return;
		}
		$before = self::open_tag( $tags );
		$set    = array( 'content' => implode( ', ', $keep ) );
		$tags->set_attribute( 'content', $set['content'] );
		$changed[] = array(
			'before' => $before,
			'after'  => self::open_tag( $tags, $set ),
		);
	}

	/**
	 * The current start tag as it would be written now. The attributes just set are passed in:
	 * before WordPress 6.9 the processor does not list an attribute that is still queued to be added.
	 *
	 * @param WP_HTML_Tag_Processor $tags Processor.
	 * @param array<string,string>  $set  Attributes set on this tag and not yet written, new ones first.
	 */
	private static function open_tag( WP_HTML_Tag_Processor $tags, array $set = array() ): string {
		$name  = strtolower( (string) $tags->get_tag() );
		$out   = '<' . $name;
		$have  = (array) $tags->get_attribute_names_with_prefix( '' );
		$names = array_merge( array_diff( array_keys( $set ), $have ), $have );
		foreach ( $names as $attr ) {
			$value = $set[ $attr ] ?? $tags->get_attribute( $attr );
			$out  .= true === $value ? ' ' . $attr : ' ' . $attr . '="' . esc_attr( (string) $value ) . '"';
		}
		return $out . '>';
	}
}
