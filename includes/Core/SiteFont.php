<?php
/**
 * Site font: one library font for the text and/or the headings of the whole site.
 *
 * Nothing is applied automatically. The site owner picks the font (Settings → PFont → Site font,
 * or the suggestion card shown after a font is added).
 *
 * On a block theme the choice is written to the theme's Global Styles, exactly where
 * Appearance → Editor → Styles → Typography keeps it, so it can be changed there too and
 * WordPress keeps a revision. On a classic theme PFont prints one small style rule.
 *
 * @package PFont
 */

namespace PFont\Core;

use PFont\Integrations\IntegrationDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Reads, writes, parks and restores the site font.
 */
final class SiteFont {

	/**
	 * Option for classic themes: array{text:string,headings:string}.
	 */
	public const OPTION = 'pfont_site_font';

	/**
	 * Option holding block-theme choices removed on deactivation.
	 */
	public const PARKED_OPTION = 'pfont_site_font_parked';

	/**
	 * Slots.
	 */
	public const SLOTS = array( 'text', 'headings' );

	/**
	 * Path of each slot inside Global Styles "styles".
	 */
	private const PATHS = array(
		'text'     => array( 'typography', 'fontFamily' ),
		'headings' => array( 'elements', 'heading', 'typography', 'fontFamily' ),
	);

