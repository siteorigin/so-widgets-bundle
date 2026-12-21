<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * The public style map also identifies historic pagination links. Keep the
 * same units and field order even though the new renderer uses CSS Grid.
 */
final class BlogStyle {
	/**
	 * In 1.x a native block passed through the field sanitizer before being
	 * rendered. Unset inputs became empty instead of inheriting new controls.
	 * Restrict that convention to the original schema, leaving extension
	 * options, explicit values and the saved post untouched.
	 */
	public static function block( array $instance ): array {
		$instance['settings'] = Values::data( $instance['settings'] ?? array() ) + array_fill_keys(
			array( 'columns', 'featured_image', 'featured_image_empty', 'content', 'excerpt_length', 'date', 'author', 'categories', 'comment_count' ),
			''
		);
		$instance['design']   = Values::data( $instance['design'] ?? array() );
		foreach ( Catalog::schema( 'blog' )['design']['fields'] as $area => $group ) {
			$values = Values::data( $instance['design'][ $area ] ?? array() );
			foreach ( $group['fields'] as $name => $control ) {
				$value = $values[ $name ] ?? '';
				// The block editor also accepted numeric presets without units.
				if ( 'measurement' === $control['type'] && is_numeric( $value ) ) {
					$unit  = Values::text( $values[ $name . '_unit' ] ?? '' ) ?: 'px';
					$value = Css::length( $value . $unit );
				}
				$values[ $name ] = $value;
			}
			$instance['design'][ $area ] = $values;
		}
		return $instance;
	}

	/**
	 * A direct call could contain a raw preset rather than a saved form.
	 * Positive CSS lengths without a unit were ignored by the browser.
	 * Keep the resulting theme size while new, saved measurements use units.
	 */
	public static function direct( array $instance ): array {
		$design = Values::data( $instance['design'] ?? array() );
		if ( ! $design ) {
			return $instance;
		}
		$groups = Catalog::schema( 'blog' )['design']['fields'];
		foreach ( $design as $area => $values ) {
			if ( ! isset( $groups[ $area ] ) ) {
				continue;
			}
			$design[ $area ] = Values::data( $values );
			foreach ( $design[ $area ] as $name => $value ) {
				if ( is_numeric( $value ) && (float) $value !== 0.0 && ( $groups[ $area ]['fields'][ $name ]['type'] ?? '' ) === 'measurement' ) {
					$unit                     = Values::text( $design[ $area ][ $name . '_unit' ] ?? '' );
					$design[ $area ][ $name ] = $unit ? Css::length( $value . $unit ) : '';
				}
			}
		}
		$instance['design'] = $design;
		return $instance;
	}

	private static function font( array $source, string $prefix, string $name = 'font' ): array {
		if ( empty( $source[ $name ] ) ) {
			return array();
		}
		$font   = siteorigin_widget_get_font( $source[ $name ] );
		$values = array( $prefix . '_font' => $font['family'] ?? '' );
		if ( isset( $font['weight'] ) ) {
			$values[ $prefix . '_font_style' ]  = $font['style'] ?? '';
			$values[ $prefix . '_font_weight' ] = $font['weight_raw'] ?? '';
		}
		return $values;
	}

	private static function group( array $source, string $prefix, array $names ): array {
		$output = array();
		foreach ( $names as $key => $name ) {
			if ( 'font' === $name || '_font' === substr( $name, -5 ) ) {
				$family  = 'font' === $name ? $prefix : $prefix . '_' . substr( $name, 0, -5 );
				$output += self::font( $source, $family, $name );
				continue;
			}
			$value = ! empty( $source[ $name ] ) && is_scalar( $source[ $name ] ) ? $source[ $name ] : '';
			// The original numeric radius gained a px suffix before the pagination
			// hash was calculated. Preserve that signature here. Rendering reads
			// the separate, validated setting so a unit is never appended twice.
			if ( 'pagination' === $prefix && 'border_radius' === $name && '' !== $value ) {
				$value .= 'px';
			}
			if ( $name === 'text_transform' ) {
				$value = Values::yes( $source[ $name ] ?? false ) ? 'uppercase' : '';
			}
			if ( 'overlay_post_category' === $prefix && '' === $value ) {
				if ( 'background' === $name ) {
					$value = 'rgba(0,0,0,0.80)';
				} elseif ( 'background_hover' === $name ) {
					$value = 'rgba(0,0,0,0.75)';
				}
			}
			$target                            = is_string( $key ) ? $key : $name;
			$output[ $prefix . '_' . $target ] = $value;
			if ( $name === 'link_margin' ) {
				$output['pagination_link_margin_offset'] = $value !== '' ? '-' . $value : '';
			}
		}
		return $output;
	}

