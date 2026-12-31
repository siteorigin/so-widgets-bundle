<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate public style fields without changing the widget's persisted schema. */
final class TypeStyle {
	private static function parts( string $prefix, string $fieldset, string $keys ): array {
		$fields = array();
		foreach ( explode( ' ', $keys ) as $key ) {
			$fields[ $prefix . $key ] = $fieldset . '.' . $key;
		}
		return $fields;
	}

	public static function paths( string $slug ): array {
		switch ( $slug ) {
			case 'simple-masonry':
				return self::parts( 'preloader_', 'preloader', 'enabled height color' )
					+ self::parts( 'title_', 'title', 'alignment font font_size color padding' );
			case 'blog':
				return BlogStyle::paths();
			case 'post-carousel':
			case 'anything-carousel':
				return CarouselStyle::paths( $slug );
			case 'slider':
			case 'hero':
			case 'layout-slider':
				return SlideStyle::paths( $slug );
			case 'headline':
				return self::parts( 'headline_', 'headline', 'tag hover_color align mobile_align color font_size line_height margin font' )
					+ self::parts( 'sub_headline_', 'sub_headline', 'align mobile_align hover_color tag color font_size line_height margin font' )
					+ self::parts( 'divider_', 'divider', 'style width thickness align mobile_align color margin' );
			case 'features':
				return self::parts( 'title_', 'fonts.title_options', 'size color font' )
					+ self::parts( 'text_', 'fonts.text_options', 'size color font' )
					+ self::parts( 'more_text_', 'fonts.more_text_options', 'size color font' )
					+ array(
						'title_margin_bottom'    => 'fonts.title_options.margin_bottom',
						'container_size'         => 'container_size',
						'icon_size'              => 'icon_size',
						'title_tag'              => 'fonts.title_options.tag',
						'per_row'                => 'per_row',
						'center_items'           => 'center_items',
						'feature_spacing'        => 'feature_spacing',
						'feature_spacing_mobile' => 'feature_spacing_mobile',
						'use_icon_size'          => 'icon_size_custom',
						'icon_spacing'           => 'icon_spacing',
						'link_feature'           => 'link_feature',
						'more_text_bottom_align' => 'more_text_bottom_align',
					);
			case 'author-box':
				return array( 'container_background' => 'design.container.background_color' )
					+ self::parts( 'container_', 'design.container', 'border_radius border_color border_thickness padding' )
					+ self::parts( 'name_', 'design.name', 'font font_size color color_hover margin_bottom' )
					+ array(
						'name_link'              => 'settings.link_name',
						'avatar_border_radius'   => 'design.avatar.border_radius',
						'avatar_border_position' => 'design.avatar.position',
					)
					+ self::parts( 'bio_', 'design.bio', 'font font_size color link link_hover' )
					+ array(
						'all_font'      => 'design.all.font',
						'all_font_size' => 'design.all.size',
					)
					+ self::parts( 'all_', 'design.all', 'color color_hover spacing' );
			case 'recent-posts':
				return array( 'date' => 'date' )
					+ self::parts( 'list_style_', 'recent_design.list_style', 'icon indent color' )
					+ array( 'list_style_image_max_size' => 'recent_design.list_style.max_size' )
					+ self::parts( 'title_', 'recent_design.title', 'font_size color color_hover' )
					+ self::parts( 'date_', 'recent_design.date', 'font_size color' )
					+ array( 'bottom_margin' => 'recent_design.post.bottom_margin' )
					+ self::parts( 'excerpt_', 'recent_design.excerpt', 'font_size color' )
					+ self::parts( 'read_more_', 'recent_design.read_more', 'font_size color top_margin color_hover' )
					+ array( 'featured_image' => 'recent_settings.featured_image' )
					+ self::parts( 'featured_image_', 'recent_design.featured_image', 'gutter max_width padding placement border_style border_thickness border_color' )
					+ array(
						'title_font'     => 'recent_design.title.font',
						'date_font'      => 'recent_design.date.font',
						'excerpt_font'   => 'recent_design.excerpt.font',
						'read_more_font' => 'recent_design.read_more.font',
					);
			case 'testimonial':
				return array(
					'image_size'                  => 'design.image.image_size',
					'testimonial_size'            => 'settings.per_line',
					'testimonial_padding'         => 'design.padding',
					'testimonial_background'      => 'design.colors.testimonial_background',
					'equalize_testimonial_height' => 'design.equalize_testimonial_height',
					'text_border_radius'          => 'design.border_radius',
					'text_background'             => 'design.colors.text_background',
					'text_color'                  => 'design.colors.text_color',
					'tablet_testimonial_size'     => 'settings.responsive.tablet.per_line',
					'tablet_image_size'           => 'settings.responsive.tablet.image_size',
					'tablet_width'                => 'settings.responsive.tablet.width',
					'mobile_testimonial_size'     => 'settings.responsive.mobile.per_line',
					'mobile_image_size'           => 'settings.responsive.mobile.image_size',
					'mobile_width'                => 'settings.responsive.mobile.width',
					'name_color'                  => 'design.colors.name_color',
					'location_color'              => 'design.colors.location_color',
					'text_alignment'              => 'design.text_alignment',
				);
		}
		return array();
	}

