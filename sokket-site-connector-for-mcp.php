<?php
/**
 * Plugin Name:       Sokket – Site Connector for MCP
 * Plugin URI:        https://beautifulplugins.com/sokket-site-connector-for-mcp/
 * Description:       Turn your site into a self-hosted MCP (Model Context Protocol) server so AI clients such as Claude, ChatGPT, and Cursor can connect with permissions you control.
 * Version:           1.3.0
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Tested up to:      7.1
 * Author:            BeautifulPlugins
 * Author URI:        https://beautifulplugins.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sokket-site-connector-for-mcp
 * Domain Path:       /languages
 *
 * @package SOKKET
 */

use SOKKET\Plugin;

defined( 'ABSPATH' ) || exit;

define( 'SOKKET_VERSION', '1.3.0' );
define( 'SOKKET_PLUGIN_FILE', __FILE__ );
define( 'SOKKET_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SOKKET_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

// Autoload optimized classes.
require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( __FILE__, array( 'SOKKET\\Installer', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'SOKKET\\Installer', 'deactivate' ) );

/**
 * Get the plugin instance.
 *
 * @since 1.0.0
 * @return Plugin The plugin instance.
 */
function sokket_init() {
	return Plugin::instance();
}

// Boot the plugin once all plugins are loaded.
add_action( 'plugins_loaded', array( sokket_init(), 'boot' ) );
