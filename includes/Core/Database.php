<?php
/**
 * Normalized Database Schema & Batch/Log Storage (4 Tables).
 *
 * @package NaqlaEasyOrders\Core
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database {

	/**
	 * Return prefixed full table name.
	 */
	public static function table( string $slug ): string {
		global $wpdb;

		$allowed = array(
			'batches'    => 'naqla_eo_batches',
			'entity_map' => 'naqla_eo_entity_map',
			'redirects'  => 'naqla_eo_redirects',
			'logs'       => 'naqla_eo_logs',
		);

		$suffix = $allowed[ $slug ] ?? 'naqla_eo_' . sanitize_key( $slug );
		return $wpdb->prefix . $suffix;
	}

	/**
	 * Create or upgrade all plugin database tables via dbDelta.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$schemas         = self::get_table_schemas( $charset_collate );

		foreach ( $schemas as $sql ) {
			dbDelta( $sql );
		}

		update_option( 'naqla_eo_db_version', NAQLA_EO_DB_VERSION, false );
	}

	/**
	 * Upgrade schema if plugin DB version changed.
	 */
	public static function maybe_upgrade(): void {
		$installed = (string) get_option( 'naqla_eo_db_version', '' );
		if ( NAQLA_EO_DB_VERSION !== $installed ) {
			self::install();
		}
	}

	/**
	 * Return CREATE TABLE definitions for dbDelta and standalone tests.
	 *
	 * @return array<string, string>
	 */
	public static function get_table_schemas( string $charset_collate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' ): array {
		$t_batches   = self::table( 'batches' );
		$t_map       = self::table( 'entity_map' );
		$t_redirects = self::table( 'redirects' );
		$t_logs      = self::table( 'logs' );

		return array(
			'batches'    => "CREATE TABLE {$t_batches} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_key VARCHAR(64) NOT NULL,
				batch_type VARCHAR(32) NOT NULL DEFAULT 'products',
				mode VARCHAR(20) NOT NULL DEFAULT 'migrate',
				is_dry_run TINYINT(1) NOT NULL DEFAULT 0,
				status VARCHAR(20) NOT NULL DEFAULT 'running',
				total_items INT UNSIGNED NOT NULL DEFAULT 0,
				processed_items INT UNSIGNED NOT NULL DEFAULT 0,
				created_count INT UNSIGNED NOT NULL DEFAULT 0,
				updated_count INT UNSIGNED NOT NULL DEFAULT 0,
				skipped_count INT UNSIGNED NOT NULL DEFAULT 0,
				failed_count INT UNSIGNED NOT NULL DEFAULT 0,
				meta_json LONGTEXT NULL,
				started_at DATETIME NOT NULL,
				finished_at DATETIME NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY batch_key (batch_key),
				KEY status_idx (status)
			) {$charset_collate};",

			'entity_map' => "CREATE TABLE {$t_map} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				entity_type VARCHAR(32) NOT NULL,
				remote_id VARCHAR(128) NOT NULL,
				remote_parent_id VARCHAR(128) NOT NULL DEFAULT '',
				remote_slug VARCHAR(255) NOT NULL DEFAULT '',
				wc_id BIGINT UNSIGNED NOT NULL,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				last_synced_at DATETIME NOT NULL,
				checksum CHAR(32) NOT NULL DEFAULT '',
				PRIMARY KEY  (id),
				UNIQUE KEY entity_remote (entity_type, remote_id),
				KEY wc_id_idx (wc_id),
				KEY batch_id_idx (batch_id)
			) {$charset_collate};",

			'redirects'  => "CREATE TABLE {$t_redirects} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				source_path VARCHAR(512) NOT NULL,
				target_url VARCHAR(512) NOT NULL,
				status_code SMALLINT UNSIGNED NOT NULL DEFAULT 301,
				entity_type VARCHAR(32) NOT NULL DEFAULT 'product',
				wc_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				hits BIGINT UNSIGNED NOT NULL DEFAULT 0,
				is_active TINYINT(1) NOT NULL DEFAULT 1,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY source_path_idx (source_path(191)),
				KEY active_idx (is_active)
			) {$charset_collate};",

			'logs'       => "CREATE TABLE {$t_logs} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				batch_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				level VARCHAR(16) NOT NULL DEFAULT 'info',
				entity_type VARCHAR(32) NOT NULL DEFAULT 'system',
				remote_id VARCHAR(128) NOT NULL DEFAULT '',
				message TEXT NOT NULL,
				created_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY batch_idx (batch_id),
				KEY level_idx (level)
			) {$charset_collate};",
		);
	}

	/**
	 * Write a log record.
	 */
	public static function log( string $message, string $level = 'info', int $batch_id = 0, string $entity_type = 'system', string $remote_id = '' ): void {
		global $wpdb;

		$allowed_levels = array( 'info', 'success', 'warning', 'error' );
		if ( ! in_array( $level, $allowed_levels, true ) ) {
			$level = 'info';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$wpdb->insert(
			self::table( 'logs' ),
			array(
				'batch_id'    => $batch_id,
				'level'       => $level,
				'entity_type' => sanitize_key( $entity_type ),
				'remote_id'   => sanitize_text_field( substr( $remote_id, 0, 128 ) ),
				'message'     => sanitize_text_field( $message ),
				'created_at'  => current_time( 'mysql', true ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Fetch summary KPI metrics for Dashboard.
	 *
	 * @return array<string, int>
	 */
	public static function get_stats(): array {
		global $wpdb;

		$t_map       = self::table( 'entity_map' );
		$t_redirects = self::table( 'redirects' );
		$t_batches   = self::table( 'batches' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$products = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = %s", $t_map, 'product' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$variations = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = %s", $t_map, 'variation' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$categories = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = %s", $t_map, 'category' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$orders = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE entity_type = %s", $t_map, 'order' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirects = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE is_active = 1", $t_redirects ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$redirect_hits = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COALESCE(SUM(hits), 0) FROM %i", $t_redirects ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$batches = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $t_batches ) );

		return array(
			'products'      => $products,
			'variations'    => $variations,
			'categories'    => $categories,
			'orders'        => $orders,
			'redirects'     => $redirects,
			'redirect_hits' => $redirect_hits,
			'batches'       => $batches,
		);
	}

	/**
	 * Look up an already-imported WooCommerce object ID by EasyOrders entity + remote ID.
	 */
	public static function find_mapped_wc_id( string $entity_type, string $remote_id ): int {
		global $wpdb;

		if ( '' === $remote_id ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$val = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT wc_id FROM %i WHERE entity_type = %s AND remote_id = %s LIMIT 1',
				self::table( 'entity_map' ),
				$entity_type,
				$remote_id
			)
		);

		return $val ? (int) $val : 0;
	}

	/**
	 * Look up remote EasyOrders ID from a WooCommerce ID.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function find_mapping_by_wc_id( string $entity_type, int $wc_id ): ?array {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE entity_type = %s AND wc_id = %d LIMIT 1',
				self::table( 'entity_map' ),
				$entity_type,
				$wc_id
			),
			ARRAY_A
		);

		return is_array( $row ) ? $row : null;
	}

	/**
	 * Upsert a mapping row linking an EasyOrders remote entity to a WooCommerce entity.
	 */
	public static function upsert_mapping(
		string $entity_type,
		string $remote_id,
		int $wc_id,
		int $batch_id = 0,
		string $remote_slug = '',
		string $remote_parent_id = '',
		string $checksum = ''
	): void {
		global $wpdb;

		$existing = self::find_mapped_wc_id( $entity_type, $remote_id );
		$data     = array(
			'entity_type'      => sanitize_key( $entity_type ),
			'remote_id'        => sanitize_text_field( substr( $remote_id, 0, 128 ) ),
			'remote_parent_id' => sanitize_text_field( substr( $remote_parent_id, 0, 128 ) ),
			'remote_slug'      => sanitize_text_field( substr( $remote_slug, 0, 255 ) ),
			'wc_id'            => $wc_id,
			'batch_id'         => $batch_id,
			'last_synced_at'   => current_time( 'mysql', true ),
			'checksum'         => substr( $checksum, 0, 32 ),
		);

		if ( $existing > 0 ) {
			// Keep the batch that originally created the entity: re-running a migration must not
			// re-assign older items to the new batch (rolling back the new batch would delete them).
			unset( $data['batch_id'] );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update(
				self::table( 'entity_map' ),
				$data,
				array(
					'entity_type' => $data['entity_type'],
					'remote_id'   => $data['remote_id'],
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' ),
				array( '%s', '%s' )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$wpdb->insert(
				self::table( 'entity_map' ),
				$data,
				array( '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
			);
		}
	}
}
