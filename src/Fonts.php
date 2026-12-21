<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Keep the public font identifiers separate from permission to fetch a stylesheet. */
final class Fonts {
	const OPTION = 'siteorigin_widgets_load_google_fonts';
	const SYSTEM = array(
		'Arial'           => 'Arial, Helvetica Neue, Helvetica, sans-serif',
		'Courier New'     => 'Courier New, Courier, Lucida Sans Typewriter, Lucida Typewriter, monospace',
		'Georgia'         => 'Georgia, Times, Times New Roman, serif',
		'Helvetica Neue'  => 'Helvetica Neue, Helvetica, Arial, sans-serif',
		'Lucida Grande'   => 'Lucida Grande, Lucida Sans Unicode, Lucida Sans, Geneva, Verdana, sans-serif',
		'Times New Roman' => 'Times New Roman, Times, Baskerville, Georgia, serif',
	);

	private static $catalog;
	private static $variants = array();
	private static $preview;
	private static $unavailable = false;

	private static function legacy( $version ): bool {
		return is_string( $version ) && preg_match( '/^[01]\.\d+/', $version ) && version_compare( $version, '2.0.0', '<' );
	}

	/** A 1.x site can render between a file update and the first admin request. */
	public static function enabled( bool $default = false ): bool {
		if ( self::networkDisabled() ) {
			return false;
		}
		$value = get_option( self::OPTION, null );
		return $value === null ? $default || self::legacy( get_option( 'siteorigin_widget_bundle_version' ) ) : Values::yes( $value );
	}

	public static function networkDisabled(): bool {
		$value = is_multisite() ? get_site_option( self::OPTION, null ) : null;
		return $value !== null && ! Values::yes( $value );
	}

	public static function migrate( $old_version ) {
		if ( self::legacy( $old_version ) && get_option( self::OPTION, null ) === null ) {
			add_option( self::OPTION, '1', '', false );
		}
	}

	public static function catalog(): array {
		if ( self::$catalog === null ) {
			self::$catalog = (array) json_decode( file_get_contents( SOW_BUNDLE_DIR . 'assets/fonts/web-families.json' ), true );
		}
		return (array) apply_filters( 'siteorigin_widgets_google_webfonts', self::$catalog );
	}

	public static function choices(): array {
		$families = array_combine( array_keys( self::SYSTEM ), array_keys( self::SYSTEM ) );
		foreach ( self::catalog() as $family => $variants ) {
			foreach ( (array) $variants as $variant ) {
				$variant = Values::text( $variant );
				if ( $variant === 'regular' || $variant === '' ) {
					$families[ $family ] = $family;
				} else {
					$description                          = preg_replace( '/(\d)italic$/', '$1 italic', $variant );
					$families[ $family . ':' . $variant ] = $family . ' (' . $description . ')';
				}
			}
		}
		return (array) apply_filters( 'siteorigin_widgets_font_families', $families );
	}

	public static function search( $request ) {
		$term  = trim( Values::text( $request['query'] ) );
		$found = array();
		foreach ( self::choices() as $id => $label ) {
			$label = wp_strip_all_tags( Values::text( $label ) );
			if ( $term === '' || stripos( $id, $term ) !== false || stripos( $label, $term ) !== false ) {
				$found[] = array(
					'value' => (string) $id,
					'label' => $label,
				);
				if ( count( $found ) >= 64 ) {
					break;
				}
			}
		}
		list( $name, $weight ) = array_pad( explode( ':', $term, 2 ), 2, '' );
		$variant               = preg_match( '/^(?:[1-9]00)?(?:italic)?$/D', $weight ) ? $weight : '';
		$disabled              = isset( self::catalog()[ $name ] ) && ! self::url( $name, $variant );
		return rest_ensure_response(
			array(
				'choices'     => $found,
				'unavailable' => $disabled,
			)
		);
	}

