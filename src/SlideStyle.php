<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Shared layout adapters and published style names for the three slide widgets. */
final class SlideStyle {
	const DESKTOP = array( 'height', 'padding', 'extra_top_padding', 'padding_sides', 'width' );

	/**
	 * Before the layout section was added, desktop sizes and the optional
	 * phone height lived in design. A saved layout supersedes that entire set.
	 */
	public static function upgrade( string $kind, array $data ): array {
		if ( ! in_array( $kind, array( 'hero', 'layout-slider' ), true ) ) {
			return $data;
		}
		$layout = Values::data( $data['layout'] ?? array() );
		$design = Values::data( $data['design'] ?? array() );
		if ( ! $layout && $design ) {
			foreach ( self::DESKTOP as $name ) {
				foreach ( array( $name, $name . '_unit' ) as $key ) {
					if ( isset( $design[ $key ] ) && is_scalar( $design[ $key ] ) && $design[ $key ] !== '' ) {
						$layout['desktop'][ $key ] = $design[ $key ];
					}
				}
			}
			foreach ( array( 'height_responsive', 'height_responsive_unit' ) as $key ) {
				if ( isset( $design[ $key ] ) && is_scalar( $design[ $key ] ) && $design[ $key ] !== '' ) {
					$layout['mobile'][ $key ] = $design[ $key ];
				}
			}
			if ( isset( $design['vertically_align'] ) ) {
				$layout['vertically_align'] = Values::yes( $design['vertically_align'] );
			}
		}
		foreach ( array( 'desktop', 'mobile' ) as $device ) {
			$values = Values::data( $layout[ $device ] ?? array() );
			if ( ! isset( $values['padding_extra_top'] ) && isset( $values['extra_top_padding'] ) && $values['extra_top_padding'] !== '' ) {
				$values['padding_extra_top'] = $values['extra_top_padding'];
				$unit                        = $values['extra_top_padding_unit'] ?? $values['padding_unit'] ?? '';
				if ( $unit !== '' ) {
					$values['padding_extra_top_unit'] = $unit;
				}
			}
			foreach ( array( 'height', 'height_responsive', 'padding', 'padding_extra_top', 'padding_sides', 'width' ) as $key ) {
				if ( is_numeric( $values[ $key ] ?? '' ) && ! empty( $values[ $key . '_unit' ] ) ) {
					$pair = Css::length( $values[ $key ] . Values::text( $values[ $key . '_unit' ] ) );
					if ( $pair !== '' ) {
						$values[ $key ] = $pair;
					}
				}
			}
			if ( $values ) {
				$layout[ $device ] = $values;
			}
		}
		if ( $layout ) {
			$data['layout'] = $layout;
		}
		return $data;
	}

	/**
	 * Native 1.x blocks filled blank controls differently from direct widget
	 * calls. Keep those defaults on the render copy only.
	 */
	public static function classic( string $kind, array $data, bool $block ): array {
		if ( 'slider' === $kind ) {
			// A plain Slider has its own height controls in the design group.
			unset( $data['layout'] );
			return $data;
		}
		$layout  = Values::data( $data['layout'] ?? array() );
		$desktop = Values::data( $layout['desktop'] ?? array() );
		$mobile  = Values::data( $layout['mobile'] ?? array() );
		if ( ( $block && ! isset( $desktop['padding_sides'] ) ) || ( $desktop['padding_sides'] ?? null ) === '' ) {
			$desktop['padding_sides'] = '10px';
		}
		if ( ( $desktop['padding'] ?? null ) === '' ) {
			$desktop['padding'] = '50px';
		}
		if ( ( $desktop['width'] ?? null ) === '' ) {
			$desktop['width'] = '1280px';
		}
		if ( 'layout-slider' === $kind ) {
			foreach ( array( 'padding', 'padding_extra_top' ) as $name ) {
				if ( ! isset( $mobile[ $name ] ) || $mobile[ $name ] === '' ) {
					$mobile[ $name ] = '0px';
				}
			}
		}
		$layout['desktop'] = $desktop;
		$layout['mobile']  = $mobile;
		$data['layout']    = $layout;
		if ( $block ) {
			foreach ( Values::data( $data['frames'] ?? array() ) as $index => $frame ) {
				if ( is_array( $frame ) ) {
					$data['frames'][ $index ]['background'] = Values::data( $frame['background'] ?? array() ) + array( 'color' => '' );
				}
			}
			if ( 'hero' === $kind ) {
				$data['design'] = Values::data( $data['design'] ?? array() ) + array(
					'heading_shadow' => 0,
					'text_shadow'    => 0,
					'fittext'        => false,
				);
			}
		}
		return $data;
	}

