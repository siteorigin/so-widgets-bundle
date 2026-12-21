<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Public add-on destinations used by hosts that display widget recommendations. */
final class Recommendations {
	private static function topics() {
		return array(
			'tooltip'             => __( 'Tooltips', 'so-widgets-bundle' ),
			'lightbox-builder'    => __( 'Lightbox Builder', 'so-widgets-bundle' ),
			'map-styles'          => __( 'Map styling', 'so-widgets-bundle' ),
			'bulk-address'        => __( 'Bulk addresses', 'so-widgets-bundle' ),
			'lightbox'            => __( 'Lightbox', 'so-widgets-bundle' ),
			'image-overlay'       => __( 'Image overlays', 'so-widgets-bundle' ),
			'image-shape'         => __( 'Image shapes', 'so-widgets-bundle' ),
			'multiple-media'      => __( 'Multiple media selection', 'so-widgets-bundle' ),
			'parallax-sliders'    => __( 'Parallax sliders', 'so-widgets-bundle' ),
			'carousel'            => __( 'Carousel controls', 'so-widgets-bundle' ),
			'web-font-selector'   => __( 'Web fonts', 'so-widgets-bundle' ),
			'accordion'           => __( 'Accordion layouts', 'so-widgets-bundle' ),
			'anchor-id'           => __( 'Anchor links', 'so-widgets-bundle' ),
			'author-box'          => __( 'Author profiles', 'so-widgets-bundle' ),
			'blog'                => __( 'Blog pagination', 'so-widgets-bundle' ),
			'related-posts'       => __( 'Related posts', 'so-widgets-bundle' ),
			'contact-form-fields' => __( 'Additional form fields', 'so-widgets-bundle' ),
			'contact-log'         => __( 'Contact log', 'so-widgets-bundle' ),
			'cf-turnstile'        => __( 'Cloudflare Turnstile', 'so-widgets-bundle' ),
			'cta'                 => __( 'Call to action options', 'so-widgets-bundle' ),
			'hero'                => __( 'Hero settings', 'so-widgets-bundle' ),
			'lottie-player'       => __( 'Lottie animation controls', 'so-widgets-bundle' ),
			'social-widgets'      => __( 'Custom social networks', 'so-widgets-bundle' ),
			'tabs'                => __( 'Tab layouts', 'so-widgets-bundle' ),
			'testimonial'         => __( 'Testimonial options', 'so-widgets-bundle' ),
			'embed-blocker'       => __( 'Embed consent', 'so-widgets-bundle' ),
		);
	}

	public static function messages( $widget, string $slug ) {
		$list     = array(
			'accordion'            => array( 'accordion', 'anchor-id' ),
			'author-box'           => array( 'author-box' ),
			'blog'                 => array( 'blog', 'related-posts' ),
			'button'               => array( 'tooltip', 'lightbox-builder' ),
			'google-map'           => array( 'map-styles', 'bulk-address' ),
			'image'                => array( 'lightbox', 'image-overlay', 'image-shape' ),
			'slider'               => array( 'lightbox', 'multiple-media', 'parallax-sliders' ),
			'post-carousel'        => 'carousel',
			'anything-carousel'    => 'carousel',
			'editor'               => array( 'web-font-selector' ),
			'contact'              => array( 'contact-form-fields', 'contact-log', 'cf-turnstile' ),
			'cta'                  => 'cta',
			'features'             => array( 'tooltip' ),
			'hero'                 => array( 'multiple-media', 'hero', 'parallax-sliders' ),
			'icon'                 => array( 'tooltip' ),
			'image-grid'           => array( 'lightbox', 'image-overlay', 'multiple-media' ),
			'layout-slider'        => array( 'multiple-media', 'parallax-sliders', 'anchor-id' ),
			'lottie-player'        => array( 'lottie-player' ),
			'price-table'          => array( 'tooltip' ),
			'simple-masonry'       => array( 'lightbox', 'image-overlay', 'multiple-media' ),
			'social-media-buttons' => 'social-widgets',
			'tabs'                 => array( 'tabs', 'anchor-id' ),
			'testimonial'          => array( 'testimonial' ),
			'video'                => 'embed-blocker',
		);
		$topics   = self::topics();
		$messages = array();
		foreach ( (array) ( $list[ $slug ] ?? array() ) as $addon ) {
			/* translators: 1: Add-on name, 2 and 3: Opening and closing link tags. */
			$message    = sprintf( __( '%1$s is available in %2$sSiteOrigin Premium%3$s.', 'so-widgets-bundle' ), esc_html( $topics[ $addon ] ), '%1$s', '%2$s' );
			$messages[] = $widget->premium_teaser( $message, 'plugin/' . $addon );
		}
		return is_string( $list[ $slug ] ?? null ) ? reset( $messages ) : $messages;
	}
}
