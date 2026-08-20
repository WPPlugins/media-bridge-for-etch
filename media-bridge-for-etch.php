<?php
/**
 * Plugin Name: Media Bridge for Etch
 * Description: Manage Etch media collections in WordPress, with optional Wicked Folders or HappyFiles synchronization.
 * Version: 1.5.3
 * Plugin URI: https://uplink.press/code/media-bridge-for-etch/
 * Author: UplinkPress
 * Author URI: https://uplink.press
 * License: GPL-2.0-or-later
 * Requires at least: 7.0
 * Requires PHP: 8.3
 * Text Domain: media-bridge-for-etch
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'UPLINK_MBE_VERSION', '1.5.3' );
define( 'UPLINK_MBE_FILE', __FILE__ );
define( 'UPLINK_MBE_PATH', plugin_dir_path( __FILE__ ) );
define( 'UPLINK_MBE_URL', plugin_dir_url( __FILE__ ) );

require_once UPLINK_MBE_PATH . 'includes/class-provider-interface.php';
require_once UPLINK_MBE_PATH . 'includes/class-taxonomy-provider.php';
require_once UPLINK_MBE_PATH . 'includes/Providers/class-etch-provider.php';
require_once UPLINK_MBE_PATH . 'includes/Providers/class-wicked-provider.php';
require_once UPLINK_MBE_PATH . 'includes/Providers/class-happyfiles-provider.php';
require_once UPLINK_MBE_PATH . 'includes/class-logger.php';
require_once UPLINK_MBE_PATH . 'includes/class-data-cleanup.php';
require_once UPLINK_MBE_PATH . 'includes/class-sync-engine.php';
require_once UPLINK_MBE_PATH . 'includes/class-native-media-library.php';
require_once UPLINK_MBE_PATH . 'includes/class-collection-gallery.php';
require_once UPLINK_MBE_PATH . 'includes/class-admin.php';
require_once UPLINK_MBE_PATH . 'includes/class-network-admin.php';
require_once UPLINK_MBE_PATH . 'includes/class-plugin.php';

register_activation_hook( __FILE__, array( 'UplinkPress\\MediaBridgeForEtch\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'UplinkPress\\MediaBridgeForEtch\\Data_Cleanup', 'deactivate' ) );
add_action( 'plugins_loaded', array( 'UplinkPress\\MediaBridgeForEtch\\Plugin', 'bootstrap' ) );