	public static function paths( string $kind ): array {
		$paths = array(
			'nav_color_hex'   => 'controls.nav_color_hex',
			'nav_size'        => 'controls.nav_size',
			'nav_align'       => 'controls.nav_align',
			'unmute_position' => 'controls.unmute_position',
		);
		if ( $kind === 'slider' ) {
			return $paths + array(
				'slide_height'            => 'design.height',
				'slide_height_responsive' => 'design.height_responsive',
			);
		}
		$paths += array(
			'slide_height'            => 'layout.desktop.height',
			'slide_height_responsive' => 'layout.mobile.height_responsive',
			'slide_width'             => 'layout.desktop.width',
			'vertically_align'        => 'layout.vertically_align',
		);
		foreach ( array( 'padding', 'padding_extra_top', 'padding_sides' ) as $field ) {
			$paths[ 'slide_' . $field ]                 = 'layout.desktop.' . $field;
			$paths[ 'slide_' . $field . '_responsive' ] = 'layout.mobile.' . $field;
		}
		if ( $kind === 'layout-slider' ) {
			$paths['slide_padding_top_responsive'] = 'layout.mobile.padding_extra_top';
		}
		foreach ( array( 'heading_size', 'heading_color', 'heading_font', 'heading_shadow', 'text_size', 'text_color', 'text_font', 'text_shadow', 'link_color', 'link_color_hover' ) as $key ) {
			$paths[ $key ] = 'design.' . $key;
		}
		return $paths;
	}

	/** A zero height collapses the frame. Mobile inherits desktop when unset. */
	public static function height( $value ): string {
		$length = Css::length( $value );
		return (float) $length > 0 ? $length : '';
	}

	public static function values( string $kind, array $data, string $size ): array {
		$result = array( 'responsive_breakpoint' => $size );
		foreach ( self::paths( $kind ) as $key => $path ) {
			$source = _wp_array_get( $data, explode( '.', $path ), '' );
			$value  = is_scalar( $source ) ? $source : '';
			if ( $key === 'unmute_position' ) {
				continue;
			}
			if ( $key === 'slide_height' || $key === 'slide_height_responsive' ) {
				$result[ $key ] = $kind === 'slider' ? ( $value ?: false ) : self::height( $value );
				continue;
			}
			if ( $key === 'vertically_align' ) {
				$result[ $key ] = Values::yes( $value ) ? 'true' : 'false';
				continue;
			}
			if ( strpos( $path, 'design.' ) === 0 ) {
				if ( $value === '' && ( $kind === 'layout-slider' || $key === 'text_font' ) ) {
					continue;
				}
				if ( $key === 'heading_font' || $key === 'text_font' ) {
					$result[ $key ] = '';
					TypeStyle::font( $result, $key, $value, true );
					continue;
				}
				if ( $key === 'heading_size' || $key === 'text_size' ) {
					$value = TypeStyle::pixels( $value );
				}
			}
			if ( strpos( $key, 'slide_' ) === 0 ) {
				if ( $kind === 'layout-slider' && $key === 'slide_padding_extra_top_responsive' ) {
					continue;
				}
				if ( $value === '' && ( $key === 'slide_padding_top_responsive' || $key === 'slide_padding_extra_top_responsive' || ( $kind === 'hero' && $key === 'slide_padding_responsive' ) ) ) {
					continue;
				}
				$value = TypeStyle::pixels( $value );
			}
			$result[ $key ] = $value;
		}
		return $result;
	}
}
