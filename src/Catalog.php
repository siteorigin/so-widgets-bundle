<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A slug selects an installed definition. Class names, block names and id bases
 * are saved by different editors and are stable even where their spellings differ.
 */
final class Catalog {
	private static $schemas = array();
	private static $builtin = array();

	public static function all(): array {
		if ( self::$builtin ) {
			return self::$builtin;
		}
		self::$builtin = array(
			'accordion'            => array( 'SiteOrigin_Widget_Accordion_Widget', 'sow-accordion', __( 'SiteOrigin Accordion', 'so-widgets-bundle' ), 'list-view' ),
			'anything-carousel'    => array( 'SiteOrigin_Widget_Anything_Carousel_Widget', 'sow-anything-carousel', __( 'SiteOrigin Anything Carousel', 'so-widgets-bundle' ), 'slides' ),
			'author-box'           => array( 'SiteOrigin_Widget_Author_Box_Widget', 'sow-author-box', __( 'SiteOrigin Author Box', 'so-widgets-bundle' ), 'admin-users' ),
			'blog'                 => array( 'SiteOrigin_Widget_Blog_Widget', 'sow-blog', __( 'SiteOrigin Blog', 'so-widgets-bundle' ), 'welcome-write-blog' ),
			'button'               => array( 'SiteOrigin_Widget_Button_Widget', 'sow-button', __( 'SiteOrigin Button', 'so-widgets-bundle' ), 'button' ),
			'button-grid'          => array( 'SiteOrigin_Widget_Button_Grid_Widget', 'sow-button-grid', __( 'SiteOrigin Button Grid', 'so-widgets-bundle' ), 'grid-view' ),
			'contact'              => array( 'SiteOrigin_Widgets_ContactForm_Widget', 'sow-contact-form', __( 'SiteOrigin Contact Form', 'so-widgets-bundle' ), 'email-alt' ),
			'cta'                  => array( 'SiteOrigin_Widget_Cta_Widget', 'sow-cta', __( 'SiteOrigin Call To Action', 'so-widgets-bundle' ), 'megaphone' ),
			'editor'               => array( 'SiteOrigin_Widget_Editor_Widget', 'sow-editor', __( 'SiteOrigin Editor', 'so-widgets-bundle' ), 'editor-paragraph' ),
			'features'             => array( 'SiteOrigin_Widget_Features_Widget', 'sow-features', __( 'SiteOrigin Features', 'so-widgets-bundle' ), 'screenoptions' ),
			'google-map'           => array( 'SiteOrigin_Widget_GoogleMap_Widget', 'sow-google-map', __( 'SiteOrigin Google Maps', 'so-widgets-bundle' ), 'location-alt' ),
			'headline'             => array( 'SiteOrigin_Widget_Headline_Widget', 'sow-headline', __( 'SiteOrigin Headline', 'so-widgets-bundle' ), 'heading' ),
			'hero'                 => array( 'SiteOrigin_Widget_Hero_Widget', 'sow-hero', __( 'SiteOrigin Hero', 'so-widgets-bundle' ), 'cover-image' ),
			'icon'                 => array( 'SiteOrigin_Widget_Icon_Widget', 'sow-icon', __( 'SiteOrigin Icon', 'so-widgets-bundle' ), 'star-filled' ),
			'image'                => array( 'SiteOrigin_Widget_Image_Widget', 'sow-image', __( 'SiteOrigin Image', 'so-widgets-bundle' ), 'format-image' ),
			'image-grid'           => array( 'SiteOrigin_Widgets_ImageGrid_Widget', 'sow-image-grid', __( 'SiteOrigin Image Grid', 'so-widgets-bundle' ), 'format-gallery' ),
			'layout-slider'        => array( 'SiteOrigin_Widget_LayoutSlider_Widget', 'sow-layout-slider', __( 'SiteOrigin Layout Slider', 'so-widgets-bundle' ), 'align-wide' ),
			'lottie-player'        => array( 'SiteOrigin_Widget_Lottie_Player_Widget', 'sow-lottie-player', __( 'SiteOrigin Lottie Player', 'so-widgets-bundle' ), 'controls-play' ),
			'post-carousel'        => array( 'SiteOrigin_Widget_PostCarousel_Widget', 'sow-post-carousel', __( 'SiteOrigin Post Carousel', 'so-widgets-bundle' ), 'images-alt2' ),
			'price-table'          => array( 'SiteOrigin_Widget_PriceTable_Widget', 'sow-price-table', __( 'SiteOrigin Price Table', 'so-widgets-bundle' ), 'tag' ),
			'recent-posts'         => array( 'SiteOrigin_Widget_Recent_Posts_Widget', 'sow-recent-posts', __( 'SiteOrigin Recent Posts', 'so-widgets-bundle' ), 'admin-post' ),
			'simple-masonry'       => array( 'SiteOrigin_Widget_Simple_Masonry_Widget', 'sow-simple-masonry', __( 'SiteOrigin Simple Masonry', 'so-widgets-bundle' ), 'layout' ),
			'slider'               => array( 'SiteOrigin_Widget_Slider_Widget', 'sow-slider', __( 'SiteOrigin Slider', 'so-widgets-bundle' ), 'slides' ),
			'social-media-buttons' => array( 'SiteOrigin_Widget_SocialMediaButtons_Widget', 'sow-social-media-buttons', __( 'SiteOrigin Social Media Buttons', 'so-widgets-bundle' ), 'share' ),
			'tabs'                 => array( 'SiteOrigin_Widget_Tabs_Widget', 'sow-tabs', __( 'SiteOrigin Tabs', 'so-widgets-bundle' ), 'index-card' ),
			'taxonomy'             => array( 'SiteOrigin_Widget_Taxonomy_Widget', 'sow-taxonomy', __( 'SiteOrigin Taxonomy', 'so-widgets-bundle' ), 'category' ),
			'testimonial'          => array( 'SiteOrigin_Widgets_Testimonials_Widget', 'sow-testimonials', __( 'SiteOrigin Testimonials', 'so-widgets-bundle' ), 'format-quote' ),
			'video'                => array( 'SiteOrigin_Widget_Video_Widget', 'sow-video', __( 'SiteOrigin Video Player', 'so-widgets-bundle' ), 'format-video' ),
		);
		return self::$builtin;
	}

