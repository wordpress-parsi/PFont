<?php
/**
 * Environment detection helpers (safe to call after after_setup_theme).
 *
 * @package PFont
 */

namespace PFont\Integrations;

defined( 'ABSPATH' ) || exit;

/**
 * Detects platforms without loading any of their code.
 */
final class IntegrationDetector {

	/**
	 * Parent theme folder, lowercase.
	 *
	 * @return string
	 */
	public static function template(): string {
		return strtolower( (string) get_template() );
	}

	/**
	 * Elementor.
	 *
	 * @return bool
	 */
	public static function elementor(): bool {
		return defined( 'ELEMENTOR_VERSION' ) && class_exists( '\Elementor\Fonts' );
	}

	/**
	 * Astra.
	 *
	 * @return bool
	 */
	public static function astra(): bool {
		return defined( 'ASTRA_THEME_VERSION' ) && class_exists( 'Astra_Font_Families' );
	}

	/**
	 * Block editor with theme.json data filters (WordPress 6.1+).
	 *
	 * @return bool
	 */
	public static function block_editor(): bool {
		return class_exists( 'WP_Theme_JSON_Data' ) && class_exists( 'WP_Theme_JSON' );
	}

	/**
	 * Block theme (Twenty Twenty-Two and later, and any theme built on theme.json templates).
	 * Its site-wide fonts are chosen in the Site Editor, not in the Customizer.
	 *
	 * @return bool
	 */
	public static function block_theme(): bool {
		return function_exists( 'wp_is_block_theme' ) && wp_is_block_theme() && self::block_editor();
	}

	/**
	 * Site Editor screen for Styles → Typography.
	 *
	 * @return string
	 */
	public static function site_editor_styles_url(): string {
		// WordPress 6.8 moved the Site Editor to the "p" route parameter.
		if ( version_compare( (string) get_bloginfo( 'version' ), '6.8', '>=' ) ) {
			return add_query_arg( 'p', '/styles', admin_url( 'site-editor.php' ) );
		}
		return add_query_arg( 'path', '/wp_global_styles', admin_url( 'site-editor.php' ) );
	}
}
