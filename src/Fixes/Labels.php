<?php
/**
 * Fixes: search-label and comment-labels (SPEC F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use WP_HTML_Tag_Processor;

/**
 * Adds an aria-label to the unlabelled fields of the forms core builds. Changes only the HTML sent.
 */
final class Labels {

	/**
	 * Comment form field key => tag name.
	 */
	private const COMMENT_TAGS = array(
		'comment' => 'TEXTAREA',
		'author'  => 'INPUT',
		'email'   => 'INPUT',
		'url'     => 'INPUT',
	);

	/**
	 * Hook the filter of the fix.
	 *
	 * @param string $slug Fix slug.
	 */
	public static function hook( string $slug ): void {
		if ( 'search-label' === $slug ) {
			add_filter( 'get_search_form', array( self::class, 'search' ), 20 );
		} else {
			add_filter( 'comment_form_fields', array( self::class, 'comments' ), 20 );
		}
	}

	/**
	 * The get_search_form filter.
	 *
	 * @param mixed $html The search form.
	 * @return mixed
	 */
	public static function search( $html ) {
		return is_string( $html ) ? self::search_changes( $html )['html'] : $html;
	}

	/**
	 * The comment_form_fields filter.
	 *
	 * @param mixed $fields Field key => markup.
	 * @return mixed
	 */
	public static function comments( $fields ) {
		return is_array( $fields ) ? self::comment_changes( $fields )['fields'] : $fields;
	}

	/**
	 * Label every unlabelled search input.
	 *
	 * @param string $html Form markup.
	 * @return array{html:string,count:int}
	 */
	public static function search_changes( string $html ): array {
		return self::label( $html, 'INPUT', __( 'Search', 'performant-accessibility-checker' ), true );
	}

	/**
	 * Label the unlabelled comment, author, email and url fields; other keys are left alone.
	 *
	 * @param array<mixed> $fields Field key => markup.
	 * @return array{fields:array<mixed>,count:int}
	 */
	public static function comment_changes( array $fields ): array {
		$texts = array(
			'comment' => __( 'Comment', 'performant-accessibility-checker' ),
			'author'  => __( 'Name', 'performant-accessibility-checker' ),
			'email'   => __( 'Email', 'performant-accessibility-checker' ),
			'url'     => __( 'Website', 'performant-accessibility-checker' ),
		);
		$count = 0;
		foreach ( self::COMMENT_TAGS as $key => $tag ) {
			if ( isset( $fields[ $key ] ) && is_string( $fields[ $key ] ) ) {
				$done           = self::label( $fields[ $key ], $tag, $texts[ $key ], false );
				$fields[ $key ] = $done['html'];
				$count         += $done['count'];
			}
		}
		return array(
			'fields' => $fields,
			'count'  => $count,
		);
	}

	/**
	 * Set aria-label on each tag of that name that has no label; the original string when none changes.
	 *
	 * @param string           $html        Markup.
	 * @param non-empty-string $tag         Upper-case tag name.
	 * @param string           $text        The aria-label.
	 * @param bool             $search_only Only inputs of type search.
	 * @return array{html:string,count:int}
	 */
	private static function label( string $html, string $tag, string $text, bool $search_only ): array {
		$fors = self::label_targets( $html );
		$tags = new WP_HTML_Tag_Processor( $html );
		$n    = 0;
		while ( $tags->next_tag( $tag ) ) {
			if ( $search_only && 'search' !== strtolower( trim( (string) $tags->get_attribute( 'type' ) ) ) ) {
				continue;
			}
			$id = $tags->get_attribute( 'id' );
			if ( null !== $tags->get_attribute( 'aria-label' ) || null !== $tags->get_attribute( 'aria-labelledby' )
				|| ( is_string( $id ) && '' !== $id && in_array( $id, $fors, true ) ) ) {
				continue;
			}
			$tags->set_attribute( 'aria-label', $text );
			++$n;
		}
		return array(
			'html'  => $n ? $tags->get_updated_html() : $html,
			'count' => $n,
		);
	}

	/**
	 * The for value of every label element.
	 *
	 * @param string $html Markup.
	 * @return string[]
	 */
	private static function label_targets( string $html ): array {
		$tags = new WP_HTML_Tag_Processor( $html );
		$fors = array();
		while ( $tags->next_tag( 'LABEL' ) ) {
			$for = $tags->get_attribute( 'for' );
			if ( is_string( $for ) && '' !== $for ) {
				$fors[] = $for;
			}
		}
		return $fors;
	}
}
