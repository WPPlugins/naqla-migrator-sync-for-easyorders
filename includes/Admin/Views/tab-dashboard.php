<?php
/**
 * Dashboard Overview Tab (KPIs, Quick API Connection & Live Status).
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

$conn       = $settings['connection'];
$sync_cfg   = $settings['sync'];
$last_sync  = is_array( $sync_stats ) && ! empty( $sync_stats['last_run_at'] ) ? (string) $sync_stats['last_run_at'] : __( 'Never', 'naqla-migrator-sync-for-easyorders' );
?>
<div class="neq-grid neq-grid-4">
	<div class="neq-card neq-kpi-card">
		<div class="neq-kpi-head"><?php echo esc_html__( 'Migrated Products', 'naqla-migrator-sync-for-easyorders' ); ?></div>
		<div class="neq-kpi-num neq-text-primary"><?php echo esc_html( (string) $stats['products'] ); ?></div>
		<div class="neq-kpi-foot"><?php echo esc_html__( 'Variations', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong><?php echo esc_html( (string) $stats['variations'] ); ?></strong></div>
	</div>

	<div class="neq-card neq-kpi-card">
		<div class="neq-kpi-head"><?php echo esc_html__( 'Categories & Orders', 'naqla-migrator-sync-for-easyorders' ); ?></div>
		<div class="neq-kpi-num"><?php echo esc_html( (string) $stats['orders'] ); ?></div>
		<div class="neq-kpi-foot"><?php echo esc_html__( 'Categories', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong><?php echo esc_html( (string) $stats['categories'] ); ?></strong></div>
	</div>

	<div class="neq-card neq-kpi-card">
		<div class="neq-kpi-head"><?php echo esc_html__( 'Active 301 Redirects', 'naqla-migrator-sync-for-easyorders' ); ?></div>
		<div class="neq-kpi-num neq-text-success"><?php echo esc_html( (string) $stats['redirects'] ); ?></div>
		<div class="neq-kpi-foot"><?php echo esc_html__( 'Saved SEO Visits', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong><?php echo esc_html( (string) $stats['redirect_hits'] ); ?></strong></div>
	</div>

	<div class="neq-card neq-kpi-card">
		<div class="neq-kpi-head"><?php echo esc_html__( 'Live Sync Status', 'naqla-migrator-sync-for-easyorders' ); ?></div>
		<div class="neq-kpi-num">
			<?php if ( ! empty( $sync_cfg['enabled'] ) ) : ?>
				<span class="neq-badge neq-badge-ok"><?php echo esc_html__( 'Active', 'naqla-migrator-sync-for-easyorders' ); ?></span>
			<?php else : ?>
				<span class="neq-badge neq-badge-warn"><?php echo esc_html__( 'Paused', 'naqla-migrator-sync-for-easyorders' ); ?></span>
			<?php endif; ?>
		</div>
		<div class="neq-kpi-foot"><?php echo esc_html__( 'Last Sync', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong><?php echo esc_html( $last_sync ); ?></strong></div>
	</div>
</div>

<div class="neq-grid neq-grid-2">
	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🔑 <?php echo esc_html__( 'Step 1: Connect Your EasyOrders Store', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
			<span class="neq-badge"><?php echo esc_html__( 'Official REST API', 'naqla-migrator-sync-for-easyorders' ); ?></span>
		</div>

		<p class="neq-muted"><?php echo esc_html__( 'Generate an API Key from your EasyOrders dashboard (External Apps / API Keys) with products:read, categories:read, and orders:read permissions, then paste it below.', 'naqla-migrator-sync-for-easyorders' ); ?></p>

		<form id="neq-connection-form" class="neq-settings-form">
			<div class="neq-field">
				<label for="neq-api-key"><?php echo esc_html__( 'EasyOrders API Key', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<input type="password" id="neq-api-key" name="connection[api_key]" value="<?php echo esc_attr( (string) $conn['api_key'] ); ?>" placeholder="eo_live_xxxxxxxxxxxxxxxx" autocomplete="off" />
			</div>

			<div class="neq-form-grid">
				<div class="neq-field">
					<label for="neq-store-url"><?php echo esc_html__( 'Old EasyOrders Store URL (For 301 SEO)', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<input type="url" id="neq-store-url" name="connection[store_url]" value="<?php echo esc_attr( (string) $conn['store_url'] ); ?>" placeholder="https://mystore.easy-orders.net" />
				</div>

				<div class="neq-field">
					<label for="neq-currency"><?php echo esc_html__( 'Store Currency', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<select id="neq-currency" name="connection[store_currency]">
						<?php foreach ( array( 'EGP', 'SAR', 'AED', 'KWD', 'QAR', 'OMR', 'JOD', 'MAD', 'DZD', 'USD' ) as $cur ) : ?>
							<option value="<?php echo esc_attr( $cur ); ?>" <?php selected( (string) $conn['store_currency'], $cur ); ?>><?php echo esc_html( $cur ); ?></option>
						<?php endforeach; ?>
					</select>
				</div>
			</div>

			<div class="neq-btn-row" style="margin-top:12px;">
				<button type="button" class="neq-btn neq-btn-primary" id="neq-btn-test-conn">
					⚡ <?php echo esc_html__( 'Save & Test Connection', 'naqla-migrator-sync-for-easyorders' ); ?>
				</button>
				<button type="submit" class="neq-btn">
					💾 <?php echo esc_html__( 'Save Credentials', 'naqla-migrator-sync-for-easyorders' ); ?>
				</button>
			</div>
		</form>

		<div id="neq-conn-result" class="neq-alert-box" style="display:none;"></div>
	</section>

	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🧭 <?php echo esc_html__( 'Quick Migration Checklist', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<ol class="neq-steps-list">
			<li>
				<strong><?php echo esc_html__( 'Connect via API Key', 'naqla-migrator-sync-for-easyorders' ); ?></strong> —
				<?php echo esc_html__( 'No CSV cleanup or Excel encoding headaches. Pull live data directly.', 'naqla-migrator-sync-for-easyorders' ); ?>
			</li>
			<li>
				<strong><?php echo esc_html__( 'Run Safe Dry-Run (10 Products)', 'naqla-migrator-sync-for-easyorders' ); ?></strong> —
				<?php echo esc_html__( 'Verify Arabic titles, variations, WebP images, and prices first. Undo anytime with 1-Click Rollback.', 'naqla-migrator-sync-for-easyorders' ); ?>
			</li>
			<li>
				<strong><?php echo esc_html__( 'Full Catalog & Orders Import', 'naqla-migrator-sync-for-easyorders' ); ?></strong> —
				<?php echo esc_html__( 'Timeout-proof batch runner imports Categories, Variable Products, and Historical Orders (HPOS).', 'naqla-migrator-sync-for-easyorders' ); ?>
			</li>
			<li>
				<strong><?php echo esc_html__( 'Keep 301 Redirects & Live Sync Enabled', 'naqla-migrator-sync-for-easyorders' ); ?></strong> —
				<?php echo esc_html__( 'Protect Google rankings and optionally sync stock & new EasyOrders landing-page orders in real time.', 'naqla-migrator-sync-for-easyorders' ); ?>
			</li>
		</ol>

		<div class="neq-btn-row" style="margin-top:14px;">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-easyorders&tab=migrate' ) ); ?>" class="neq-btn neq-btn-success">
				🚀 <?php echo esc_html__( 'Go to Migration Wizard', 'naqla-migrator-sync-for-easyorders' ); ?>
			</a>
			<button type="button" class="neq-btn" id="neq-btn-sync-now">
				🔄 <?php echo esc_html__( 'Run Live Sync Now', 'naqla-migrator-sync-for-easyorders' ); ?>
			</button>
		</div>
	</section>
</div>
