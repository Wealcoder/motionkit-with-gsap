<?php

/**
 * Plugin Name: MotionKit With Gsap
 * Plugin URI: https://motionkit.io
 * Description: MotionKit with gsap — Animation Engine, GSAP Enqueue, ScrollSmoother, Page Transition, and Preloader Engine for MotionKit.
 * Version: 2.1.9
 * Author: Wealcoder
 * Author URI: https://motionkit.io
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: motionkit-with-gsap
 * Domain Path: /languages
 * Requires at least: 6.7
 * Tested up to: 7.2
 * Requires PHP: 7.4
 *
 * @package   MotionKitConnector
 * @author    Wealcoder
 * @copyright Copyright (c) 2024-2026 Wealcoder / MotionKit.
 * @license   GPL-2.0-or-later
 * @link      https://motionkit.io
 * @since     1.0.0
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS
 * FOR A PARTICULAR PURPOSE. See the GNU General Public License for more details.
 *
 * The GSAP files in assets/vendor/gsap/ are not covered by this license. They
 * are distributed under their own terms: https://gsap.com/standard-license
 */

// Prevent direct access
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Define plugin constants
define( 'MOTIONKIT_CONNECTOR_VERSION', '2.1.9' );
define( 'MOTIONKIT_CONNECTOR_PLUGIN_FILE', __FILE__ );
define( 'MOTIONKIT_CONNECTOR_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'MOTIONKIT_CONNECTOR_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'MOTIONKIT_CONNECTOR_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );

// The SaaS editor this build talks to — every launch link, connect endpoint, license call and allowed origin derives from it, so this is the only line that names the host. Guarded rather than unconditional so a test site can pin a different editor from wp-config.php without rebuilding, and `motionkit-connector build --dev` rewrites it in its staged copy only. The committed value stays production on every branch, staging included: a branch that carried a different host would put a wrong-environment release one careless merge away.
if ( ! defined( 'MOTIONKIT_CONNECTOR_EDITOR_ORIGIN' ) ) {
	define( 'MOTIONKIT_CONNECTOR_EDITOR_ORIGIN', 'https://editor.motionkit.io' );
}

// Compatibility aliases
if ( ! defined( 'MOTIONKIT_EXTENSION_VERSION' ) ) {
	define( 'MOTIONKIT_EXTENSION_VERSION', MOTIONKIT_CONNECTOR_VERSION );
	define( 'MOTIONKIT_EXTENSION_PLUGIN_FILE', MOTIONKIT_CONNECTOR_PLUGIN_FILE );
	define( 'MOTIONKIT_EXTENSION_PLUGIN_DIR', MOTIONKIT_CONNECTOR_PLUGIN_DIR );
	define( 'MOTIONKIT_EXTENSION_PLUGIN_URL', MOTIONKIT_CONNECTOR_PLUGIN_URL );
	define( 'MOTIONKIT_EXTENSION_PLUGIN_BASENAME', MOTIONKIT_CONNECTOR_PLUGIN_BASENAME );
}

// Check if plugin is already loaded
if ( defined( 'MOTIONKIT_CONNECTOR_LOADED' ) ) {
	return;
}

define( 'MOTIONKIT_CONNECTOR_LOADED', true );

// Public API for other plugins and themes. Loaded before the plugin class so
// the functions exist from the moment this file is included.
require_once MOTIONKIT_CONNECTOR_PLUGIN_DIR . 'includes/api-functions.php';

// Load the main plugin class
require_once MOTIONKIT_CONNECTOR_PLUGIN_DIR . 'includes/Plugin.php';

// Initialize the plugin
MotionKitConnector\Plugin::get_instance( MOTIONKIT_CONNECTOR_PLUGIN_FILE );
