<?php
/**
 * SEO 301 Redirects Manager Tab (Auto-generated + Manual CRUD + Rank Math CSV Export).
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

use NaqlaEasyOrders\SEO\RedirectManager;

$redirects   = RedirectManager::list_redirects( 150 );
$dl_nonce    = wp_create_nonce( 'naqla_eo_download_nonce' );
$rm_csv_url  = add_query_arg( array( 'naqla_eo_download' => 'redirects_rankmath', '_wpnonce' => $dl_nonce ), admin_url( 'admin.php?page=naqla-for-easyorders' ) );
$std_csv_url = add_query_arg( array( 'naqla_eo_download' => 'redirects_csv', '_wpnonce' => $dl_nonce ), admin_url( 'admin.php?page=naqla-for-easyorders' ) );
$red_cfg     = $settings['redirects'];
?>
<div class="neq-grid neq-grid-2">
	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🔗 <?php echo esc_html__( 'Add Manual 301 Redirect', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<form id="neq-add-redirect-form">
			<div class="neq-field">
				<label><?php echo esc_html__( 'Old EasyOrders Path', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<input type="text" name="source_path" required placeholder="/products/smart-watch-ultra" dir="ltr" />
			</div>
			<div class="neq-field">
				<label><?php echo esc_html__( 'New WooCommerce Target URL', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<input type="url" name="target_url" required placeholder="<?php echo esc_attr( home_url( '/product/smart-watch-ultra/' ) ); ?>" dir="ltr" />
			</div>
			<div class="neq-field">
				<label><?php echo esc_html__( 'HTTP Redirect Code', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<select name="status_code">
					<option value="301">301 — <?php echo esc_html__( 'Permanent (Best for SEO)', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					<option value="302">302 — <?php echo esc_html__( 'Temporary', 'naqla-migrator-sync-for-easyorders' ); ?></option>
				</select>
			</div>
			<button type="submit" class="neq-btn neq-btn-primary">➕ <?php echo esc_html__( 'Add Redirect Rule', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>

	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🛡️ <?php echo esc_html__( 'Redirect Engine & Export', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<form class="neq-settings-form">
			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="redirects[enabled]" value="1" <?php checked( ! empty( $red_cfg['enabled'] ) ); ?> />
					<span><strong><?php echo esc_html__( 'Enable Built-in 301 Redirect Engine', 'naqla-migrator-sync-for-easyorders' ); ?></strong></span>
				</label>
			</div>

			<div class="neq-form-grid">
				<div class="neq-field">
					<label><?php echo esc_html__( 'EasyOrders Product Path Prefix', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<input type="text" name="redirects[product_prefix]" value="<?php echo esc_attr( (string) $red_cfg['product_prefix'] ); ?>" dir="ltr" />
				</div>
				<div class="neq-field">
					<label><?php echo esc_html__( 'EasyOrders Category Path Prefix', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<input type="text" name="redirects[category_prefix]" value="<?php echo esc_attr( (string) $red_cfg['category_prefix'] ); ?>" dir="ltr" />
				</div>
			</div>

			<div class="neq-btn-row" style="margin-top:10px;">
				<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Redirect Settings', 'naqla-migrator-sync-for-easyorders' ); ?></button>
				<a href="<?php echo esc_url( $rm_csv_url ); ?>" class="neq-btn">⬇️ <?php echo esc_html__( 'Export for Rank Math', 'naqla-migrator-sync-for-easyorders' ); ?></a>
				<a href="<?php echo esc_url( $std_csv_url ); ?>" class="neq-btn">⬇️ <?php echo esc_html__( 'Export Standard CSV', 'naqla-migrator-sync-for-easyorders' ); ?></a>
			</div>
		</form>
	</section>
</div>

<section class="neq-card">
	<div class="neq-card-header">
		<h2>📋 <?php echo esc_html__( 'Active 301 Redirects Table', 'naqla-migrator-sync-for-easyorders' ); ?> (<?php echo esc_html( (string) count( $redirects ) ); ?>)</h2>
	</div>

	<?php if ( empty( $redirects ) ) : ?>
		<div class="neq-empty-ok">
			<div class="neq-empty-icon">🔗</div>
			<p class="neq-muted"><?php echo esc_html__( 'No redirects recorded yet. Run a migration or add a manual rule above.', 'naqla-migrator-sync-for-easyorders' ); ?></p>
		</div>
	<?php else : ?>
		<div class="neq-table-wrap">
			<table class="neq-table">
				<thead>
					<tr>
						<th><?php echo esc_html__( 'Old Path', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'New WooCommerce URL', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Type', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Hits', 'naqla-migrator-sync-for-easyorders' ); ?></th>
						<th><?php echo esc_html__( 'Action', 'naqla-migrator-sync-for-easyorders' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $redirects as $r ) : ?>
						<tr>
							<td dir="ltr"><code><?php echo esc_html( (string) $r['source_path'] ); ?></code></td>
							<td dir="ltr"><a href="<?php echo esc_url( (string) $r['target_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $r['target_url'] ); ?></a></td>
							<td><span class="neq-badge"><?php echo esc_html( (string) $r['status_code'] ); ?></span></td>
							<td><strong><?php echo esc_html( (string) $r['hits'] ); ?></strong></td>
							<td>
								<button type="button" class="neq-btn neq-btn-xs neq-btn-danger neq-del-redirect" data-id="<?php echo esc_attr( (string) $r['id'] ); ?>">
									🗑️ <?php echo esc_html__( 'Delete', 'naqla-migrator-sync-for-easyorders' ); ?>
								</button>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	<?php endif; ?>
</section>
