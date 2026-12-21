<?php
/**
 * Public color API for themes. RGB channels use 0–255, HSV uses fractions,
 * XYZ uses a 100-unit D65 white point, and Lab components are divided by 100.
 */
defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Color {
	const WHITE = array( 95.047, 100, 108.883 );

	public static function rgb( $input ) {
		if ( is_array( $input ) ) {
			return $input;
		}
		return array_fill( 0, 3, is_float( $input ) ? 255 * $input : $input );
	}

	public static function hex2rgb( $hex ) {
		if ( ! is_string( $hex ) || ! isset( $hex[0] ) || $hex[0] !== '#' ) {
			throw new InvalidArgumentException( 'Supply a hexadecimal color starting with #.' );
		}
		if ( ! preg_match( '/^#([0-9a-f]{3}|[0-9a-f]{6})$/iD', $hex, $match ) ) {
			return array( 0, 0, 0 );
		}
		$value = $match[1];
		if ( strlen( $value ) === 3 ) {
			$value = preg_replace( '/(.)/', '$1$1', $value );
		}
		return array_map( 'hexdec', str_split( $value, 2 ) );
	}

	public static function rgb2hex( $rgb ) {
		$channels = array_values( self::rgb( $rgb ) );
		$hex      = '#';
		for ( $i = 0; $i < 3; ++$i ) {
			$hex .= sprintf( '%02X', (int) self::maxmin( round( (float) ( $channels[ $i ] ?? 0 ) ), 0, 255 ) );
		}
		return $hex;
	}

	public static function float2hex( $float ) {
		$gray = (int) round( 255 * self::maxmin( $float, 0, 1 ) );
		return self::rgb2hex( $gray );
	}

	public static function maxmin( $i, $min, $max ) {
		return min( $max, max( $min, $i ) );
	}

	public static function rgb2hsv( $rgb ) {
		list( $red, $green, $blue ) = self::rgb( $rgb );
		$peak                       = max( $red, $green, $blue );
		$span                       = $peak - min( $red, $green, $blue );
		if ( ! $span ) {
			return array( 0, 0, $peak / 255 );
		}
		if ( $red === $peak ) {
			$hue = ( $green - $blue ) / $span;
		} elseif ( $green === $peak ) {
			$hue = 2 + ( $blue - $red ) / $span;
		} else {
			$hue = 4 + ( $red - $green ) / $span;
		}
		return array( ( $hue < 0 ? $hue + 6 : $hue ) / 6, $peak ? $span / $peak : 0, $peak / 255 );
	}

	public static function hsv2rgb( $hsv ) {
		list( $hue, $saturation, $value ) = $hsv;
		$sector                           = (int) floor( 6 * $hue );
		$position                         = 6 * $hue - $sector;
		$chroma                           = $value * $saturation;
		$base                             = $value - $chroma;
		$rise                             = $base + $position * $chroma;
		$fall                             = $value - $position * $chroma;
		$segments                         = array(
			array( $value, $rise, $base ),
			array( $fall, $value, $base ),
			array( $base, $value, $rise ),
			array( $base, $fall, $value ),
			array( $rise, $base, $value ),
			array( $value, $base, $fall ),
		);
		return array_map(
			static function ( $channel ) {
				return (int) round( 255 * self::maxmin( $channel, 0, 1 ) );
			},
			$segments[ $sector ] ?? $segments[5]
		);
	}

	/** sRGB transfer curve and the rounded coefficients used by saved 1.x themes. */
	public static function rgb2xyz( $rgb ) {
		list( $r, $g, $b ) = array_map(
			static function ( $channel ) {
				$c = $channel / 255;
				return $c > 0.04045 ? pow( ( $c + 0.055 ) / 1.055, 2.4 ) : $c / 12.92;
			},
			self::rgb( $rgb )
		);
		return array(
			41.24 * $r + 35.76 * $g + 18.05 * $b,
			21.26 * $r + 71.52 * $g + 7.22 * $b,
			1.93 * $r + 11.92 * $g + 95.05 * $b,
		);
	}

	public static function xyz2rgb( $xyz ) {
		list( $x, $y, $z ) = $xyz;
		$linear            = array(
			3.2406 * $x - 1.5372 * $y - 0.4986 * $z,
			-0.9689 * $x + 1.8758 * $y + 0.0415 * $z,
			0.0557 * $x - 0.2040 * $y + 1.0570 * $z,
		);
		return array_map(
			static function ( $channel ) {
				$c       = self::maxmin( $channel / 100, 0, 1 );
				$encoded = $c > 0.0031308 ? 1.055 * pow( $c, 1 / 2.4 ) - 0.055 : 12.92 * $c;
				return (int) round( 255 * $encoded );
			},
			$linear
		);
	}

	public static function xyz2lab( $xyz ) {
		$axis = array();
		foreach ( self::WHITE as $index => $reference ) {
			$t      = $xyz[ $index ] / $reference;
			$axis[] = $t > 0.008856 ? pow( $t, 1 / 3 ) : 7.787 * $t + 16 / 116;
		}
		list( $x, $y, $z ) = $axis;
		return array( ( 116 * $y - 16 ) / 100, 5 * ( $x - $y ), 2 * ( $y - $z ) );
	}

	public static function lab2xyz( $lab ) {
		list( $lightness, $a, $b ) = $lab;
		$y                         = ( 100 * $lightness + 16 ) / 116;
		$xyz                       = array();
		foreach ( array(
			1 => $y,
			0 => $y + $a / 5,
			2 => $y - $b / 2,
		) as $index => $axis ) {
			$power         = $axis * $axis * $axis;
			$xyz[ $index ] = self::WHITE[ $index ] * ( $power > 0.008856 ? $power : ( $axis - 16 / 116 ) / 7.787 );
		}
		return $xyz;
	}

	public static function rgb2lab( $rgb ) {
		return self::xyz2lab( self::rgb2xyz( $rgb ) );
	}

	public static function lab2rgb( $lab ) {
		return self::xyz2rgb( self::lab2xyz( $lab ) );
	}

	public static function lab2hsv( $lab ) {
		return self::rgb2hsv( self::lab2rgb( $lab ) );
	}

	public static function hsv2lab( $hsv ) {
		return self::rgb2lab( self::hsv2rgb( $hsv ) );
	}
}

