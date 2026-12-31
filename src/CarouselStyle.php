<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Project the different public style names for Post and Anything Carousel. */
final class CarouselStyle {
	/** Early blocks omitted unchecked settings. Ordinary widget forms filled them on output. */
	public static function classic( string $slug, array $data, bool $block ): array {
		if ( 'post-carousel' === $slug && 'base' !== \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data ) ) {
			return $data;
		}
		if ( $block ) {
			$data['carousel_settings']  = Values::data( $data['carousel_settings'] ?? array() ) + array(
				'arrows' => false,
				'loop'   => false,
				'dots'   => false,
			);
			$data['_sow_inherit_title'] = empty( $data['design']['item_title']['tag'] );
		}
		// Layout blocks could store a blank title selector for every item.
		// The base template still used h3, but no matching style was emitted.
		if ( 'post-carousel' === $slug && '' === ( $data['design']['item_title']['tag'] ?? null ) ) {
			$data['_sow_inherit_title'] = true;
		}
		if ( 'anything-carousel' === $slug ) {
			$view  = Values::data( $data['design'] ?? array() );
			$title = Values::data( $view['item_title'] ?? array() );
			$item  = Values::data( $view['item'] ?? array() );
			// Gutenberg treated a margin of four bare zeroes as an empty
			// measurement. The ordinary form kept those as a deliberate zero.
			$margin = Css::length( $item['margin'] ?? '', 4 );
			if ( ! $margin || ( $block && '0 0 0 0' === $margin ) ) {
				$item['margin'] = '0 12px 64px 12px';
			}
			if ( ! empty( $data['_sow_inherit_title'] ) ) {
				$title['bottom_margin'] = '';
			}
			// In Classic, normal item text inherits the surrounding size.
			// Keep the original option available to style filters and Modern.
			$data['_sow_item_size'] = $item['size'] ?? '';
			$view['item_title']     = $title;
			$view['item']           = $item;
			$data['design']         = $view;
		}
		return $data;
	}

	/** Physical margins are subtracted from each slide's assigned width. */
	public static function sides( string $margin ): array {
		$parts    = explode( ' ', $margin ?: '0 12px 64px' );
		$right    = $parts[1] ?? $parts[0];
		$left     = $parts[3] ?? $right;
		$quantity = static function ( $value ) {
			return in_array( $value, array( 'auto', 'normal', 'initial', 'inherit', 'unset', '0' ), true ) ? '0px' : $value;
		};
		return array(
			'--sow-item-left'  => $quantity( $left ),
			'--sow-item-right' => $quantity( $right ),
		);
	}

	/**
	 * The former navigation stylesheet used site settings. A carousel's own
	 * breakpoints described movement and slide counts in the player instead.
	 * Keep the order identical to the mobile, portrait and landscape ranges.
	 */
	public static function limits( $defaults, array $overrides = array() ): array {
		$result = array();
		foreach ( array(
			'mobile'           => 480,
			'tablet_portrait'  => 1025,
			'tablet_landscape' => 1366,
		) as $device => $fallback ) {
			$screen            = _wp_array_get( (array) $defaults, explode( '_', $device ), array() );
			$value             = $overrides[ 'breakpoint_' . $device ] ?? $screen['breakpoint'] ?? $fallback;
			$result[ $device ] = (int) Values::number( preg_replace( '/px$/iD', '', Values::text( $value ) ), 1, 10000, $fallback );
		}
		return $result;
	}

	public static function paths( string $slug ): array {
		$common = array(
			'item_title_tag'       => 'design.item_title.tag',
			'item_title_font_size' => 'design.item_title.size',
			'item_title_color'     => 'design.item_title.color',
			'navigation_arrows'    => 'carousel_settings.arrows',
		);
		foreach ( array( 'desktop', 'tablet_landscape', 'tablet_portrait', 'mobile' ) as $device ) {
			$key                                    = 'responsive.' . str_replace( '_', '.', $device ) . '.';
			$common[ 'navigation_' . $device ]      = $key . 'navigation';
			$common[ 'navigation_dots_' . $device ] = $key . 'navigation_dots';
			if ( 'desktop' !== $device ) {
				$common[ 'breakpoint_' . $device ] = $key . 'breakpoint';
			}
		}
		if ( 'post-carousel' === $slug ) {
			return $common + array(
				'title_font'                      => 'design.item_title.font',
				'thumbnail_width'                 => '_sow_thumbnail.width',
				'thumbnail_height'                => '_sow_thumbnail.height',
				'thumbnail_hover_width'           => '_sow_thumbnail.hover_width',
				'thumbnail_hover_height'          => '_sow_thumbnail.hover_height',
				'thumbnail_overlay_hover_color'   => 'design.thumbnail.thumbnail_overlay_hover_color',
				'thumbnail_overlay_hover_opacity' => 'design.thumbnail.thumbnail_overlay_hover_opacity',
				'navigation_color'                => 'design.navigation.navigation_color',
				'navigation_color_hover'          => 'design.navigation.navigation_color_hover',
				'navigation_background'           => 'design.navigation.navigation_background',
				'navigation_hover_background'     => 'design.navigation.navigation_hover_background',
			);
		}
		return $common + array(
			'item_title_font'              => 'design.item_title.font',
			'bottom_margin'                => 'design.item_title.bottom_margin',
			'item_font'                    => 'design.item.font',
			'item_size'                    => 'design.item.size',
			'item_color'                   => 'design.item.color',
			'item_margin'                  => 'design.item.margin',
			'navigation_arrow_color'       => 'design.navigation.arrow_color',
			'navigation_arrow_color_hover' => 'design.navigation.arrow_color_hover',
			'navigation_arrow_margin'      => 'design.navigation.arrow_margin',
			'navigation_dots_color'        => 'design.navigation.dots_color',
			'navigation_dots_color_hover'  => 'design.navigation.dots_color_hover',
		);
	}

	public static function values( string $slug, array $instance ): array {
		$vars = array();
		foreach ( self::paths( $slug ) as $name => $path ) {
			// The widget resolves image dimensions and inherited settings separately.
			if ( 0 !== strpos( $path, 'design.' ) || 0 === strpos( $path, 'design.thumbnail.' ) ) {
				continue;
			}
			$value = _wp_array_get( $instance, explode( '.', $path ), '' );
			if ( 'item_title_tag' === $name ) {
				$value = Html::heading( $value, 'post-carousel' === $slug ? 'h3' : 'h4' );
			}
			if ( '_font' === substr( $name, -5 ) ) {
				if ( 'anything-carousel' === $slug ) {
					$vars[ $name ] = '';
				}
				TypeStyle::font( $vars, $name, $value, false );
			} else {
				$vars[ $name ] = $value;
			}
		}
		return $vars;
	}

	/** Convert PHP style choices back into numeric breakpoints and booleans. */
	public static function changes( array $changed ): array {
		foreach ( $changed as $name => $value ) {
			if ( 0 === strpos( $name, 'breakpoint_' ) ) {
				$width = self::pixels( $value, 0 );
				if ( $width > 0 ) {
					$changed[ $name ] = (int) $width;
				} else {
					unset( $changed[ $name ] );
				}
			} elseif ( preg_match( '/^navigation_(?:arrows|(?:dots_)?(?:desktop|tablet_landscape|tablet_portrait|mobile))$/D', $name ) ) {
				$changed[ $name ] = Values::yes( $value );
			}
		}
		return $changed;
	}

	private static function pixels( $value, $fallback ) {
		$length = Css::length( $value );
		if ( ! preg_match( '/^([0-9]+(?:\.[0-9]+)?|\.[0-9]+)px$/D', $length, $match ) ) {
			return $fallback;
		}
		return Values::number( $match[1], 1, 16384, $fallback );
	}

	/**
	 * Base thumbnails reserve 90% of the crop. On hover or keyboard focus
	 * the image grows to its full size without moving the title underneath.
	 */
	public static function thumbnail( array $data ): array {
		list( $width, $height ) = \SiteOrigin_Widget_PostCarousel_Widget::dimensions( $data['image_size'] );
		$values                 = $data['_sow_thumbnail'] ?? array();
		$normal_width           = self::pixels( $values['width'] ?? '', $width * 0.9 );
		$normal_height          = self::pixels( $values['height'] ?? '', $height * 0.9 );
		$large_width            = self::pixels( $values['hover_width'] ?? '', $width );
		$large_height           = self::pixels( $values['hover_height'] ?? '', $height );
		return array(
			'--sow-thumbnail-width'  => $normal_width . 'px',
			'--sow-thumbnail-ratio'  => $normal_width . '/' . $normal_height,
			'--sow-thumbnail-zoom-x' => round( $large_width / $normal_width, 6 ),
			'--sow-thumbnail-zoom-y' => round( $large_height / $normal_height, 6 ),
		);
	}
}
