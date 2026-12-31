<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Rendering the Editor widget before its template filters keeps add-on text and public output in sync. */
final class EditorContent {
	public static function template( \SiteOrigin_Widget $widget, array $instance, array $args ): array {
		$source = SummarySource::prose( Values::text( $instance['text'] ?? '' ) );
		$autop  = Values::yes( $instance['autop'] ?? false );
		if ( ! Html::live() || ! empty( $args['sow_portable'] ) || ! empty( $GLOBALS['SO_WIDGETS_BUNDLE_PREVIEW_RENDER'] ) ) {
			$source = \SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( $source );
			$text   = Html::rich( $source, $autop, false );
			return array( 'text' => Context::portable() ? EditorGallery::project( $text ) : $text );
		}
		$saved = $args['sow_saved_embeds'] ?? null;
		$html  = ( $instance['text_selected_editor'] ?? '' ) === 'html';
		$text  = $saved instanceof EditorEmbeds ? $saved->filtered( $source, $html ) : self::prose( $source, $html );
		if ( false !== stripos( $text, '<img' ) ) {
			$text = wp_filter_content_tags( $text, 'widget_text' );
		}
		if ( class_exists( 'WP_Embed' ) && ! Context::amp() ) {
			$text = EditorMedia::expand( $text );
		}
		$instance['text'] = $text;
		$text             = self::filtered( $widget, $instance );
		if ( $autop ) {
			$text = wpautop( $text );
		}
		$text = self::more( $text );
		return array( 'text' => do_shortcode( shortcode_unautop( $text ) ) );
	}

	/**
	 * Jetpack's Markdown setting affected the live HTML editor only. The
	 * provider normally processes slashed post data. A widget's source has
	 * already been unslashed and must survive repeated renders unchanged.
	 */
	public static function prose( string $source, bool $html ): string {
		$safe = wp_kses_post( $source );
		if ( ! $html || '' === trim( $safe ) || ! class_exists( 'Jetpack', false ) ||
			! is_callable( array( 'Jetpack', 'is_module_active' ) ) || ! \Jetpack::is_module_active( 'markdown' ) ||
			! is_callable( array( 'WPCom_Markdown', 'get_instance' ) ) ) {
			return $safe;
		}
		$parser = \WPCom_Markdown::get_instance();
		if ( ! is_callable( array( $parser, 'transform' ) ) ) {
			return $safe;
		}
		$text = $parser->transform( $safe, array( 'unslash' => false ) );
		return is_string( $text ) ? wp_kses_post( $text ) : $safe;
	}

	private static function filtered( \SiteOrigin_Widget $widget, array $instance ): string {
		if ( doing_filter( 'widget_text' ) ) {
			return $instance['text'];
		}

		// A theme may have added do_shortcode at any priority. Suspend it
		// only during this filter, then process once after paragraph styling.
		$priorities = array();
		$priority   = has_filter( 'widget_text', 'do_shortcode' );
		while ( false !== $priority ) {
			$accepted = $GLOBALS['wp_filter']['widget_text']->callbacks[ $priority ]['do_shortcode']['accepted_args'] ?? 1;
			if ( ! remove_filter( 'widget_text', 'do_shortcode', $priority ) ) {
				break;
			}
			$priorities[ $priority ] = $accepted;
			$priority                = has_filter( 'widget_text', 'do_shortcode' );
		}
		try {
			return Values::text( apply_filters( 'widget_text', $instance['text'], $instance, $widget ) );
		} finally {
			foreach ( $priorities as $priority => $accepted ) {
				add_filter( 'widget_text', 'do_shortcode', $priority, $accepted );
			}
		}
	}

	private static function more( string $text ): string {
		// 1.x expanded the marker for non-preview, action-based listings.
		// A normal GET, singular page or Page Builder document shows it all.
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$action = Values::text( $_POST['action'] ?? '' );
		if ( '' === $action || 'so_widgets_preview' === $action || false === strpos( $text, '<!--more' ) ||
			( did_action( 'wp' ) && is_singular() ) || ( $screen && $screen->is_block_editor() ) ) {
			return $text;
		}
		$id = get_the_ID();
		if ( ! $id || get_post_meta( $id, 'panels_data', true ) ) {
			return $text;
		}
		$more  = get_extended( $text );
		$label = trim( wp_strip_all_tags( $more['more_text'] ?? '' ) );
		if ( '' === $label ) {
			$label = __( 'Read More', 'so-widgets-bundle' );
		}
		$link = Html::link( get_permalink( $id ) . '#more-' . $id, esc_html( $label ), false, array( 'class' => 'more-link' ) );
		return force_balance_tags( $more['main'] ) . '<p>' . wp_kses_post( apply_filters( 'the_content_more_link', $link, $label ) ) . '</p>';
	}
}
