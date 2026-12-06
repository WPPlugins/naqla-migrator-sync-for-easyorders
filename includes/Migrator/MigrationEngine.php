<?php
/**
 * Complete EasyOrders -> WooCommerce Migration Engine (HPOS-Compatible).
 *
 * Imports Categories, Simple & Variable Products (with Attributes, Variations, Prices, Stock & WebP Images),
 * Historical Orders & Customers, registers automatic 301 SEO Redirects, and supports One-Click Batch Rollback.
 *
 * @package NaqlaEasyOrders\Migrator
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Migrator;

use NaqlaEasyOrders\API\EasyOrdersClient;
use NaqlaEasyOrders\Core\Database;
use NaqlaEasyOrders\Core\Plugin;
use NaqlaEasyOrders\Core\Settings;
use NaqlaEasyOrders\SEO\RedirectManager;
use NaqlaEasyOrders\Sync\SyncManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MigrationEngine {

	/**
	 * Start a new tracked migration batch record in DB.
	 *
	 * @return array{ok: bool, batch_id: int, batch_key: string, message: string}
	 */
	public static function start_batch( string $type = 'products', bool $dry_run = false, string $mode = 'migrate' ): array {
		if ( ! Plugin::is_woocommerce_active() ) {
			return array(
				'ok'        => false,
				'batch_id'  => 0,
				'batch_key' => '',
				'message'   => __( 'WooCommerce must be installed and active before starting migration.', 'naqla-migrator-sync-for-easyorders' ),
			);
		}

		global $wpdb;

		$allowed = array( 'categories', 'products', 'orders', 'full' );
		if ( ! in_array( $type, $allowed, true ) ) {
			$type = 'products';
		}

		$batch_key = 'eo_' . gmdate( 'Ymd_His' ) . '_' . wp_generate_password( 6, false, false );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			Database::table( 'batches' ),
			array(
				'batch_key'       => $batch_key,
				'batch_type'      => $type,
				'mode'            => sanitize_key( $mode ),
				'is_dry_run'      => $dry_run ? 1 : 0,
				'status'          => 'running',
				'total_items'     => 0,
				'processed_items' => 0,
				'created_count'   => 0,
				'updated_count'   => 0,
				'skipped_count'   => 0,
				'failed_count'    => 0,
				'started_at'      => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%d', '%d', '%s' )
		);

		$batch_id = (int) $wpdb->insert_id;

		Database::log(
			sprintf( 'Started EasyOrders %s batch (%s)%s', $type, $batch_key, $dry_run ? ' [Dry Run]' : '' ),
			'info',
			$batch_id,
			$type
		);

		return array(
			'ok'        => $batch_id > 0,
			'batch_id'  => $batch_id,
			'batch_key' => $batch_key,
			'message'   => '',
		);
	}

	/**
	 * Process a single paginated chunk (timeout-safe for shared hosting via AJAX or CLI).
	 *
	 * @return array<string, mixed>
	 */
	public static function process_chunk( int $batch_id, string $entity_type, int $page = 1, bool $dry_run = false ): array {
		if ( ! Plugin::is_woocommerce_active() ) {
			return array(
				'ok'      => false,
				'message' => __( 'WooCommerce is not active.', 'naqla-migrator-sync-for-easyorders' ),
			);
		}

		$client     = new EasyOrdersClient();
		$batch_size = (int) Settings::get( 'migration.batch_size', 10 );
		$dry_limit  = (int) Settings::get( 'migration.dry_run_limit', 10 );
		$limit      = $dry_run ? min( $batch_size, $dry_limit ) : $batch_size;

		if ( 'categories' === $entity_type ) {
			$res = $client->get_categories( $page, $limit );
		} elseif ( 'orders' === $entity_type ) {
			$res = $client->get_orders( $page, $limit );
		} else {
			$res = $client->get_products( $page, $limit );
		}

		if ( ! $res['ok'] ) {
			Database::log( 'API error: ' . $res['message'], 'error', $batch_id, $entity_type );
			self::finish_batch( $batch_id, 'failed' );
			return array(
				'ok'      => false,
				'message' => $res['message'],
			);
		}

		$items   = $res['items'];
		$created = 0;
		$updated = 0;
		$skipped = 0;
		$failed  = 0;

		SyncManager::$is_pulling = true;
		foreach ( $items as $item ) {
			try {
				if ( 'categories' === $entity_type ) {
					$outcome = self::import_category( $item, $batch_id );
				} elseif ( 'orders' === $entity_type ) {
					$outcome = self::import_order( $item, $batch_id );
				} else {
					$outcome = self::import_product( $item, $batch_id );
				}

				if ( 'created' === $outcome['status'] ) {
					++$created;
				} elseif ( 'updated' === $outcome['status'] ) {
					++$updated;
				} elseif ( 'skipped' === $outcome['status'] ) {
					++$skipped;
				} else {
					++$failed;
				}
			} catch ( \Throwable $e ) {
				++$failed;
				Database::log( $e->getMessage(), 'error', $batch_id, $entity_type, (string) ( $item['id'] ?? '' ) );
			}
		}

		SyncManager::$is_pulling = false;
		$processed_now           = count( $items );
		self::increment_batch_counters( $batch_id, $res['total'], $processed_now, $created, $updated, $skipped, $failed );

		$has_more = ! $dry_run && $res['has_more'] && $processed_now > 0;
		if ( ! $has_more ) {
			self::finish_batch( $batch_id, 'completed' );
		}

		return array(
			'ok'         => true,
			'batch_id'   => $batch_id,
			'entity'     => $entity_type,
			'page'       => $page,
			'next_page'  => $has_more ? $page + 1 : 0,
			'has_more'   => $has_more,
			'processed'  => $processed_now,
			'total'      => $dry_run ? min( $dry_limit, $res['total'] ) : $res['total'],
			'created'    => $created,
			'updated'    => $updated,
			'skipped'    => $skipped,
			'failed'     => $failed,
			'stats'      => Database::get_stats(),
		);
	}

	/**
	 * Import or update a single EasyOrders category into WooCommerce product_cat.
	 *
	 * @param array<string, mixed> $cat      EasyOrders category payload.
	 * @param int                  $batch_id Batch ID.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_category( array $cat, int $batch_id = 0 ): array {
		$remote_id = (string) ( $cat['id'] ?? $cat['_id'] ?? '' );
		$name      = sanitize_text_field( (string) ( $cat['name'] ?? $cat['title'] ?? '' ) );
		$slug      = sanitize_title( (string) ( $cat['slug'] ?? $name ) );

		if ( '' === $name ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$existing_id = '' !== $remote_id ? Database::find_mapped_wc_id( 'category', $remote_id ) : 0;
		$adopted     = false;
		if ( 0 === $existing_id ) {
			$by_slug = get_term_by( 'slug', $slug, 'product_cat' );
			if ( $by_slug && ! is_wp_error( $by_slug ) ) {
				$existing_id = (int) $by_slug->term_id;
				// Pre-existing store term: never attach it to a batch so rollback cannot delete it.
				$adopted = true;
			}
		}

		$parent_wc_id = 0;
		$parent_rem   = (string) ( $cat['parent_id'] ?? '' );
		if ( '' !== $parent_rem ) {
			$parent_wc_id = Database::find_mapped_wc_id( 'category', $parent_rem );
		}

		if ( $existing_id > 0 ) {
			if ( ! Settings::get( 'migration.update_existing', true ) ) {
				return array( 'status' => 'skipped', 'wc_id' => $existing_id );
			}
			$term_args = array( 'name' => $name );
			// Only touch description/parent when the payload carries them (embedded product categories often do not).
			if ( array_key_exists( 'description', $cat ) ) {
				$term_args['description'] = wp_kses_post( (string) $cat['description'] );
			}
			if ( '' !== $parent_rem ) {
				$term_args['parent'] = $parent_wc_id;
			}
			wp_update_term( $existing_id, 'product_cat', $term_args );
			$term_id = $existing_id;
			$status  = 'updated';
		} else {
			$inserted = wp_insert_term(
				$name,
				'product_cat',
				array(
					'slug'        => $slug,
					'description' => wp_kses_post( (string) ( $cat['description'] ?? '' ) ),
					'parent'      => $parent_wc_id,
				)
			);
			if ( is_wp_error( $inserted ) ) {
				return array( 'status' => 'failed', 'wc_id' => 0 );
			}
			$term_id = (int) $inserted['term_id'];
			$status  = 'created';
		}

		// Category thumbnail image.
		$thumb_url = (string) ( $cat['thumb'] ?? $cat['image'] ?? '' );
		if ( '' !== $thumb_url && Settings::get( 'migration.download_images', true ) ) {
			$att_id = MediaHandler::import_image( $thumb_url, 0, $name, $batch_id );
			if ( $att_id > 0 ) {
				update_term_meta( $term_id, 'thumbnail_id', $att_id );
			}
		}

		if ( '' !== $remote_id ) {
			Database::upsert_mapping( 'category', $remote_id, $term_id, $adopted ? 0 : $batch_id, $slug );
		}

		// Register 301 Redirect from old EasyOrders category path.
		if ( Settings::get( 'migration.create_301_redirects', true ) && '' !== $slug ) {
			$term_link = get_term_link( $term_id, 'product_cat' );
			if ( ! is_wp_error( $term_link ) ) {
				$prefix = (string) Settings::get( 'redirects.category_prefix', '/categories/' );
				RedirectManager::register( $prefix . ltrim( $slug, '/' ), (string) $term_link, 'category', $term_id, $adopted ? 0 : $batch_id );
			}
		}

		return array( 'status' => $status, 'wc_id' => $term_id );
	}

	/**
	 * Import or update a single EasyOrders product (Simple or Variable with Variations + WebP Images).
	 *
	 * @param array<string, mixed> $item     EasyOrders product payload.
	 * @param int                  $batch_id Batch ID.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_product( array $item, int $batch_id = 0 ): array {
		$normalized = self::normalize_product_payload( $item );
		if ( '' === $normalized['name'] ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$remote_id   = $normalized['remote_id'];
		$existing_id = '' !== $remote_id ? Database::find_mapped_wc_id( 'product', $remote_id ) : 0;
		$adopted     = false;

		if ( 0 === $existing_id && '' !== $normalized['sku'] ) {
			$by_sku = wc_get_product_id_by_sku( $normalized['sku'] );
			if ( $by_sku > 0 ) {
				$existing_id = (int) $by_sku;
				// Pre-existing store product: never attach it to a batch so rollback cannot delete it.
				$adopted = true;
			}
		}

		if ( $existing_id > 0 && ! Settings::get( 'migration.update_existing', true ) ) {
			return array( 'status' => 'skipped', 'wc_id' => $existing_id );
		}

		$has_variants = Settings::get( 'migration.import_variations', true ) && ! empty( $normalized['variants'] );

		if ( $existing_id > 0 ) {
			$product = wc_get_product( $existing_id );
			if ( ! $product ) {
				$product = $has_variants ? new \WC_Product_Variable() : new \WC_Product_Simple();
			}
			$status = 'updated';
		} else {
			$product = $has_variants ? new \WC_Product_Variable() : new \WC_Product_Simple();
			$status  = 'created';
		}

		$product->set_name( $normalized['name'] );
		if ( '' !== $normalized['slug'] ) {
			$product->set_slug( $normalized['slug'] );
		}
		$product->set_description( $normalized['description'] );
		$product->set_short_description( $normalized['short_description'] );
		$product->set_status( (string) Settings::get( 'migration.product_status', 'publish' ) );

		if ( '' !== $normalized['sku'] ) {
			try {
				$product->set_sku( $normalized['sku'] );
			} catch ( \WC_Data_Exception $e ) {
				// Avoid fatal error if duplicate SKU exists on another product.
				Database::log( 'Skipped duplicate SKU: ' . $normalized['sku'], 'warning', $batch_id, 'product', $remote_id );
			}
		}

		if ( ! $has_variants ) {
			$product->set_regular_price( $normalized['regular_price'] );
			if ( '' !== $normalized['sale_price'] && (float) $normalized['sale_price'] < (float) $normalized['regular_price'] ) {
				$product->set_sale_price( $normalized['sale_price'] );
			} else {
				$product->set_sale_price( '' );
			}

			if ( null !== $normalized['quantity'] ) {
				$product->set_manage_stock( true );
				$product->set_stock_quantity( max( 0, $normalized['quantity'] ) );
				$product->set_stock_status( $normalized['quantity'] > 0 ? 'instock' : 'outofstock' );
			} else {
				$product->set_manage_stock( false );
				$product->set_stock_status( 'instock' );
			}
		}

		// Assign WooCommerce categories.
		if ( Settings::get( 'migration.import_categories', true ) && ! empty( $normalized['categories'] ) ) {
			$cat_ids = array();
			foreach ( $normalized['categories'] as $cat_data ) {
				$res_cat = self::import_category( $cat_data, $batch_id );
				if ( $res_cat['wc_id'] > 0 ) {
					$cat_ids[] = $res_cat['wc_id'];
				}
			}
			if ( ! empty( $cat_ids ) ) {
				$product->set_category_ids( array_values( array_unique( $cat_ids ) ) );
			}
		}

		// Build WooCommerce attributes before saving variable product.
		if ( $has_variants && ! empty( $normalized['attributes'] ) ) {
			$wc_attrs = array();
			$pos      = 0;
			foreach ( $normalized['attributes'] as $attr_name => $attr_values ) {
				$attr = new \WC_Product_Attribute();
				$attr->set_name( $attr_name );
				$attr->set_options( array_values( array_unique( $attr_values ) ) );
				$attr->set_position( $pos++ );
				$attr->set_visible( true );
				$attr->set_variation( true );
				$wc_attrs[] = $attr;
			}
			$product->set_attributes( $wc_attrs );
		}

		$wc_id = (int) $product->save();
		if ( $wc_id <= 0 ) {
			return array( 'status' => 'failed', 'wc_id' => 0 );
		}

		// Save product images (featured + gallery) locally with WebP conversion.
		if ( Settings::get( 'migration.download_images', true ) && ! empty( $normalized['images'] ) ) {
			$image_ids = array();
			foreach ( $normalized['images'] as $img_url ) {
				$att_id = MediaHandler::import_image( $img_url, $wc_id, $normalized['name'], $batch_id );
				if ( $att_id > 0 ) {
					$image_ids[] = $att_id;
				}
			}
			if ( ! empty( $image_ids ) ) {
				$product->set_image_id( $image_ids[0] );
				if ( count( $image_ids ) > 1 ) {
					$product->set_gallery_image_ids( array_slice( $image_ids, 1 ) );
				}
				$product->save();
			}
		}

		// Create/update variations for variable products.
		if ( $has_variants && $product instanceof \WC_Product_Variable ) {
			foreach ( $normalized['variants'] as $v ) {
				self::upsert_variation( $wc_id, $remote_id, $v, $batch_id );
			}
			\WC_Product_Variable::sync( $wc_id );
		}

		// Persist mapping & metadata.
		update_post_meta( $wc_id, '_naqla_eo_easyorders_id', $remote_id );
		if ( ! $adopted && 'created' === $status ) {
			update_post_meta( $wc_id, '_naqla_eo_batch_id', $batch_id );
		}
		if ( '' !== $normalized['taager_code'] ) {
			update_post_meta( $wc_id, '_naqla_eo_taager_code', $normalized['taager_code'] );
		}

		if ( '' !== $remote_id ) {
			Database::upsert_mapping(
				'product',
				$remote_id,
				$wc_id,
				$adopted ? 0 : $batch_id,
				$normalized['slug'],
				'',
				md5( (string) wp_json_encode( $normalized ) )
			);
		}

		// Register automatic 301 Redirect from EasyOrders old product path.
		if ( Settings::get( 'migration.create_301_redirects', true ) && '' !== $normalized['slug'] ) {
			$permalink = get_permalink( $wc_id );
			if ( is_string( $permalink ) && '' !== $permalink ) {
				$prefix = (string) Settings::get( 'redirects.product_prefix', '/products/' );
				RedirectManager::register( $prefix . ltrim( $normalized['slug'], '/' ), $permalink, 'product', $wc_id, $adopted ? 0 : $batch_id );
			}
		}

		Database::log(
			sprintf( '%s product "%s" (#%d)', ucfirst( $status ), $normalized['name'], $wc_id ),
			'success',
			$batch_id,
			'product',
			$remote_id
		);

		return array( 'status' => $status, 'wc_id' => $wc_id );
	}

	/**
	 * Upsert a WooCommerce product variation for an EasyOrders variant.
	 *
	 * @param int                  $parent_wc_id  Parent WC_Product_Variable ID.
	 * @param string               $parent_rem_id EasyOrders parent product ID.
	 * @param array<string, mixed> $v             Normalized variant payload.
	 * @param int                  $batch_id      Batch ID.
	 */
	private static function upsert_variation( int $parent_wc_id, string $parent_rem_id, array $v, int $batch_id ): int {
		$rem_vid     = (string) ( $v['remote_id'] ?? '' );
		$existing_id = '' !== $rem_vid ? Database::find_mapped_wc_id( 'variation', $rem_vid ) : 0;

		$variation = $existing_id > 0 ? wc_get_product( $existing_id ) : null;
		if ( ! $variation instanceof \WC_Product_Variation ) {
			$variation = new \WC_Product_Variation();
			$variation->set_parent_id( $parent_wc_id );
		}

		$variation->set_status( 'publish' );
		$variation->set_regular_price( (string) $v['regular_price'] );
		if ( '' !== $v['sale_price'] && (float) $v['sale_price'] < (float) $v['regular_price'] ) {
			$variation->set_sale_price( (string) $v['sale_price'] );
		}

		if ( '' !== $v['sku'] ) {
			try {
				$variation->set_sku( (string) $v['sku'] );
			} catch ( \WC_Data_Exception $e ) {
				// Ignore duplicate variation SKU gracefully.
			}
		}

		if ( null !== $v['quantity'] ) {
			$variation->set_manage_stock( true );
			$variation->set_stock_quantity( max( 0, (int) $v['quantity'] ) );
			$variation->set_stock_status( (int) $v['quantity'] > 0 ? 'instock' : 'outofstock' );
		} else {
			$variation->set_manage_stock( false );
			$variation->set_stock_status( 'instock' );
		}

		// Map attributes using sanitized keys matching WooCommerce custom attribute format.
		$wc_v_attrs = array();
		foreach ( $v['attributes'] as $k => $val ) {
			$wc_v_attrs[ sanitize_title( (string) $k ) ] = (string) $val;
		}
		$variation->set_attributes( $wc_v_attrs );

		if ( ! empty( $v['image'] ) && Settings::get( 'migration.download_images', true ) ) {
			$att_id = MediaHandler::import_image( (string) $v['image'], $parent_wc_id, (string) $v['sku'], $batch_id );
			if ( $att_id > 0 ) {
				$variation->set_image_id( $att_id );
			}
		}

		$var_wc_id = (int) $variation->save();
		if ( $var_wc_id > 0 && '' !== $rem_vid ) {
			update_post_meta( $var_wc_id, '_naqla_eo_easyorders_variant_id', $rem_vid );
			if ( ! empty( $v['taager_code'] ) ) {
				update_post_meta( $var_wc_id, '_naqla_eo_taager_code', (string) $v['taager_code'] );
			}
			Database::upsert_mapping( 'variation', $rem_vid, $var_wc_id, $batch_id, '', $parent_rem_id );
		}

		return $var_wc_id;
	}

	/**
	 * Import a historical or real-time EasyOrders order into WooCommerce (100% HPOS-compatible).
	 *
	 * @param array<string, mixed> $order_data EasyOrders order payload.
	 * @param int                  $batch_id   Batch ID.
	 * @return array{status: string, wc_id: int}
	 */
	public static function import_order( array $order_data, int $batch_id = 0 ): array {
		$remote_id = (string) ( $order_data['id'] ?? $order_data['short_id'] ?? '' );
		if ( '' === $remote_id ) {
			return array( 'status' => 'skipped', 'wc_id' => 0 );
		}

		$existing_id = Database::find_mapped_wc_id( 'order', $remote_id );
		if ( $existing_id > 0 ) {
			// Update status only if order already exists.
			$existing_order = wc_get_order( $existing_id );
			if ( $existing_order instanceof \WC_Order ) {
				$new_status = self::map_order_status( (string) ( $order_data['status'] ?? 'pending' ) );
				if ( $existing_order->get_status() !== $new_status ) {
					$existing_order->set_status( $new_status, __( 'Status synced from EasyOrders.', 'naqla-migrator-sync-for-easyorders' ) );
					$existing_order->save();
					return array( 'status' => 'updated', 'wc_id' => $existing_id );
				}
			}
			return array( 'status' => 'skipped', 'wc_id' => $existing_id );
		}

		// Build the order in memory and save once with its final status. Setting the status on an unsaved
		// order records no status transition, so WooCommerce does not email customers or reduce stock
		// for historical / EasyOrders-fulfilled orders.
		$order = new \WC_Order();
		$order->set_created_via( 'naqla-for-easyorders' );

		$full_name = sanitize_text_field( (string) ( $order_data['full_name'] ?? $order_data['customer_name'] ?? __( 'EasyOrders Customer', 'naqla-migrator-sync-for-easyorders' ) ) );
		$parts     = preg_split( '/\s+/', trim( $full_name ), 2 );
		$first     = $parts[0] ?? $full_name;
		$last      = $parts[1] ?? '';

		$phone   = sanitize_text_field( (string) ( $order_data['phone'] ?? '' ) );
		$email   = sanitize_email( (string) ( $order_data['email'] ?? '' ) );
		$gov     = sanitize_text_field( (string) ( $order_data['government'] ?? $order_data['city'] ?? '' ) );
		$address = sanitize_text_field( (string) ( $order_data['address'] ?? '' ) );
		$country = (string) Settings::get( 'migration.default_country', 'EG' );

		$billing = array(
			'first_name' => $first,
			'last_name'  => $last,
			'phone'      => $phone,
			'email'      => $email,
			'address_1'  => $address,
			'city'       => $gov,
			'state'      => self::map_governorate_code( $gov ),
			'country'    => $country,
		);
		$order->set_address( $billing, 'billing' );
		$order->set_address( $billing, 'shipping' );

		// Add cart items.
		$cart_items = $order_data['cart_items'] ?? $order_data['items'] ?? array();
		if ( is_array( $cart_items ) ) {
			foreach ( $cart_items as $ci ) {
				if ( ! is_array( $ci ) ) {
					continue;
				}
				$qty        = max( 1, (int) ( $ci['quantity'] ?? 1 ) );
				$unit_price = (float) ( $ci['price'] ?? 0 );
				$rem_pid    = (string) ( $ci['product_id'] ?? ( $ci['product']['id'] ?? '' ) );
				$rem_vid    = (string) ( $ci['variant_id'] ?? '' );

				$wc_pid = '' !== $rem_vid ? Database::find_mapped_wc_id( 'variation', $rem_vid ) : 0;
				if ( 0 === $wc_pid && '' !== $rem_pid ) {
					$wc_pid = Database::find_mapped_wc_id( 'product', $rem_pid );
				}

				$wc_product = $wc_pid > 0 ? wc_get_product( $wc_pid ) : null;
				if ( $wc_product instanceof \WC_Product ) {
					$order->add_product(
						$wc_product,
						$qty,
						array(
							'subtotal' => $unit_price * $qty,
							'total'    => $unit_price * $qty,
						)
					);
				} else {
					$line = new \WC_Order_Item_Product();
					$line->set_name( sanitize_text_field( (string) ( $ci['product']['name'] ?? $ci['name'] ?? __( 'EasyOrders Item', 'naqla-migrator-sync-for-easyorders' ) ) ) );
					$line->set_quantity( $qty );
					$line->set_subtotal( (string) ( $unit_price * $qty ) );
					$line->set_total( (string) ( $unit_price * $qty ) );
					$order->add_item( $line );
				}
			}
		}

		// Shipping fee.
		$shipping_cost = (float) ( $order_data['shipping_cost'] ?? 0 );
		if ( $shipping_cost > 0 ) {
			$ship = new \WC_Order_Item_Shipping();
			$ship->set_method_title( __( 'EasyOrders Shipping', 'naqla-migrator-sync-for-easyorders' ) );
			$ship->set_total( (string) $shipping_cost );
			$order->add_item( $ship );
		}

		// Payment method & currency.
		$pay_method = sanitize_text_field( (string) ( $order_data['payment_method'] ?? 'cod' ) );
		$order->set_payment_method( 'cod' );
		$order->set_payment_method_title( '' !== $pay_method ? $pay_method : __( 'Cash on Delivery (EasyOrders)', 'naqla-migrator-sync-for-easyorders' ) );
		$order->set_currency( (string) Settings::get( 'connection.store_currency', get_woocommerce_currency() ) );

		// Preserve original EasyOrders creation date.
		if ( ! empty( $order_data['created_at'] ) ) {
			$ts = strtotime( (string) $order_data['created_at'] );
			if ( false !== $ts ) {
				$order->set_date_created( $ts );
			}
		}

		$order->calculate_totals( false );

		$wc_status = self::map_order_status( (string) ( $order_data['status'] ?? 'pending' ) );
		$order->set_status( $wc_status );

		$short_id = (string) ( $order_data['short_id'] ?? $remote_id );
		$order->update_meta_data( '_naqla_eo_easyorders_order_id', $remote_id );
		$order->update_meta_data( '_naqla_eo_easyorders_short_id', $short_id );
		$order->update_meta_data( '_naqla_eo_batch_id', $batch_id );

		$wc_order_id = (int) $order->save();
		if ( $wc_order_id <= 0 ) {
			return array( 'status' => 'failed', 'wc_id' => 0 );
		}

		// Stock is managed by EasyOrders and pulled by Live Sync; never let WooCommerce reduce it again
		// (works for both HPOS and legacy post storage).
		$order->get_data_store()->set_stock_reduced( $wc_order_id, true );

		$order->add_order_note(
			sprintf(
				/* translators: %s: EasyOrders order number. */
				__( 'Imported from EasyOrders (Order #%s) via Naqla.', 'naqla-migrator-sync-for-easyorders' ),
				$short_id
			)
		);
		Database::upsert_mapping( 'order', $remote_id, $wc_order_id, $batch_id );

		return array( 'status' => 'created', 'wc_id' => $wc_order_id );
	}

	/**
	 * Safely roll back EVERY entity (products, variations, categories, orders, images, redirects) imported in a batch.
	 *
	 * @return array{ok: bool, deleted_products: int, deleted_categories: int, deleted_orders: int, deleted_images: int, deleted_redirects: int}
	 */
	public static function rollback_batch( int $batch_id ): array {
		global $wpdb;

		if ( $batch_id <= 0 ) {
			return array(
				'ok'                 => false,
				'deleted_products'   => 0,
				'deleted_categories' => 0,
				'deleted_orders'     => 0,
				'deleted_images'     => 0,
				'deleted_redirects'  => 0,
			);
		}

		$t_map = Database::table( 'entity_map' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT entity_type, wc_id FROM %i WHERE batch_id = %d', $t_map, $batch_id ),
			ARRAY_A
		);

		$del_prod = 0;
		$del_cat  = 0;
		$del_ord  = 0;

		if ( is_array( $rows ) ) {
			// Delete variations & products first.
			foreach ( $rows as $r ) {
				$type  = (string) $r['entity_type'];
				$wc_id = (int) $r['wc_id'];
				if ( 'variation' === $type || 'product' === $type ) {
					$obj = function_exists( 'wc_get_product' ) ? wc_get_product( $wc_id ) : null;
					if ( $obj ) {
						$obj->delete( true );
						if ( 'product' === $type ) {
							++$del_prod;
						}
					}
				} elseif ( 'order' === $type ) {
					$ord = function_exists( 'wc_get_order' ) ? wc_get_order( $wc_id ) : null;
					if ( $ord ) {
						$ord->delete( true );
						++$del_ord;
					}
				} elseif ( 'category' === $type ) {
					if ( term_exists( $wc_id, 'product_cat' ) ) {
						wp_delete_term( $wc_id, 'product_cat' );
						++$del_cat;
					}
				}
			}
		}

		// Delete images tagged with this batch ID.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$att_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
				'_naqla_eo_batch_id',
				(string) $batch_id
			)
		);
		$del_img = 0;
		if ( is_array( $att_ids ) ) {
			foreach ( $att_ids as $aid ) {
				if ( 'attachment' === get_post_type( (int) $aid ) ) {
					wp_delete_attachment( (int) $aid, true );
					++$del_img;
				}
			}
		}

		// Delete redirects created in this batch.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$del_red = (int) $wpdb->delete( Database::table( 'redirects' ), array( 'batch_id' => $batch_id ), array( '%d' ) );

		// Delete entity_map records for this batch & mark batch rolled_back.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( $t_map, array( 'batch_id' => $batch_id ), array( '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Database::table( 'batches' ),
			array( 'status' => 'rolled_back', 'finished_at' => current_time( 'mysql', true ) ),
			array( 'id' => $batch_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);

		Database::log(
			sprintf( 'Rolled back batch #%d: %d products, %d categories, %d orders, %d images, %d redirects removed.', $batch_id, $del_prod, $del_cat, $del_ord, $del_img, $del_red ),
			'warning',
			$batch_id
		);

		return array(
			'ok'                 => true,
			'deleted_products'   => $del_prod,
			'deleted_categories' => $del_cat,
			'deleted_orders'     => $del_ord,
			'deleted_images'     => $del_img,
			'deleted_redirects'  => $del_red,
		);
	}

	/**
	 * Normalize any EasyOrders product JSON structure into a clean unified array (also unit-tested standalone).
	 *
	 * @param array<string, mixed> $item Raw EasyOrders product payload.
	 * @return array<string, mixed>
	 */
	public static function normalize_product_payload( array $item ): array {
		$remote_id = (string) ( $item['id'] ?? $item['_id'] ?? '' );
		$name      = sanitize_text_field( (string) ( $item['name'] ?? $item['title'] ?? '' ) );
		$slug      = sanitize_title( (string) ( $item['slug'] ?? $name ) );

		$raw_price      = isset( $item['price'] ) ? (float) $item['price'] : 0.0;
		$raw_sale_price = isset( $item['sale_price'] ) && is_numeric( $item['sale_price'] ) ? (float) $item['sale_price'] : 0.0;

		// EasyOrders sometimes sets `price` as current selling price and `sale_price` as original compare-at price OR vice versa.
		if ( $raw_sale_price > 0 && $raw_sale_price > $raw_price && $raw_price > 0 ) {
			$regular = (string) $raw_sale_price;
			$sale    = (string) $raw_price;
		} elseif ( $raw_sale_price > 0 && $raw_sale_price < $raw_price ) {
			$regular = (string) $raw_price;
			$sale    = (string) $raw_sale_price;
		} else {
			$regular = (string) $raw_price;
			$sale    = '';
		}

		// Collect images (thumb + images array).
		$images = array();
		if ( ! empty( $item['thumb'] ) && is_string( $item['thumb'] ) ) {
			$images[] = $item['thumb'];
		}
		if ( ! empty( $item['images'] ) && is_array( $item['images'] ) ) {
			foreach ( $item['images'] as $img ) {
				if ( is_string( $img ) && '' !== $img ) {
					$images[] = $img;
				} elseif ( is_array( $img ) && ! empty( $img['url'] ) ) {
					$images[] = (string) $img['url'];
				}
			}
		}
		$images = array_values( array_unique( $images ) );

		// Categories.
		$categories = array();
		if ( ! empty( $item['categories'] ) && is_array( $item['categories'] ) ) {
			foreach ( $item['categories'] as $c ) {
				if ( is_array( $c ) ) {
					$categories[] = $c;
				} elseif ( is_string( $c ) && '' !== trim( $c ) ) {
					$categories[] = array( 'name' => trim( $c ) );
				}
			}
		} elseif ( ! empty( $item['category'] ) && is_array( $item['category'] ) ) {
			$categories[] = $item['category'];
		}

		// Parse variants & attributes.
		$variants   = array();
		$attributes = array();

		if ( ! empty( $item['variants'] ) && is_array( $item['variants'] ) ) {
			foreach ( $item['variants'] as $v ) {
				if ( ! is_array( $v ) ) {
					continue;
				}
				$v_attrs = array();
				$props   = $v['variation_props'] ?? $v['props'] ?? $v['options'] ?? array();
				if ( is_array( $props ) ) {
					foreach ( $props as $prop_key => $prop ) {
						if ( is_array( $prop ) && isset( $prop['variation'], $prop['variation_prop'] ) ) {
							$an = sanitize_text_field( (string) $prop['variation'] );
							$av = sanitize_text_field( (string) $prop['variation_prop'] );
						} elseif ( is_array( $prop ) && isset( $prop['name'], $prop['value'] ) ) {
							$an = sanitize_text_field( (string) $prop['name'] );
							$av = sanitize_text_field( (string) $prop['value'] );
						} elseif ( is_string( $prop_key ) && is_scalar( $prop ) ) {
							$an = sanitize_text_field( $prop_key );
							$av = sanitize_text_field( (string) $prop );
						} else {
							continue;
						}
						if ( '' !== $an && '' !== $av ) {
							$v_attrs[ $an ]   = $av;
							$attributes[ $an ][] = $av;
						}
					}
				}

				if ( empty( $v_attrs ) ) {
					continue;
				}

				$vp      = isset( $v['price'] ) && is_numeric( $v['price'] ) ? (float) $v['price'] : (float) $regular;
				$vs      = isset( $v['sale_price'] ) && is_numeric( $v['sale_price'] ) ? (float) $v['sale_price'] : 0.0;
				$v_reg   = ( $vs > 0 && $vs > $vp && $vp > 0 ) ? (string) $vs : (string) $vp;
				$v_sale  = ( $vs > 0 && $vs > $vp && $vp > 0 ) ? (string) $vp : ( ( $vs > 0 && $vs < $vp ) ? (string) $vs : '' );

				$variants[] = array(
					'remote_id'     => (string) ( $v['id'] ?? $v['_id'] ?? md5( (string) wp_json_encode( $v_attrs ) ) ),
					'sku'           => sanitize_text_field( (string) ( $v['sku'] ?? $v['taager_code'] ?? '' ) ),
					'taager_code'   => sanitize_text_field( (string) ( $v['taager_code'] ?? '' ) ),
					'regular_price' => $v_reg,
					'sale_price'    => $v_sale,
					'quantity'      => isset( $v['quantity'] ) && is_numeric( $v['quantity'] ) ? (int) $v['quantity'] : null,
					'image'         => is_string( $v['image'] ?? null ) ? (string) $v['image'] : '',
					'attributes'    => $v_attrs,
				);
			}
		}

		return array(
			'remote_id'         => $remote_id,
			'name'              => $name,
			'slug'              => $slug,
			'sku'               => sanitize_text_field( (string) ( $item['sku'] ?? $item['taager_code'] ?? '' ) ),
			'taager_code'       => sanitize_text_field( (string) ( $item['taager_code'] ?? '' ) ),
			'description'       => wp_kses_post( (string) ( $item['description'] ?? '' ) ),
			'short_description' => wp_kses_post( (string) ( $item['short_description'] ?? $item['summary'] ?? '' ) ),
			'regular_price'     => $regular,
			'sale_price'        => $sale,
			'quantity'          => isset( $item['quantity'] ) && is_numeric( $item['quantity'] ) ? (int) $item['quantity'] : null,
			'images'            => $images,
			'categories'        => $categories,
			'attributes'        => $attributes,
			'variants'          => $variants,
		);
	}

	/**
	 * Map EasyOrders status string to WooCommerce status slug.
	 */
	public static function map_order_status( string $eo_status ): string {
		$key = strtolower( trim( str_replace( ' ', '_', $eo_status ) ) );
		$map = Settings::get( 'migration.status_map', array() );
		if ( is_array( $map ) && ! empty( $map[ $key ] ) ) {
			return (string) $map[ $key ];
		}
		return 'processing';
	}

	/**
	 * Map common Arabic/English Egyptian governorate names to WooCommerce EG state codes.
	 */
	public static function map_governorate_code( string $name ): string {
		$norm = mb_strtolower( trim( $name ) );
		$map  = array(
			'القاهرة'      => 'EGC',
			'القاهره'      => 'EGC',
			'cairo'        => 'EGC',
			'الجيزة'       => 'EGGZ',
			'الجيزه'       => 'EGGZ',
			'giza'         => 'EGGZ',
			'الإسكندرية'   => 'EGALX',
			'الاسكندرية'   => 'EGALX',
			'الاسكندريه'   => 'EGALX',
			'alexandria'   => 'EGALX',
			'الدقهلية'     => 'EGDK',
			'الشرقية'      => 'EGSHR',
			'الغربية'      => 'EGGH',
			'المنوفية'     => 'EGMNF',
			'القليوبية'    => 'EGKB',
			'البحيرة'      => 'EGBH',
			'كفر الشيخ'    => 'EGKFS',
			'دمياط'        => 'EGDT',
			'بورسعيد'      => 'EGPTS',
			'الإسماعيلية'  => 'EGIS',
			'السويس'       => 'EGSUZ',
			'الفيوم'       => 'EGFYM',
			'بني سويف'     => 'EGBNS',
			'المنيا'       => 'EGMN',
			'أسيوط'        => 'EGAST',
			'سوهاج'        => 'EGSHG',
			'قنا'          => 'EGKN',
			'الأقصر'       => 'EGLX',
			'أسوان'        => 'EGASN',
			'البحر الأحمر' => 'EGBA',
			'مطروح'        => 'EGMT',
		);

		return $map[ $norm ] ?? $name;
	}

	/**
	 * Update running batch counters atomically.
	 */
	private static function increment_batch_counters( int $batch_id, int $total, int $processed, int $created, int $updated, int $skipped, int $failed ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET total_items = GREATEST(total_items, %d), processed_items = processed_items + %d, created_count = created_count + %d, updated_count = updated_count + %d, skipped_count = skipped_count + %d, failed_count = failed_count + %d WHERE id = %d',
				Database::table( 'batches' ),
				$total,
				$processed,
				$created,
				$updated,
				$skipped,
				$failed,
				$batch_id
			)
		);
	}

	/**
	 * Mark batch finished.
	 */
	public static function finish_batch( int $batch_id, string $status = 'completed' ): void {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->update(
			Database::table( 'batches' ),
			array(
				'status'      => sanitize_key( $status ),
				'finished_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $batch_id ),
			array( '%s', '%s' ),
			array( '%d' )
		);
	}
}