/** Preserve the last space a designer edited, avoiding redundant rounding. */
class SiteOrigin_Widgets_Color_Object extends SiteOrigin_Widgets_Color {
	const CHANNELS      = array(
		'rgb' => array( 'red', 'green', 'blue' ),
		'hsv' => array( 'hue', 'sat', 'val' ),
		'lab' => array( 'lum', 'a', 'b' ),
	);
	private $components = array();
	private $changes    = array();

	public function __construct( $color, $type = 'hex' ) {
		$this->assign( $type, $color );
	}

	private function assign( $type, $value ) {
		if ( $type === 'hex' ) {
			$value = self::hex2rgb( $value );
			$type  = 'rgb';
		} elseif ( $type === 'xyz' ) {
			$value = self::xyz2lab( $value );
			$type  = 'lab';
		} elseif ( $type === 'rgb' ) {
			$value = self::rgb( $value );
		}
		if ( ! isset( self::CHANNELS[ $type ] ) || ! is_array( $value ) || count( $value ) !== 3 ) {
			throw new InvalidArgumentException( 'A color needs three channel values.' );
		}
		$this->components = array( $type => array_values( $value ) );
	}

	public function __get( $name ) {
		if ( $name === 'hex' ) {
			return (string) $this;
		}
		if ( isset( self::CHANNELS[ $name ] ) ) {
			if ( ! isset( $this->components[ $name ] ) ) {
				if ( $name === 'rgb' ) {
					$rgb                     = isset( $this->components['lab'] ) ? self::lab2rgb( $this->components['lab'] ) : self::hsv2rgb( $this->components['hsv'] );
					$this->components['rgb'] = $rgb;
				} else {
					$this->components[ $name ] = $name === 'lab' ? self::rgb2lab( $this->rgb ) : self::rgb2hsv( $this->rgb );
				}
			}
			return $this->components[ $name ];
		}
		foreach ( self::CHANNELS as $space => $channels ) {
			$key = array_search( $name, $channels, true );
			if ( $key !== false ) {
				return $this->{$space}[ $key ];
			}
		}
		return null;
	}

	public function __set( $name, $value ) {
		$this->changes[] = $name;
		if ( isset( self::CHANNELS[ $name ] ) || $name === 'hex' ) {
			$this->assign( $name, $value );
			return;
		}
		foreach ( self::CHANNELS as $space => $channels ) {
			$key = array_search( $name, $channels, true );
			if ( $key !== false ) {
				$next         = $this->$space;
				$next[ $key ] = $value;
				$this->assign( $space, $next );
				return;
			}
		}
	}

	public function get_changed() {
		return $this->changes;
	}

	public function __toString() {
		return self::rgb2hex( $this->rgb );
	}

	public static function distance( $c1, $c2 ) {
		$sum = 0;
		foreach ( $c1->lab as $index => $channel ) {
			$sum += pow( $channel - $c2->lab[ $index ], 2 );
		}
		return sqrt( $sum );
	}
}
