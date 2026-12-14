<?php
/**
 * Plugin Name: Loxia AI – Omnichannel Messaging, SMS & Cart Recovery for WordPress & WooCommerce
 * Plugin URI:  https://loxiaai.com/en/whatsapp-business
 * Description: Official Meta Cloud API messaging for WordPress & WooCommerce. Capture WA leads with [loxia_whatsapp_lead_form], trigger AI auto-replies & Whisper voice transcription, recover abandoned WooCommerce carts, and send SMS/WA order alerts.
 * Version:     1.0.0
 * Author:      Loxia AI Team
 * Author URI:  https://loxiaai.com
 * License:     GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: loxia-ai-omnichannel-messaging
 * Domain Path: /languages
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * WC requires at least: 6.0
 * WC tested up to: 9.6
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LOXIA_WM_VERSION', '1.0.0' );
define( 'LOXIA_WM_PLUGIN_FILE', __FILE__ );
define( 'LOXIA_WM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'LOXIA_WM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'LOXIA_WM_TEXT_DOMAIN', 'loxia-ai-omnichannel-messaging' );

/**
 * Declare WooCommerce HPOS (High-Performance Order Storage) compatibility when WooCommerce is active.
 */
add_action( 'before_woocommerce_init', function() {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Register custom 5-minute cron interval for cart recovery dispatch.
 */
add_filter( 'cron_schedules', function( $schedules ) {
	if ( ! isset( $schedules['loxia_wm_five_minutes'] ) ) {
		$schedules['loxia_wm_five_minutes'] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 Minutes (Loxia WA Marketing)', 'loxia-ai-omnichannel-messaging' ),
		);
	}
	return $schedules;
} );

/**
 * Create local leads + abandoned cart tracking tables & schedule cron on activation.
 */
register_activation_hook( __FILE__, function() {
	global $wpdb;
	$charset_collate = $wpdb->get_charset_collate();
	$carts_table     = $wpdb->prefix . 'loxia_wm_carts';
	$leads_table     = $wpdb->prefix . 'loxia_wm_leads';

	$sql_carts = "CREATE TABLE {$carts_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		session_key VARCHAR(64) NOT NULL,
		customer_name VARCHAR(191) DEFAULT '',
		customer_email VARCHAR(191) DEFAULT '',
		customer_phone VARCHAR(64) DEFAULT '',
		cart_contents LONGTEXT NULL,
		cart_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
		currency VARCHAR(16) NOT NULL DEFAULT 'EUR',
		recovery_token VARCHAR(64) NOT NULL,
		opt_in TINYINT(1) NOT NULL DEFAULT 1,
		status VARCHAR(32) NOT NULL DEFAULT 'PENDING',
		channel_used VARCHAR(32) DEFAULT '',
		message_id VARCHAR(191) DEFAULT '',
		error_message TEXT NULL,
		created_at DATETIME NOT NULL,
		updated_at DATETIME NOT NULL,
		sent_at DATETIME NULL,
		recovered_at DATETIME NULL,
		PRIMARY KEY (id),
		UNIQUE KEY session_key (session_key),
		KEY recovery_token (recovery_token),
		KEY status (status),
		KEY created_at (created_at)
	) {$charset_collate};";

	$sql_leads = "CREATE TABLE {$leads_table} (
		id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
		lead_name VARCHAR(191) DEFAULT '',
		lead_phone VARCHAR(64) NOT NULL,
		lead_note TEXT NULL,
		page_url TEXT NULL,
		opt_in TINYINT(1) NOT NULL DEFAULT 1,
		status VARCHAR(32) NOT NULL DEFAULT 'CAPTURED',
		channel_used VARCHAR(32) DEFAULT '',
		message_id VARCHAR(191) DEFAULT '',
		created_at DATETIME NOT NULL,
		PRIMARY KEY (id),
		KEY status (status),
		KEY created_at (created_at)
	) {$charset_collate};";

	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	dbDelta( $sql_carts );
	dbDelta( $sql_leads );

	if ( ! wp_next_scheduled( 'loxia_wm_cron_dispatch' ) ) {
		wp_schedule_event( time() + 120, 'loxia_wm_five_minutes', 'loxia_wm_cron_dispatch' );
	}

	if ( ! get_option( 'loxia_wm_secret_key' ) ) {
		update_option( 'loxia_wm_secret_key', wp_generate_password( 32, false ) );
	}
} );

/**
 * Clear scheduled cron hook on deactivation.
 */
register_deactivation_hook( __FILE__, function() {
	$timestamp = wp_next_scheduled( 'loxia_wm_cron_dispatch' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'loxia_wm_cron_dispatch' );
	}
} );

final class Loxia_WM_Plugin {

	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->load_dependencies();
		$this->init_hooks();
	}

	private function load_dependencies() {
		require_once LOXIA_WM_PLUGIN_DIR . 'includes/class-loxia-wm-admin.php';
		require_once LOXIA_WM_PLUGIN_DIR . 'includes/class-loxia-wm-frontend.php';
		require_once LOXIA_WM_PLUGIN_DIR . 'includes/class-loxia-wm-woocommerce.php';
	}

	private function init_hooks() {
		add_action( 'plugins_loaded', array( $this, 'init_components' ) );
	}

	public function init_components() {
		if ( is_admin() ) {
			new Loxia_WM_Admin();
		}
		new Loxia_WM_Frontend();
		new Loxia_WM_WooCommerce();
	}

	/**
	 * Resolve Loxia AI SaaS base URL (local dev vs production).
	 */
	public static function get_api_base_url() {
		$host = isset( $_SERVER['HTTP_HOST'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ) ) : '';
		$is_local = (
			false !== strpos( $host, 'localhost' ) ||
			false !== strpos( $host, '127.0.0.1' ) ||
			false !== strpos( $host, '.test' ) ||
			false !== strpos( $host, '.local' )
		);
		return apply_filters( 'loxia_wm_api_base_url', $is_local ? 'http://localhost:3000' : 'https://loxiaai.com' );
	}
}

Loxia_WM_Plugin::get_instance();
