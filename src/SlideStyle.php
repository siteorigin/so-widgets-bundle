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
	public static function classic( string $kind, array $data, bool $block, array $source = array() ): array {
		if ( 'slider' === $kind ) {
			// A plain Slider has its own height controls in the design group.
			unset( $data['layout'] );
			return $data;
		}
		$layout  = Values::data( $data['layout'] ?? array() );
		$desktop = Values::data( $layout['desktop'] ?? array() );
		$mobile  = Values::data( $layout['mobile'] ?? array() );
		if ( 'hero' === $kind && ! $block ) {
			// A direct 1.x render read only the number. Saving the form combined
			// both fields, so an explicit percentage or a filtered value wins.
			$stored = Values::data( $source['layout'] ?? array() );
			$prior  = Values::data( $stored['desktop'] ?? array() );
			$inset  = $prior['padding_sides'] ?? null;
			if ( is_numeric( $inset ) && (float) $inset > 0 &&
				'%' === ( $prior['padding_sides_unit'] ?? '' ) &&
				$inset . '%' === ( $desktop['padding_sides'] ?? '' ) ) {
				$desktop['padding_sides'] = Css::length( $inset . 'px' );
			}
		}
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

	/**
	 * The Slider template exposes a computed link and desktop size on each
	 * frame. A filter can change either before the image tags are created.
	 */
	public static function template( array $data ): array {
		$height = $data['design']['height'] ?? 0;
		$frames = array();
		foreach ( (array) ( $data['frames'] ?? array() ) as $key => $source ) {
			$frame                    = Values::data( $source );
			$frame['custom_height']   = is_scalar( $height ) && $height ? $height : 0;
			$frame['link_attributes'] = Values::yes( $frame['new_window'] ?? false ) ? ButtonStyles::link( array( 'target' => '_blank' ) ) : array();
			$frames[ $key ]           = $frame;
		}
		return array(
			'controls' => (array) ( $data['controls'] ?? array() ),
			'frames'   => $frames,
		);
	}

	/** Distinguish an extension's override from responsive sizes in the shared stylesheet. */
	public static function frames( array $frames, array $data ): array {
		$base = self::height( $data['design']['height'] ?? '' );
		foreach ( $frames as $index => $source ) {
			$frame                      = Values::data( $source );
			$height                     = self::height( $frame['custom_height'] ?? '' );
			$frame['_sow_image_height'] = array_key_exists( 'custom_height', $frame ) && $height !== $base ? ( $height ?: 'auto' ) : '';
			$frames[ $index ]           = $frame;
		}
		return $frames;
	}

	public static function image( array $frame, bool $foreground ): string {
		if ( ! $foreground && ( ! empty( $frame['foreground_image'] ) || ! empty( $frame['foreground_image_fallback'] ) ) ) {
			return '';
		}
		$styles = array();
		$height = Css::length( $frame['_sow_image_height'] ?? self::height( $frame['custom_height'] ?? '' ) );
		if ( $height ) {
			$styles = array(
				'height' => $height,
				'width'  => 'auto',
			);
		}
		// Keep a low-resolution foreground from growing past its original size.
		if ( $foreground && Context::legacy() && self::height( $frame['custom_height'] ?? '' ) ) {
			$attachment = Values::id( $frame['foreground_image'] ?? '' );
			$size       = $attachment ? wp_get_attachment_image_src( $attachment, 'full' ) : false;
			if ( ! empty( $size[2] ) ) {
				$styles['max-height'] = (int) $size[2] . 'px';
			}
		}
		return Css::style( $styles );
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
