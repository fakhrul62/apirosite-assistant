<?php
/**
 * Plugin Name: Apiro Assistant – Site-Aware AI Chatbot & Local Knowledge Base
 * Description: An intelligent AI chat widget that crawls posts/pages locally to build a knowledge base, answering visitor queries instantly using Google Gemini, Claude, or custom API models.
 * Version: 1.1.0
 * Requires at least: 6.0
 * Requires PHP: 8.0
 * Author: Fakhrul Alam
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: apirosite-assistant
 *
 * @package APIRAS
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'APIRAS_VERSION', '1.1.0' );
define( 'APIRAS_MIN_WP', '6.0' );
define( 'APIRAS_MIN_PHP', '8.0' );
define( 'APIRAS_FILE', __FILE__ );
define( 'APIRAS_PATH', plugin_dir_path( __FILE__ ) );
define( 'APIRAS_URL', plugin_dir_url( __FILE__ ) );
define( 'APIRAS_OPTION', 'apiras_settings' );

// Optionally define this in wp-config.php to hard-code a key server-side:
// define( 'APIRAS_GOOGLE_API_KEY', 'your-key-here' );
if ( ! defined( 'APIRAS_GOOGLE_API_KEY' ) ) {
	define( 'APIRAS_GOOGLE_API_KEY', '' );
}

require_once APIRAS_PATH . 'includes/class-settings.php';
require_once APIRAS_PATH . 'includes/class-activator.php';
require_once APIRAS_PATH . 'includes/class-deactivator.php';
require_once APIRAS_PATH . 'includes/class-knowledge.php';
require_once APIRAS_PATH . 'includes/class-cache.php';
require_once APIRAS_PATH . 'includes/class-crawler.php';
require_once APIRAS_PATH . 'includes/class-trainer.php';
require_once APIRAS_PATH . 'includes/class-ai-provider.php';
require_once APIRAS_PATH . 'includes/class-prompt-builder.php';
require_once APIRAS_PATH . 'includes/class-rest-api.php';
require_once APIRAS_PATH . 'admin/class-admin.php';
require_once APIRAS_PATH . 'public/class-widget.php';

register_activation_hook( __FILE__, array( 'APIRAS_Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'APIRAS_Deactivator', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'apirosite-assistant', false, dirname( plugin_basename( __FILE__ ) ) . '/languages' );
		APIRAS_Settings::ensure_defaults();
		APIRAS_Activator::maybe_upgrade();
		if ( ! wp_next_scheduled( 'apiras_cleanup_cache' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'apiras_cleanup_cache' );
		}
	}
);

add_action(
	'init',
	static function () {
		add_shortcode( 'apiras', array( 'APIRAS_Widget', 'shortcode' ) );
	}
);

add_action( 'rest_api_init', array( 'APIRAS_REST_API', 'register_routes' ) );
add_action( 'admin_menu', array( 'APIRAS_Admin', 'register_menu' ) );
add_action( 'admin_init', array( 'APIRAS_Admin', 'add_privacy_policy_content' ) );
add_action( 'admin_enqueue_scripts', array( 'APIRAS_Admin', 'enqueue_assets' ) );
add_action( 'wp_enqueue_scripts', array( 'APIRAS_Widget', 'register_assets' ) );
add_action( 'wp_footer', array( 'APIRAS_Widget', 'render_floating_widget' ) );
add_action( 'save_post', array( 'APIRAS_Crawler', 'mark_stale_on_save' ), 10, 3 );
add_action( 'apiras_cleanup_cache', array( 'APIRAS_Cache', 'cleanup_expired' ) );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( array $links ): array {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=apiras-setup' ) ),
			esc_html__( 'Settings', 'apirosite-assistant' )
		);
		array_unshift( $links, $settings_link );
		return $links;
	}
);