	/** Only the management screen needs the full catalogue copy. */
	public static function descriptions(): array {
		return array(
			'accordion'            => __( 'Organize answers or longer sections into panels readers can open and close.', 'so-widgets-bundle' ),
			'anything-carousel'    => __( 'Let visitors swipe through images, text or complete page layouts.', 'so-widgets-bundle' ),
			'author-box'           => __( 'Introduce the author with a photo, a short biography and links to their posts.', 'so-widgets-bundle' ),
			'blog'                 => __( 'Show posts in a list, grid or portfolio with excerpts and featured images.', 'so-widgets-bundle' ),
			'button'               => __( 'Create a link with a custom label, color, icon and hover style.', 'so-widgets-bundle' ),
			'button-grid'          => __( 'Arrange several buttons in a grid that adapts to the available space.', 'so-widgets-bundle' ),
			'contact'              => __( 'Collect enquiries with custom fields, email notifications and spam protection.', 'so-widgets-bundle' ),
			'cta'                  => __( 'Pair a headline and short message with a button that invites action.', 'so-widgets-bundle' ),
			'editor'               => __( 'Write and format text, add links and insert media in the visual editor.', 'so-widgets-bundle' ),
			'features'             => __( 'Highlight services or benefits with icons, short descriptions and links.', 'so-widgets-bundle' ),
			'google-map'           => __( 'Show locations on a map with custom markers, directions and map styles.', 'so-widgets-bundle' ),
			'headline'             => __( 'Style a heading, divider and subheading together for any screen size.', 'so-widgets-bundle' ),
			'hero'                 => __( 'Layer headings and buttons over a full-width image or video slideshow.', 'so-widgets-bundle' ),
			'icon'                 => __( 'Choose an icon, adjust its size and color, and give it an optional link.', 'so-widgets-bundle' ),
			'image'                => __( 'Display an image with a caption, custom shape and optional destination.', 'so-widgets-bundle' ),
			'image-grid'           => __( 'Arrange images in a responsive gallery with consistent spacing.', 'so-widgets-bundle' ),
			'layout-slider'        => __( 'Build a different Page Builder layout for each slide.', 'so-widgets-bundle' ),
			'lottie-player'        => __( 'Play a Lottie animation and control when it starts, loops or stops.', 'so-widgets-bundle' ),
			'post-carousel'        => __( 'Let readers browse a horizontal collection of posts and featured images.', 'so-widgets-bundle' ),
			'price-table'          => __( 'Compare plans side by side with prices, features and signup links.', 'so-widgets-bundle' ),
			'recent-posts'         => __( 'List the latest posts with optional dates, thumbnails and excerpts.', 'so-widgets-bundle' ),
			'simple-masonry'       => __( 'Fit images of different sizes into a tightly spaced mosaic.', 'so-widgets-bundle' ),
			'slider'               => __( 'Create a slideshow with image or video backgrounds and navigation controls.', 'so-widgets-bundle' ),
			'social-media-buttons' => __( 'Link to your social profiles with icons in your choice of colors.', 'so-widgets-bundle' ),
			'tabs'                 => __( 'Group related content in tabs so readers can switch between sections.', 'so-widgets-bundle' ),
			'taxonomy'             => __( 'List categories, tags or terms from a custom taxonomy.', 'so-widgets-bundle' ),
			'testimonial'          => __( 'Share customer quotes with names, photos and links.', 'so-widgets-bundle' ),
			'video'                => __( 'Embed a video from a supported service or play a file from your library.', 'so-widgets-bundle' ),
		);
	}

