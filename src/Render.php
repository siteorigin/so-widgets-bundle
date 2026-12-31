<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** A widget render has an isolated context, even in nested widget trees. */
final class Render {
	public static function body( string $slug, array $data, array $args, bool $portable, \SiteOrigin_Widget $widget ): string {
		// AMP removes custom scripts. Show every item and link in reading order.
		if ( ! $portable && Context::amp() && in_array( $slug, array( 'accordion', 'tabs', 'slider', 'hero', 'layout-slider', 'anything-carousel', 'post-carousel', 'video', 'lottie-player', 'google-map' ), true ) ) {
			$portable = true;
		}
		switch ( $slug ) {
			case 'editor':
				$title = Html::title( $data['title'], $args );
				$body  = Values::text( $data['text'] );
				if ( $body !== ( $args['sow_rendered_editor_text'] ?? null ) ) {
					$body = wp_kses_post( $body );
				}
				return $title . Html::wrap( 'siteorigin-widget-tinymce textwidget', $body );
			case 'headline':
				return Content::headline( $data );
			case 'button':
				return Content::button( $data, $portable );
			case 'button-grid':
				return Content::buttons( $data, $portable );
			case 'cta':
				return Content::action( $data, $portable );
			case 'icon':
				return Content::icon( $data, $portable );
			case 'social-media-buttons':
				return Content::social( $data, $args, $portable );
			case 'features':
				return Collections::features( $data, $portable, $widget );
			case 'price-table':
				return Collections::prices( $data, $args, $portable );
			case 'testimonial':
				return Collections::testimonials( $data, $args, $portable );
			case 'accordion':
				return Collections::accordion( $data, $args, $portable );
			case 'tabs':
				return Collections::tabs( $data, $args, $portable );
			case 'image':
				return Media::image( $data, $args );
			case 'image-grid':
				return Media::grid( $data );
			case 'simple-masonry':
				return Masonry::render( $data, $args );
			case 'video':
				return Media::video( $data, $args, $portable );
			case 'lottie-player':
				return Media::lottie( $data, $portable );
			case 'google-map':
				return Map::view( $data, $portable, $widget );
			case 'hero':
			case 'layout-slider':
			case 'slider':
				return Slides::slider( $slug, $data, $portable, $widget );
			case 'anything-carousel':
				return Slides::items( $data, $args, $portable, $widget );
			case 'post-carousel':
			case 'blog':
			case 'recent-posts':
				return Posts::listing( $slug, $data, $args, $portable, $widget );
			case 'author-box':
				return Posts::author( $data, $portable, $args['sow_author'] ?? 0 );
			case 'taxonomy':
				return Posts::taxonomy( $data, $args, $portable );
			case 'contact':
				return Contact::view( $data, $args, $portable );
		}
		return '';
	}

	/** Save the readable subset. Do not make contact forms, embeds or shortcodes live in fallback HTML. */
	public static function portable( string $body ): string {
		$body      = \SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( $body );
		$processor = new \WP_HTML_Tag_Processor( $body );
		while ( $processor->next_tag() ) {
			foreach ( $processor->get_attribute_names_with_prefix( 'data-' ) ?? array() as $key ) {
				$processor->remove_attribute( $key );
			}
			foreach ( array( 'hidden', 'tabindex', 'aria-hidden', 'aria-controls', 'aria-selected', 'aria-expanded' ) as $key ) {
				$processor->remove_attribute( $key );
			}
		}
		// KSES normalizes the extra spaces left by removing attributes. A
		// filtered WordPress save must read the same bytes on the next pass.
		// Keep the registered link schemes, including Steam and Skype.
		$protocols = sow_get_allowed_esc_url_protocols();
		$clean     = wp_kses( preg_replace( '/<!--.*?-->/s', '', $processor->get_updated_html() ), 'post', $protocols );
		$html      = PortableMedia::markup( $clean );
		if ( $html !== $clean ) {
			// A restricted attachment can remove more attributes.
			$html = wp_kses( $html, 'post', $protocols );
		}
		return Html::literalBrackets( PortableStructure::expand( $html ) );
	}
}
