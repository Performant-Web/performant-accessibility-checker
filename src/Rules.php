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
	 * The axe-core version the data was built from; empty when the data is missing.
	 *
	 * @return string
	 */
	public static function axe_version(): string {
		return self::data()['axe'];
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
