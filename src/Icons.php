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

	/** Ship custom glyphs inline, keeping the bundled font tables lazy. */
	public static function editor(): array {
		$names     = array();
		$styles    = array();
		$libraries = array();
		foreach ( \SiteOrigin_Widget_Field_Icon::get_icon_families() as $id => $font ) {
			if ( ! is_string( $id ) || ! preg_match( '/^[a-z0-9_]+$/iD', $id ) || empty( $font['icons'] ) || ! is_array( $font['icons'] ) ) {
				continue;
			}
			$names[ $id ] = wp_strip_all_tags( Values::text( $font['name'] ?? $id ) );
			foreach ( (array) ( $font['styles'] ?? array() ) as $code => $label ) {
				$styles[ $id ][ $code ] = wp_strip_all_tags( Values::text( $label ) );
			}
			if ( isset( self::names()[ $id ] ) && $font === self::definition( $id ) && ! has_filter( 'siteorigin_widgets_icons_' . $id ) ) {
				continue;
			}
			if ( ! empty( $font['style_uri'] ) ) {
				wp_enqueue_style( 'siteorigin-widget-icon-font-' . sanitize_key( $id ), esc_url_raw( Values::text( $font['style_uri'] ) ) );
			}
			$table = array();
			foreach ( $font['icons'] as $name => $symbol ) {
				if ( is_array( $symbol ) ) {
					$char  = Values::text( $symbol['unicode'] ?? '' );
					$modes = array_values( array_filter( (array) ( $symbol['styles'] ?? array() ), 'is_string' ) );
					if ( $char !== '' ) {
						$table[ $name ] = $modes ? array( $char, $modes ) : $char;
					}
				} elseif ( is_string( $symbol ) && $symbol !== '' ) {
					$table[ $name ] = $symbol;
				}
			}
			if ( $table ) {
				$libraries[ $id ] = $table;
			} else {
				unset( $names[ $id ] );
			}
		}
		return array(
			'families'      => $names,
			'iconStyles'    => $styles,
			'iconLibraries' => $libraries,
		);
	}

	/** A stored identity can contain hyphens in both the style and the icon name. */
	public static function parts( string $id, array $styles ): array {
		$parts  = explode( '-', $id, 2 );
		$family = count( $parts ) === 2 ? $parts[0] : '';
		$icon   = $parts[1] ?? '';
		$style  = null;
		foreach ( array_keys( (array) ( $styles[ $family ] ?? array() ) ) as $variant ) {
			if ( strpos( $icon, $variant . '-' ) === 0 && strlen( (string) $variant ) > strlen( (string) $style ) ) {
				$style = $variant;
			}
		}
		if ( $style ) {
			$icon = substr( $icon, strlen( $style ) + 1 );
		}
		if ( $family === 'fontawesome' ) {
			static $aliases;
			if ( $aliases === null ) {
				$aliases = json_decode( file_get_contents( SOW_BUNDLE_DIR . 'assets/fonts/fontawesome-aliases.json' ), true ) ?: array();
			}
			$alias = $aliases[ $icon ] ?? $icon;
			if ( is_array( $alias ) ) {
				$style = $alias[1];
				$icon  = $alias[0];
			} else {
				$style = $style ?: 'sow-fas';
				$icon  = $alias;
			}
		}
		return compact( 'family', 'style', 'icon' );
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
		$parts = self::parts( $id, array( $name => $font['styles'] ?? array() ) );
		$style = $parts['style'] ?: '';
		$glyph = $parts['icon'];
		// Some names moved in two successive font upgrades. The public
		// parser exposes the original transition, while rendering follows it.
		for ( $i = 0; $name === 'fontawesome' && ! isset( $font['icons'][ $glyph ] ) && $i < 4; ++$i ) {
			$next = self::parts( 'fontawesome-' . $glyph, array() );
			if ( $next['icon'] === $glyph ) {
				break;
			}
			$glyph = $next['icon'];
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
