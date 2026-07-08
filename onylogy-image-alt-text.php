<?php
/**
 * Plugin Name:       Onylogy Image Alt Text
 * Plugin URI:        https://github.com/ehasan28/onylogy-image-alt-text
 * Description:        Generate accurate image alt text (plus optional caption, description and title) for your whole Media Library using free or paid AI vision models. Bring your own API key. 100% free & open source.
 * Version:           1.6.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Ehasanul Haque
 * Author URI:        https://onylogy.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       onylogy-image-alt-text
 * Domain Path:       /languages
 *
 * @package WP_Image_Alt_Text
 */

// Exit if accessed directly.
defined( 'ABSPATH' ) || exit;

define( 'WPIAT_VERSION', '1.6.0' );
define( 'WPIAT_FILE', __FILE__ );
define( 'WPIAT_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPIAT_URL', plugin_dir_url( __FILE__ ) );
define( 'WPIAT_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Simple PSR-ish loader for our class files.
 *
 * Files are named class-*.php / interface-*.php / abstract-*.php and each holds
 * one class named with the WPIAT_ prefix.
 */
require_once WPIAT_DIR . 'includes/class-plugin.php';

/**
 * Boot the plugin on plugins_loaded so all of WordPress is available.
 */
function wpiat() {
	return WPIAT_Plugin::instance();
}
add_action( 'plugins_loaded', 'wpiat' );

// Activation: set sane defaults without overwriting existing settings.
register_activation_hook( __FILE__, array( 'WPIAT_Plugin', 'activate' ) );
