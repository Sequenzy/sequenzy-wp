<?php
/**
 * Plugin Name:       Sequenzy
 * Plugin URI:        https://sequenzy.com/integrations/wordpress
 * Description:       Send WordPress transactional emails via Sequenzy, sync WooCommerce customers and order events, capture leads from popular form plugins, and embed Sequenzy hosted signup forms.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Sequenzy
 * Author URI:        https://sequenzy.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sequenzy
 * Domain Path:       /languages
 *
 * @package Sequenzy
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'SEQUENZY_VERSION' ) ) {
	define( 'SEQUENZY_VERSION', '1.0.0' );
}

if ( ! defined( 'SEQUENZY_PLUGIN_FILE' ) ) {
	define( 'SEQUENZY_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'SEQUENZY_PLUGIN_DIR' ) ) {
	define( 'SEQUENZY_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}

if ( ! defined( 'SEQUENZY_PLUGIN_BASENAME' ) ) {
	define( 'SEQUENZY_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'SEQUENZY_API_BASE_URL' ) ) {
	define( 'SEQUENZY_API_BASE_URL', 'https://api.sequenzy.com/api/v1' );
}

require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-client.php';
require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-settings.php';
require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-mailer.php';
require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-woocommerce.php';
require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-forms.php';
require_once SEQUENZY_PLUGIN_DIR . 'includes/class-sequenzy-plugin.php';

/**
 * Returns the singleton Sequenzy plugin instance.
 *
 * @return Sequenzy_Plugin
 */
function sequenzy_plugin() {
	return Sequenzy_Plugin::instance();
}

sequenzy_plugin()->init();
