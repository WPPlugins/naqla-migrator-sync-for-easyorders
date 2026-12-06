<?php
/**
 * WordPress Admin Controller for Naqla Migrator & Sync for EasyOrders.
 *
 * @package NaqlaEasyOrders\Admin
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Admin;

use NaqlaEasyOrders\API\EasyOrdersClient;
use NaqlaEasyOrders\Core\Database;
use NaqlaEasyOrders\Core\I18n;
use NaqlaEasyOrders\Core\Plugin;
use NaqlaEasyOrders\Core\Settings;
use NaqlaEasyOrders\Migrator\MigrationEngine;
use NaqlaEasyOrders\SEO\RedirectManager;
use NaqlaEasyOrders\Sync\SyncManager;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminController {

	/**
	 * Admin page slug used by the top-level menu and every tab.
	 */
	public const PAGE_SLUG = 'naqla-for-easyorders';

	/**
	 * Hook suffix returned by add_menu_page() (e.g. "toplevel_page_naqla-for-easyorders").
	 */
	private static string $page_hook = '';

	/**
	 * Register menus, assets, downloads, and AJAX endpoints.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_downloads' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_on_activation' ) );
		add_filter( 'plugin_action_links_' . NAQLA_EO_BASENAME, array( __CLASS__, 'plugin_action_links' ) );

		$ajax_actions = array(
			'naqla_eo_test_connection',
			'naqla_eo_start_batch',
			'naqla_eo_process_chunk',
			'naqla_eo_run_sync_now',
			'naqla_eo_rollback_batch',
			'naqla_eo_add_redirect',
			'naqla_eo_delete_redirect',
			'naqla_eo_save_settings',
			'naqla_eo_regen_webhook',
			'naqla_eo_import_settings',
			'naqla_eo_purge_logs',
		);

		foreach ( $ajax_actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'ajax_' . substr( $action, strlen( 'naqla_eo_' ) ) ) );
		}
	}

	/**
	 * Capability required to manage migration and sync.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'naqla_eo_manage_capability', 'manage_woocommerce' );
	}

	/**
	 * Ensure administrators always pass even when WooCommerce is not yet active.
	 */
	private static function can_manage(): bool {
		return current_user_can( self::capability() ) || current_user_can( 'manage_options' );
	}

	/**
	 * Add shortcut links on Plugins page.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public static function plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=naqla-for-easyorders' ) ) . '">' . esc_html__( 'Open Migrator', 'naqla-migrator-sync-for-easyorders' ) . '</a>'
		);
		return $links;
	}

	/**
	 * Redirect cleanly once after activation.
	 */
	public static function maybe_redirect_on_activation(): void {
		if ( ! get_transient( 'naqla_eo_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'naqla_eo_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_network_admin() || isset( $_GET['activate-multi'] ) || wp_doing_ajax() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=naqla-for-easyorders' ) );
		exit;
	}

	/**
	 * Register top-level admin menu and subpages.
	 */
	public static function register_menu(): void {
		$cap = current_user_can( self::capability() ) ? self::capability() : 'manage_options';

		self::$page_hook = (string) add_menu_page(
			__( 'Naqla for EasyOrders', 'naqla-migrator-sync-for-easyorders' ),
			__( 'Naqla EasyOrders', 'naqla-migrator-sync-for-easyorders' ),
			$cap,
			'naqla-for-easyorders',
			array( __CLASS__, 'render_page' ),
			'dashicons-migrate',
			57
		);

		$subpages = array(
			'dashboard' => __( 'Dashboard', 'naqla-migrator-sync-for-easyorders' ),
			'migrate'   => __( 'Migration Wizard', 'naqla-migrator-sync-for-easyorders' ),
			'sync'      => __( 'Live Sync & Webhook', 'naqla-migrator-sync-for-easyorders' ),
			'redirects' => __( 'SEO 301 Redirects', 'naqla-migrator-sync-for-easyorders' ),
			'logs'      => __( 'Batches & Rollback', 'naqla-migrator-sync-for-easyorders' ),
			'settings'  => __( 'Settings & Tools', 'naqla-migrator-sync-for-easyorders' ),
		);

		foreach ( $subpages as $slug => $label ) {
			$menu_slug = ( 'dashboard' === $slug ) ? 'naqla-for-easyorders' : 'naqla-for-easyorders&tab=' . $slug;
			add_submenu_page(
				'naqla-for-easyorders',
				__( 'Naqla EasyOrders', 'naqla-migrator-sync-for-easyorders' ) . ' — ' . $label,
				$label,
				$cap,
				$menu_slug,
				array( __CLASS__, 'render_page' )
			);
		}
	}

	/**
	 * Enqueue styles and scripts strictly on plugin screens.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! self::is_plugin_screen( $hook_suffix ) ) {
			return;
		}

		$is_rtl = I18n::is_rtl();

		wp_enqueue_style( 'naqla-eo-admin', NAQLA_EO_URL . 'assets/css/neq-admin.css', array(), NAQLA_EO_VERSION );
		if ( $is_rtl ) {
			wp_enqueue_style( 'naqla-eo-admin-rtl', NAQLA_EO_URL . 'assets/css/neq-admin-rtl.css', array( 'naqla-eo-admin' ), NAQLA_EO_VERSION );
		}

		wp_enqueue_script( 'naqla-eo-admin', NAQLA_EO_URL . 'assets/js/neq-admin.js', array(), NAQLA_EO_VERSION, true );

		wp_localize_script(
			'naqla-eo-admin',
			'NAQLA_EO_ADMIN',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'naqla_eo_admin_nonce' ),
				'isRtl'   => $is_rtl,
				'i18n'    => array(
					'testing'         => __( 'Testing connection...', 'naqla-migrator-sync-for-easyorders' ),
					'running'         => __( 'Running...', 'naqla-migrator-sync-for-easyorders' ),
					'migrating'       => __( 'Migrating batch...', 'naqla-migrator-sync-for-easyorders' ),
					'completed'       => __( 'Migration completed successfully!', 'naqla-migrator-sync-for-easyorders' ),
					'saved'           => __( 'Settings saved successfully.', 'naqla-migrator-sync-for-easyorders' ),
					'copied'          => __( 'Copied to clipboard!', 'naqla-migrator-sync-for-easyorders' ),
					'error'           => __( 'Something went wrong. Please check logs.', 'naqla-migrator-sync-for-easyorders' ),
					'confirmRollback' => __( 'Are you sure you want to roll back and permanently delete all items created in this batch?', 'naqla-migrator-sync-for-easyorders' ),
					'confirmPurge'    => __( 'Are you sure you want to clear all migration logs?', 'naqla-migrator-sync-for-easyorders' ),
				),
			)
		);
	}

	/**
	 * Whether the current admin screen is the plugin's own page (any tab).
	 *
	 * Every tab is served from admin.php?page=naqla-for-easyorders[&tab=...], so WordPress
	 * resolves all of them to the single top-level hook suffix.
	 */
	private static function is_plugin_screen( string $hook_suffix ): bool {
		$expected = '' !== self::$page_hook ? self::$page_hook : 'toplevel_page_' . self::PAGE_SLUG;
		return $expected === $hook_suffix;
	}

	/**
	 * Render tabbed admin application.
	 */
	public static function render_page(): void {
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'naqla-migrator-sync-for-easyorders' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'dashboard';
		$allowed = array( 'dashboard', 'migrate', 'sync', 'redirects', 'logs', 'settings' );
		if ( ! in_array( $tab, $allowed, true ) ) {
			$tab = 'dashboard';
		}

		$settings   = Settings::get_all();
		$stats      = Database::get_stats();
		$sync_stats = get_option( 'naqla_eo_last_sync_stats', array() );
		$is_rtl     = I18n::is_rtl();
		$wc_active  = Plugin::is_woocommerce_active();

		require NAQLA_EO_DIR . 'includes/Admin/Views/layout.php';
	}

	/**
	 * Handle authenticated file downloads (Redirects CSV, Settings JSON, Logs CSV).
	 */
	public static function maybe_handle_downloads(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['naqla_eo_download'] ) ) {
			return;
		}
		if ( ! self::can_manage() ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'naqla-migrator-sync-for-easyorders' ), 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'naqla_eo_download_nonce' ) ) {
			wp_die( esc_html__( 'Invalid security token.', 'naqla-migrator-sync-for-easyorders' ), 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = sanitize_key( wp_unslash( (string) $_GET['naqla_eo_download'] ) );

		if ( 'redirects_rankmath' === $type ) {
			RedirectManager::stream_csv( 'rankmath' );
			exit;
		}

		if ( 'redirects_csv' === $type ) {
			RedirectManager::stream_csv( 'standard' );
			exit;
		}

		if ( 'settings_json' === $type ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="naqla-easyorders-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
			echo Settings::export_json(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		if ( 'logs_csv' === $type ) {
			self::stream_logs_csv();
			exit;
		}
	}

	private static function stream_logs_csv(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare( 'SELECT id, batch_id, level, entity_type, remote_id, message, created_at FROM %i ORDER BY id DESC LIMIT 1000', Database::table( 'logs' ) ),
			ARRAY_A
		);

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="naqla-easyorders-logs-' . gmdate( 'Y-m-d' ) . '.csv"' );
		echo "\xEF\xBB\xBF";
		$out = fopen( 'php://output', 'w' );
		if ( $out ) {
			fputcsv( $out, array( 'ID', 'Batch', 'Level', 'Entity', 'Remote ID', 'Message', 'Date (UTC)' ) );
			if ( is_array( $rows ) ) {
				foreach ( $rows as $r ) {
					fputcsv( $out, $r );
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $out );
		}
	}

	public static function ajax_test_connection(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$api_key  = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['api_key'] ) ) : null;
		$base_url = isset( $_POST['api_base_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['api_base_url'] ) ) : null;

		if ( null !== $api_key && '' !== trim( $api_key ) ) {
			Settings::update(
				array(
					'connection' => array(
						'api_key'      => $api_key,
						'api_base_url' => $base_url ?: Settings::get( 'connection.api_base_url' ),
					),
				)
			);
		}

		$client = new EasyOrdersClient( $api_key ?: null, $base_url ?: null );
		$res    = $client->test_connection();

		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_start_batch(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$type    = isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['entity_type'] ) ) : 'products';
		$dry_run = ! empty( $_POST['dry_run'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_POST['dry_run'] ) );

		$res = MigrationEngine::start_batch( $type, $dry_run, 'ajax' );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_process_chunk(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$batch_id = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 0;
		$type     = isset( $_POST['entity_type'] ) ? sanitize_key( wp_unslash( (string) $_POST['entity_type'] ) ) : 'products';
		$page     = isset( $_POST['page'] ) ? max( 1, absint( wp_unslash( $_POST['page'] ) ) ) : 1;
		$dry_run  = ! empty( $_POST['dry_run'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_POST['dry_run'] ) );

		$res = MigrationEngine::process_chunk( $batch_id, $type, $page, $dry_run );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_run_sync_now(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$res = SyncManager::run_scheduled_sync( true );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_rollback_batch(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$batch_id = isset( $_POST['batch_id'] ) ? absint( wp_unslash( $_POST['batch_id'] ) ) : 0;
		$res      = MigrationEngine::rollback_batch( $batch_id );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( array( 'message' => __( 'Invalid batch ID.', 'naqla-migrator-sync-for-easyorders' ) ) );
	}

	public static function ajax_add_redirect(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$source = isset( $_POST['source_path'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['source_path'] ) ) : '';
		$target = isset( $_POST['target_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['target_url'] ) ) : '';
		$code   = isset( $_POST['status_code'] ) ? absint( wp_unslash( $_POST['status_code'] ) ) : 301;

		$id = RedirectManager::register( $source, $target, 'manual', 0, 0, in_array( $code, array( 301, 302, 307 ), true ) ? $code : 301 );
		if ( $id > 0 ) {
			wp_send_json_success( array( 'id' => $id, 'message' => __( 'Redirect saved successfully.', 'naqla-migrator-sync-for-easyorders' ) ) );
		}
		wp_send_json_error( array( 'message' => __( 'Please enter a valid source path and target URL.', 'naqla-migrator-sync-for-easyorders' ) ) );
	}

	public static function ajax_delete_redirect(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$id = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		wp_send_json_success( array( 'deleted' => RedirectManager::delete( $id ) ) );
	}

	public static function ajax_save_settings(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON decoded and strictly sanitized field-by-field in Settings::update().
		$raw_json = isset( $_POST['payload'] ) ? wp_unslash( (string) $_POST['payload'] ) : '';
		$raw      = '' !== $raw_json ? json_decode( $raw_json, true ) : array();
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid settings payload.', 'naqla-migrator-sync-for-easyorders' ) ) );
		}

		$saved = Settings::update( $raw );
		SyncManager::reschedule();

		wp_send_json_success(
			array(
				'message'  => __( 'Settings saved successfully.', 'naqla-migrator-sync-for-easyorders' ),
				'settings' => $saved,
			)
		);
	}

	public static function ajax_regen_webhook(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		$secret = Settings::regenerate_webhook_secret();
		wp_send_json_success( array( 'secret' => $secret, 'message' => __( 'Webhook secret regenerated.', 'naqla-migrator-sync-for-easyorders' ) ) );
	}

	public static function ajax_import_settings(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON is decoded and strictly sanitized field-by-field in Settings::update().
		$json = isset( $_POST['json'] ) ? wp_unslash( (string) $_POST['json'] ) : '';
		$res  = Settings::import_json( $json );
		if ( $res['ok'] ) {
			SyncManager::reschedule();
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_purge_logs(): void {
		check_ajax_referer( 'naqla_eo_admin_nonce', 'nonce' );
		if ( ! self::can_manage() ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'naqla-migrator-sync-for-easyorders' ) ), 403 );
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', Database::table( 'logs' ) ) );
		wp_send_json_success( array( 'message' => __( 'Migration logs cleared successfully.', 'naqla-migrator-sync-for-easyorders' ) ) );
	}
}