	public static function pixels( $length, string $fallback = '' ): string {
		if ( is_numeric( $length ) && is_finite( (float) $length ) ) {
			return $length . 'px';
		}
		return Css::length( $length ) ?: $fallback;
	}

	/** Older Author Box forms stored the two vertical margins as a pair. */
	public static function spacing( $input ): string {
		$space  = Css::length( $input, 4 );
		$pieces = explode( ' ', $space );
		return count( $pieces ) === 2 ? implode( ' 0 ', $pieces ) : $space;
	}

	public static function font( array &$variables, string $name, $value, bool $weight_first ) {
		if ( ! is_string( $value ) || $value === '' ) {
			return;
		}
		$font               = siteorigin_widget_get_font( $value );
		$variables[ $name ] = $font['family'] ?? 'default';
		if ( isset( $font['weight'] ) ) {
			$parts = array(
				'style'  => $font['style'] ?? '',
				'weight' => $font['weight_raw'] ?? '',
			);
			foreach ( $weight_first ? array_reverse( $parts ) : $parts as $suffix => $part ) {
				$variables[ $name . '_' . $suffix ] = $part;
			}
		}
	}

	/** Image Grid and Simple Masonry expose the same title choices. */
	public static function caption( array $values, string $prefix = '' ): array {
		if ( ! Values::yes( $values[ $prefix . 'display' ] ?? false ) ) {
			return array();
		}
		$vars = array(
			'title_alignment' => $values[ $prefix . 'alignment' ] ?? '',
			'title_font'      => '',
		);
		self::font( $vars, 'title_font', $values[ $prefix . 'font' ] ?? '', true );
		foreach ( array( 'font_size', 'color', 'padding' ) as $key ) {
			$vars[ 'title_' . $key ] = $values[ $prefix . $key ] ?? '';
		}
		return $vars;
	}

