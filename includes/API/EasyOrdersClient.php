<?php
/**
 * EasyOrders Official External Apps REST API Client.
 *
 * Uses WordPress HTTP API (wp_remote_request) with Api-Key header authentication,
 * automatic pagination normalization, and graceful rate-limit handling.
 *
 * @package NaqlaEasyOrders\API
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\API;

use NaqlaEasyOrders\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EasyOrdersClient {

	private string $base_url;
	private string $api_key;

	public function __construct( ?string $api_key = null, ?string $base_url = null ) {
		$this->api_key  = null !== $api_key ? trim( $api_key ) : (string) Settings::get( 'connection.api_key', '' );
		$this->base_url = untrailingslashit(
			null !== $base_url && '' !== trim( $base_url )
				? trim( $base_url )
				: (string) Settings::get( 'connection.api_base_url', 'https://api.easy-orders.net/api/v1/external-apps' )
		);
	}

	/**
	 * Test API connectivity and return live catalog preview counts.
	 *
	 * @return array{ok: bool, message: string, sample_products: int, sample_categories: int, http_code: int}
	 */
	public function test_connection(): array {
		if ( '' === $this->api_key ) {
			return array(
				'ok'                => false,
				'message'           => __( 'Please enter your EasyOrders API Key first.', 'naqla-migrator-sync-for-easyorders' ),
				'sample_products'   => 0,
				'sample_categories' => 0,
				'http_code'         => 0,
			);
		}

		$prod_res = $this->request( 'GET', '/products', array( 'limit' => 5, 'page' => 1 ) );
		if ( ! $prod_res['ok'] ) {
			Settings::update(
				array(
					'connection' => array(
						'last_tested_at' => current_time( 'mysql', true ),
						'last_status'    => 'error',
					),
				)
			);
			return array(
				'ok'                => false,
				'message'           => $prod_res['message'],
				'sample_products'   => 0,
				'sample_categories' => 0,
				'http_code'         => $prod_res['http_code'],
			);
		}

		$cat_res  = $this->request( 'GET', '/categories', array( 'limit' => 5, 'page' => 1 ) );
		$products = self::extract_items( $prod_res['data'] );
		$cats     = $cat_res['ok'] ? self::extract_items( $cat_res['data'] ) : array();

		Settings::update(
			array(
				'connection' => array(
					'last_tested_at' => current_time( 'mysql', true ),
					'last_status'    => 'connected',
				),
			)
		);

		return array(
			'ok'                => true,
			'message'           => __( 'Connected to EasyOrders API successfully!', 'naqla-migrator-sync-for-easyorders' ),
			'sample_products'   => self::extract_total( $prod_res['data'], count( $products ) ),
			'sample_categories' => self::extract_total( $cat_res['data'] ?? array(), count( $cats ) ),
			'http_code'         => $prod_res['http_code'],
		);
	}

	/**
	 * Fetch paginated products from EasyOrders.
	 *
	 * @param int                  $page    1-based page number.
	 * @param int                  $limit   Items per page.
	 * @param array<string, mixed> $filters Optional EasyOrders query params.
	 * @return array{ok: bool, items: array<int, array<string, mixed>>, total: int, has_more: bool, message: string}
	 */
	public function get_products( int $page = 1, int $limit = 20, array $filters = array() ): array {
		$query = array_merge(
			array(
				'page'  => max( 1, $page ),
				'limit' => max( 1, min( 100, $limit ) ),
			),
			$filters
		);

		$res = $this->request( 'GET', '/products', $query );
		if ( ! $res['ok'] ) {
			return array(
				'ok'       => false,
				'items'    => array(),
				'total'    => 0,
				'has_more' => false,
				'message'  => $res['message'],
			);
		}

		$items    = self::extract_items( $res['data'] );
		$total    = self::extract_total( $res['data'], count( $items ) );
		$has_more = ( $page * $limit ) < $total || ( count( $items ) >= $limit && $total === count( $items ) );

		return array(
			'ok'       => true,
			'items'    => $items,
			'total'    => $total,
			'has_more' => $has_more,
			'message'  => '',
		);
	}

	/**
	 * Fetch a single product with full details and variations.
	 *
	 * @return array{ok: bool, item: array<string, mixed>, message: string}
	 */
	public function get_product( string $product_id ): array {
		$res = $this->request( 'GET', '/products/' . rawurlencode( $product_id ) );
		if ( ! $res['ok'] || ! is_array( $res['data'] ) ) {
			return array(
				'ok'      => false,
				'item'    => array(),
				'message' => $res['message'],
			);
		}
		return array(
			'ok'      => true,
			'item'    => $res['data'],
			'message' => '',
		);
	}

	/**
	 * Fetch store categories.
	 *
	 * @return array{ok: bool, items: array<int, array<string, mixed>>, total: int, has_more: bool, message: string}
	 */
	public function get_categories( int $page = 1, int $limit = 50 ): array {
		$res = $this->request(
			'GET',
			'/categories',
			array(
				'page'  => max( 1, $page ),
				'limit' => max( 1, min( 100, $limit ) ),
			)
		);

		if ( ! $res['ok'] ) {
			return array(
				'ok'       => false,
				'items'    => array(),
				'total'    => 0,
				'has_more' => false,
				'message'  => $res['message'],
			);
		}

		$items = self::extract_items( $res['data'] );
		$total = self::extract_total( $res['data'], count( $items ) );

		return array(
			'ok'       => true,
			'items'    => $items,
			'total'    => $total,
			'has_more' => ( $page * $limit ) < $total,
			'message'  => '',
		);
	}

	/**
	 * Fetch paginated orders from EasyOrders.
	 *
	 * @return array{ok: bool, items: array<int, array<string, mixed>>, total: int, has_more: bool, message: string}
	 */
	public function get_orders( int $page = 1, int $limit = 20, array $filters = array() ): array {
		$query = array_merge(
			array(
				'page'  => max( 1, $page ),
				'limit' => max( 1, min( 100, $limit ) ),
			),
			$filters
		);

		$res = $this->request( 'GET', '/orders', $query );
		if ( ! $res['ok'] ) {
			return array(
				'ok'       => false,
				'items'    => array(),
				'total'    => 0,
				'has_more' => false,
				'message'  => $res['message'],
			);
		}

		$items    = self::extract_items( $res['data'] );
		$total    = self::extract_total( $res['data'], count( $items ) );
		$has_more = ( $page * $limit ) < $total || ( count( $items ) >= $limit && $total === count( $items ) );

		return array(
			'ok'       => true,
			'items'    => $items,
			'total'    => $total,
			'has_more' => $has_more,
			'message'  => '',
		);
	}

	/**
	 * Push updated stock quantity back to EasyOrders for a product or variant.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public function update_variant_quantity( string $product_code, string $variant_code, int $quantity ): array {
		if ( '' === $product_code ) {
			return array( 'ok' => false, 'message' => 'Missing remote product ID.' );
		}

		if ( '' !== $variant_code ) {
			$endpoint = '/products/variants/' . rawurlencode( $product_code ) . '/' . rawurlencode( $variant_code ) . '/quantity';
			$res      = $this->request( 'PATCH', $endpoint, array(), array( 'quantity' => max( 0, $quantity ) ) );
		} else {
			$endpoint = '/products/' . rawurlencode( $product_code );
			$res      = $this->request( 'PATCH', $endpoint, array(), array( 'quantity' => max( 0, $quantity ) ) );
		}

		return array(
			'ok'      => $res['ok'],
			'message' => $res['message'],
		);
	}

	/**
	 * Low-level HTTP transport using wp_remote_request.
	 *
	 * @param string               $method   HTTP method.
	 * @param string               $endpoint Relative path.
	 * @param array<string, mixed> $query    Query args.
	 * @param array<string, mixed> $body     JSON body for write calls.
	 * @return array{ok: bool, http_code: int, data: mixed, message: string}
	 */
	public function request( string $method, string $endpoint, array $query = array(), array $body = array() ): array {
		if ( '' === $this->api_key ) {
			return array(
				'ok'        => false,
				'http_code' => 0,
				'data'      => null,
				'message'   => __( 'EasyOrders API Key is missing.', 'naqla-migrator-sync-for-easyorders' ),
			);
		}

		$url = $this->base_url . '/' . ltrim( $endpoint, '/' );
		if ( ! empty( $query ) ) {
			$url = add_query_arg( $query, $url );
		}

		$args = array(
			'method'  => strtoupper( $method ),
			'timeout' => 25,
			'headers' => array(
				'Api-Key'      => $this->api_key,
				'Accept'       => 'application/json',
				'Content-Type' => 'application/json',
				'User-Agent'   => 'NaqlaForEasyOrders/' . NAQLA_EO_VERSION . '; ' . home_url(),
			),
		);

		if ( ! empty( $body ) && in_array( $args['method'], array( 'POST', 'PUT', 'PATCH' ), true ) ) {
			$args['body'] = wp_json_encode( $body );
		}

		$response = wp_remote_request( $url, $args );

		if ( is_wp_error( $response ) ) {
			return array(
				'ok'        => false,
				'http_code' => 0,
				'data'      => null,
				'message'   => $response->get_error_message(),
			);
		}

		$code    = (int) wp_remote_retrieve_response_code( $response );
		$raw     = (string) wp_remote_retrieve_body( $response );
		$decoded = '' !== $raw ? json_decode( $raw, true ) : array();

		if ( $code >= 200 && $code < 300 ) {
			return array(
				'ok'        => true,
				'http_code' => $code,
				'data'      => is_array( $decoded ) ? $decoded : array(),
				'message'   => '',
			);
		}

		$err_msg = '';
		if ( is_array( $decoded ) ) {
			if ( ! empty( $decoded['message'] ) ) {
				$err_msg = is_array( $decoded['message'] ) ? implode( ', ', $decoded['message'] ) : (string) $decoded['message'];
			} elseif ( ! empty( $decoded['error'] ) ) {
				$err_msg = (string) $decoded['error'];
			}
		}

		if ( '' === $err_msg ) {
			if ( 401 === $code || 403 === $code ) {
				$err_msg = __( 'Invalid API Key or insufficient permissions in EasyOrders.', 'naqla-migrator-sync-for-easyorders' );
			} elseif ( 429 === $code ) {
				$err_msg = __( 'EasyOrders API rate limit reached. Try reducing batch size.', 'naqla-migrator-sync-for-easyorders' );
			} else {
				$err_msg = sprintf( 'EasyOrders API HTTP %d', $code );
			}
		}

		return array(
			'ok'        => false,
			'http_code' => $code,
			'data'      => $decoded,
			'message'   => $err_msg,
		);
	}

	/**
	 * Normalize various EasyOrders paginated response envelopes into a flat item list.
	 *
	 * @param mixed $payload Decoded JSON payload.
	 * @return array<int, array<string, mixed>>
	 */
	public static function extract_items( $payload ): array {
		if ( ! is_array( $payload ) ) {
			return array();
		}

		if ( isset( $payload['data'] ) && is_array( $payload['data'] ) ) {
			return array_values( array_filter( $payload['data'], 'is_array' ) );
		}

		if ( isset( $payload['items'] ) && is_array( $payload['items'] ) ) {
			return array_values( array_filter( $payload['items'], 'is_array' ) );
		}

		if ( isset( $payload['products'] ) && is_array( $payload['products'] ) ) {
			return array_values( array_filter( $payload['products'], 'is_array' ) );
		}

		if ( isset( $payload['orders'] ) && is_array( $payload['orders'] ) ) {
			return array_values( array_filter( $payload['orders'], 'is_array' ) );
		}

		if ( isset( $payload['categories'] ) && is_array( $payload['categories'] ) ) {
			return array_values( array_filter( $payload['categories'], 'is_array' ) );
		}

		// Plain numeric JSON array (PHP 8.0 compatible).
		if ( isset( $payload[0] ) && is_array( $payload[0] ) ) {
			return array_values( array_filter( $payload, 'is_array' ) );
		}

		return array();
	}

	/**
	 * Extract total item count from EasyOrders pagination metadata.
	 *
	 * @param mixed $payload  Decoded JSON payload.
	 * @param int   $fallback Count of extracted items.
	 */
	public static function extract_total( $payload, int $fallback ): int {
		if ( ! is_array( $payload ) ) {
			return $fallback;
		}

		foreach ( array( 'total', 'count', 'totalCount', 'total_items' ) as $k ) {
			if ( isset( $payload[ $k ] ) && is_numeric( $payload[ $k ] ) ) {
				return (int) $payload[ $k ];
			}
		}

		if ( isset( $payload['meta']['total'] ) && is_numeric( $payload['meta']['total'] ) ) {
			return (int) $payload['meta']['total'];
		}

		return $fallback;
	}
}
