<?php
/**
 * Fired when Naqla Migrator & Sync for EasyOrders is uninstalled.
 *
 * Only purges database tables and options when the administrator explicitly enabled
 * "Delete All Data on Uninstall" in plugin settings.
 *
 * @package NaqlaEasyOrders
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( static function (): void {
	$settings = get_option( 'naqla_eo_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['general']['delete_data_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;

	$tables = array(
		'naqla_eo_batches',
		'naqla_eo_entity_map',
		'naqla_eo_redirects',
		'naqla_eo_logs',
	);

	foreach ( $tables as $table ) {
		$full_name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $full_name ) );
	}

	$options = array(
		'naqla_eo_settings',
		'naqla_eo_db_version',
		'naqla_eo_last_sync_stats',
		'naqla_eo_webhook_secret',
	);

	foreach ( $options as $opt ) {
		delete_option( $opt );
	}

	wp_clear_scheduled_hook( 'naqla_eo_cron_live_sync' );
} )();
