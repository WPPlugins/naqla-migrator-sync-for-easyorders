<?php
/**
 * WP-CLI Commands for Naqla Migrator & Sync for EasyOrders.
 *
 * Commands:
 *  - wp naqla-eo test
 *  - wp naqla-eo migrate --type=products [--dry-run]
 *  - wp naqla-eo sync
 *  - wp naqla-eo rollback <batch_id>
 *  - wp naqla-eo stats
 *
 * @package NaqlaEasyOrders\CLI
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\CLI;

use NaqlaEasyOrders\API\EasyOrdersClient;
use NaqlaEasyOrders\Core\Database;
use NaqlaEasyOrders\Migrator\MigrationEngine;
use NaqlaEasyOrders\Sync\SyncManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CliCommands {

	/**
	 * Register WP-CLI namespace when running in CLI.
	 */
	public static function register(): void {
		if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! class_exists( 'WP_CLI' ) ) {
			return;
		}

		\WP_CLI::add_command( 'naqla-eo', __CLASS__ );
	}

	/**
	 * Test EasyOrders API connection.
	 */
	public function test(): void {
		$client = new EasyOrdersClient();
		$res    = $client->test_connection();
		if ( $res['ok'] ) {
			\WP_CLI::success( sprintf( '%s (Products: %d, Categories: %d)', $res['message'], $res['sample_products'], $res['sample_categories'] ) );
		} else {
			\WP_CLI::error( $res['message'] );
		}
	}

	/**
	 * Migrate categories, products, or orders from EasyOrders.
	 *
	 * ## OPTIONS
	 * [--type=<type>]
	 * : Entity type (categories, products, orders). Default: products.
	 * [--dry-run]
	 * : Import only the configured sample limit.
	 *
	 * @param array<int, string>    $args       Positional args.
	 * @param array<string, string> $assoc_args Named options.
	 */
	public function migrate( array $args, array $assoc_args ): void {
		$type    = sanitize_key( $assoc_args['type'] ?? 'products' );
		$dry_run = isset( $assoc_args['dry-run'] );

		$batch = MigrationEngine::start_batch( $type, $dry_run, 'cli' );
		if ( ! $batch['ok'] ) {
			\WP_CLI::error( $batch['message'] );
		}

		$page = 1;
		do {
			$res = MigrationEngine::process_chunk( $batch['batch_id'], $type, $page, $dry_run );
			if ( ! $res['ok'] ) {
				\WP_CLI::error( (string) $res['message'] );
			}
			\WP_CLI::log( sprintf( 'Page %d: created=%d updated=%d skipped=%d failed=%d', $page, $res['created'], $res['updated'], $res['skipped'], $res['failed'] ) );
			$page = (int) $res['next_page'];
		} while ( $page > 0 );

		\WP_CLI::success( sprintf( 'Migration batch #%d finished.', $batch['batch_id'] ) );
	}

	/**
	 * Trigger an immediate live sync cycle.
	 */
	public function sync(): void {
		$res = SyncManager::run_scheduled_sync( true );
		if ( $res['ok'] ) {
			\WP_CLI::success( sprintf( '%s (Products: %d, Orders: %d)', $res['message'], $res['products_synced'], $res['orders_synced'] ) );
		} else {
			\WP_CLI::error( $res['message'] );
		}
	}

	/**
	 * Roll back an imported migration batch by ID.
	 *
	 * @param array<int, string> $args Batch ID.
	 */
	public function rollback( array $args ): void {
		$batch_id = isset( $args[0] ) ? absint( $args[0] ) : 0;
		if ( $batch_id <= 0 ) {
			\WP_CLI::error( 'Please provide a valid batch ID.' );
		}
		$res = MigrationEngine::rollback_batch( $batch_id );
		\WP_CLI::success(
			sprintf(
				'Batch #%d rolled back: %d products, %d categories, %d orders, %d images, %d redirects deleted.',
				$batch_id,
				$res['deleted_products'],
				$res['deleted_categories'],
				$res['deleted_orders'],
				$res['deleted_images'],
				$res['deleted_redirects']
			)
		);
	}

	/**
	 * Show live migration statistics.
	 */
	public function stats(): void {
		$stats = Database::get_stats();
		foreach ( $stats as $k => $v ) {
			\WP_CLI::log( sprintf( '%s: %d', $k, $v ) );
		}
	}
}
