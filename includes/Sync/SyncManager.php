<?php
/**
 * Live Two-Way Sync Engine & Inbound Webhook Receiver for EasyOrders <-> WooCommerce.
 *
 * Keeps stock, prices, and new landing-page orders synchronized continuously after migration.
 *
 * @package NaqlaEasyOrders\Sync
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Sync;

use NaqlaEasyOrders\API\EasyOrdersClient;
use NaqlaEasyOrders\Core\Database;
use NaqlaEasyOrders\Core\Plugin;
use NaqlaEasyOrders\Core\Settings;
use NaqlaEasyOrders\Migrator\MigrationEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SyncManager {

	public const CRON_HOOK = 'naqla_eo_cron_live_sync';

	/**
	 * Recursion guard so inbound EasyOrders stock imports never trigger outbound stock push back to EasyOrders.
	 */
	public static bool $is_pulling = false;

	/**
	 * Register cron schedules, webhook REST route, and optional WooCommerce stock push hooks.
	 */
	public static function init(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_schedules' ) );
		add_action( self::CRON_HOOK, array( __CLASS__, 'run_scheduled_sync' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'register_webhook_route' ) );

		if ( Settings::get( 'sync.push_stock_to_eo', false ) ) {
			add_action( 'woocommerce_product_set_stock', array( __CLASS__, 'push_wc_stock_to_easyorders' ), 20 );
			add_action( 'woocommerce_variation_set_stock', array( __CLASS__, 'push_wc_stock_to_easyorders' ), 20 );
		}
	}

	/**
	 * Add custom 15-minute and 30-minute WP-Cron intervals.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_schedules( array $schedules ): array {
		$schedules['naqla_eo_15min'] = array(
			'interval' => 900,
			'display'  => __( 'Every 15 Minutes (Naqla EasyOrders)', 'naqla-migrator-sync-for-easyorders' ),
		);
		$schedules['naqla_eo_30min'] = array(
			'interval' => 1800,
			'display'  => __( 'Every 30 Minutes (Naqla EasyOrders)', 'naqla-migrator-sync-for-easyorders' ),
		);
		return $schedules;
	}

	/**
	 * Schedule or unschedule live sync according to current settings.
	 */
	public static function reschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( ! Settings::get( 'sync.enabled', false ) ) {
			return;
		}

		$interval = (string) Settings::get( 'sync.interval', 'hourly' );
		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + 120, $interval, self::CRON_HOOK );
		}
	}

	/**
	 * Clear scheduled hook on deactivation.
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Execute scheduled or manual live sync (Stock, Prices & New Orders).
	 *
	 * @return array{ok: bool, products_synced: int, orders_synced: int, message: string}
	 */
	public static function run_scheduled_sync( bool $manual = false ): array {
		if ( ! Plugin::is_woocommerce_active() ) {
			return array(
				'ok'              => false,
				'products_synced' => 0,
				'orders_synced'   => 0,
				'message'         => __( 'WooCommerce is not active.', 'naqla-migrator-sync-for-easyorders' ),
			);
		}

		if ( ! $manual && ! Settings::get( 'sync.enabled', false ) ) {
			return array(
				'ok'              => false,
				'products_synced' => 0,
				'orders_synced'   => 0,
				'message'         => 'Sync disabled.',
			);
		}

		self::$is_pulling = true;
		$client           = new EasyOrdersClient();
		$products_synced  = 0;
		$orders_synced    = 0;

		if ( Settings::get( 'sync.sync_stock', true ) || Settings::get( 'sync.sync_prices', true ) ) {
			$prod_res = $client->get_products( 1, 50 );
			if ( $prod_res['ok'] ) {
				foreach ( $prod_res['items'] as $item ) {
					$norm  = MigrationEngine::normalize_product_payload( $item );
					$wc_id = Database::find_mapped_wc_id( 'product', $norm['remote_id'] );
					if ( $wc_id <= 0 ) {
						continue;
					}
					$wc_prod = wc_get_product( $wc_id );
					if ( ! $wc_prod ) {
						continue;
					}

					if ( Settings::get( 'sync.sync_prices', true ) && ! $wc_prod->is_type( 'variable' ) ) {
						$wc_prod->set_regular_price( $norm['regular_price'] );
						$wc_prod->set_sale_price( $norm['sale_price'] );
					}

					if ( Settings::get( 'sync.sync_stock', true ) && ! $wc_prod->is_type( 'variable' ) && null !== $norm['quantity'] ) {
						$wc_prod->set_manage_stock( true );
						$wc_prod->set_stock_quantity( max( 0, $norm['quantity'] ) );
						$wc_prod->set_stock_status( $norm['quantity'] > 0 ? 'instock' : 'outofstock' );
					}

					$wc_prod->save();

					if ( $wc_prod->is_type( 'variable' ) && ! empty( $norm['variants'] ) ) {
						foreach ( $norm['variants'] as $v ) {
							$v_wc_id = Database::find_mapped_wc_id( 'variation', (string) $v['remote_id'] );
							$v_obj   = $v_wc_id > 0 ? wc_get_product( $v_wc_id ) : null;
							if ( ! $v_obj instanceof \WC_Product_Variation ) {
								continue;
							}
							if ( Settings::get( 'sync.sync_prices', true ) ) {
								$v_obj->set_regular_price( (string) $v['regular_price'] );
								$v_obj->set_sale_price( (string) $v['sale_price'] );
							}
							if ( Settings::get( 'sync.sync_stock', true ) && null !== $v['quantity'] ) {
								$v_obj->set_manage_stock( true );
								$v_obj->set_stock_quantity( max( 0, (int) $v['quantity'] ) );
								$v_obj->set_stock_status( (int) $v['quantity'] > 0 ? 'instock' : 'outofstock' );
							}
							$v_obj->save();
						}
						\WC_Product_Variable::sync( $wc_id );
					}

					++$products_synced;
				}
			}
		}

		if ( Settings::get( 'sync.sync_new_orders', true ) ) {
			$ord_res = $client->get_orders( 1, 25 );
			if ( $ord_res['ok'] ) {
				foreach ( $ord_res['items'] as $ord ) {
					$out = MigrationEngine::import_order( $ord, 0 );
					if ( in_array( $out['status'], array( 'created', 'updated' ), true ) ) {
						++$orders_synced;
					}
				}
			}
		}

		$stats = array(
			'last_run_at'     => current_time( 'mysql', true ),
			'products_synced' => $products_synced,
			'orders_synced'   => $orders_synced,
		);
		update_option( 'naqla_eo_last_sync_stats', $stats, false );

		Database::log(
			sprintf( 'Live Sync completed: %d products updated, %d orders synced.', $products_synced, $orders_synced ),
			'success',
			0,
			'sync'
		);

		self::$is_pulling = false;

		return array(
			'ok'              => true,
			'products_synced' => $products_synced,
			'orders_synced'   => $orders_synced,
			'message'         => __( 'Live synchronization completed successfully.', 'naqla-migrator-sync-for-easyorders' ),
		);
	}

	/**
	 * Push WooCommerce stock changes back to EasyOrders automatically.
	 *
	 * @param \WC_Product $product Updated product or variation.
	 */
	public static function push_wc_stock_to_easyorders( $product ): void {
		if ( self::$is_pulling || ! $product instanceof \WC_Product ) {
			return;
		}

		$qty = $product->get_stock_quantity();
		if ( null === $qty ) {
			return;
		}

		$is_var  = $product->is_type( 'variation' );
		$mapping = Database::find_mapping_by_wc_id( $is_var ? 'variation' : 'product', $product->get_id() );
		if ( ! is_array( $mapping ) ) {
			return;
		}

		$client = new EasyOrdersClient();
		if ( $is_var ) {
			$p_code = (string) get_post_meta( $product->get_parent_id(), '_naqla_eo_taager_code', true );
			$v_code = (string) get_post_meta( $product->get_id(), '_naqla_eo_taager_code', true );
			$res    = $client->update_variant_quantity( '' !== $p_code ? $p_code : (string) $mapping['remote_parent_id'], '' !== $v_code ? $v_code : (string) $mapping['remote_id'], (int) $qty );
		} else {
			$res = $client->update_variant_quantity( (string) $mapping['remote_id'], '', (int) $qty );
		}

		if ( $res['ok'] ) {
			Database::log( sprintf( 'Pushed stock (%d) for WC #%d to EasyOrders.', (int) $qty, $product->get_id() ), 'info', 0, 'sync' );
		}
	}

	/**
	 * Register REST endpoint for incoming EasyOrders Webhooks (/wp-json/naqla-eo/v1/webhook).
	 */
	public static function register_webhook_route(): void {
		register_rest_route(
			'naqla-eo/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_webhook' ),
				'permission_callback' => array( __CLASS__, 'verify_webhook_permission' ),
			)
		);
	}

	/**
	 * Verify incoming webhook secret header (`secret` or `X-Naqla-Secret`) or query param.
	 *
	 * @param \WP_REST_Request $request REST request.
	 */
	public static function verify_webhook_permission( \WP_REST_Request $request ): bool {
		if ( ! Settings::get( 'sync.webhook_enabled', false ) ) {
			return false;
		}

		$expected = Settings::get_webhook_secret();
		$provided = (string) ( $request->get_header( 'secret' ) ?: $request->get_header( 'x-naqla-secret' ) ?: $request->get_param( 'secret' ) ?: '' );

		return '' !== $expected && '' !== $provided && hash_equals( $expected, $provided );
	}

	/**
	 * Receive real-time order webhook from EasyOrders and create/update WooCommerce order.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function handle_webhook( \WP_REST_Request $request ): \WP_REST_Response {
		$payload = $request->get_json_params();
		if ( ! is_array( $payload ) || empty( $payload ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'message' => 'Empty payload' ), 400 );
		}

		$order_data = isset( $payload['order'] ) && is_array( $payload['order'] ) ? $payload['order'] : $payload;
		$result     = MigrationEngine::import_order( $order_data, 0 );

		Database::log(
			sprintf( 'Webhook received EasyOrders order #%s -> %s (WC #%d)', (string) ( $order_data['short_id'] ?? $order_data['id'] ?? '?' ), $result['status'], $result['wc_id'] ),
			'created' === $result['status'] || 'updated' === $result['status'] ? 'success' : 'warning',
			0,
			'webhook'
		);

		return new \WP_REST_Response(
			array(
				'ok'     => 'failed' !== $result['status'],
				'status' => $result['status'],
				'wc_id'  => $result['wc_id'],
			),
			200
		);
	}
}
