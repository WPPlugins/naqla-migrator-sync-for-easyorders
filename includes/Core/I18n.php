<?php
/**
 * Bilingual Internationalization Manager (Arabic RTL default + English LTR).
 *
 * All strings use the standard WordPress gettext functions (__(), esc_html__(), ...) with the
 * 'naqla-migrator-sync-for-easyorders' text domain, so they are extracted and translatable on translate.wordpress.org.
 * The in-plugin language switch is applied through the domain-specific gettext filter:
 *  - "en"   : always show the original English strings.
 *  - "ar"   : use the WordPress translation (delivered by translate.wordpress.org) with an RTL layout.
 *  - "auto" : follow the site/user locale.
 *
 * @package NaqlaEasyOrders\Core
 */

declare(strict_types=1);

namespace NaqlaEasyOrders\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class I18n {

	/**
	 * Cached UI language mode for the current request.
	 */
	private static ?string $mode = null;

	/**
	 * Attach the language switch to the plugin's gettext domain.
	 */
	public static function init(): void {
		add_filter( 'gettext_' . NAQLA_EO_TEXT_DOMAIN, array( __CLASS__, 'filter_gettext' ), 10, 2 );
	}

	/**
	 * Apply the in-plugin language choice to every string of the plugin's text domain.
	 *
	 * @param string $translation Translated text from WordPress.
	 * @param string $text        Original English text.
	 * @return string
	 */
	public static function filter_gettext( $translation, $text ) {
		if ( 'en' === self::get_mode() ) {
			return (string) $text;
		}

		return (string) $translation;
	}

	/**
	 * Stored UI language mode ('ar', 'en' or 'auto').
	 */
	private static function get_mode(): string {
		if ( null === self::$mode ) {
			$settings   = Settings::get_all();
			self::$mode = (string) ( $settings['general']['ui_language'] ?? 'ar' );
		}
		return self::$mode;
	}

	/**
	 * Determine active UI language ('ar' or 'en'). Defaults to Arabic ('ar') for Arab merchants.
	 */
	public static function get_language(): string {
		$mode = self::get_mode();

		if ( 'ar' === $mode || 'en' === $mode ) {
			return $mode;
		}

		$locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return ( is_string( $locale ) && str_starts_with( strtolower( $locale ), 'ar' ) ) ? 'ar' : 'en';
	}

	/**
	 * Whether active UI should render RTL.
	 */
	public static function is_rtl(): bool {
		return 'ar' === self::get_language()
			&& ( is_rtl() || is_textdomain_loaded( NAQLA_EO_TEXT_DOMAIN ) );
	}

	/**
	 * Reset cached language mode (e.g. after settings change).
	 */
	public static function reset_cache(): void {
		self::$mode = null;
	}
}
