<?php
/**
 * Settings, Language Switcher (Arabic Default), Order Status Mapping & WP-CLI Tools Tab.
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

$gen        = $settings['general'];
$status_map = $settings['migration']['status_map'];
$dl_nonce   = wp_create_nonce( 'naqla_eo_download_nonce' );
$export_url = add_query_arg( array( 'naqla_eo_download' => 'settings_json', '_wpnonce' => $dl_nonce ), admin_url( 'admin.php?page=naqla-for-easyorders' ) );
$wc_opts    = array( 'pending', 'processing', 'on-hold', 'completed', 'cancelled', 'refunded', 'failed' );
?>
<div class="neq-grid neq-grid-2">
	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🎨 <?php echo esc_html__( 'Interface, Language & Cleanup', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<form class="neq-settings-form">
			<div class="neq-form-grid">
				<div class="neq-field">
					<label><?php echo esc_html__( 'Plugin Interface Language', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<select name="general[ui_language]">
						<option value="ar" <?php selected( (string) $gen['ui_language'], 'ar' ); ?>>العربية (RTL — افتراضي)</option>
						<option value="auto" <?php selected( (string) $gen['ui_language'], 'auto' ); ?>><?php echo esc_html__( 'Auto (Follow WordPress Locale)', 'naqla-migrator-sync-for-easyorders' ); ?></option>
						<option value="en" <?php selected( (string) $gen['ui_language'], 'en' ); ?>>English (LTR)</option>
					</select>
				</div>

				<div class="neq-field">
					<label><?php echo esc_html__( 'Dashboard Theme', 'naqla-migrator-sync-for-easyorders' ); ?></label>
					<select name="general[theme_mode]">
						<option value="light" <?php selected( (string) $gen['theme_mode'], 'light' ); ?>><?php echo esc_html__( 'Light Mode', 'naqla-migrator-sync-for-easyorders' ); ?></option>
						<option value="dark" <?php selected( (string) $gen['theme_mode'], 'dark' ); ?>><?php echo esc_html__( 'Dark Mode', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					</select>
				</div>
			</div>

			<div class="neq-field">
				<label><?php echo esc_html__( 'Default Order Country Code', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<input type="text" maxlength="2" name="migration[default_country]" value="<?php echo esc_attr( (string) $settings['migration']['default_country'] ); ?>" dir="ltr" />
			</div>

			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="general[delete_data_on_uninstall]" value="1" <?php checked( ! empty( $gen['delete_data_on_uninstall'] ) ); ?> />
					<span><?php echo esc_html__( 'Delete all plugin tables and settings permanently when uninstalling', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
			</div>

			<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Settings', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>

	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🏷️ <?php echo esc_html__( 'EasyOrders -> WooCommerce Order Status Map', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
		</div>

		<form class="neq-settings-form">
			<div class="neq-form-grid">
				<?php foreach ( $status_map as $eo_status => $wc_status ) : ?>
					<div class="neq-field">
						<label dir="ltr"><code><?php echo esc_html( (string) $eo_status ); ?></code></label>
						<select name="migration[status_map][<?php echo esc_attr( (string) $eo_status ); ?>]">
							<?php foreach ( $wc_opts as $opt ) : ?>
								<option value="<?php echo esc_attr( $opt ); ?>" <?php selected( (string) $wc_status, $opt ); ?>><?php echo esc_html( $opt ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				<?php endforeach; ?>
			</div>
			<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Status Map', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>
</div>

<section class="neq-card">
	<div class="neq-card-header">
		<h2>🧰 <?php echo esc_html__( 'Config Backup & WP-CLI Automation', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
	</div>

	<div class="neq-btn-row" style="margin-bottom:14px;">
		<a href="<?php echo esc_url( $export_url ); ?>" class="neq-btn">⬇️ <?php echo esc_html__( 'Export Settings JSON', 'naqla-migrator-sync-for-easyorders' ); ?></a>
	</div>

	<div class="neq-field">
		<label><?php echo esc_html__( 'Import Settings JSON', 'naqla-migrator-sync-for-easyorders' ); ?></label>
		<textarea id="neq-import-json" rows="3" placeholder="{ ... }" dir="ltr"></textarea>
	</div>
	<button type="button" class="neq-btn" id="neq-btn-import-settings">⬆️ <?php echo esc_html__( 'Import JSON', 'naqla-migrator-sync-for-easyorders' ); ?></button>

	<pre class="neq-cli-box">wp naqla-eo test
wp naqla-eo migrate --type=categories
wp naqla-eo migrate --type=products --dry-run
wp naqla-eo migrate --type=products
wp naqla-eo migrate --type=orders
wp naqla-eo sync
wp naqla-eo rollback 1</pre>
</section>
