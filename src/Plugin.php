<?php
/**
 * Plugin entry point.
 *
 * @package Performant\AccessibilityChecker
 */

namespace Performant\AccessibilityChecker;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		Lifecycle::register();
		Fixes\Registry::boot();
		Scan\Request::init();
		Rest::init();
		Admin\Screen::init();
		if ( is_admin() ) {
			Editor\Panel::init();
		}
		Status\Diagnostics::register();
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'performant-a11y', Cli::class );
		}

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfa11y_loaded' );
	}
}
