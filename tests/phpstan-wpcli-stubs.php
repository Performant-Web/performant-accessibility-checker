<?php
/**
 * The few WP-CLI symbols Cli uses, so PHPStan can see them.
 *
 * @package Performant\AccessibilityChecker
 */

namespace {
	class WP_CLI {
		public static function add_command( string $name, $callable ): void {}
		public static function line( string $text = '' ): void {}
		public static function warning( string $text ): void {}
		public static function success( string $text ): void {}
		public static function error( string $text, int $code = 1 ): void {}
	}
}

namespace WP_CLI\Utils {
	function format_items( string $format, array $items, array $fields ): void {}
	function write_csv( $fd, array $rows, array $headers = array() ): void {}
}