	/** Keep the order used by previously shared pagination URLs. */
	private static function groups( string $layout ): array {
		$type   = array( 'font', 'font_size', 'color', 'color_hover' );
		$groups = array();
		if ( 'portfolio' !== $layout ) {
			$groups['post']  = array(
				'border_color' => 'border',
				'background',
			);
			$groups['title'] = $type;
			$groups['meta']  = $type;
			if ( 'offset' === $layout || '' === $layout ) {
				$groups['offset_post_meta'] = array( 'font', 'font_size', 'color', 'link_color', 'link_color_hover', 'link_font_size' );
			}
			$groups['content'] = array(
				'font',
				'font_size',
				'color',
				'link'       => 'link_color',
				'link_hover' => 'link_color_hover',
			);
		}
		$groups['pagination'] = array( 'top_margin', 'link_margin', 'border_color', 'border_color_hover', 'background', 'background_hover', 'border_radius', 'font', 'font_size', 'link_color', 'link_color_hover', 'dots_color', 'width', 'height' );
		if ( 'masonry' === $layout || '' === $layout ) {
			$groups['overlay_post_category'] = array_merge( $type, array( 'background', 'background_hover' ) );
		}
		if ( 'portfolio' === $layout || '' === $layout ) {
			$groups['filter_categories'] = array_merge( $type, array( 'text_transform', 'selected_border_color', 'selected_border_thickness' ) );
			$groups['featured_image']    = array(
				'border_color',
				'hover_overlay_color',
				'post_title_font',
				'post_title_font_size',
				'post_title_color',
				'divider_border_color',
				'divider_border_thickness',
				'divider_border_margin',
				'post_meta_font',
				'post_meta_font_size',
				'post_meta_color',
			);
		}
		return $groups;
	}

	/** Project presentation values only. Metadata visibility and queries stay intact. */
	public static function paths(): array {
		$paths = array(
			'columns'                       => '_sow_columns',
			'column_spacing'                => '_sow_space',
			'column_width'                  => '_sow_track',
			'image_size'                    => 'settings._sow_image_size',
			'pagination_link_margin_offset' => 'design.pagination.link_margin_offset',
		);
		foreach ( self::groups( '' ) as $group => $fields ) {
			foreach ( $fields as $alias => $field ) {
				$name                          = is_string( $alias ) ? $alias : $field;
				$paths[ $group . '_' . $name ] = 'design.' . $group . '.' . $field;
			}
		}
		return $paths;
	}

	public static function grid( array $data ): array {
		$layout = $data['template'];
		if ( ! in_array( $layout, array( 'grid', 'masonry', 'portfolio' ), true ) ) {
			return array( '--sow-cols' => 1 );
		}
		$default = Context::legacy() ? 1 : 3;
		$columns = (int) Values::number( $data['_sow_columns'] ?? $data['settings']['columns'] ?? $default, 1, 12, $default );
		$grid    = array( '--sow-cols' => $columns );
		$space   = Css::length( $data['_sow_space'] ?? '' );
		if ( '' !== $space ) {
			$grid['--sow-grid-space'] = $space;
		} elseif ( 'grid' === $layout && Context::legacy() ) {
			$grid['--sow-grid-space'] = $columns > 2 ? ( $columns / 2 ) . '%' : '3.5%';
		}
		$track = Css::length( $data['_sow_track'] ?? '' );
		if ( Context::legacy() && in_array( $layout, array( 'masonry', 'portfolio' ), true ) ) {
			$default_width            = 'masonry' === $layout ? 100 / $columns - $columns / 2 : round( 98.83 / $columns, 2 );
			$grid['--sow-blog-track'] = $track ?: $default_width . '%';
		} elseif ( $track && 'portfolio' === $layout ) {
			$grid['--sow-blog-track'] = $track;
		} elseif ( $track && 'masonry' === $layout ) {
			// CSS multi-column widths accept lengths but not percentages.
			if ( preg_match( '/^(\d+(?:\.\d+)?)%$/D', $track, $width ) && (float) $width[1] > 0 ) {
				$grid['--sow-cols'] = max( 1, min( 12, floor( 100 / (float) $width[1] ) ) );
			} else {
				$grid['column-width'] = $track;
			}
		}
		return $grid;
	}

	public static function values( array $data, string $breakpoint ): array {
		$layout   = Values::text( $data['template'] ?? '' ) ?: 'standard';
		$settings = (array) ( $data['settings'] ?? array() );
		$design   = (array) ( $data['design'] ?? array() );
		$columns  = max( 1, min( 12, (int) ( $settings['columns'] ?? 1 ) ) );
		$map      = array(
			'responsive_breakpoint' => $breakpoint,
			'categories'            => ! empty( $settings['categories'] ),
			'author'                => ! empty( $settings['author'] ),
			'columns'               => $columns,
		);
		if ( $layout === 'masonry' ) {
			$map['column_width'] = ( 100 / $columns - $columns / 2 ) . '%';
		} elseif ( $layout === 'grid' && $columns > 2 ) {
			$map['column_spacing'] = ( $columns / 2 ) . '%';
		} elseif ( $layout === 'portfolio' ) {
			// An additional WordPress crop contributed its registered width,
			// while a built-in media size contributed its name. A custom pair
			// has no 1.x signature and is handled separately by ImageSize.
			$image = $settings['featured_image_size'] ?? '';
			if ( ! empty( $image ) && is_scalar( $image ) ) {
				$registered        = wp_get_additional_image_sizes();
				$map['image_size'] = isset( $registered[ $image ]['width'] ) ? absint( $registered[ $image ]['width'] ) . 'px' : $image;
			}
			$map['column_width'] = round( 98.83 / $columns, 2 ) . '%';
		}
		foreach ( self::groups( $layout ) as $group => $names ) {
			$map += self::group( (array) ( $design[ $group ] ?? array() ), $group, $names );
		}
		return $map;
	}
}
