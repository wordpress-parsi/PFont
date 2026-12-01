<?php
/**
 * Site font screen and the suggestion card.
 *
 * @package PFont
 */

namespace PFont\Admin;

use PFont\Core\Font;
use PFont\Core\SiteFont;
use PFont\Integrations\IntegrationDetector;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the site owner pick one library font for the text and the headings of the site.
 */
final class SiteFontView {

	/**
	 * Render the screen.
	 */
	public static function render(): void {
		AdminPage::page_header( __( 'Site font', 'pfont' ), __( 'Use one of your fonts for the text and the headings of your whole site. Nothing changes until you save.', 'pfont' ) );

		$choices = SiteFont::choices();
		if ( ! $choices ) {
			echo '<div class="pfont-card pfont-empty">';
			Icons::render( 'fonts' );
			printf( '<h2>%1$s</h2><p>%2$s</p>', esc_html__( 'No font to choose yet', 'pfont' ), esc_html__( 'Add a font to your library first. Only enabled fonts can be the site font.', 'pfont' ) );
			AdminPage::button_link( __( 'Add new font', 'pfont' ), AdminPage::url( array( 'tab' => 'edit' ) ), 'plus' );
			echo '</div>';
			return;
		}

		self::render_mode();

		$state = SiteFont::state();
		printf( '<form method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'pfont_site_font' );
		echo '<input type="hidden" name="action" value="pfont_site_font">';

		echo '<div class="pfont-card"><div class="pfont-grid-2">';
		self::select( 'text', __( 'Text', 'pfont' ), __( 'Paragraphs, lists, menus, buttons and forms.', 'pfont' ), $state['text'], $choices );
		self::select( 'headings', __( 'Headings', 'pfont' ), __( 'Headings H1 to H6 and post titles.', 'pfont' ), $state['headings'], $choices );
		echo '</div>';

		$text = SiteFont::font( 'text' );
		$head = SiteFont::font( 'headings' );
		printf(
			'<div class="pfont-site-preview" aria-hidden="true"><p class="pfont-site-preview__label">%1$s</p><div class="pfont-site-preview__h" data-pfont-site-preview="headings" style="%2$s">%3$s</div><p class="pfont-site-preview__p" data-pfont-site-preview="text" style="%4$s">%5$s</p><div class="pfont-site-preview__h pfont-site-preview__h--rtl" dir="rtl" lang="fa" data-pfont-site-preview="headings" style="%2$s">%6$s</div><p class="pfont-site-preview__p" dir="rtl" lang="fa" data-pfont-site-preview="text" style="%4$s">%7$s</p></div>',
			esc_html__( 'Preview', 'pfont' ),
			esc_attr( $head ? 'font-family:' . $head->css_stack() : '' ),
			esc_html__( 'Simplicity is the soul of beauty', 'pfont' ),
			esc_attr( $text ? 'font-family:' . $text->css_stack() : '' ),
			esc_html__( 'All human beings are born free and equal in dignity and rights. They are endowed with reason and conscience.', 'pfont' ),
			'زیبایی در سادگی است',
			'تمام افراد بشر آزاد به دنیا می‌آیند و از لحاظ حیثیت و حقوق با هم برابرند؛ همه دارای عقل و وجدان هستند.'
		);

		echo '<div class="pfont-card__foot pfont-card__foot--split">';
		echo '<span class="pfont-card__foot-group">';
		if ( SiteFont::can_undo() ) {
			printf( '<button type="submit" class="pfont-btn pfont-btn--ghost" name="pfont_op" value="undo">%s</button>', esc_html__( 'Undo last change', 'pfont' ) );
		}
		if ( SiteFont::font( 'text' ) || SiteFont::font( 'headings' ) ) {
			printf( '<button type="submit" class="pfont-btn pfont-btn--link" name="pfont_op" value="check">%s</button>', esc_html__( 'Check my site', 'pfont' ) );
		}
		echo '</span>';
		printf( '<button type="submit" class="pfont-btn" name="pfont_op" value="save">%s</button>', esc_html__( 'Save site font', 'pfont' ) );
		echo '</div></div></form>';

		printf( '<p class="pfont-note">%s</p>', esc_html__( 'Blocks, widgets and page builder elements that have their own font keep it. A font you disable or delete stops being the site font, and your theme\'s font is used again.', 'pfont' ) );
	}

	/**
	 * Card explaining where the choice is stored.
	 */
	private static function render_mode(): void {
		$theme = (string) wp_get_theme()->get( 'Name' );
		echo '<div class="pfont-callout">';
		if ( 'global_styles' === SiteFont::mode() ) {
			Icons::render( 'blocks' );
			printf(
				'<div class="pfont-callout__text"><span class="pfont-callout__label">%1$s</span><span class="pfont-callout__msg">%2$s</span></div>',
				/* translators: %s: theme name. */
				esc_html( sprintf( __( '%s · block theme', 'pfont' ), $theme ) ),
				esc_html__( 'Saved in the theme\'s Styles, where you can also change it. WordPress keeps a revision of every change.', 'pfont' )
			);
			AdminPage::button_link( __( 'Open Styles', 'pfont' ), IntegrationDetector::site_editor_styles_url(), '', 'ghost' );
		} else {
			Icons::render( 'window' );
			printf(
				'<div class="pfont-callout__text"><span class="pfont-callout__label">%1$s</span><span class="pfont-callout__msg">%2$s</span></div>',
				/* translators: %s: theme name. */
				esc_html( sprintf( __( '%s · classic theme', 'pfont' ), $theme ) ),
				esc_html__( 'PFont adds one small style rule for body text and headings, on every page and in the Block Editor.', 'pfont' )
			);
		}
		echo '</div>';
	}

	/**
	 * One slot selector.
	 *
	 * @param string $slot    Slot.
	 * @param string $label   Label.
	 * @param string $help    Help.
	 * @param array  $current State of the slot.
	 * @param Font[] $choices Fonts.
	 */
	private static function select( string $slot, string $label, string $help, array $current, array $choices ): void {
		$id = 'pfont-site-' . $slot;
		printf( '<div class="pfont-field"><label for="%1$s">%2$s</label><select id="%1$s" class="pfont-select" name="pfont_site[%3$s]" data-pfont-site-slot="%3$s">', esc_attr( $id ), esc_html( $label ), esc_attr( $slot ) );
		$selected = $current['other'] ? 'keep' : ( '' !== $current['id'] ? $current['id'] : 'default' );
		printf( '<option value="default" data-stack=""%1$s>%2$s</option>', selected( $selected, 'default', false ), esc_html__( 'Theme default', 'pfont' ) );
		if ( $current['other'] ) {
			/* translators: %s: font name. */
			printf( '<option value="keep" data-stack=""%1$s>%2$s</option>', selected( $selected, 'keep', false ), esc_html( sprintf( __( 'Keep the font set in Styles (%s)', 'pfont' ), self::theme_font_name( (string) $current['raw'] ) ) ) );
		}
		foreach ( $choices as $font ) {
			printf( '<option value="%1$s" data-stack="%2$s"%3$s>%4$s</option>', esc_attr( $font->id() ), esc_attr( $font->css_stack() ), selected( $selected, $font->id(), false ), esc_html( $font->name() ) );
		}
		printf( '</select><p class="pfont-field__help">%s</p></div>', esc_html( $help ) );
	}

	/**
	 * Readable name of a theme font stored in Global Styles.
	 *
	 * @param string $raw Stored value.
	 * @return string
	 */
	private static function theme_font_name( string $raw ): string {
		$slug = '';
		if ( preg_match( '/^var:preset\|font-family\|([a-z0-9_\-]+)$/', $raw, $m ) || preg_match( '/^var\(--wp--preset--font-family--([a-z0-9_\-]+)\)$/', $raw, $m ) ) {
			$slug = $m[1];
		}
		if ( '' !== $slug && function_exists( 'wp_get_global_settings' ) ) {
			$families = wp_get_global_settings( array( 'typography', 'fontFamilies' ) );
			foreach ( (array) $families as $origin ) {
				foreach ( (array) $origin as $family ) {
					if ( is_array( $family ) && ( $family['slug'] ?? '' ) === $slug && ! empty( $family['name'] ) ) {
						return (string) $family['name'];
					}
				}
			}
			return $slug;
		}
		return trim( (string) preg_replace( '/[^\p{L}\p{N} ,\-]/u', '', $raw ) );
	}

	/**
	 * Card offering a newly added font as the site font.
	 *
	 * @param string $back View to return to.
	 */
	public static function render_suggestion( string $back ): void {
		$font = SiteFont::suggestion();
		if ( ! $font ) {
			return;
		}
		$state = SiteFont::state();
		if ( '' !== $state['text']['id'] || '' !== $state['headings']['id'] ) {
			return;
		}
		printf( '<form class="pfont-callout pfont-callout--suggest" method="post" action="%s">', esc_url( admin_url( 'admin-post.php' ) ) );
		wp_nonce_field( 'pfont_site_font' );
		printf(
			'<input type="hidden" name="action" value="pfont_site_font"><input type="hidden" name="pfont_op" value="suggest"><input type="hidden" name="pfont_font" value="%1$s"><input type="hidden" name="pfont_back" value="%2$s">',
			esc_attr( $font->id() ),
			esc_attr( $back )
		);
		Icons::render( 'fonts' );
		printf(
			'<div class="pfont-callout__text"><span class="pfont-callout__label">%1$s</span><span class="pfont-callout__msg">%2$s</span></div><div class="pfont-callout__actions"><button type="submit" class="pfont-btn" name="pfont_scope" value="all">%3$s</button><button type="submit" class="pfont-btn pfont-btn--ghost" name="pfont_scope" value="headings">%4$s</button><button type="submit" class="pfont-btn pfont-btn--link" name="pfont_scope" value="none">%5$s</button></div></form>',
			esc_html__( 'Site font', 'pfont' ),
			/* translators: %s: font name. */
			esc_html( sprintf( __( 'Use “%s” for your whole site?', 'pfont' ), $font->name() ) ),
			esc_html__( 'Text and headings', 'pfont' ),
			esc_html__( 'Headings only', 'pfont' ),
			esc_html__( 'Not now', 'pfont' )
		);
	}
}
