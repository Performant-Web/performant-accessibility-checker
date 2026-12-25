<?php
/**
 * Fixes: no-target, no-redundant-title and no-positive-tabindex on the content (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use WP_HTML_Tag_Processor;

/**
 * Changes only the HTML sent; nothing is written to the database. One pass however many are on.
 */
final class ContentFixes {

	public const SLUGS = array( 'no-target', 'no-redundant-title', 'no-positive-tabindex' );

	/**
	 * Add the one the_content filter the first time any of the three is on.
	 *
	 * @param string $slug Fix slug (any of SLUGS; the filter reads which are on).
	 */
	public static function hook( string $slug ): void {
		unset( $slug );
		if ( false === has_filter( 'the_content', array( self::class, 'filter' ) ) ) {
			// After core's do_blocks (9), wpautop (10), do_shortcode (11) and wp_filter_content_tags (12).
			add_filter( 'the_content', array( self::class, 'filter' ), 20 );
		}
	}

	/**
	 * The the_content filter: applies the content fixes that are on now.
	 *
	 * @param mixed $content The content.
	 * @return mixed
	 */
	public static function filter( $content ) {
		if ( ! is_string( $content ) || '' === $content ) {
			return $content;
		}
		$on = array_values( array_intersect( self::SLUGS, Registry::enabled() ) );
		return $on ? self::apply( $content, $on ) : $content;
	}

	/**
	 * The HTML with the given fixes applied; the original string when nothing changes.
	 *
	 * @param string   $html  HTML.
	 * @param string[] $slugs Fix slugs to apply.
	 */
	public static function apply( string $html, array $slugs ): string {
		$changes = self::changes( $html, $slugs );
		return $changes['changed'] ? $changes['html'] : $html;
	}

	/**
	 * Apply the fixes and list every tag changed, before and after, in order.
	 *
	 * @param string   $html  HTML.
	 * @param string[] $slugs Fix slugs to apply.
	 * @return array{html:string,changed:list<array{before:string,after:string}>}
	 */
	public static function changes( string $html, array $slugs ): array {
		$tags    = new WP_HTML_Tag_Processor( $html );
		$changed = array();
		while ( $tags->next_token() ) {
			if ( '#tag' !== $tags->get_token_type() || $tags->is_tag_closer() ) {
				continue;
			}
			$todo = self::todo( $tags, $slugs );
			if ( ! $todo ) {
				continue;
			}
			$before = self::opening_tag( $tags );
			foreach ( $todo as $name => $value ) {
				if ( null === $value ) {
					$tags->remove_attribute( $name );
				} else {
					$tags->set_attribute( $name, $value );
				}
			}
			$changed[] = array(
				'before' => $before,
				'after'  => self::opening_tag( $tags ),
			);
		}
		return array(
			'html'    => $changed ? $tags->get_updated_html() : $html,
			'changed' => $changed,
		);
	}

	/**
	 * The attribute changes for the tag the processor is on: name => new value, null to remove.
	 *
	 * @param WP_HTML_Tag_Processor $tags  Processor on an opening tag.
	 * @param string[]              $slugs Fix slugs to apply.
	 * @return array<string,?string>
	 */
	private static function todo( WP_HTML_Tag_Processor $tags, array $slugs ): array {
		$todo = array();
		$name = $tags->get_tag();
		if ( 'A' === $name && in_array( 'no-target', $slugs, true ) ) {
			$target = $tags->get_attribute( 'target' );
			if ( null !== $target && ( true === $target || '_self' !== strtolower( trim( (string) $target ) ) ) ) {
				$todo['target'] = null;
			}
		}
		if ( ( 'A' === $name || 'IMG' === $name ) && in_array( 'no-redundant-title', $slugs, true ) && self::redundant_title( $tags ) ) {
			$todo['title'] = null;
		}
		if ( in_array( 'no-positive-tabindex', $slugs, true ) ) {
			$index = $tags->get_attribute( 'tabindex' );
			$index = is_string( $index ) ? trim( $index ) : '';
			if ( ctype_digit( $index ) && (int) $index > 0 ) {
				$todo['tabindex'] = '0';
			}
		}
		return $todo;
	}

	/**
	 * Whether the A or IMG's title repeats its text or alt.
	 *
	 * @param WP_HTML_Tag_Processor $tags Processor on an A or IMG opening tag.
	 */
	private static function redundant_title( WP_HTML_Tag_Processor $tags ): bool {
		$title = $tags->get_attribute( 'title' );
		if ( ! is_string( $title ) ) {
			return false;
		}
		$other = 'IMG' === $tags->get_tag() ? $tags->get_attribute( 'alt' ) : self::link_text( $tags );
		$title = self::normal( $title );
		return '' !== $title && is_string( $other ) && self::normal( $other ) === $title;
	}

	/**
	 * The link's text up to its closing tag, leaving the processor on the A.
	 *
	 * @param WP_HTML_Tag_Processor $tags Processor on an A opening tag.
	 */
	private static function link_text( WP_HTML_Tag_Processor $tags ): string {
		if ( ! $tags->set_bookmark( 'perfa11y_link' ) ) {
			return '';
		}
		$text = '';
		while ( $tags->next_token() ) {
			$type = $tags->get_token_type();
			if ( '#text' === $type ) {
				$text .= $tags->get_modifiable_text();
			} elseif ( '#tag' === $type && 'A' === $tags->get_tag() ) {
				break;
			}
		}
		$tags->seek( 'perfa11y_link' );
		$tags->release_bookmark( 'perfa11y_link' );
		return $text;
	}

	/**
	 * Whitespace collapsed, trimmed, lower case.
	 *
	 * @param string $text Decoded text.
	 */
	private static function normal( string $text ): string {
		return mb_strtolower( trim( (string) preg_replace( '/\s+/u', ' ', $text ) ) );
	}

	/**
	 * The opening tag's markup as it stands, edits included.
	 *
	 * @param WP_HTML_Tag_Processor $tags Processor on an opening tag.
	 */
	private static function opening_tag( WP_HTML_Tag_Processor $tags ): string {
		$name = strtolower( (string) $tags->get_tag() );
		$out  = '<' . $name;
		foreach ( (array) $tags->get_attribute_names_with_prefix( '' ) as $attr ) {
			$value = $tags->get_attribute( $attr );
			if ( null === $value ) {
				continue; // Removed by this pass.
			}
			$out .= true === $value ? ' ' . $attr : ' ' . $attr . '="' . esc_attr( (string) $value ) . '"';
		}
		return $out . '>';
	}
}
