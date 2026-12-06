<?php
/**
 * Migration Batches History, One-Click Safe Rollback & Diagnostic Logs Tab.
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

use NaqlaEasyOrders\Core\Database;

global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$batches = $wpdb->get_results(
	$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 30', Database::table( 'batches' ) ),
	ARRAY_A
);
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
$logs = $wpdb->get_results(
	$wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', Database::table( 'logs' ) ),
	ARRAY_A
);

$dl_nonce = wp_create_nonce( 'naqla_eo_download_nonce' );
$logs_csv = add_query_arg( array( 'naqla_eo_download' => 'logs_csv', '_wpnonce' => $dl_nonce ), admin_url( 'admin.php?page=naqla-for-easyorders' ) );
?>
<section class="neq-card">
	<div class="neq-card-header">
		<h2>⏪ <?php echo esc_html__( 'Migration Batches & One-Click Rollback', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
	</div>

	<?php if ( empty( $batches ) ) : ?>
		<div class="neq-empty-ok">
			<div class="neq-empty-icon">📦</div>
			<p class="neq-muted"><?php echo esc_html__( 'No migration batches executed yet.', 'naqla-migrator-sync-for-easyorders' ); ?></p>
		</div>
	<?php else : ?>
		<div class="neq-table-wrap">
			<table class="neq-table">
				<thead>
					<tr>
						<th>#</th>
						<th><?php echo esc_html__( 'Type', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Status', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Created / Updated / Failed', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Started At (UTC)', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Rollback', 'naqla-migrator-sync-for-easyorders' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $batches as $b ) : ?>
						<tr>
							<td><strong>#<?php echo esc_html( (string) $b['id'] ); ?></strong></td>
							<td>
								<code><?php echo esc_html( (string) $b['batch_type'] ); ?></code>
								<?php if ( ! empty( $b['is_dry_run'] ) ) : ?>
									<span class="neq-badge neq-badge-warn"><?php echo esc_html__( 'Dry Run', 'naqla-migrator-sync-for-easyorders' ); ?></span>
								<?php endif; ?>
							</td>
							<td><span class="neq-status-pill neq-st-<?php echo esc_attr( (string) $b['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $b['status'] ) ); ?></span></td>
							<td>
								<strong style="color:#059669;"><?php echo esc_html( (string) $b['created_count'] ); ?></strong> /
								<strong style="color:#0284c7;"><?php echo esc_html( (string) $b['updated_count'] ); ?></strong> /
								<strong style="color:#dc2626;"><?php echo esc_html( (string) $b['failed_count'] ); ?></strong>
							</td>
							<td dir="ltr"><?php echo esc_html( (string) $b['started_at'] ); ?></td>
							<td>
								<?php if ( 'rolled_back' !== (string) $b['status'] ) : ?>
									<button type="button" class="neq-btn neq-btn-xs neq-btn-danger neq-rollback-btn" data-batch="<?php echo esc_attr( (string) $b['id'] ); ?>">
										⏪ <?php echo esc_html__( 'Rollback Batch', 'naqla-migrator-sync-for-easyorders' ); ?>
									</button>
								<?php else : ?>
									<span class="neq-muted"><?php echo esc_html__( 'Rolled Back', 'naqla-migrator-sync-for-easyorders' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>

<section class="neq-card">
	<div class="neq-card-header">
		<h2>🧾 <?php echo esc_html__( 'Recent Migration & Sync Logs', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		<div class="neq-btn-row">
			<a href="<?php echo esc_url( $logs_csv ); ?>" class="neq-btn neq-btn-sm">⬇️ <?php echo esc_html__( 'Export Logs CSV', 'naqla-migrator-sync-for-easyorders' ); ?></a>
			<button type="button" class="neq-btn neq-btn-sm neq-btn-danger" id="neq-btn-purge-logs">🧹 <?php echo esc_html__( 'Clear Logs', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</div>
	</div>

	<?php if ( empty( $logs ) ) : ?>
		<p class="neq-muted"><?php echo esc_html__( 'No log entries yet.', 'naqla-migrator-sync-for-easyorders' ); ?></p>
	<?php else : ?>
		<div class="neq-table-wrap">
			<table class="neq-table">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Level', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Entity', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Message', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Time (UTC)', 'naqla-migrator-sync-for-easyorders' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $logs as $l ) : ?>
						<tr>
							<td><span class="neq-status-pill neq-st-<?php echo esc_attr( (string) $l['level'] ); ?>"><?php echo esc_html( strtoupper( (string) $l['level'] ) ); ?></span></td>
							<td><code><?php echo esc_html( (string) $l['entity_type'] ); ?></code></td>
							<td><?php echo esc_html( (string) $l['message'] ); ?></td>
							<td dir="ltr"><?php echo esc_html( (string) $l['created_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
