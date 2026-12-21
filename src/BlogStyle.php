<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * The public style map also identifies historic pagination links. Keep the
 * same units and field order even though the new renderer uses CSS Grid.
 */
final class BlogStyle {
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
			if ( $name === 'font' ) {
				$output += self::font( $source, $prefix );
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
			$target                            = is_string( $key ) ? $key : $name;
			$output[ $prefix . '_' . $target ] = $value;
			if ( $name === 'link_margin' ) {
				$output['pagination_link_margin_offset'] = $value !== '' ? '-' . $value : '';
			}
		}
		return $output;
	}

	public static function values( array $data, string $breakpoint ): array {
		$layout   = $data['template'] ?? 'standard';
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
			$map['column_width'] = round( 98.83 / $columns, 2 ) . '%';
		}
		$type = array( 'font', 'font_size', 'color', 'color_hover' );
		if ( $layout !== 'portfolio' ) {
			$map += self::group(
				$design['post'] ?? array(),
				'post',
				array(
					'border_color' => 'border',
					'background',
				)
			);
			foreach ( array( 'title', 'meta' ) as $name ) {
				$map += self::group( $design[ $name ] ?? array(), $name, $type );
			}
			if ( $layout === 'offset' ) {
				$map += self::group( $design['offset_post_meta'] ?? array(), 'offset_post_meta', array( 'font', 'font_size', 'color', 'link_color', 'link_color_hover', 'link_font_size' ) );
			}
			$map += self::group(
				$design['content'] ?? array(),
				'content',
				array(
					'font',
					'font_size',
					'color',
					'link'       => 'link_color',
					'link_hover' => 'link_color_hover',
				)
			);
		}
		$map += self::group(
			$design['pagination'] ?? array(),
			'pagination',
			array( 'top_margin', 'link_margin', 'border_color', 'border_color_hover', 'background', 'background_hover', 'border_radius', 'font', 'font_size', 'link_color', 'link_color_hover', 'dots_color', 'width', 'height' )
		);
		if ( $layout === 'masonry' ) {
			$map += self::group( $design['overlay_post_category'] ?? array(), 'overlay_post_category', array_merge( $type, array( 'background', 'background_hover' ) ) );
		}
		if ( $layout === 'portfolio' ) {
			$map  += self::group( $design['filter_categories'] ?? array(), 'filter_categories', array_merge( $type, array( 'text_transform', 'selected_border_color', 'selected_border_thickness' ) ) );
			$image = $design['featured_image'] ?? array();
			$map  += self::group( $image, 'featured_image', array( 'border_color', 'hover_overlay_color' ) );
			$map  += self::font( $image, 'featured_image_post_title', 'post_title_font' );
			$map  += self::group( $image, 'featured_image', array( 'post_title_font_size', 'post_title_color', 'divider_border_color', 'divider_border_thickness', 'divider_border_margin' ) );
			$map  += self::font( $image, 'featured_image_post_meta', 'post_meta_font' );
			$map  += self::group( $image, 'featured_image', array( 'post_meta_font_size', 'post_meta_color' ) );
		}
		return $map;
	}
}
