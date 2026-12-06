<?php
/**
 * Interactive Chunked Migration Wizard Tab (Dry Run, Categories, Products/Variations, Orders & Live Progress).
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

$mig = $settings['migration'];
?>
<div class="neq-grid neq-grid-2">
	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🚀 <?php echo esc_html__( 'EasyOrders One-Click Migration Wizard', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
			<span class="neq-badge neq-badge-ok"><?php echo esc_html__( 'Timeout-Safe Batches', 'naqla-migrator-sync-for-easyorders' ); ?></span>
		</div>

		<p class="neq-muted"><?php echo esc_html__( 'Choose what you want to migrate from EasyOrders. For best results, migrate Categories first, then Products & Variations, then Historical Orders.', 'naqla-migrator-sync-for-easyorders' ); ?></p>

		<div class="neq-entity-cards">
			<label class="neq-entity-choice">
				<input type="radio" name="naqla_eo_entity_type" value="categories" />
				<div>
					<strong>📁 <?php echo esc_html__( '1. Categories', 'naqla-migrator-sync-for-easyorders' ); ?></strong>
					<div class="neq-small-desc"><?php echo esc_html__( 'Import category tree, Arabic slugs, descriptions, thumbnails & 301 redirects.', 'naqla-migrator-sync-for-easyorders' ); ?></div>
				</div>
			</label>

			<label class="neq-entity-choice is-selected">
				<input type="radio" name="naqla_eo_entity_type" value="products" checked />
				<div>
					<strong>📦 <?php echo esc_html__( '2. Products & Variations', 'naqla-migrator-sync-for-easyorders' ); ?></strong>
					<div class="neq-small-desc"><?php echo esc_html__( 'Simple & Variable products, colors/sizes, SKUs, sale prices, stock, local WebP images & 301 redirects.', 'naqla-migrator-sync-for-easyorders' ); ?></div>
				</div>
			</label>

			<label class="neq-entity-choice">
				<input type="radio" name="naqla_eo_entity_type" value="orders" />
				<div>
					<strong>🧾 <?php echo esc_html__( '3. Historical Orders & Customers (HPOS)', 'naqla-migrator-sync-for-easyorders' ); ?></strong>
					<div class="neq-small-desc"><?php echo esc_html__( 'Import orders, customer phone/address, Egyptian governorates, shipping costs & original dates.', 'naqla-migrator-sync-for-easyorders' ); ?></div>
				</div>
			</label>
		</div>

		<div class="neq-check-stack">
			<label class="neq-switch">
				<input type="checkbox" id="neq-dry-run-toggle" value="1" />
				<span>🧪 <?php echo esc_html__( 'Dry Run Mode (Test with first 10 items only — safe to roll back anytime)', 'naqla-migrator-sync-for-easyorders' ); ?></span>
			</label>
		</div>

		<div class="neq-btn-row">
			<button type="button" class="neq-btn neq-btn-primary" id="neq-btn-start-migration">
				▶️ <?php echo esc_html__( 'Start Migration Now', 'naqla-migrator-sync-for-easyorders' ); ?>
			</button>
			<button type="button" class="neq-btn neq-btn-danger" id="neq-btn-stop-migration" style="display:none;">
				⏹️ <?php echo esc_html__( 'Stop After Current Batch', 'naqla-migrator-sync-for-easyorders' ); ?>
			</button>
		</div>

		<div id="neq-progress-panel" class="neq-progress-panel" style="display:none;">
			<div class="neq-progress-head">
				<strong id="neq-progress-label"><?php echo esc_html__( 'Preparing migration...', 'naqla-migrator-sync-for-easyorders' ); ?></strong>
				<span id="neq-progress-pct">0%</span>
			</div>
			<div class="neq-progress-track">
				<div class="neq-progress-fill" id="neq-progress-fill" style="width:0%;"></div>
			</div>
			<div class="neq-progress-counters">
				<span>✅ <?php echo esc_html__( 'Created', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong id="neq-cnt-created">0</strong></span>
				<span>🔄 <?php echo esc_html__( 'Updated', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong id="neq-cnt-updated">0</strong></span>
				<span>⏭️ <?php echo esc_html__( 'Skipped', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong id="neq-cnt-skipped">0</strong></span>
				<span>❌ <?php echo esc_html__( 'Failed', 'naqla-migrator-sync-for-easyorders' ); ?>: <strong id="neq-cnt-failed">0</strong></span>
			</div>
			<div id="neq-live-feed" class="neq-live-feed"></div>
		</div>
	</section>

	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🎛️ <?php echo esc_html__( 'Import Behavior & Image Optimization', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<form class="neq-settings-form">
			<div class="neq-form-grid">
				<div class="neq-field">
					<label><?php echo esc_html__( 'Batch Size (Items per Request)', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<input type="number" min="2" max="50" name="migration[batch_size]" value="<?php echo esc_attr( (string) $mig['batch_size'] ); ?>" />
				</div>

				<div class="neq-field">
					<label><?php echo esc_html__( 'Imported Product Status', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<select name="migration[product_status]">
						<option value="publish" <?php selected( (string) $mig['product_status'], 'publish' ); ?>><?php echo esc_html__( 'Published (Live Immediately)', 'naqla-migrator-sync-for-easyorders' ); ?></option>
						<option value="draft" <?php selected( (string) $mig['product_status'], 'draft' ); ?>><?php echo esc_html__( 'Draft (Review Before Publishing)', 'naqla-migrator-sync-for-easyorders' ); ?></option>
						<option value="pending" <?php selected( (string) $mig['product_status'], 'pending' ); ?>><?php echo esc_html__( 'Pending Review', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					</select>
				</div>
			</div>

			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="migration[update_existing]" value="1" <?php checked( ! empty( $mig['update_existing'] ) ); ?> />
					<span><?php echo esc_html__( 'Update existing mapped products instead of duplicating', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="migration[download_images]" value="1" <?php checked( ! empty( $mig['download_images'] ) ); ?> />
					<span><?php echo esc_html__( 'Download product images locally to WordPress Media Library', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="migration[convert_webp]" value="1" <?php checked( ! empty( $mig['convert_webp'] ) ); ?> />
					<span><?php echo esc_html__( 'Auto-convert downloaded images to lightweight WebP format', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="migration[import_variations]" value="1" <?php checked( ! empty( $mig['import_variations'] ) ); ?> />
					<span><?php echo esc_html__( 'Automatically build WooCommerce Variable Products & Variations', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="migration[create_301_redirects]" value="1" <?php checked( ! empty( $mig['create_301_redirects'] ) ); ?> />
					<span><?php echo esc_html__( 'Auto-generate 301 SEO Redirects for all imported URLs', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
			</div>

			<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Import Options', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>
</div>