	public static function documentation( string $slug ): string {
		$paths = array(
			'button'      => 'button-widget-documentation',
			'contact'     => 'contact-form-widget',
			'cta'         => 'call-action-widget',
			'features'    => 'features-widget-documentation',
			'google-map'  => 'google-maps-widget',
			'hero'        => 'hero-image-widget',
			'image-grid'  => 'image-grid',
			'image'       => 'image-widget-documentation',
			'slider'      => 'slider-widget-documentation',
			'testimonial' => 'testimonials-widget',
			'video'       => 'video-player-widget',
		);
		return 'https://siteorigin.com/widgets-bundle/' . ( $paths[ $slug ] ?? $slug . '-widget' ) . '/';
	}

	public static function slug( $key ): string {
		if ( ! is_string( $key ) ) {
			return '';
		}
		foreach ( self::all() as $slug => $row ) {
			if ( $key === $slug || $key === $row[0] || $key === $row[1] ) {
				return $slug;
			}
		}
		return '';
	}

	public static function block( string $class ): string {
		return 'sowb/' . strtolower( strtr( $class, '_\\', '--' ) );
	}

	/** Translation data can change inside a single multilingual request. */
	public static function clearLocale( $domain = null ) {
		if ( $domain === 'so-widgets-bundle' || $domain === null || current_filter() === 'change_locale' ) {
			self::$schemas = array();
			self::$builtin = array();
		}
	}

	/** Only visit metadata in bundled schemas. Never translate saved field values or option keys. */
	private static function localize( array $fields ): array {
		foreach ( $fields as $name => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$text = array( 'label', 'description', 'placeholder', 'item_name' );
			if ( in_array( $field['type'] ?? '', array( 'text', 'textarea', 'tinymce' ), true ) ) {
				$text[] = 'default';
			}
			foreach ( $text as $property ) {
				if ( isset( $field[ $property ] ) && is_string( $field[ $property ] ) ) {
					$field[ $property ] = SchemaText::get( $field[ $property ] );
				}
			}
			foreach ( (array) ( $field['options'] ?? array() ) as $value => $label ) {
				if ( is_string( $label ) ) {
					$field['options'][ $value ] = SchemaText::get( $label );
				}
			}
			if ( ! empty( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$field['fields'] = self::localize( $field['fields'] );
			}
			$fields[ $name ] = $field;
		}
		return $fields;
	}

	public static function schema( string $slug, string $set = 'fields' ): array {
		if ( ! isset( self::all()[ $slug ] ) ) {
			return array();
		}
		if ( ! isset( self::$schemas[ $slug ] ) ) {
			$data                   = file_get_contents( SOW_BUNDLE_DIR . 'schema/' . $slug . '.json' );
			$groups                 = json_decode( $data, true ) ?: array();
			self::$schemas[ $slug ] = array_map( array( self::class, 'localize' ), $groups );
		}
		$fields = self::$schemas[ $slug ][ $set ] ?? array();
		if ( $slug === 'recent-posts' && $set === 'fields' ) {
			// Themes read this field before and after add_defaults(). A missing
			// date is the site's format. An explicit empty choice remains empty.
			$site_format = Values::text( get_option( 'date_format' ) );
			$fields['recent_settings']['fields']['date_output_format']['default'] = $site_format;
			$dates = $fields['recent_settings']['fields']['date_output_format']['options'];
			foreach ( $dates as $format => $label ) {
				$dates[ $format ] = $label . ' (' . wp_date( $format ?: $site_format ) . ')';
			}
			$fields['recent_settings']['fields']['date_output_format']['options'] = $dates;
		}
		if ( $slug === 'image' && $set === 'fields' ) {
			$fields['image_shape']['fields']['shape']['options'] = \SiteOrigin_Widget_Image_Shapes::single()->get_shapes();
			$fields['image_shape']['fields']['shape']['default'] = 'circle';
		}
		if ( $slug === 'taxonomy' && $set === 'fields' ) {
			$fields['taxonomy']['options']                = Terms::choices();
			$fields['taxonomy']['allow_missing_taxonomy'] = true;
		}
		return $fields;
	}

	/** Instantiate only installed widgets, including an inactive type already saved on a page. */
	public static function widget( $class ) {
		if ( ! is_string( $class ) ) {
			return null;
		}
		$class  = str_replace( '&#92;', '\\', $class );
		$widget = \SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $class );
		if ( $widget instanceof \SiteOrigin_Widget ) {
			return $widget;
		}
		$slug = self::slug( $class );
		if ( ! $slug ) {
			return null;
		}
		$installed = self::all()[ $slug ][0];
		if ( $installed !== $class ) {
			// The slug and the id base must resolve to the same switched
			// widget as its canonical PHP class, including current settings.
			return self::widget( $installed );
		}
		static $inactive = array();
		if ( ! isset( $inactive[ $slug ] ) ) {
			$inactive[ $slug ] = new $installed();
		}
		return $inactive[ $slug ];
	}

	public static function enrolled(): array {
		$result = array();
		foreach ( self::all() as $item ) {
			$result[ $item[0] ] = $item[1];
		}
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			if ( $widget instanceof \SiteOrigin_Widget ) {
				$result[ get_class( $widget ) ] = $widget->id_base;
			}
		}
		return $result;
	}
}
