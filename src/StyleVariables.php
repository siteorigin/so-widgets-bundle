<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * The public variable names are used by themes, extensions and style hashes.
 * Only changed presentation values are projected back into the local view.
 * The native renderer validates every CSS property before emitting it.
 */
final class StyleVariables {
	const MAP = array(
		'accordion'  => array(
			'heading_background_color'       => 'design.heading.background_color',
			'heading_background_hover_color' => 'design.heading.background_hover_color',
			'title_color'                    => 'design.heading.title_color',
			'title_hover_color'              => 'design.heading.title_hover_color',
			'heading_border_color'           => 'design.heading.border_color',
			'heading_border_hover_color'     => 'design.heading.border_hover_color',
			'heading_border_width'           => 'design.heading.border_width',
			'panels_background_color'        => 'design.panels.background_color',
			'panels_font_color'              => 'design.panels.font_color',
			'panels_border_color'            => 'design.panels.border_color',
			'panels_border_width'            => 'design.panels.border_width',
			'panels_margin_bottom'           => 'design.panels.margin_bottom',
		),
		'tabs'       => array(
			'tabs_container_background_color' => 'design.tabs_container.background_color',
			'tabs_container_border_color'     => 'design.tabs_container.border_color',
			'tabs_container_border_width'     => 'design.tabs_container.border_width',
			'tabs_background_color'           => 'design.tabs.background_color',
			'tabs_background_hover_color'     => 'design.tabs.background_hover_color',
			'tabs_title_color'                => 'design.tabs.title_color',
			'tabs_title_hover_color'          => 'design.tabs.title_hover_color',
			'tabs_border_color'               => 'design.tabs.border_color',
			'tabs_border_hover_color'         => 'design.tabs.border_hover_color',
			'tabs_border_width'               => 'design.tabs.border_width',
			'tabs_border_hover_width'         => 'design.tabs.border_hover_width',
			'panels_background_color'         => 'design.panels.background_color',
			'panels_font_color'               => 'design.panels.font_color',
			'panels_border_color'             => 'design.panels.border_color',
			'panels_border_width'             => 'design.panels.border_width',
		),
		'google-map' => array( 'height' => 'settings.height' ),
		'icon'       => array(
			'color'     => 'color',
			'alignment' => 'alignment',
			'size'      => 'size',
		),
		'image'      => array(
			'title_alignment' => 'title_align',
			'image_alignment' => 'align',
		),
		'image-grid' => array(
			'padding'              => 'display.padding',
			'alignment_horizontal' => 'display.alignment_horizontal',
			'alignment_vertical'   => 'display.alignment_vertical',
		),
		'taxonomy'   => array(
			'color'       => 'color',
			'hover_color' => 'hover_color',
		),
		'video'      => array( 'hide_controls' => 'playback.hide_controls' ),
	);

	public static function values( $widget, string $slug, array $data ): array {
		if ( $slug === 'contact' ) {
			return ContactStyle::values( $data );
		}
		if ( ! isset( self::MAP[ $slug ] ) ) {
			return TypeStyle::values( $widget, $slug, $data );
		}
		$values = array();
		foreach ( self::MAP[ $slug ] ?? array() as $name => $path ) {
			$value           = _wp_array_get( $data, explode( '.', $path ), '' );
			$values[ $name ] = $value;
			if ( $slug === 'taxonomy' || preg_match( '/_border(_hover)?_width$/D', $name ) ) {
				$values[ 'has_' . $name ] = empty( $value ) ? 'false' : 'true';
			}
		}
		switch ( $slug ) {
			case 'image-grid':
				$values += TypeStyle::caption( (array) ( $data['display'] ?? array() ), 'title_' );
				break;
			case 'video':
				$values['hide_controls'] = Values::yes( $values['hide_controls'] );
				break;
			case 'google-map':
				$config                          = $widget->get_global_settings();
				$values['height']                = Css::length( $values['height'] ) ?: '480px';
				$values['map_consent']           = Values::yes( $config['map_consent'] ?? false );
				$values['responsive_breakpoint'] = $config['responsive_breakpoint'] ?? '780';
				break;
			case 'image':
				$bound                           = Values::yes( $data['bound'] ?? true );
				$values['image_max_width']       = $bound ? '100%' : '';
				$values['image_height']          = $bound ? 'auto' : '';
				$values['image_width']           = Values::yes( $data['full_width'] ?? false ) ? '100%' : '';
				$values['size_enforce']          = ( $data['size'] ?? '' ) === 'custom_size' && Values::yes( $data['size_enforce'] ?? false );
				$values['responsive_breakpoint'] = $widget->get_global_settings( 'responsive_breakpoint' ) ?: '780px';
				$mask                            = Values::data( $data['image_shape'] ?? null );
				$selection                       = $mask['shape'] ?? '';
				$selection                       = '' === $selection ? 'circle' : $selection;
				if ( Values::yes( $mask['enable'] ?? false ) && \SiteOrigin_Widget_Image_Shapes::single()->is_valid_shape( $selection ) ) {
					$url                            = \SiteOrigin_Widget_Image_Shapes::single()->get_image_shape( $selection );
					$values['image_shape_size']     = ! empty( $mask['size'] ) ? $mask['size'] : 'contain';
					$values['image_shape_repeat']   = ! empty( $mask['repeat'] ) ? $mask['repeat'] : 'no-repeat';
					$values['image_shape_position'] = ! empty( $mask['alignment'] ) ? $mask['alignment'] : 'center';
					$values['image_shape']          = $url && ! preg_match( '/[(){}<>\\\\\'";]/', $url ) ? 'url( "' . $url . '" )' : '';
				}
				break;
		}
		return $values;
	}

