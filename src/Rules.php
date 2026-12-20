<?php
/**
 * The rules the bundled axe-core can report, read from data/rules.json.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

/**
 * Rule ids, axe-core's help text and links, and WCAG numbers (SPEC F4).
 */
final class Rules {

	/**
	 * The written list: rules with our own title, cause and fix (SPEC F4), in SPEC's order.
	 */
	const WRITTEN = array( 'image-alt', 'link-name', 'button-name', 'label', 'select-name', 'input-image-alt', 'color-contrast', 'link-in-text-block', 'html-has-lang', 'document-title', 'heading-order', 'empty-heading', 'page-has-heading-one', 'bypass', 'skip-link', 'region', 'landmark-one-main', 'list', 'listitem', 'duplicate-id-aria', 'frame-title', 'meta-viewport', 'target-size', 'aria-hidden-focus', 'image-redundant-alt', 'tabindex' );

	/**
	 * Rule id => address of our guide, every one on performantweb.com. Empty until each guide exists (SPEC F4, §15).
	 */
	const GUIDES = array();

	/**
	 * The parsed data file, read once per request. Null until first use.
	 *
	 * @var array{axe: string, rules: array<string, array<string, mixed>>}|null
	 */
	private static $data = null;

	/**
	 * Every rule id, sorted.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_map( 'strval', array_keys( self::data()['rules'] ) );
	}

	/**
	 * Whether axe-core can report this rule.
	 *
	 * @param string $id Rule id.
	 * @return bool
	 */
	public static function has( string $id ): bool {
		return isset( self::data()['rules'][ $id ] );
	}

	/**
	 * One rule's help, help_url and wcag list, or null for an unknown rule.
	 *
	 * @param string $id Rule id.
	 * @return array{help: string, help_url: string, wcag: string[]}|null
	 */
	public static function get( string $id ): ?array {
		if ( ! self::has( $id ) ) {
			return null;
		}
		$rule = self::data()['rules'][ $id ];
		return array(
			'help'     => (string) ( $rule['help'] ?? '' ),
			'help_url' => (string) ( $rule['helpUrl'] ?? '' ),
			'wcag'     => array_values( array_map( 'strval', (array) ( $rule['wcag'] ?? array() ) ) ),
		);
	}

	/**
	 * Our title for a written-list rule, else axe-core's help, else the id itself.
	 *
	 * @param string $id Rule id.
	 * @return string
	 */
	public static function title( string $id ): string {
		$copy = self::copy( $id );
		if ( null !== $copy ) {
			return $copy['title'];
		}
		$rule = self::get( $id );
		return ( null !== $rule && '' !== $rule['help'] ) ? $rule['help'] : $id;
	}

	/**
	 * What a visitor meets; null outside the written list.
	 *
	 * @param string $id Rule id.
	 * @return string|null
	 */
	public static function cause( string $id ): ?string {
		$copy = self::copy( $id );
		return null === $copy ? null : $copy['cause'];
	}

	/**
	 * Where in WordPress to fix it; null outside the written list.
	 *
	 * @param string $id Rule id.
	 * @return string|null
	 */
	public static function fix( string $id ): ?string {
		$copy = self::copy( $id );
		return null === $copy ? null : $copy['fix'];
	}

	/**
	 * The WCAG criteria joined with ", ", or "Best practice" when there are none.
	 *
	 * @param string $id Rule id.
	 * @return string
	 */
	public static function wcag_label( string $id ): string {
		$rule = self::get( $id );
		if ( null === $rule || array() === $rule['wcag'] ) {
			return __( 'Best practice', 'performant-accessibility-checker' );
		}
		return implode( ', ', $rule['wcag'] );
	}

	/**
	 * The links shown with a rule: our guide for the written list, axe-core's page for the rest.
	 *
	 * @param string $id Rule id.
	 * @return array<int, array{label: string, url: string}>
	 */
	public static function links( string $id ): array {
		if ( in_array( $id, self::WRITTEN, true ) ) {
			$guides = self::guides();
			return isset( $guides[ $id ] ) ? array( self::link( __( 'Learn more', 'performant-accessibility-checker' ), (string) $guides[ $id ] ) ) : array();
		}
		$rule = self::get( $id );
		if ( null === $rule || '' === $rule['help_url'] ) {
			return array();
		}
		return array( self::link( __( "axe-core's explanation", 'performant-accessibility-checker' ), $rule['help_url'] ) );
	}

	/**
	 * Axe-core's word for an impact number (SPEC F2): 4 Critical to 1 Minor, anything else a dash.
	 *
	 * @param int $impact Impact, 0 to 4.
	 * @return string
	 */
	public static function impact_label( int $impact ): string {
		switch ( $impact ) {
			case 4:
				return __( 'Critical', 'performant-accessibility-checker' );
			case 3:
				return __( 'Serious', 'performant-accessibility-checker' );
			case 2:
				return __( 'Moderate', 'performant-accessibility-checker' );
			case 1:
				return __( 'Minor', 'performant-accessibility-checker' );
			default:
				return '—';
		}
	}

	/**
	 * The axe-core version the data was built from; empty when the data is missing.
	 *
	 * @return string
	 */
	public static function axe_version(): string {
		return self::data()['axe'];
	}

	/**
	 * Our copy for a written-list rule that axe-core still has, else null.
	 *
	 * @param string $id Rule id.
	 * @return array{title: string, cause: string, fix: string}|null
	 */
	private static function copy( string $id ): ?array {
		if ( ! in_array( $id, self::WRITTEN, true ) || ! self::has( $id ) ) {
			return null;
		}
		return RulesCopy::all()[ $id ] ?? null;
	}

	/**
	 * The guide map, typed for any address added to it later.
	 *
	 * @return array<string, string>
	 */
	private static function guides(): array {
		return self::GUIDES;
	}

	/**
	 * One link.
	 *
	 * @param string $label Link text.
	 * @param string $url   Address.
	 * @return array{label: string, url: string}
	 */
	private static function link( string $label, string $url ): array {
		return array(
			'label' => $label,
			'url'   => $url,
		);
	}

	/**
	 * Load the file. A missing or unparsable file gives no rules and never a fatal.
	 *
	 * @return array{axe: string, rules: array<string, array<string, mixed>>}
	 */
	private static function data(): array {
		if ( null !== self::$data ) {
			return self::$data;
		}
		$loaded = array(
			'axe'   => '',
			'rules' => array(),
		);
		$file   = PERFA11Y_DIR . '/data/rules.json';
		if ( is_readable( $file ) ) {
			$json = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
			if ( is_array( $json ) && isset( $json['rules'] ) && is_array( $json['rules'] ) ) {
				$loaded = array(
					'axe'   => (string) ( $json['axe'] ?? '' ),
					'rules' => $json['rules'],
				);
			}
		}
		self::$data = $loaded;
		return $loaded;
	}
}
