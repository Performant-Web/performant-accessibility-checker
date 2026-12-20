<?php
/**
 * Uninstall. The registry of what the plugin stores lives in Lifecycle (SPEC §14, CORE C12).
 *
 * @package Performant\AccessibilityChecker
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/src/Autoloader.php';
Performant\AccessibilityChecker\Autoloader::register( __DIR__ . '/src' );

Performant\AccessibilityChecker\Lifecycle::uninstall();
