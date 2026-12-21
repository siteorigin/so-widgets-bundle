<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Bridge the public pricing variables to the component's inline properties. */
final class PriceStyle {
	/** Convert a chosen button background into the historical Lab lightness offset. */
	private static function foreground( string $background ): string {
		if ( ! preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/iD', $background ) ) {
			return '';
		}
		if ( ! class_exists( 'SiteOrigin_Widgets_Color_Object' ) ) {
			require_once SOW_BUNDLE_DIR . 'base/inc/color.php';
		}
		$swatch       = new \SiteOrigin_Widgets_Color_Object( $background );
		$swatch->lum += $swatch->lum > 0.75 ? -0.5 : 0.8;
		return $swatch->hex;
	}

	public static function values( array $data ): array {
		$design = (array) ( $data['design'] ?? array() );
		$header = (array) ( $design['header'] ?? array() );
		$button = (array) ( $design['button'] ?? array() );
		$map    = array(
			'header_color'                     => Css::color( $header['background_color'] ?? '' ),
			'featured_header_color'            => Css::color( $header['featured_background_color'] ?? '' ),
			'header_text_color'                => Css::color( $header['color'] ?? '' ),
			'featured_header_text_color'       => Css::color( $header['featured_color'] ?? '' ),
			'feature_text_color'               => Css::color( $design['feature']['color'] ?? '' ),
			'button_container_color'           => Css::color( $button['container_color'] ?? '' ),
			'button_background_color'          => Css::color( $button['background_color'] ?? '' ),
			'featured_button_background_color' => Css::color( $button['featured_background_color'] ?? '' ),
		);
		foreach ( array( '', 'featured_' ) as $variant ) {
			$text = self::foreground( $map[ $variant . 'button_background_color' ] );
			if ( $text !== '' ) {
				$map[ $variant . 'button_text_color' ] = $text;
			}
		}
		foreach ( array( 'title', 'subtitle', 'price', 'sale_price', 'original_price', 'period', 'features', 'button' ) as $part ) {
			$config = (array) ( $design['fonts'][ $part ] ?? array() );
			$size   = Css::length( $config['size'] ?? '' );
			if ( $size !== '' ) {
				$map[ $part . '_size' ] = $size;
			}
			$face = Css::font( $config['font'] ?? '' );
			if ( ! empty( $face['font-family'] ) ) {
				$map[ $part . '_font' ]       = $face['font-family'];
				$map[ $part . '_font_style' ] = $face['font-style'] ?: 'normal';
				if ( ! empty( $face['font-weight'] ) ) {
					$map[ $part . '_font_weight' ] = $face['font-weight'];
				}
			}
		}
		return $map;
	}

	public static function type( array $values, string $section ): array {
		return ButtonStyles::font( $values, $section . '_font' ) + array( 'font-size' => Css::length( $values[ $section . '_size' ] ?? '' ) );
	}

	public static function button( array $values, array $column, bool $new_window, string $variant ): string {
		$attrs = array( 'class' => 'ow-pt-link' );
		if ( $new_window ) {
			$attrs['target'] = '_blank';
			$attrs['rel']    = 'noopener noreferrer';
		}
		$attrs          = ButtonStyles::link( (array) apply_filters( 'siteorigin_widgets_price_table_button_attributes', $attrs, $column ) );
		$attrs['style'] = self::type( $values, 'button' ) + array(
			'background-color' => Css::color( $values[ $variant . 'button_background_color' ] ?? '' ),
			'color'            => Css::color( $values[ $variant . 'button_text_color' ] ?? '' ),
		);
		$body           = Html::link( $column['url'], esc_html( $column['button'] ), false, $attrs );
		return Html::wrap( 'ow-pt-button', $body, array( 'background-color' => Css::color( $values['button_container_color'] ?? '' ) ) );
	}
}