	public static function apply( $widget, string $slug, array $source, array $view ): array {
		$hook  = 'siteorigin_widgets_less_variables_' . $widget->id_base;
		$paths = $slug === 'contact' ? ContactStyle::paths() : ( self::MAP[ $slug ] ?? TypeStyle::paths( $slug ) );
		if ( ! $paths || ! has_filter( $hook ) ) {
			return $view;
		}
		$original = $widget->get_less_variables( $source );
		$filtered = (array) apply_filters( $hook, $original, $source, $widget );
		$changed  = array();
		foreach ( $filtered as $name => $value ) {
			if ( is_scalar( $value ) && $value !== ( $original[ $name ] ?? null ) ) {
				$changed[ $name ] = $value;
			}
		}
		if ( ! $changed ) {
			return $view;
		}
		if ( $slug === 'image-grid' ) {
			foreach ( array( 'alignment', 'font', 'font_size', 'color', 'padding' ) as $field ) {
				$paths[ 'title_' . $field ] = 'display.title_' . $field;
			}
		}
		if ( $slug === 'image-grid' || ! isset( self::MAP[ $slug ] ) ) {
			$changed = TypeStyle::changes( $slug, $paths, $original, $changed );
			if ( $slug === 'blog' && isset( $changed['filter_categories_text_transform'] ) ) {
				$value                                       = $changed['filter_categories_text_transform'];
				$changed['filter_categories_text_transform'] = 'uppercase' === $value || Values::yes( $value );
			} elseif ( $slug === 'contact' ) {
				$changed = ContactStyle::changes( $changed );
			} elseif ( 'post-carousel' === $slug || 'anything-carousel' === $slug ) {
				$changed = CarouselStyle::changes( $changed );
				if ( Context::legacy() ) {
					$view['_sow_navigation_limits'] = array_intersect_key( $changed, array_flip( array( 'breakpoint_mobile', 'breakpoint_tablet_portrait', 'breakpoint_tablet_landscape' ) ) );
				}
			}
			if ( isset( $changed['responsive_breakpoint'] ) ) {
				$view['_sow_breakpoint'] = Css::length( $changed['responsive_breakpoint'] );
			}
		}
		if ( $slug === 'image' ) {
			if ( isset( $changed['responsive_breakpoint'] ) ) {
				$view['_sow_breakpoint'] = Responsive::size( $changed['responsive_breakpoint'] );
			}
			$view['_sow_dimensions'] = array();
			$paths                  += array(
				'image_shape_size'     => 'image_shape.size',
				'image_shape_repeat'   => 'image_shape.repeat',
				'image_shape_position' => 'image_shape.alignment',
				'size_enforce'         => 'size_enforce',
			);
			foreach ( array( 'width', 'height', 'max-width' ) as $property ) {
				$name = 'image_' . str_replace( '-', '_', $property );
				if ( isset( $changed[ $name ] ) ) {
					$view['_sow_dimensions'][ $property ] = Css::length( $changed[ $name ] );
				}
			}
		}
		foreach ( $paths as $name => $path ) {
			if ( isset( $changed[ 'has_' . $name ] ) && ! Values::yes( $changed[ 'has_' . $name ] ) ) {
				$changed[ $name ] = '';
			}
			if ( isset( $changed[ $name ] ) ) {
				_wp_array_set( $view, explode( '.', $path ), $changed[ $name ] );
			}
		}
		if ( $slug === 'video' && isset( $changed['hide_controls'] ) ) {
			$view['_sow_video']['hide_controls'] = Values::yes( $changed['hide_controls'] );
		}
		return $view;
	}
}
