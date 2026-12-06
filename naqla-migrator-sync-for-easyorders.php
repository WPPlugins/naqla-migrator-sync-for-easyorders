<?php
/**
 * Plugin Name:       Naqla Migrator & Sync for EasyOrders
 * Plugin URI:        https://ahmed-abdelhamed.com/naqla-for-easyorders
 * Description:       Migrate and live-sync your EasyOrders store to WooCommerce via the official API: products, variations, categories, orders, local WebP images, stock sync and SEO 301 redirects.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Ahmed Abdelhamed
 * Author URI:        https://ahmed-abdelhamed.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       naqla-migrator-sync-for-easyorders
 * Domain Path:       /languages
 * Requires Plugins:  woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * @package NaqlaEasyOrders
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'NAQLA_EO_VERSION', '1.0.0' );
define( 'NAQLA_EO_DB_VERSION', '1.0.0' );
define( 'NAQLA_EO_FILE', __FILE__ );
define( 'NAQLA_EO_DIR', plugin_dir_path( __FILE__ ) );
define( 'NAQLA_EO_URL', plugin_dir_url( __FILE__ ) );
define( 'NAQLA_EO_BASENAME', plugin_basename( __FILE__ ) );
define( 'NAQLA_EO_TEXT_DOMAIN', 'naqla-migrator-sync-for-easyorders' );
define( 'NAQLA_EO_PLUGIN_URI', 'https://ahmed-abdelhamed.com/naqla-for-easyorders' );

/**
 * PSR-4 Autoloader for NaqlaEasyOrders namespace.
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'NaqlaEasyOrders\\';
		$len    = strlen( $prefix );

		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative = substr( $class, $len );
		$file     = NAQLA_EO_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) & Cart/Checkout Blocks compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', NAQLA_EO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', NAQLA_EO_FILE, true );
		}
	}
);

/**
 * Activation hook: create tables, initialize default settings, schedule sync cron.
 */
register_activation_hook(
	NAQLA_EO_FILE,
	static function (): void {
		\NaqlaEasyOrders\Core\Database::install();
		\NaqlaEasyOrders\Core\Settings::ensure_defaults();
		\NaqlaEasyOrders\Sync\SyncManager::reschedule();
		set_transient( 'naqla_eo_activation_redirect', 1, 60 );
	}
);

/**
 * Deactivation hook: unschedule sync cron events cleanly.
 */
register_deactivation_hook(
	NAQLA_EO_FILE,
	static function (): void {
		\NaqlaEasyOrders\Sync\SyncManager::unschedule();
	}
);

/**
 * Boot the plugin once WordPress plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		\NaqlaEasyOrders\Core\Plugin::instance()->boot();
	},
	15
);