	public static function values( $widget, string $slug, array $data ): array {
		$variables = array();
		if ( $slug === 'simple-masonry' ) {
			if ( Values::yes( $data['preloader']['enabled'] ?? false ) ) {
				$variables = array(
					'preloader_enabled' => 'true',
					'preloader_height'  => $data['preloader']['height'] ?? '',
					'preloader_color'   => $data['preloader']['color'] ?? '',
				);
			}
			return $variables + self::caption( (array) ( $data['title'] ?? array() ) );
		}
		if ( $slug === 'headline' || $slug === 'recent-posts' ) {
			$variables['responsive_breakpoint'] = $widget->get_global_settings( 'responsive_breakpoint' ) ?: '780px';
		}
		foreach ( self::paths( $slug ) as $name => $path ) {
			$value = _wp_array_get( $data, explode( '.', $path ), '' );
			if ( substr( $name, -5 ) === '_font' ) {
				self::font( $variables, $name, $value, $slug === 'features' );
				continue;
			}
			if ( $slug === 'recent-posts' && strpos( $name, 'featured_image' ) === 0 && empty( $data['recent_settings']['featured_image'] ) ) {
				continue;
			}
			if ( $slug === 'features' ) {
				if ( empty( $value ) && preg_match( '/^(?:(?:title|text|more_text)_(?:size|color)|title_margin_bottom|icon_spacing)$/D', $name ) ) {
					continue;
				}
				if ( in_array( $name, array( 'feature_spacing', 'feature_spacing_mobile' ), true ) && $value === '' ) {
					$value = '25px';
				}
				if ( in_array( $name, array( 'use_icon_size', 'more_text_bottom_align' ), true ) ) {
					$value = Values::yes( $value ) ? 'true' : 'false';
				}
			}
			if ( $slug === 'testimonial' ) {
				if ( 'text_alignment' === $name && ! Testimonials::alignment( $value ) ) {
					continue;
				}
				if ( ( $name === 'name_color' || $name === 'location_color' ) && $value === '' ) {
					continue;
				}
				if ( substr( $name, -16 ) === 'testimonial_size' ) {
					$value = round( 100 / (int) Values::number( $value, 1, 24, 1 ), 4 ) . '%';
				} elseif ( $name === 'equalize_testimonial_height' ) {
					$value = Values::yes( $value ) ? 'true' : 'false';
				} elseif ( preg_match( '/(?:image_size|_width|_radius|_padding)$/D', $name ) ) {
					$value = self::pixels( $value );
				}
			}
			if ( $name === 'avatar_border_radius' ) {
				$value = empty( $value ) ? '' : self::pixels( $value );
			} elseif ( $name === 'divider_thickness' ) {
				$value = self::pixels( $value, '0px' );
			} elseif ( $name === 'all_spacing' ) {
				$value = self::spacing( $value );
			}
			$variables[ $name ] = $value;
		}
		if ( $slug === 'features' ) {
			if ( isset( $variables['icon_spacing'] ) ) {
				$variables['icon_spacing_custom'] = 'true';
			}
			if ( isset( $variables['title_margin_bottom'] ) || isset( $variables['icon_spacing'] ) ) {
				$variables['spacing_rules'] = '2';
			}
			$variables['responsive_breakpoint'] = $widget->get_global_settings( 'responsive_breakpoint' ) ?: '780px';
		} elseif ( $slug === 'recent-posts' && ( $variables['list_style_icon'] ?? '' ) === 'image' ) {
			$marker = $data['recent_design']['list_style'];
			$url    = Media::source( $marker['image'] ?? '', $marker['image_fallback'] ?? '' );
			if ( $url && ! preg_match( '/[(){}<>\\\\\'";]/', $url ) ) {
				$variables['list_style_image'] = 'url( "' . $url . '")';
			}
		}
		return $variables;
	}

	/** Convert only filtered values back to the native presentation fields. */
	public static function changes( string $slug, array $paths, array $original, array $changed ): array {
		foreach ( $paths as $key => $path ) {
			$prefix = substr( $key, -12 ) === '_font_family' ? substr( $key, 0, -7 ) : $key;
			if ( substr( $prefix, -5 ) !== '_font' || ! ( isset( $changed[ $key ] ) || isset( $changed[ $prefix . '_weight' ] ) || isset( $changed[ $prefix . '_style' ] ) ) ) {
				continue;
			}
			$values  = $changed + $original;
			$family  = Values::text( $values[ $key ] ?? '' );
			$weight  = Values::text( $values[ $prefix . '_weight' ] ?? '' );
			$variant = preg_match( '/^[1-9]00$/D', $weight ) ? $weight : '';
			if ( ( $values[ $prefix . '_style' ] ?? '' ) === 'italic' ) {
				$variant .= 'italic';
			}
			$changed[ $key ] = $variant && strpos( $family, ':' ) === false ? $family . ':' . $variant : $family;
		}
		foreach ( array( 'use_icon_size', 'center_items', 'more_text_bottom_align', 'equalize_testimonial_height', 'vertically_align' ) as $key ) {
			if ( isset( $changed[ $key ] ) ) {
				$changed[ $key ] = Values::yes( $changed[ $key ] );
			}
		}
		if ( $slug === 'testimonial' ) {
			foreach ( array( '', 'tablet_', 'mobile_' ) as $prefix ) {
				$name = $prefix . 'testimonial_size';
				if ( isset( $changed[ $name ] ) && preg_match( '/^(\d+(?:\.\d+)?)%$/D', $changed[ $name ], $matches ) && $matches[1] > 0 ) {
					$changed[ $name ] = (int) Values::number( round( 100 / $matches[1] ), 1, 24, 1 );
				}
			}
		}
		// Theme style filters must not turn individual links or media on or off.
		unset( $changed['date'], $changed['featured_image'], $changed['link_feature'], $changed['name_link'] );
		return $changed;
	}
}
