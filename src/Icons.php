<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Icons {
	private static $families = array();

	public static function names(): array {
		return array(
			'fontawesome'   => 'Font Awesome',
			'materialicons' => 'Material Icons',
			'genericons'    => 'Genericons',
			'elegantline'   => 'Elegant Line',
			'typicons'      => 'Typicons',
			'icomoon'       => 'IcoMoon',
			'ionicons'      => 'Ionicons',
		);
	}

	private static function definition( string $name ): array {
		if ( ! isset( self::names()[ $name ] ) ) {
			return array();
		}
		if ( ! isset( self::$families[ $name ] ) ) {
			$font   = SOW_BUNDLE_DIR . 'assets/fonts/' . $name . '.json';
			$table  = json_decode( file_get_contents( $font ), true );
			$styles = array();
			foreach ( $table as $key => $item ) {
				if ( is_array( $item ) ) {
					$table[ $key ] = array(
						'unicode' => $item[0],
						'styles'  => $item[1],
					);
					foreach ( $item[1] as $style ) {
						$styles[ $style ] = array(
							'sow-fab' => 'Brands',
							'sow-fas' => 'Solid',
							'sow-far' => 'Regular',
						)[ $style ] ?? ucfirst( str_replace( 'sowm-', '', $style ) );
					}
				}
			}
			self::$families[ $name ] = array(
				'name'      => self::names()[ $name ],
				'icons'     => apply_filters( 'siteorigin_widgets_icons_' . $name, $table ),
				'styles'    => apply_filters( 'siteorigin_widgets_icon_styles_' . $name, $styles ),
				'style_uri' => siteorigin_widgets_url( 'assets/front.css' ),
			);
		}
		return self::$families[ $name ];
	}

	public static function register( $families ) {
		foreach ( self::names() as $name => $label ) {
			$families[ $name ] = self::definition( $name );
		}
		return $families;
	}

	public static function render( string $id, array $rules = array(), string $title = '' ): string {
		if ( ! strpos( $id, '-' ) ) {
			return '';
		}
		list( $name, $glyph ) = explode( '-', $id, 2 );
		$font                 = self::definition( $name );
		if ( ! $font ) {
			$font = apply_filters( 'siteorigin_widgets_icon_families', array() )[ $name ] ?? array();
			if ( ! $font ) {
				return '';
			}
		}
		$style = '';
		foreach ( array_keys( $font['styles'] ?? array() ) as $variant ) {
			if ( strpos( $glyph, $variant . '-' ) === 0 ) {
				$style = $variant;
				$glyph = substr( $glyph, strlen( $style ) + 1 );
				break;
			}
		}
		$value = $font['icons'][ $glyph ] ?? null;
		if ( is_array( $value ) ) {
			if ( ! in_array( $style, $value['styles'] ?? array(), true ) ) {
				$style = $value['styles'][0] ?? '';
			}
			$value = $value['unicode'] ?? '';
		}
		if ( ! is_string( $value ) || $value === '' ) {
			return '';
		}
		if ( isset( self::names()[ $name ] ) ) {
			wp_enqueue_style( 'sowb-front' );
		} elseif ( ! empty( $font['style_uri'] ) ) {
			wp_enqueue_style( 'siteorigin-widget-icon-font-' . sanitize_key( $name ), $font['style_uri'] );
		}
		$css = array();
		foreach ( $rules as $rule => $val ) {
			if ( is_int( $rule ) && is_string( $val ) && strpos( $val, ':' ) !== false ) {
				list( $rule, $val ) = explode( ':', $val, 2 );
			}
			if ( is_string( $rule ) ) {
				$css[ trim( $rule ) ] = trim( Values::text( $val ) );
			}
		}
		$symbol = preg_match( '/^&#x[a-f0-9]+;?$/iD', $value ) ? html_entity_decode( rtrim( $value, ';' ) . ';', ENT_QUOTES, 'UTF-8' ) : $value;
		return Html::tag(
			'span',
			array(
				'class'         => array( 'sow-icon-' . $name, $style ),
				'style'         => $css,
				'data-sow-icon' => $symbol,
				'title'         => $title,
				'aria-hidden'   => 'true',
			),
			''
		);
	}
}