	/**
	 * Register hooks.
	 */
	public static function register_hooks(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'frontend' ), 25 );
		add_action( 'enqueue_block_assets', array( self::class, 'editor' ) );
	}

	/**
	 * Where the choice is stored: "global_styles" (block theme) or "css" (classic theme).
	 *
	 * @return string
	 */
	public static function mode(): string {
		return IntegrationDetector::block_theme() ? 'global_styles' : 'css';
	}

	/**
	 * Current state per slot.
	 *
	 * - id:    library font ID when the slot uses a PFont font, else ''.
	 * - raw:   stored value (Global Styles only), null when the slot is not set.
	 * - other: true when the slot is set to a font that is not from PFont (a theme font).
	 *
	 * @return array<string,array{id:string,raw:?string,other:bool}>
	 */
	public static function state(): array {
		$state = array();
		if ( 'global_styles' === self::mode() ) {
			$data = self::read_global_styles();
			foreach ( self::SLOTS as $slot ) {
				$raw            = self::get_path( $data['data']['styles'] ?? array(), self::PATHS[ $slot ] );
				$raw            = is_string( $raw ) && '' !== $raw ? $raw : null;
				$id             = null !== $raw ? self::id_from_value( $raw ) : '';
				$state[ $slot ] = array(
					'id'    => $id,
					'raw'   => $raw,
					'other' => null !== $raw && '' === $id,
				);
			}
			return $state;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( self::SLOTS as $slot ) {
			$id             = isset( $stored[ $slot ] ) ? sanitize_key( (string) $stored[ $slot ] ) : '';
			$state[ $slot ] = array(
				'id'    => $id,
				'raw'   => '' !== $id ? $id : null,
				'other' => false,
			);
		}
		return $state;
	}

	/**
	 * Font used for a slot, when it is a usable library font.
	 *
	 * @param string $slot text|headings.
	 * @return Font|null
	 */
	public static function font( string $slot ): ?Font {
		$state = self::state();
		$id    = $state[ $slot ]['id'] ?? '';
		$font  = '' !== $id ? FontRegistry::get_font( $id ) : null;
		return ( $font && self::usable( $font ) ) ? $font : null;
	}

	/**
	 * Whether a font can be a site font in the current mode.
	 *
	 * @param Font $font Font.
	 * @return bool
	 */
	public static function usable( Font $font ): bool {
		if ( ! $font->is_enabled() ) {
			return false;
		}
		// On a block theme the font must be in the Block Editor list, or Global Styles cannot resolve it.
		return 'global_styles' !== self::mode() || $font->enabled_for( 'block_editor' );
	}

	/**
	 * Fonts that can be chosen.
	 *
	 * @return Font[]
	 */
	public static function choices(): array {
		return array_values( array_filter( FontRegistry::all(), array( self::class, 'usable' ) ) );
	}

	/**
	 * Whether a font is used as a site font.
	 *
	 * @param string $font_id Font ID.
	 * @return string[] Slots that use it.
	 */
	public static function slots_for( string $font_id ): array {
		$slots = array();
		foreach ( self::state() as $slot => $item ) {
			if ( '' !== $font_id && $item['id'] === $font_id ) {
				$slots[] = $slot;
			}
		}
		return $slots;
	}

	/**
	 * Apply a choice. Each value is a font ID, '' for the theme default, or null to keep the slot.
	 * The previous values are kept for one undo.
	 *
	 * @param array<string,?string> $choice Slot => font ID|''|null.
	 * @return bool Whether anything changed.
	 */
	public static function apply( array $choice ): bool {
		$before = self::state();
		$values = array();
		foreach ( self::SLOTS as $slot ) {
			if ( ! array_key_exists( $slot, $choice ) || null === $choice[ $slot ] ) {
				continue;
			}
			$id = sanitize_key( (string) $choice[ $slot ] );
			if ( '' !== $id ) {
				$font = FontRegistry::get_font( $id );
				if ( ! $font || ! self::usable( $font ) ) {
					continue;
				}
			}
			$values[ $slot ] = '' === $id ? null : self::value_for( $id );
		}
		$changed = false;
		foreach ( $values as $slot => $value ) {
			if ( $value !== $before[ $slot ]['raw'] ) {
				$changed = true;
			}
		}
		if ( ! $changed ) {
			return false;
		}
		$undo = array();
		foreach ( array_keys( $values ) as $slot ) {
			$undo[ $slot ] = $before[ $slot ]['raw'];
		}
		self::write( $values );
		set_transient( self::undo_key(), array( 'mode' => self::mode(), 'values' => $undo ), DAY_IN_SECONDS );
		self::dismiss_suggestion();
		return true;
	}

	/**
	 * Whether an undo is available.
	 *
	 * @return bool
	 */
	public static function can_undo(): bool {
		$undo = get_transient( self::undo_key() );
		return is_array( $undo ) && ( $undo['mode'] ?? '' ) === self::mode() && ! empty( $undo['values'] );
	}

	/**
	 * Restore the values from before the last change.
	 *
	 * @return bool
	 */
	public static function undo(): bool {
		if ( ! self::can_undo() ) {
			return false;
		}
		$undo = get_transient( self::undo_key() );
		self::write( (array) $undo['values'] );
		delete_transient( self::undo_key() );
		return true;
	}

	/**
	 * Clear slots whose font was deleted, disabled or removed from the Block Editor list, so the
	 * site falls back to the theme's font instead of a missing one.
	 *
	 * @return string[] Names of the fonts that were cleared.
	 */
	public static function sync(): array {
		$clear = array();
		$names = array();
		foreach ( self::state() as $slot => $item ) {
			if ( '' === $item['id'] ) {
				continue;
			}
			$font = FontRegistry::get_font( $item['id'] );
			if ( ! $font || ! self::usable( $font ) ) {
				$clear[ $slot ] = null;
				$names[]        = $font ? $font->name() : $item['id'];
			}
		}
		if ( $clear ) {
			self::write( $clear );
			delete_transient( self::undo_key() );
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Deactivation: take PFont fonts out of the theme's Global Styles, so the site shows the
	 * theme's own fonts instead of a font that is no longer loaded. Restored on activation.
	 */
	public static function park(): void {
		if ( 'global_styles' !== self::mode() ) {
			return;
		}
		$parked = array();
		foreach ( self::state() as $slot => $item ) {
			if ( '' !== $item['id'] ) {
				$parked[ $slot ] = $item['raw'];
			}
		}
		if ( ! $parked ) {
			return;
		}
		self::write( array_fill_keys( array_keys( $parked ), null ) );
		update_option(
			self::PARKED_OPTION,
			array(
				'theme'  => get_stylesheet(),
				'values' => $parked,
			),
			false
		);
	}

	/**
	 * Activation: put back what park() removed, when the same theme is active and its slots
	 * were not changed in the meantime.
	 */
	public static function unpark(): void {
		$parked = get_option( self::PARKED_OPTION );
		delete_option( self::PARKED_OPTION );
		if ( ! is_array( $parked ) || ( $parked['theme'] ?? '' ) !== get_stylesheet() || 'global_styles' !== self::mode() ) {
			return;
		}
		$state  = self::state();
		$values = array();
		foreach ( (array) ( $parked['values'] ?? array() ) as $slot => $raw ) {
			if ( in_array( $slot, self::SLOTS, true ) && is_string( $raw ) && null === $state[ $slot ]['raw'] ) {
				$values[ $slot ] = $raw;
			}
		}
		if ( $values ) {
			self::write( $values );
		}
	}

	/**
	 * Remember a newly added font, so the library can offer it as the site font.
	 *
	 * @param string $font_id Font ID.
	 */
	public static function suggest( string $font_id ): void {
		$state = self::state();
		// Only offer it while the site has no PFont site font yet.
		if ( '' === $state['text']['id'] && '' === $state['headings']['id'] ) {
			set_transient( self::suggest_key(), $font_id, DAY_IN_SECONDS );
		}
	}

	/**
	 * The suggested font, if it is still usable.
	 *
	 * @return Font|null
	 */
	public static function suggestion(): ?Font {
		$id = get_transient( self::suggest_key() );
		if ( ! is_string( $id ) || '' === $id ) {
			return null;
		}
		$font = FontRegistry::get_font( $id );
		return ( $font && self::usable( $font ) ) ? $font : null;
	}

	/**
	 * Forget the suggestion.
	 */
	public static function dismiss_suggestion(): void {
		delete_transient( self::suggest_key() );
	}

	/**
	 * Classic themes: load the fonts and print the rule on the front end.
	 */
	public static function frontend(): void {
		if ( 'css' !== self::mode() ) {
			// Block themes: Global Styles prints the rule. The fonts are queued here as well, and their
			// preset variables are defined as a fallback, so the site font still works when another
			// plugin or a cache changes the theme's font list.
			$css = '';
			foreach ( self::SLOTS as $slot ) {
				$font = self::font( $slot );
				if ( $font ) {
					$css .= '--wp--preset--font-family--' . Font::SLUG_PREFIX . $font->id() . ':' . self::stack( $font ) . ';';
				}
			}
			self::print_css( '' !== $css ? ':root{' . $css . '}' : '' );
			return;
		}
		self::print_css( self::css() );
	}

	/**
	 * Load the home page the way a visitor does and check that the site font is in it.
	 *
	 * @return string ok|missing|unknown (the request failed, for example on a server that blocks
	 *                requests to itself).
	 */
	public static function verify(): string {
		$fonts = array();
		foreach ( self::SLOTS as $slot ) {
			$font = self::font( $slot );
			if ( $font ) {
				$fonts[ $font->id() ] = $font;
			}
		}
		if ( ! $fonts ) {
			return 'ok';
		}
		$url      = add_query_arg( 'pfont-check', (string) time(), home_url( '/' ) );
		$response = wp_remote_get(
			$url,
			array(
				'timeout'     => 10,
				'redirection' => 3,
				'headers'     => array( 'Cache-Control' => 'no-cache' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 'unknown';
		}
		$html = (string) wp_remote_retrieve_body( $response );
		foreach ( $fonts as $font ) {
			$needle = 'global_styles' === self::mode()
				? 'var(--wp--preset--font-family--' . Font::SLUG_PREFIX . $font->id() . ')'
				: "'" . trim( (string) preg_replace( '/[^\p{L}\p{N}_ \-]/u', '', $font->family() ) ) . "'";
			if ( ! str_contains( $html, $needle ) ) {
				return 'missing';
			}
		}
		return 'ok';
	}

	/**
	 * Classic themes: the same rule inside the Block Editor canvas.
	 */
	public static function editor(): void {
		if ( ! is_admin() || 'css' !== self::mode() ) {
			return;
		}
		self::print_css( self::css( true ) );
	}

	/**
	 * The style rule for classic themes.
	 *
	 * @param bool $editor Block Editor canvas.
	 * @return string
	 */
	public static function css( bool $editor = false ): string {
		$css  = '';
		$text = self::font( 'text' );
		$head = self::font( 'headings' );
		if ( $text ) {
			$selector = $editor ? '.editor-styles-wrapper' : 'body,button,input,select,optgroup,textarea';
			$css     .= $selector . '{font-family:' . self::stack( $text ) . '}';
		}
		if ( $head ) {
			$tags     = array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' );
			$prefix   = $editor ? '.editor-styles-wrapper ' : '';
			$list     = array();
			foreach ( $tags as $tag ) {
				$list[] = $prefix . $tag;
			}
			$list[] = $editor ? '.editor-styles-wrapper .wp-block-post-title' : '.wp-block-post-title';
			$css   .= implode( ',', $list ) . '{font-family:' . self::stack( $head ) . '}';
		}
		/**
		 * Filter the site font rule printed on classic themes.
		 *
		 * @param string    $css    CSS.
		 * @param Font|null $text   Text font.
		 * @param Font|null $head   Headings font.
		 * @param bool      $editor Block Editor canvas.
		 */
		return (string) apply_filters( 'pfont_site_font_css', $css, $text, $head, $editor );
	}

	/**
	 * Queue the fonts and the rule.
	 *
	 * @param string $css CSS.
	 */
	private static function print_css( string $css ): void {
		if ( '' === $css ) {
			return;
		}
		foreach ( self::SLOTS as $slot ) {
			$font = self::font( $slot );
			if ( $font ) {
				FontLoader::enqueue( $font->id() );
			}
		}
		wp_register_style( 'pfont-site-font', false, array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- Inline-only handle.
		wp_add_inline_style( 'pfont-site-font', wp_strip_all_tags( $css ) );
		wp_enqueue_style( 'pfont-site-font' );
	}

	/**
	 * CSS font stack with a quoted family.
	 *
	 * @param Font $font Font.
	 * @return string
	 */
	private static function stack( Font $font ): string {
		$family   = trim( (string) preg_replace( '/[^\p{L}\p{N}_ \-]/u', '', $font->family() ) );
		$fallback = trim( (string) preg_replace( '/[^\p{L}\p{N}_ ,\-\'"]/u', '', $font->fallback() ) );
		return "'" . $family . "'" . ( '' !== $fallback ? ', ' . $fallback : '' );
	}

	/**
	 * Write slot values. null removes a slot.
	 *
	 * @param array<string,?string> $values Slot => stored value|null.
	 */
	private static function write( array $values ): void {
		if ( 'global_styles' === self::mode() ) {
			self::write_global_styles( $values );
			return;
		}
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $values as $slot => $value ) {
			if ( ! in_array( $slot, self::SLOTS, true ) ) {
				continue;
			}
			if ( null === $value || '' === $value ) {
				unset( $stored[ $slot ] );
			} else {
				$stored[ $slot ] = sanitize_key( (string) $value );
			}
		}
		if ( $stored ) {
			update_option( self::OPTION, $stored, true );
		} else {
			delete_option( self::OPTION );
		}
	}

	/**
	 * Stored value for a font ID in the current mode.
	 *
	 * @param string $font_id Font ID.
	 * @return string
	 */
	private static function value_for( string $font_id ): string {
		return 'global_styles' === self::mode() ? 'var:preset|font-family|' . Font::SLUG_PREFIX . $font_id : $font_id;
	}

	/**
	 * Library font ID in a Global Styles value, or ''.
	 *
	 * @param string $value Value.
	 * @return string
	 */
	public static function id_from_value( string $value ): string {
		$prefix = preg_quote( Font::SLUG_PREFIX, '/' );
		if ( preg_match( '/^var:preset\|font-family\|' . $prefix . '([a-z0-9_\-]+)$/', $value, $m ) || preg_match( '/^var\(--wp--preset--font-family--' . $prefix . '([a-z0-9_\-]+)\)$/', $value, $m ) ) {
			return $m[1];
		}
		return '';
	}

	/**
	 * The theme's user Global Styles post.
	 *
	 * @param bool $create Create it when missing.
	 * @return array{id:int,data:array}
	 */
	private static function read_global_styles( bool $create = false ): array {
		if ( ! class_exists( '\WP_Theme_JSON_Resolver' ) ) {
			return array(
				'id'   => 0,
				'data' => array(),
			);
		}
		$post = \WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), $create );
		$data = isset( $post['post_content'] ) ? json_decode( (string) $post['post_content'], true ) : array();
		return array(
			'id'   => isset( $post['ID'] ) ? (int) $post['ID'] : 0,
			'data' => is_array( $data ) ? $data : array(),
		);
	}

	/**
	 * Update slots in the user Global Styles (WordPress stores a revision).
	 *
	 * @param array<string,?string> $values Slot => value|null.
	 */
	private static function write_global_styles( array $values ): void {
		$post = self::read_global_styles( true );
		if ( ! $post['id'] ) {
			return;
		}
		$data   = $post['data'];
		$styles = isset( $data['styles'] ) && is_array( $data['styles'] ) ? $data['styles'] : array();
		foreach ( $values as $slot => $value ) {
			if ( isset( self::PATHS[ $slot ] ) ) {
				$styles = self::set_path( $styles, self::PATHS[ $slot ], ( null === $value || '' === $value ) ? null : (string) $value );
			}
		}
		$data['styles']                      = $styles ? $styles : new \stdClass();
		$data['settings']                    = ! empty( $data['settings'] ) ? $data['settings'] : new \stdClass();
		$data['version']                     = $data['version'] ?? \WP_Theme_JSON::LATEST_SCHEMA;
		$data['isGlobalStylesUserThemeJSON'] = true;

		wp_update_post(
			array(
				'ID'           => $post['id'],
				'post_content' => wp_slash( (string) wp_json_encode( $data ) ),
			)
		);
		if ( method_exists( '\WP_Theme_JSON_Resolver', 'clean_cached_data' ) ) {
			\WP_Theme_JSON_Resolver::clean_cached_data();
		}
		if ( function_exists( 'wp_clean_theme_json_cache' ) ) {
			wp_clean_theme_json_cache();
		}
	}

	/**
	 * Read a nested value.
	 *
	 * @param mixed    $data Data.
	 * @param string[] $path Path.
	 * @return mixed
	 */
	private static function get_path( mixed $data, array $path ): mixed {
		foreach ( $path as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return null;
			}
			$data = $data[ $key ];
		}
		return $data;
	}

	/**
	 * Set or remove a nested value; empty parents are removed.
	 *
	 * @param array       $data  Data.
	 * @param string[]    $path  Path.
	 * @param string|null $value Value, null to remove.
	 * @return array
	 */
	private static function set_path( array $data, array $path, ?string $value ): array {
		$key = array_shift( $path );
		if ( ! $path ) {
			if ( null === $value ) {
				unset( $data[ $key ] );
			} else {
				$data[ $key ] = $value;
			}
			return $data;
		}
		$child = isset( $data[ $key ] ) && is_array( $data[ $key ] ) ? $data[ $key ] : array();
		$child = self::set_path( $child, $path, $value );
		if ( $child ) {
			$data[ $key ] = $child;
		} else {
			unset( $data[ $key ] );
		}
		return $data;
	}

	/**
	 * Per-user undo key.
	 *
	 * @return string
	 */
	private static function undo_key(): string {
		return 'pfont_site_font_undo_' . get_current_user_id();
	}

	/**
	 * Per-user suggestion key.
	 *
	 * @return string
	 */
	private static function suggest_key(): string {
		return 'pfont_site_font_suggest_' . get_current_user_id();
	}
}
