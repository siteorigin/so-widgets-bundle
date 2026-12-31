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

	/**
	 * Only overrides need instance paint. Carry matching shades on the
	 * column, so the title and details can share their border.
	 */
	public static function column( array $values, string $variant ): array {
		$base       = Css::color( $values[ $variant . 'header_color' ] ?? '' );
		$properties = array( 'color' => Css::color( $values[ $variant . 'header_text_color' ] ?? '' ) );
		$default    = $variant ? '#707d8d' : '#65707f';
		if ( PriceContrast::dark( $properties['color'], $base ?: $default ) ) {
			$properties['--sow-pt-head-shadow'] = 'none';
		}
		if ( '' !== $base && strtolower( $base ) !== $default ) {
			$properties += array(
				'--sow-pt-head'      => $base,
				'--sow-pt-head-stop' => Css::lightness( $base, -10 ),
				'--sow-pt-edge'      => Css::lightness( $base, -20 ),
				'--sow-pt-rate'      => Css::lightness( $base, 5 ),
				'--sow-pt-rate-stop' => Css::lightness( $base, 1 ),
				'--sow-pt-rate-edge' => Css::lightness( $base, -2 ),
			);
		}
		return $properties;
	}

	/** Preserve em and percentage sizes relative to the column's font. */
	public static function title( array $font ): array {
		if ( preg_match( '/[0-9](em|%)$/iD', $font['font-size'] ?? '' ) ) {
			$font['font-size'] = 'calc(' . $font['font-size'] . ' / 1.1)';
		}
		return $font;
	}

	public static function features( array $values, bool $classic ): array {
		$paint = array( '--sow-feature-text' => Css::color( $values['feature_text_color'] ?? '' ) );
		$font  = self::type( $values, 'features' );
		if ( ! $classic ) {
			return $font + $paint;
		}
		// Set type on feature paragraphs without resizing the icons.
		foreach ( $font as $name => $value ) {
			$paint[ '--sow-pt-feature-' . $name ] = $value;
		}
		if ( preg_match( '/[0-9](em|%)$/iD', $font['font-size'] ?? '' ) ) {
			$paint['--sow-pt-factor'] = '0.925';
		}
		return $paint;
	}

	private static function action( array $values, string $variant, bool $classic ): array {
		$base  = Css::color( $values[ $variant . 'button_background_color' ] ?? '' );
		$color = Css::color( $values[ $variant . 'button_text_color' ] ?? '' );
		$paint = self::type( $values, 'button' );
		if ( ! $classic ) {
			return $paint + array(
				'background-color' => $base,
				'color'            => $color,
			);
		}
		$default = $variant ? '#2e9fcf' : '#41a9d5';
		if ( PriceContrast::dark( $color, $base ?: $default ) ) {
			$paint['--sow-pt-button-shadow'] = 'none';
		}
		if ( '' === $base || strtolower( $base ) === $default ) {
			return $paint + array( 'color' => $color );
		}
		return $paint + array(
			'--sow-pt-background-color' => $base,
			'color'                     => $color,
			'--sow-pt-stop'             => Css::lightness( $base, -10 ),
			'--sow-pt-button-edge'      => Css::lightness( $base, -20 ),
			'--sow-pt-hover'            => Css::lightness( $base, 3 ),
			'--sow-pt-hover-stop'       => Css::lightness( $base, -7 ),
			'--sow-pt-hover-edge'       => Css::lightness( $base, -17 ),
		);
	}

	public static function attributes( bool $new_window ): array {
		$attrs = array( 'class' => 'ow-pt-link' );
		if ( $new_window ) {
			$attrs['target'] = '_blank';
			$attrs['rel']    = 'noopener noreferrer';
		}
		return $attrs;
	}

	public static function button( array $values, array $column, bool $new_window, string $variant, array $template = array() ): string {
		$attrs          = isset( $template['button_attrs'] ) ? (array) $template['button_attrs'] : self::attributes( $new_window );
		$attrs          = ButtonStyles::link( (array) apply_filters( 'siteorigin_widgets_price_table_button_attributes', $attrs, $column ) );
		$classic        = Context::legacy();
		$attrs['style'] = self::action( $values, $variant, $classic );
		$label          = esc_html( $column['button'] );
		if ( '' === Html::url( $column['url'] ) ) {
			unset( $attrs['rel'], $attrs['target'] );
			$body = Html::tag( 'span', $attrs, $label );
		} else {
			$body = Html::link( $column['url'], $label, false, $attrs );
		}
		$base  = Css::color( $values['button_container_color'] ?? '' );
		$paint = array();
		if ( ! $classic ) {
			$paint['background-color'] = $base;
		} elseif ( '' !== $base && '#e8e8e8' !== strtolower( $base ) ) {
			$paint = array(
				'--sow-pt-strip'      => $base,
				'--sow-pt-strip-stop' => Css::lightness( $base, -5.5 ),
			);
		}
		return Html::wrap( 'ow-pt-button', $body, $paint );
	}
}
