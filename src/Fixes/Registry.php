<?php
/**
 * Which fixes exist, which are on, and their hooks (SPEC F6, F8).
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker\Fixes;

use InvalidArgumentException;

/**
 * Keeps the list of switched-on fixes in one autoloaded option.
 */
final class Registry {

	public const OPTION = 'perfa11y_fixes';

	/**
	 * Every fix there is: slug => class with a static hook( $slug ); one class may serve several slugs.
	 */
	public const FIXES = array(
		'alt-from-library'     => AltFromLibrary::class,
		'no-target'            => ContentFixes::class,
		'no-redundant-title'   => ContentFixes::class,
		'no-positive-tabindex' => ContentFixes::class,
		'search-label'         => Labels::class,
		'comment-labels'       => Labels::class,
		'read-more-title'      => ReadMore::class,
		'lang-dir'             => PageFixes::class,
		'scalable-viewport'    => PageFixes::class,
	);

	/**
	 * Hook each fix that is on; with none on, hook nothing.
	 */
	public static function boot(): void {
		foreach ( self::enabled() as $slug ) {
			call_user_func( array( self::FIXES[ $slug ], 'hook' ), $slug );
		}
	}

	/**
	 * Slugs of the fixes that are on. Reads the options WordPress already loaded, so it never queries.
	 *
	 * @return string[]
	 */
	public static function enabled(): array {
		$all = wp_load_alloptions();
		if ( ! isset( $all[ self::OPTION ] ) ) {
			return array();
		}
		$value = maybe_unserialize( $all[ self::OPTION ] );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$slugs = array();
		foreach ( $value as $slug ) {
			if ( is_string( $slug ) && isset( self::FIXES[ $slug ] ) && ! in_array( $slug, $slugs, true ) ) {
				$slugs[] = $slug;
			}
		}
		return $slugs;
	}

	/**
	 * Whether a fix is on.
	 *
	 * @param string $slug Fix slug.
	 */
	public static function is_on( string $slug ): bool {
		return in_array( $slug, self::enabled(), true );
	}

	/**
	 * Switch a fix on or off.
	 *
	 * @param string $slug Fix slug.
	 * @param bool   $on   Whether it should be on.
	 * @throws InvalidArgumentException For an unknown slug.
	 */
	public static function set( string $slug, bool $on ): void {
		if ( ! isset( self::FIXES[ $slug ] ) ) {
			throw new InvalidArgumentException( 'Unknown fix: ' . esc_html( $slug ) );
		}
		$list = array_values( array_diff( self::enabled(), array( $slug ) ) );
		if ( $on ) {
			$list[] = $slug;
		}
		update_option( self::OPTION, $list, true );
	}
}
