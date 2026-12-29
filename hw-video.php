<?php
/**
 * Plugin Name:       HW Video
 * Plugin URI:        https://github.com/Waldoweb/hw-video
 * Description:       Upload and share Mux videos in WooCommerce and display them on product pages.
 * Version:           0.4.10
 * Author:            Hostetler Web
 * Author URI:        https://hostetlerweb.com
 * Update URI:        https://github.com/Waldoweb/hw-video
 * License:           GPL-2.0-or-later
 * Requires PHP:      7.4
 * Requires at least: 6.5
 * Requires Plugins:  woocommerce
 * Text Domain:       hw-video
 */

defined( 'ABSPATH' ) || exit;

define( 'HW_VIDEO_VERSION', '0.4.10' );
define( 'HW_VIDEO_FILE', __FILE__ );

require_once __DIR__ . '/includes/records.php';
register_activation_hook( __FILE__, 'hw_video_install' );
add_action( 'init', 'hw_video_register_records' );
add_action( 'deleted_post', 'hw_video_forget_links', 10, 2 );

require_once __DIR__ . '/includes/connection.php';
require_once __DIR__ . '/includes/mux.php';
require_once __DIR__ . '/includes/settings.php';
require_once __DIR__ . '/includes/sync.php';
require_once __DIR__ . '/includes/cleanup.php';
add_action( 'admin_menu', 'hw_video_settings_menu', 99 );
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	static function ( $links ) {
		if ( current_user_can( 'manage_options' ) ) {
			$settings = '<a href="' . esc_url( admin_url( 'admin.php?page=hw-video' ) ) . '">' . esc_html__( 'Settings', 'hw-video' ) . '</a>';
			$links = array( 'settings' => $settings ) + $links;
		}
		return $links;
	}
);
add_action( 'rest_api_init', 'hw_video_settings_route' );
add_action( 'rest_api_init', 'hw_video_connection_route' );
add_action( 'hw_video_cleanup', 'hw_video_run_cleanup', 10, 2 );
add_action( 'hw_video_mux_check', 'hw_video_mux_check' );

require_once __DIR__ . '/includes/storefront.php';
add_shortcode( 'hw_video', 'hw_video_shortcode' );
add_action( 'woocommerce_after_single_product_summary', 'hw_video_product_player', 5 );

if ( hw_video_provider() ) {
	require_once __DIR__ . '/includes/rest.php';
	require_once __DIR__ . '/includes/litter.php';
	require_once __DIR__ . '/includes/editor.php';
	add_action( 'rest_api_init', 'hw_video_register_routes' );
	add_action( 'add_meta_boxes_product', 'hw_video_add_panel' );
}

if ( ! in_array( wp_get_environment_type(), array( 'local', 'development' ), true ) && is_readable( __DIR__ . '/vendor/plugin-update-checker/plugin-update-checker.php' ) ) {
	require_once __DIR__ . '/vendor/plugin-update-checker/plugin-update-checker.php';
	\YahnisElsts\PluginUpdateChecker\v5\PucFactory::buildUpdateChecker(
		'https://github.com/Waldoweb/hw-video/',
		__FILE__,
		'hw-video',
		6
	)->getVcsApi()->enableReleaseAssets( '/\.zip($|[?&#])/i' );

	add_filter(
		'auto_update_plugin',
		function ( $update, $item ) {
			return isset( $item->plugin ) && plugin_basename( __FILE__ ) === $item->plugin ? true : $update;
		},
		10,
		2
	);
}
