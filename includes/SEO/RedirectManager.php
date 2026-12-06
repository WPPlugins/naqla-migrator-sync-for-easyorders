<?php
/**
 * SEO 301 Redirect Manager (Protects Google Rankings & Ad URLs After Migration).
 *
 * @package NaqlaEasyOrders\SEO
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\SEO;

use NaqlaEasyOrders\Core\Database;
use NaqlaEasyOrders\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RedirectManager {

	/**
	 * Attach lightweight frontend 301 handler.
	 */
	public static function init(): void {
		if ( ! is_admin() && Settings::get( 'redirects.enabled', true ) ) {
			add_action( 'template_redirect', array( __CLASS__, 'maybe_redirect' ), 1 );
		}
	}

	/**
	 * Match incoming request path against active EasyOrders redirects and fire 301.
	 */
	public static function maybe_redirect(): void {
		// Never redirect an already-resolved WooCommerce product or category page.
		if ( ( function_exists( 'is_singular' ) && is_singular( 'product' ) ) || ( function_exists( 'is_tax' ) && is_tax( 'product_cat' ) ) ) {
			return;
		}

		$raw_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		$path    = self::normalize_path( $raw_uri );
		if ( '' === $path || '/' === $path ) {
			return;
		}

		if ( ! is_404() ) {
			$p_pref = (string) Settings::get( 'redirects.product_prefix', '/products/' );
			$c_pref = (string) Settings::get( 'redirects.category_prefix', '/categories/' );
			if ( ! str_starts_with( $path, $p_pref ) && ! str_starts_with( $path, $c_pref ) ) {
				return;
			}
		}

		global $wpdb;
		$table = Database::table( 'redirects' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, target_url, status_code FROM %i WHERE is_active = 1 AND (source_path = %s OR source_path = %s) LIMIT 1',
				$table,
				$path,
				rawurldecode( $path )
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) || empty( $row['target_url'] ) ) {
			return;
		}

		// Prevent infinite redirect loops if old path equals new target path.
		$target_path = self::normalize_path( (string) $row['target_url'] );
		if ( $target_path === $path || rawurldecode( $target_path ) === rawurldecode( $path ) ) {
			return;
		}

		// Increment hit counter cleanly.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare( 'UPDATE %i SET hits = hits + 1 WHERE id = %d', $table, (int) $row['id'] )
		);

		$code   = in_array( (int) $row['status_code'], array( 301, 302, 307 ), true ) ? (int) $row['status_code'] : 301;
		$target = esc_url_raw( (string) $row['target_url'] );

		// Admin-defined redirects may point to another domain: allow exactly that host for this redirect,
		// otherwise wp_safe_redirect() would silently send visitors to wp-admin.
		$target_host = wp_parse_url( $target, PHP_URL_HOST );
		if ( is_string( $target_host ) && '' !== $target_host ) {
			add_filter(
				'allowed_redirect_hosts',
				static function ( array $hosts ) use ( $target_host ): array {
					$hosts[] = $target_host;
					return $hosts;
				}
			);
		}

		wp_safe_redirect( $target, $code, 'Naqla Migrator for EasyOrders' );
		exit;
	}

	/**
	 * Register or update a 301 redirect rule.
	 */
	public static function register( string $source_path, string $target_url, string $entity_type = 'product', int $wc_id = 0, int $batch_id = 0, int $status_code = 301 ): int {
		global $wpdb;

		$source = self::normalize_path( $source_path );
		$target = esc_url_raw( trim( $target_url ) );

		if ( '' === $source || '/' === $source || '' === $target ) {
			return 0;
		}

		$table = Database::table( 'redirects' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare( 'SELECT id FROM %i WHERE source_path = %s LIMIT 1', $table, $source )
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				$table,
				array(
					'target_url'  => $target,
					'status_code' => $status_code,
					'is_active'   => 1,
				),
				array( 'id' => (int) $existing ),
				array( '%s', '%d', '%d' ),
				array( '%d' )
			);
			return (int) $existing;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			$table,
			array(
				'source_path' => $source,
				'target_url'  => $target,
				'status_code' => $status_code,
				'entity_type' => sanitize_key( $entity_type ),
				'wc_id'       => $wc_id,
				'batch_id'    => $batch_id,
				'hits'        => 0,
				'is_active'   => 1,
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%s', '%s', '%d', '%s', '%d', '%d', '%d', '%d', '%s' )
		);

		return (int) $wpdb->insert_id;
	}

	/**
	 * Delete a redirect row by ID.
	 */
	public static function delete( int $id ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (bool) $wpdb->delete( Database::table( 'redirects' ), array( 'id' => $id ), array( '%d' ) );
	}

	/**
	 * Fetch active redirects for Admin UI.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function list_redirects( int $limit = 100 ): array {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Database::table( 'redirects' ), max( 1, min( 500, $limit ) ) ),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Stream redirects CSV compatible with Rank Math, Yoast SEO, and Redirection plugin.
	 */
	public static function stream_csv( string $format = 'rankmath' ): void {
		$rows = self::list_redirects( 5000 );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="naqla-eo-redirects-' . sanitize_key( $format ) . '-' . gmdate( 'Y-m-d' ) . '.csv"' );

		// UTF-8 BOM for clean Arabic display in Excel.
		echo "\xEF\xBB\xBF";

		$out = fopen( 'php://output', 'w' );
		if ( ! $out ) {
			return;
		}

		if ( 'rankmath' === $format ) {
			fputcsv( $out, array( 'id', 'source', 'matching', 'destination', 'type', 'category', 'status' ) );
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['id'], ltrim( (string) $r['source_path'], '/' ), 'exact', $r['target_url'], $r['status_code'], 'easyorders-migration', 'active' ) );
			}
		} else {
			fputcsv( $out, array( 'source', 'target', 'code', 'hits' ) );
			foreach ( $rows as $r ) {
				fputcsv( $out, array( $r['source_path'], $r['target_url'], $r['status_code'], $r['hits'] ) );
			}
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		fclose( $out );
	}

	/**
	 * Normalize a URL or relative path into a clean lowercase leading-slash path.
	 */
	public static function normalize_path( string $url_or_path ): string {
		$parsed = wp_parse_url( trim( $url_or_path ), PHP_URL_PATH );
		$path   = is_string( $parsed ) ? $parsed : trim( $url_or_path );
		$path   = '/' . ltrim( $path, '/' );
		if ( strlen( $path ) > 1 ) {
			$path = untrailingslashit( $path );
		}
		return $path;
	}
}
