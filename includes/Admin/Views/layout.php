<?php
/**
 * Main Admin Layout Shell for Naqla Migrator & Sync for EasyOrders.
 *
 * @package NaqlaEasyOrders\Admin\Views
 * @var string               $tab
 * @var array<string, mixed> $settings
 * @var array<string, int>   $stats
 * @var array<string, mixed> $sync_stats
 * @var bool                 $is_rtl
 * @var bool                 $wc_active
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Template variables are local to AdminController::render_page(), not globals.

( static function ( array $ctx ): void {
	$tab         = $ctx['tab'];
	$settings    = $ctx['settings'];
	$stats       = $ctx['stats'];
	$sync_stats  = $ctx['sync_stats'];
	$is_rtl      = $ctx['is_rtl'];
	$wc_active   = $ctx['wc_active'];
	$theme_class = ( 'dark' === ( $settings['general']['theme_mode'] ?? 'light' ) ) ? 'neq-dark' : '';
	$dir_attr    = $is_rtl ? 'rtl' : 'ltr';
	$connected   = 'connected' === ( $settings['connection']['last_status'] ?? 'not_tested' );

	$tabs = array(
		'dashboard' => array( 'icon' => '📊', 'label' => __( 'Dashboard', 'naqla-migrator-sync-for-easyorders' ) ),
		'migrate'   => array( 'icon' => '🚀', 'label' => __( 'Migration Wizard', 'naqla-migrator-sync-for-easyorders' ) ),
		'sync'      => array( 'icon' => '🔄', 'label' => __( 'Live Sync & Webhook', 'naqla-migrator-sync-for-easyorders' ) ),
		'redirects' => array( 'icon' => '🔗', 'label' => __( 'SEO 301 Redirects', 'naqla-migrator-sync-for-easyorders' ) ),
		'logs'      => array( 'icon' => '🧾', 'label' => __( 'Batches & Rollback', 'naqla-migrator-sync-for-easyorders' ) ),
		'settings'  => array( 'icon' => '⚙️', 'label' => __( 'Settings & Tools', 'naqla-migrator-sync-for-easyorders' ) ),
	);
	?>
<div class="wrap neq-app <?php echo esc_attr( $theme_class ); ?>" dir="<?php echo esc_attr( $dir_attr ); ?>">
	<header class="neq-topbar">
		<div class="neq-brand-wrap">
			<div class="neq-brand-icon" aria-hidden="true">⇄</div>
			<div>
				<h1 class="neq-brand-title">
					<?php echo esc_html__( 'Naqla Migrator & Sync for EasyOrders', 'naqla-migrator-sync-for-easyorders' ); ?>
					<span class="neq-ver">v<?php echo esc_html( NAQLA_EO_VERSION ); ?></span>
				</h1>
				<p class="neq-brand-sub"><?php echo esc_html__( 'Direct API Migration, Live Stock & Orders Sync, WebP Images & SEO 301 Redirects for WooCommerce', 'naqla-migrator-sync-for-easyorders' ); ?></p>
			</div>
		</div>

		<div class="neq-topbar-actions">
			<span class="neq-pill <?php echo esc_attr( $connected ? 'neq-pill-ok' : 'neq-pill-warn' ); ?>">
				<span class="neq-dot"></span>
				<?php echo esc_html( $connected ? __( 'API Connected', 'naqla-migrator-sync-for-easyorders' ) : __( 'Not Connected', 'naqla-migrator-sync-for-easyorders' ) ); ?>
			</span>

			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-easyorders&tab=migrate' ) ); ?>" class="neq-btn neq-btn-primary">
				🚀 <?php echo esc_html__( 'Start Migration', 'naqla-migrator-sync-for-easyorders' ); ?>
			</a>
		</div>
	</header>

	<?php if ( ! $wc_active ) : ?>
		<div class="neq-alert-box neq-alert-danger">
			<strong>⚠️ <?php echo esc_html__( 'WooCommerce is not active!', 'naqla-migrator-sync-for-easyorders' ); ?></strong>
			<?php echo esc_html__( 'Please install and activate WooCommerce to import products, variations, categories, and orders.', 'naqla-migrator-sync-for-easyorders' ); ?>
		</div>
	<?php endif; ?>

	<nav class="neq-nav" aria-label="Naqla EasyOrders Navigation">
		<?php foreach ( $tabs as $slug => $meta ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=naqla-for-easyorders&tab=' . $slug ) ); ?>"
			   class="neq-nav-item <?php echo esc_attr( $tab === $slug ? 'is-active' : '' ); ?>">
				<span><?php echo esc_html( $meta['icon'] ); ?></span>
				<span><?php echo esc_html( $meta['label'] ); ?></span>
				<?php if ( 'redirects' === $slug && $stats['redirects'] > 0 ) : ?>
					<span class="neq-nav-badge"><?php echo esc_html( (string) $stats['redirects'] ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div id="neq-toast-area" class="neq-toast-area"></div>

	<main class="neq-main">
		<?php
		$view_file = NAQLA_EO_DIR . 'includes/Admin/Views/tab-' . $tab . '.php';
		if ( is_readable( $view_file ) ) {
			require $view_file;
		}
		?>
	</main>

	<footer class="neq-footer">
		<span>
			<?php echo esc_html__( 'Naqla Migrator & Sync for EasyOrders', 'naqla-migrator-sync-for-easyorders' ); ?> ·
			<?php echo esc_html__( 'Built by', 'naqla-migrator-sync-for-easyorders' ); ?>
			<a href="https://ahmed-abdelhamed.com/" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $is_rtl ? 'أحمد عبدالحميد' : 'Ahmed Abdelhamed' ); ?></a>
		</span>
		<a href="<?php echo esc_url( NAQLA_EO_PLUGIN_URI ); ?>" target="_blank" rel="noopener noreferrer">
			<?php echo esc_html__( 'Official Guide & Documentation', 'naqla-migrator-sync-for-easyorders' ); ?>
		</a>
	</footer>
</div>
	<?php
} )( get_defined_vars() );
