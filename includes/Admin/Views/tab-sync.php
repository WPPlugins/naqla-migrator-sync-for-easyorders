<?php
/**
 * Live Two-Way Sync & Inbound Webhook Tab.
 *
 * @package NaqlaEasyOrders\Admin\Views
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

use NaqlaEasyOrders\Core\Settings;

$sync        = $settings['sync'];
$webhook_url = rest_url( 'naqla-eo/v1/webhook' );
$secret      = Settings::get_webhook_secret();
?>
<div class="neq-grid neq-grid-2">
	<section class="neq-card">
		<div class="neq-card-header">
			<h2>🔄 <?php echo esc_html__( 'Scheduled Live Sync (EasyOrders <-> WooCommerce)', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
			<button type="button" class="neq-btn neq-btn-sm neq-btn-success" id="neq-btn-sync-now-2">⚡ <?php echo esc_html__( 'Sync Now', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</div>

		<p class="neq-muted"><?php echo esc_html__( 'Keep running EasyOrders COD landing pages alongside your WooCommerce brand store while synchronizing inventory, prices, and incoming orders automatically.', 'naqla-migrator-sync-for-easyorders' ); ?></p>

		<form class="neq-settings-form">
			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="sync[enabled]" value="1" <?php checked( ! empty( $sync['enabled'] ) ); ?> />
					<span><strong><?php echo esc_html__( 'Enable Automated Scheduled Sync', 'naqla-migrator-sync-for-easyorders' ); ?></strong></span>
				</label>
			</div>

			<div class="neq-field">
				<label><?php echo esc_html__( 'Sync Interval', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<select name="sync[interval]">
					<option value="naqla_eo_15min" <?php selected( (string) $sync['interval'], 'naqla_eo_15min' ); ?>><?php echo esc_html__( 'Every 15 Minutes', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					<option value="naqla_eo_30min" <?php selected( (string) $sync['interval'], 'naqla_eo_30min' ); ?>><?php echo esc_html__( 'Every 30 Minutes', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					<option value="hourly" <?php selected( (string) $sync['interval'], 'hourly' ); ?>><?php echo esc_html__( 'Every Hour', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					<option value="twicedaily" <?php selected( (string) $sync['interval'], 'twicedaily' ); ?>><?php echo esc_html__( 'Twice Daily', 'naqla-migrator-sync-for-easyorders' ); ?></option>
					<option value="daily" <?php selected( (string) $sync['interval'], 'daily' ); ?>><?php echo esc_html__( 'Once Daily', 'naqla-migrator-sync-for-easyorders' ); ?></option>
				</select>
			</div>

			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="sync[sync_stock]" value="1" <?php checked( ! empty( $sync['sync_stock'] ) ); ?> />
					<span><?php echo esc_html__( 'Sync stock quantities from EasyOrders -> WooCommerce', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="sync[sync_prices]" value="1" <?php checked( ! empty( $sync['sync_prices'] ) ); ?> />
					<span><?php echo esc_html__( 'Sync regular & sale prices from EasyOrders -> WooCommerce', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="sync[sync_new_orders]" value="1" <?php checked( ! empty( $sync['sync_new_orders'] ) ); ?> />
					<span><?php echo esc_html__( 'Pull new EasyOrders orders automatically into WooCommerce (HPOS)', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
				<label class="neq-switch">
					<input type="checkbox" name="sync[push_stock_to_eo]" value="1" <?php checked( ! empty( $sync['push_stock_to_eo'] ) ); ?> />
					<span><?php echo esc_html__( 'Two-Way Stock Push: Update EasyOrders stock whenever a WooCommerce order sells', 'naqla-migrator-sync-for-easyorders' ); ?></span>
				</label>
			</div>

			<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Sync Settings', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>

	<section class="neq-card">
		<div class="neq-card-header">
			<h2>⚡ <?php echo esc_html__( 'Real-Time Inbound Order Webhook', 'naqla-migrator-sync-for-easyorders' ); ?></h2>
			<span class="neq-badge"><?php echo esc_html__( 'Instant Push', 'naqla-migrator-sync-for-easyorders' ); ?></span>
		</div>

		<p class="neq-muted"><?php echo esc_html__( 'Add this Webhook URL inside EasyOrders -> Settings -> Webhooks so every new landing-page order appears inside WooCommerce within seconds.', 'naqla-migrator-sync-for-easyorders' ); ?></p>

		<form class="neq-settings-form">
			<div class="neq-check-stack">
				<label class="neq-switch">
					<input type="checkbox" name="sync[webhook_enabled]" value="1" <?php checked( ! empty( $sync['webhook_enabled'] ) ); ?> />
					<span><strong><?php echo esc_html__( 'Enable Incoming EasyOrders Webhook Listener', 'naqla-migrator-sync-for-easyorders' ); ?></strong></span>
				</label>
			</div>

			<div class="neq-field">
				<label><?php echo esc_html__( 'Webhook Endpoint URL', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<div class="neq-inline-pair">
					<input type="text" readonly id="neq-webhook-url" value="<?php echo esc_attr( $webhook_url ); ?>" dir="ltr" />
					<button type="button" class="neq-btn neq-btn-sm neq-copy-btn" data-copy="#neq-webhook-url">📋 <?php echo esc_html__( 'Copy', 'naqla-migrator-sync-for-easyorders' ); ?></button>
				</div>
			</div>

			<div class="neq-field">
				<label><?php echo esc_html__( 'Webhook Secret Header (`secret` or `X-Naqla-Secret`)', 'naqla-migrator-sync-for-easyorders' ); ?></label>
				<div class="neq-inline-pair">
					<input type="text" readonly id="neq-webhook-secret" value="<?php echo esc_attr( $secret ); ?>" dir="ltr" />
					<button type="button" class="neq-btn neq-btn-sm neq-copy-btn" data-copy="#neq-webhook-secret">📋 <?php echo esc_html__( 'Copy', 'naqla-migrator-sync-for-easyorders' ); ?></button>
					<button type="button" class="neq-btn neq-btn-sm" id="neq-btn-regen-secret">🔁 <?php echo esc_html__( 'Regenerate', 'naqla-migrator-sync-for-easyorders' ); ?></button>
				</div>
			</div>

			<button type="submit" class="neq-btn neq-btn-primary">💾 <?php echo esc_html__( 'Save Webhook State', 'naqla-migrator-sync-for-easyorders' ); ?></button>
		</form>
	</section>
</div>
