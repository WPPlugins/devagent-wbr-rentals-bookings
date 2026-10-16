<?php
/**
 * Plugin Name: DevAgent WBR — Rentals and Bookings for WooCommerce
 * Plugin URI:  https://devagent.es/devagent-wbr/
 * Description: Lightweight and extensible rentals and bookings for WooCommerce.
 * Version:     1.2.6
 * Author:      DevAgent
 * Author URI:  https://devagent.es
 * Text Domain: devagent-wbr-rentals-bookings
 * Domain Path: /languages
 * Requires at least: 6.8
 * Requires PHP: 8.1
 * Requires Plugins: woocommerce
 * WC requires at least: 8.5
 * WC tested up to: 11.1.2
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! defined( 'DEVAWBRENTBK_PLUGIN_FILE' ) ) {
	define( 'DEVAWBRENTBK_PLUGIN_FILE', __FILE__ );
}

if ( ! defined( 'DEVAWBRENTBK_PLUGIN_DIR' ) ) {
	define( 'DEVAWBRENTBK_PLUGIN_DIR', __DIR__ );
}

if ( ! defined( 'DEVAWBRENTBK_PLUGIN_BASENAME' ) ) {
	define( 'DEVAWBRENTBK_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
}

if ( ! defined( 'DEVAWBRENTBK_PLUGIN_URL' ) ) {
	define( 'DEVAWBRENTBK_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}

if ( ! defined( 'DEVAWBRENTBK_TEXT_DOMAIN' ) ) {
	define( 'DEVAWBRENTBK_TEXT_DOMAIN', 'devagent-wbr-rentals-bookings' );
}

if ( ! defined( 'DEVAWBRENTBK_SLUG' ) ) {
	define( 'DEVAWBRENTBK_SLUG', 'devagent-wbr-rentals-bookings' );
}

if ( ! defined( 'DEVAWBRENTBK_FALLBACK_SLUG' ) ) {
	define( 'DEVAWBRENTBK_FALLBACK_SLUG', 'devagent-wbr-rentals-bookings' );
}

if ( ! defined( 'DEVAWBRENTBK_VERSION' ) ) {
	define( 'DEVAWBRENTBK_VERSION', '1.2.6' );
}

if ( ! defined( 'DEVAWBRENTBK_REQUIRED_PHP' ) ) {
	define( 'DEVAWBRENTBK_REQUIRED_PHP', '8.1' );
}

if ( ! defined( 'DEVAWBRENTBK_REQUIRED_WP' ) ) {
	define( 'DEVAWBRENTBK_REQUIRED_WP', '6.8' );
}

if ( ! defined( 'DEVAWBRENTBK_REQUIRED_WC' ) ) {
	define( 'DEVAWBRENTBK_REQUIRED_WC', '8.5' );
}


add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( ! class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			return;
		}

		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility(
			'custom_order_tables',
			DEVAWBRENTBK_PLUGIN_FILE,
			true
		);
	}
);

$devawbrentbk_vendor_autoload = DEVAWBRENTBK_PLUGIN_DIR . '/vendor/autoload.php';
if ( file_exists( $devawbrentbk_vendor_autoload ) ) {
	require_once $devawbrentbk_vendor_autoload;
} else {
	require_once DEVAWBRENTBK_PLUGIN_DIR . '/src/autoload.php';
}

require_once DEVAWBRENTBK_PLUGIN_DIR . '/src/plugin_bootstrap.php';

\Devawbrentbk\RentalsBookings\PluginBootstrap::boot();
