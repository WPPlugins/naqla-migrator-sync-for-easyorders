<?php
/**
 * Central Plugin Orchestrator — Wires API Client, Importer, Media/WebP, Sync, 301 Redirects, Admin & WP-CLI.
 *
 * @package NaqlaEasyOrders\Core
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Core;

use NaqlaEasyOrders\Admin\AdminController;
use NaqlaEasyOrders\CLI\CliCommands;
use NaqlaEasyOrders\SEO\RedirectManager;
use NaqlaEasyOrders\Sync\SyncManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot every module cleanly.
	 */
	public function boot(): void {
		I18n::init();
		Database::maybe_upgrade();
		Settings::ensure_defaults();

		// Frontend & background engines.
		RedirectManager::init();
		SyncManager::init();

		// Admin interface & AJAX endpoints.
		if ( is_admin() ) {
			AdminController::init();
		}

		// WP-CLI automation commands.
		CliCommands::register();
	}

	/**
	 * Check whether WooCommerce is active and ready.
	 */
	public static function is_woocommerce_active(): bool {
		return class_exists( 'WooCommerce' ) && function_exists( 'wc_get_product' );
	}
}