	/** A site may proxy fonts locally. Never let an external URL bypass a site opt-out. */
	private static function source( $input ): string {
		$url = trim( Values::text( $input ) );
		if ( $url === '' || strpos( $url, '\\' ) !== false || strpos( $url, '//' ) === 0 ) {
			return '';
		}
		$url   = esc_url_raw( $url, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! $parts || strpos( $url, '//' ) === 0 || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		if ( strpos( $url, '/' ) === 0 ) {
			return $url;
		}
		$origin = wp_parse_url( home_url() );
		$keys   = array_flip( array( 'scheme', 'host', 'port' ) );
		if ( isset( $parts['host'] ) && array_intersect_key( $origin, $keys ) === array_intersect_key( $parts, $keys ) ) {
			return $url;
		}
		return isset( $parts['host'] ) && ( $parts['scheme'] ?? '' ) === 'https' && self::enabled() ? $url : '';
	}

	private static function url( string $family, string $variant ): string {
		$endpoint = Values::text( apply_filters( 'siteorigin_web_font_url', 'https://fonts.googleapis.com/css' ) );
		if ( ! $endpoint ) {
			return '';
		}
		$url = $endpoint . ( strpos( $endpoint, '?' ) === false ? '?' : '&' ) . 'family=' . urlencode( $family );
		if ( $variant !== '' ) {
			$url .= ':' . $variant;
		}
		return self::source( apply_filters( 'siteorigin_web_font_url_processed', $url ) );
	}

	private static function enqueue( string $family, string $variant, string $url ) {
		if ( Context::portable() || ! $url ) {
			return;
		}
		if ( is_array( self::$preview ) ) {
			self::$preview[ $url ] = add_query_arg( 'display', 'swap', $url );
			return;
		}
		if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
			return;
		}
		$handle = 'sow-google-font-' . strtolower( $family );
		$key    = $variant === '' || $variant === 'regular' ? '400' : str_replace( 'italic', 'i', $variant );
		if ( isset( self::$variants[ $family ][ $key ] ) && wp_style_is( $handle ) ) {
			return;
		}
		self::$variants[ $family ][ $key ] = true;
		if ( wp_style_is( $handle, 'done' ) ) {
			// A sidebar can introduce a weight after the family's first stylesheet printed.
			wp_enqueue_style( $handle . '-' . $key, add_query_arg( 'display', 'swap', $url ), array(), null );
			return;
		}
		$weights = array_keys( self::$variants[ $family ] );
		if ( count( $weights ) > 1 ) {
			$url = self::url( $family, implode( ',', $weights ) );
			if ( ! $url ) {
				return;
			}
		}
		$url = add_query_arg( 'display', 'swap', $url );
		if ( wp_style_is( $handle, 'registered' ) ) {
			wp_styles()->registered[ $handle ]->src = $url;
		}
		wp_enqueue_style( $handle, $url, array(), null );
	}

	public static function resolve( $font_value ): array {
		$text                 = trim( Values::text( $font_value ) );
		list( $name, $style ) = array_pad( explode( ':', $text, 2 ), 2, '' );
		// Theme callbacks can hand an expanded stack back to the renderer.
		if ( $name === 'default' || ! preg_match( '/^[\pL\pN .\-]+(?:,[\pL\pN .\-]+)*$/uD', $name ) ) {
			return array( 'family' => 'default' );
		}
		$system  = isset( self::SYSTEM[ $name ] ) || strpos( $name, ',' ) !== false;
		$google  = ! $system && isset( self::catalog()[ $name ] );
		$font    = array( 'family' => self::SYSTEM[ $name ] ?? $name );
		$variant = '';
		if ( $style !== '' && preg_match( '/^([1-9]00)?(italic)?$/D', $style, $matches ) ) {
			$variant            = $style;
			$font['weight']     = $style;
			$font['weight_raw'] = $matches[1] ?? '';
			$font['style']      = $matches[2] ?? '';
		}
		if ( $google ) {
			$url = self::url( $name, $font['weight'] ?? '' );
			if ( $url ) {
				$font['url'] = $url;
			} elseif ( is_array( self::$preview ) ) {
				self::$unavailable = true;
			}
		} elseif ( ! $system ) {
			$font = (array) apply_filters( 'siteorigin_widget_get_custom_font_family', $font );
		}
		$font = (array) apply_filters( 'siteorigin_widgets_font', $font, $font_value );
		if ( isset( $font['url'] ) ) {
			$font['url'] = self::source( $font['url'] );
			if ( $font['url'] && $google ) {
				self::enqueue( $name, $variant, $font['url'] );
			}
		}
		return $font;
	}

	/** A server preview may be displayed in a separate editor document. */
	public static function preview( callable $render ): array {
		$blocked           = self::$unavailable;
		self::$unavailable = false;
		$before            = self::$preview;
		self::$preview     = array();
		try {
			$html = $render();
			return array( $html, array_values( self::$preview ), self::$unavailable );
		} finally {
			self::$preview     = $before;
			self::$unavailable = $blocked;
		}
	}
}
