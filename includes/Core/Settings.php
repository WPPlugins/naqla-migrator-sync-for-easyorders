<?php
/**
 * Settings Manager with Secure Sanitization, Defaults & JSON Export/Import.
 *
 * @package NaqlaEasyOrders\Core
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	private const OPTION_KEY = 'naqla_eo_settings';

	/**
	 * Default plugin settings (Arabic RTL enabled by default for the Arab market).
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'general'    => array(
				'ui_language'              => 'ar',
				'theme_mode'               => 'light',
				'delete_data_on_uninstall' => false,
			),
			'connection' => array(
				'api_base_url'   => 'https://api.easy-orders.net/api/v1/external-apps',
				'api_key'        => '',
				'store_url'      => '',
				'store_currency' => 'EGP',
				'last_tested_at' => '',
				'last_status'    => 'not_tested',
			),
			'migration'  => array(
				'batch_size'             => 10,
				'dry_run_limit'          => 10,
				'update_existing'        => true,
				'download_images'        => true,
				'convert_webp'           => true,
				'import_categories'      => true,
				'import_variations'      => true,
				'import_orders'          => true,
				'create_301_redirects'   => true,
				'product_status'         => 'publish',
				'default_country'        => 'EG',
				'status_map'             => array(
					'pending'          => 'processing',
					'confirmed'        => 'processing',
					'pending_payment'  => 'pending',
					'paid'             => 'processing',
					'in_delivery'      => 'processing',
					'delivered'        => 'completed',
					'completed'        => 'completed',
					'canceled'         => 'cancelled',
					'cancelled'        => 'cancelled',
					'returned'         => 'refunded',
					'refunded'         => 'refunded',
				),
			),
			'sync'       => array(
				'enabled'            => false,
				'interval'           => 'hourly',
				'sync_stock'         => true,
				'sync_prices'        => true,
				'sync_new_orders'    => true,
				'push_stock_to_eo'   => false,
				'webhook_enabled'    => false,
			),
			'redirects'  => array(
				'enabled'          => true,
				'product_prefix'   => '/products/',
				'category_prefix'  => '/categories/',
			),
		);
	}

	/**
	 * Ensure default options and webhook secret exist.
	 */
	public static function ensure_defaults(): void {
		$current = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $current ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		}

		if ( ! get_option( 'naqla_eo_webhook_secret', '' ) ) {
			update_option( 'naqla_eo_webhook_secret', wp_generate_password( 32, false, false ), false );
		}
	}

	/**
	 * Retrieve merged settings array.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		return self::deep_merge( self::defaults(), $stored );
	}

	/**
	 * Dot-notation getter (e.g. 'connection.api_key').
	 *
	 * @param mixed $fallback Fallback value.
	 * @return mixed
	 */
	public static function get( string $path, $fallback = null ) {
		$data = self::get_all();
		foreach ( explode( '.', $path ) as $segment ) {
			if ( ! is_array( $data ) || ! array_key_exists( $segment, $data ) ) {
				return $fallback;
			}
			$data = $data[ $segment ];
		}
		return $data;
	}

	/**
	 * Sanitize and persist updated settings.
	 *
	 * @param array<string, mixed> $input Raw payload.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$current = self::get_all();
		$merged  = self::deep_merge( $current, $input );
		$clean   = self::sanitize( $merged );

		update_option( self::OPTION_KEY, $clean, false );
		I18n::reset_cache();
		return $clean;
	}

	/**
	 * Return webhook secret token for EasyOrders incoming webhook verification.
	 */
	public static function get_webhook_secret(): string {
		$secret = (string) get_option( 'naqla_eo_webhook_secret', '' );
		if ( '' === $secret ) {
			$secret = wp_generate_password( 32, false, false );
			update_option( 'naqla_eo_webhook_secret', $secret, false );
		}
		return $secret;
	}

	/**
	 * Regenerate webhook secret token.
	 */
	public static function regenerate_webhook_secret(): string {
		$secret = wp_generate_password( 32, false, false );
		update_option( 'naqla_eo_webhook_secret', $secret, false );
		return $secret;
	}

	/**
	 * Export sanitized settings (excluding secret API key by default unless opted in).
	 */
	public static function export_json(): string {
		$data = self::get_all();
		if ( isset( $data['connection']['api_key'] ) ) {
			$data['connection']['api_key'] = '';
		}
		return (string) wp_json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE );
	}

	/**
	 * Import settings from JSON string.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function import_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) ) {
			return array(
				'ok'      => false,
				'message' => __( 'Invalid JSON configuration file.', 'naqla-migrator-sync-for-easyorders' ),
			);
		}
		// Never overwrite existing API key with blank string on import.
		if ( empty( $decoded['connection']['api_key'] ) ) {
			unset( $decoded['connection']['api_key'] );
		}
		self::update( $decoded );
		return array(
			'ok'      => true,
			'message' => __( 'Settings imported successfully.', 'naqla-migrator-sync-for-easyorders' ),
		);
	}

	/**
	 * Recursive merge preserving defaults.
	 *
	 * @param array<string, mixed> $base     Base array.
	 * @param array<string, mixed> $override Override array.
	 * @return array<string, mixed>
	 */
	private static function deep_merge( array $base, array $override ): array {
		foreach ( $override as $key => $val ) {
			if ( is_array( $val ) && isset( $base[ $key ] ) && is_array( $base[ $key ] ) ) {
				$base[ $key ] = self::deep_merge( $base[ $key ], $val );
			} else {
				$base[ $key ] = $val;
			}
		}
		return $base;
	}

	/**
	 * Strict field-by-field sanitization.
	 *
	 * @param array<string, mixed> $raw Raw array.
	 * @return array<string, mixed>
	 */
	private static function sanitize( array $raw ): array {
		$d = self::defaults();

		$lang = (string) ( $raw['general']['ui_language'] ?? 'ar' );
		if ( ! in_array( $lang, array( 'ar', 'en', 'auto' ), true ) ) {
			$lang = 'ar';
		}

		$theme = (string) ( $raw['general']['theme_mode'] ?? 'light' );
		if ( ! in_array( $theme, array( 'light', 'dark' ), true ) ) {
			$theme = 'light';
		}

		$interval = (string) ( $raw['sync']['interval'] ?? 'hourly' );
		if ( ! in_array( $interval, array( 'naqla_eo_15min', 'naqla_eo_30min', 'hourly', 'twicedaily', 'daily' ), true ) ) {
			$interval = 'hourly';
		}

		$prod_status = (string) ( $raw['migration']['product_status'] ?? 'publish' );
		if ( ! in_array( $prod_status, array( 'publish', 'draft', 'pending' ), true ) ) {
			$prod_status = 'publish';
		}

		$allowed_wc_statuses = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
		$status_map          = $d['migration']['status_map'];
		if ( isset( $raw['migration']['status_map'] ) && is_array( $raw['migration']['status_map'] ) ) {
			foreach ( $status_map as $eo_st => $default_wc ) {
				$candidate = sanitize_key( (string) ( $raw['migration']['status_map'][ $eo_st ] ?? $default_wc ) );
				$status_map[ $eo_st ] = in_array( $candidate, $allowed_wc_statuses, true ) ? $candidate : $default_wc;
			}
		}

		$base_url = esc_url_raw( (string) ( $raw['connection']['api_base_url'] ?? $d['connection']['api_base_url'] ) );
		if ( '' === $base_url ) {
			$base_url = $d['connection']['api_base_url'];
		}

		return array(
			'general'    => array(
				'ui_language'              => $lang,
				'theme_mode'               => $theme,
				'delete_data_on_uninstall' => ! empty( $raw['general']['delete_data_on_uninstall'] ),
			),
			'connection' => array(
				'api_base_url'   => untrailingslashit( $base_url ),
				'api_key'        => sanitize_text_field( trim( (string) ( $raw['connection']['api_key'] ?? '' ) ) ),
				'store_url'      => untrailingslashit( esc_url_raw( (string) ( $raw['connection']['store_url'] ?? '' ) ) ),
				'store_currency' => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $raw['connection']['store_currency'] ?? 'EGP' ) ), 0, 3 ) ) ?: 'EGP',
				'last_tested_at' => sanitize_text_field( (string) ( $raw['connection']['last_tested_at'] ?? '' ) ),
				'last_status'    => sanitize_key( (string) ( $raw['connection']['last_status'] ?? 'not_tested' ) ),
			),
			'migration'  => array(
				'batch_size'           => max( 2, min( 50, absint( $raw['migration']['batch_size'] ?? 10 ) ) ),
				'dry_run_limit'        => max( 1, min( 50, absint( $raw['migration']['dry_run_limit'] ?? 10 ) ) ),
				'update_existing'      => ! empty( $raw['migration']['update_existing'] ),
				'download_images'      => ! empty( $raw['migration']['download_images'] ),
				'convert_webp'         => ! empty( $raw['migration']['convert_webp'] ),
				'import_categories'    => ! empty( $raw['migration']['import_categories'] ),
				'import_variations'    => ! empty( $raw['migration']['import_variations'] ),
				'import_orders'        => ! empty( $raw['migration']['import_orders'] ),
				'create_301_redirects' => ! empty( $raw['migration']['create_301_redirects'] ),
				'product_status'       => $prod_status,
				'default_country'      => strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) ( $raw['migration']['default_country'] ?? 'EG' ) ), 0, 2 ) ) ?: 'EG',
				'status_map'           => $status_map,
			),
			'sync'       => array(
				'enabled'          => ! empty( $raw['sync']['enabled'] ),
				'interval'         => $interval,
				'sync_stock'       => ! empty( $raw['sync']['sync_stock'] ),
				'sync_prices'      => ! empty( $raw['sync']['sync_prices'] ),
				'sync_new_orders'  => ! empty( $raw['sync']['sync_new_orders'] ),
				'push_stock_to_eo' => ! empty( $raw['sync']['push_stock_to_eo'] ),
				'webhook_enabled'  => ! empty( $raw['sync']['webhook_enabled'] ),
			),
			'redirects'  => array(
				'enabled'         => ! empty( $raw['redirects']['enabled'] ),
				'product_prefix'  => '/' . trim( sanitize_text_field( (string) ( $raw['redirects']['product_prefix'] ?? '/products/' ) ), '/' ) . '/',
				'category_prefix' => '/' . trim( sanitize_text_field( (string) ( $raw['redirects']['category_prefix'] ?? '/categories/' ) ), '/' ) . '/',
			),
		);
	}
}
