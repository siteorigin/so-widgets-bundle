<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** The Classic price table compared foreground and fill in whole percent luma. */
final class PriceContrast {
	public static function dark( string $ink, string $fill ): bool {
		// Preserve the theme decision for inherited or variable colors.
		if ( '' === $ink || '' === $fill || '#fff' === $ink || '#ffffff' === $ink ) {
			return false;
		}
		if ( ! class_exists( 'SiteOrigin_Widgets_Color' ) ) {
			require_once SOW_BUNDLE_DIR . 'base/inc/color.php';
		}
		$text = self::luma( strtolower( $ink ) );
		if ( null === $text ) {
			return false;
		}
		$surface = self::luma( strtolower( $fill ) );
		return null !== $surface && $text < $surface;
	}

	private static function luma( string $value ) {
		if ( 'transparent' === $value ) {
			return 0;
		}
		if ( preg_match( '/^[a-z]+$/D', $value ) ) {
			static $keywords;
			if ( null === $keywords ) {
				$keywords = (array) json_decode( file_get_contents( SOW_BUNDLE_DIR . 'assets/css-names.json' ), true );
			}
			$value = $keywords[ $value ] ?? '';
		}
		$opacity = 1;
		if ( preg_match( '/^#(?:[a-f0-9]{3}|[a-f0-9]{6})$/D', $value ) ) {
			$channels = \SiteOrigin_Widgets_Color::hex2rgb( $value );
		} elseif ( preg_match( '/^(rgb|hsl)a?\(([^()]+)\)$/D', $value, $match ) ) {
			$parts = preg_split( '/[\s,\/]+/', trim( $match[2] ) );
			if ( 3 !== count( $parts ) && 4 !== count( $parts ) ) {
				return null;
			}
			foreach ( $parts as $part ) {
				if ( ! preg_match( '/^-?(?:\d{1,6}(?:\.\d*)?|\.\d+)%?$/D', $part ) ) {
					return null;
				}
			}
			if ( isset( $parts[3] ) ) {
				$opacity = self::unit( array_pop( $parts ), 1 );
			}
			if ( 'rgb' === $match[1] ) {
				$channels = array_map(
					static function ( $part ) {
						return 255 * self::unit( $part, 255 );
					},
					$parts
				);
			} else {
				$h        = ( fmod( (float) $parts[0], 360 ) + 360 ) / 360;
				$s        = self::unit( $parts[1], 100 );
				$l        = self::unit( $parts[2], 100 );
				$v        = $l + $s * min( $l, 1 - $l );
				$channels = \SiteOrigin_Widgets_Color::hsv2rgb( array( $h - floor( $h ), $v ? 2 * ( 1 - $l / $v ) : 0, $v ) );
			}
		} else {
			return null;
		}
		// CIE Y is the linear-light luminance on the API's 0..100 scale.
		return round( \SiteOrigin_Widgets_Color::rgb2xyz( $channels )[1] * $opacity );
	}

	private static function unit( string $channel, int $limit ): float {
		$range = '%' === substr( $channel, -1 ) ? 100 : $limit;
		return min( 1, max( 0, (float) $channel / $range ) );
	}
}
