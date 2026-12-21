<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Restrict user-picked values to CSS tokens appropriate to the property. */
final class Css {
	private static $queued = array();

	public static function color( $input ): string {
		$value = trim( Values::text( $input ) );
		if ( preg_match( '/^(?:#[a-f0-9]{3,4}|#[a-f0-9]{6}|#[a-f0-9]{8}|[a-z]{3,22}|var\(--[a-z0-9_-]+\)|(?:rgb|hsl)a?\([0-9\s.,%\/-]+\))$/iD', $value ) ) {
			return $value === 'default' ? '' : $value;
		}
		return '';
	}

	/**
	 * Adjust HSL lightness while preserving hue, saturation and alpha. In sRGB,
	 * each channel's distance from the midpoint scales with the new chroma.
	 */
	public static function lightness( string $color, $delta ): string {
		$color = self::color( $color );
		if ( ! $color || ! is_numeric( $delta ) ) {
			return '';
		}
		if ( $color[0] !== '#' ) {
			// Resolve theme variables and non-hex colors at paint time.
			$offset = ( $delta < 0 ? '- ' : '+ ' ) . abs( $delta );
			return 'hsl(from ' . $color . ' h s calc(l ' . $offset . '))';
		}
		$hex = substr( $color, 1 );
		if ( strlen( $hex ) <= 4 ) {
			$hex = preg_replace( '/(.)/', '$1$1', $hex );
		}
		$rgb   = array_map( 'hexdec', str_split( substr( $hex, 0, 6 ), 2 ) );
		$light = ( max( $rgb ) + min( $rgb ) ) / 2;
		$next  = max( 0, min( 255, $light + $delta * 255 / 100 ) );
		$range = min( $light, 255 - $light );
		$scale = $range ? min( $next, 255 - $next ) / $range : 0;
		$stop  = '#';
		foreach ( $rgb as $channel ) {
			$stop .= sprintf( '%02x', round( $next + ( $channel - $light ) * $scale ) );
		}
		return $stop . substr( $hex, 6 );
	}

	public static function length( $input, int $count = 1 ): string {
		$tokens = preg_split( '/\s+/', trim( Values::text( $input ) ) );
		if ( ! $tokens || count( $tokens ) > $count ) {
			return '';
		}
		foreach ( $tokens as $index => $part ) {
			if ( is_numeric( $part ) && (float) $part !== 0.0 ) {
				$tokens[ $index ] .= 'px';
			}
			if ( ! preg_match( '/^(?:auto|inherit|initial|normal|unset|0|-?(?:\d+|\d*\.\d+)(?:px|em|rem|%|ex|pt|pc|vh|vw|vmin|vmax|cm|mm|in|ch|svh|lvh|dvh|cqw|lh)|var\(--[a-z0-9_-]+\))$/iD', $tokens[ $index ] ) ) {
				return '';
			}
		}
		return implode( ' ', $tokens );
	}

	public static function keyword( $value, array $valid, $fallback = '' ) {
		return Values::choices( $value, $valid, $fallback );
	}

	public static function align( $value, $default = '' ): string {
		return self::keyword( $value, array( 'left', 'right', 'center', 'start', 'end', 'justify', 'inherit' ), $default );
	}

	public static function font( $input ): array {
		$font   = siteorigin_widget_get_font( Values::text( $input ) );
		$family = $font['family'] ?? '';
		if ( $family === 'default' || ! preg_match( '/^[\pL\pN ,.\\-]+$/uD', $family ) ) {
			return array();
		}
		return array(
			'font-family' => $family,
			'font-weight' => $font['weight_raw'] ?? '',
			'font-style'  => $font['style'] ?? '',
		);
	}

	public static function type( array $options ): array {
		return self::font( $options['font'] ?? '' ) + array(
			'color'            => self::color( $options['color'] ?? '' ),
			'font-size'        => self::length( $options['size'] ?? $options['font_size'] ?? '' ),
			'margin-bottom'    => self::length( $options['margin_bottom'] ?? '' ),
			'--sow-link-hover' => self::color( $options['color_hover'] ?? $options['hover_color'] ?? '' ),
		);
	}

	public static function style( array $rules ): string {
		$result = array();
		foreach ( $rules as $property => $value ) {
			if ( ! is_scalar( $value ) || (string) $value === '' || ! preg_match( '/^[a-z-][a-z0-9_-]+$/iD', $property ) ) {
				continue;
			}
			if ( preg_match( '/[;{}<>\\\\]|(?:url|expression)\s*\(/i', (string) $value ) ) {
				continue;
			}
			$result[] = $property . ':' . $value;
		}
		return implode( ';', $result );
	}

	/**
	 * The released bundle enqueued an extension's instance rules before its
	 * registered styles. When selectors tie, the extension's sheet wins.
	 * Add a request-local dependency while WordPress still controls this
	 * queue. An inline footer rule remains available for late sidebars.
	 */
	public static function queue( $content, array $before = array() ) {
		if ( ! is_string( $content ) || $content === '' || strpos( $content, '<' ) !== false ) {
			return;
		}
		if ( $before && ! is_admin() && ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$handle = 'sowb-instance-' . substr( md5( $content ), 0, 16 );
			$placed = wp_style_is( $handle, 'done' );
			foreach ( $before as $name ) {
				$style = wp_styles()->query( $name, 'registered' );
				if ( ! $style || ! wp_style_is( $name, 'enqueued' ) || wp_style_is( $name, 'done' ) ) {
					continue;
				}
				if ( ! wp_style_is( $handle, 'registered' ) ) {
					wp_register_style( $handle, false, array(), null );
					wp_add_inline_style( $handle, $content );
				}
				if ( ! in_array( $handle, $style->deps, true ) ) {
					$style->deps[] = $handle;
				}
				$placed = true;
			}
			if ( $placed ) {
				return;
			}
		}
		self::$queued[ $content ] = true;
	}

	public static function flush() {
		if ( self::$queued ) {
			echo '<style id="sowb-inline">' . implode( "\n", array_keys( self::$queued ) ) . '</style>';
			self::$queued = array();
		}
	}
}
