<?php
/**
 * Plugin Name:       Performant Accessibility Checker
 * Description:       Find accessibility problems on your real pages and see how to fix each one. No overlay, no account, and nothing leaves your site.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.0
 * Author:            Performant
 * Author URI:        https://performantweb.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       performant-accessibility-checker
 *
 * @package Performant\AccessibilityChecker
 */

// This file must parse on old PHP so the requirement check can run: no PHP 8 syntax here.

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'PERFA11Y_VERSION', '0.1.0' );
define( 'PERFA11Y_FILE', __FILE__ );
define( 'PERFA11Y_DIR', __DIR__ );

require_once __DIR__ . '/src/Requirements.php';

if ( ! Performant\AccessibilityChecker\Requirements::are_met( PHP_VERSION, get_bloginfo( 'version' ) ) ) {
	// The message is translated at display time (translations can't load this early), on the Plugins screen only.
	add_action( 'admin_notices', array( 'Performant\\AccessibilityChecker\\Requirements', 'render_notice' ) );
	return;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AccessibilityChecker\Autoloader::register( __DIR__ . '/src' );

add_action( 'plugins_loaded', array( Performant\AccessibilityChecker\Plugin::class, 'boot' ) );

register_activation_hook( __FILE__, array( Performant\AccessibilityChecker\Lifecycle::class, 'activate' ) );
