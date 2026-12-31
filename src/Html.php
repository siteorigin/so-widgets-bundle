<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Small DOM vocabulary shared by the server renderers. */
final class Html {
	/** KSES normalizes decimal references to WordPress's own shortcode placeholders. */
	public static function literalBrackets( string $html ): string {
		// A shortcode returning a filtered widget can put these in the middle
		// of another shortcode pass. Hexadecimal references survive both steps.
		if ( false !== strpos( $html, '&#' ) ) {
			$html = preg_replace( array( '/&#0*91;/', '/&#0*93;/' ), array( '&#x5B;', '&#x5D;' ), $html );
		}
		return str_replace( array( '[', ']' ), array( '&#x5B;', '&#x5D;' ), $html );
	}

	/** Collect echoed extension content without changing the caller's output buffer. */
	public static function action( string $name, ...$args ): string {
		ob_start();
		try {
			do_action( $name, ...$args );
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	public static function attrs( array $attrs ): string {
		$out = '';
		foreach ( $attrs as $key => $value ) {
			if ( ! preg_match( '/^[a-z][a-z0-9_:-]*$/iD', $key ) || stripos( $key, 'on' ) === 0 ) {
				continue;
			}
			if ( $key === 'style' && is_array( $value ) ) {
				$value = Css::style( $value );
			}
			if ( $key === 'class' && is_array( $value ) ) {
				$value = implode( ' ', array_filter( array_map( 'sanitize_html_class', $value ) ) );
			}
			if ( $value === true ) {
				$out .= ' ' . $key;
			} elseif ( is_scalar( $value ) && (string) $value !== '' || $key === 'alt' && $value === '' ) {
				$clean = in_array( $key, array( 'src', 'href', 'poster' ), true ) ? sow_esc_url( $value ) : esc_attr( $value );
				$out  .= ' ' . $key . '="' . $clean . '"';
			}
		}
		return $out;
	}

	public static function tag( string $tag, array $attributes, string $inside ): string {
		return '<' . $tag . self::attrs( $attributes ) . '>' . $inside . '</' . $tag . '>';
	}

	public static function wrap( string $classes, string $content, array $styles = array(), array $attrs = array() ): string {
		return self::tag(
			'div',
			array(
				'class' => $classes,
				'style' => $styles,
			) + $attrs,
			$content
		);
	}

	public static function heading( $tag, $fallback = 'h3' ): string {
		return Values::choices( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ), $fallback );
	}

	/** Preserve inline formatting in a tab, disclosure or link without nesting another interactive control. */
	public static function inline( $value, bool $links = false ): string {
		$text = Values::text( $value );
		// This is element content. Send quotes through the same KSES rules
		// as rich labels so core can apply wptexturize in its normal order.
		if ( false === strpbrk( $text, "<'\"" ) ) {
			return esc_html( $text );
		}
		$tags = array_flip( array( 'abbr', 'b', 'bdi', 'bdo', 'br', 'cite', 'code', 'del', 'em', 'i', 'img', 'ins', 'kbd', 'mark', 'q', 's', 'samp', 'small', 'span', 'strong', 'sub', 'sup', 'time', 'u', 'var', 'wbr' ) );
		if ( $links ) {
			$tags['a'] = true;
		}
		return wp_kses( $text, array_intersect_key( wp_kses_allowed_html( 'post' ), $tags ) );
	}

	/** Browsers implicitly close a heading at the next heading and a link at the next link. */
	public static function headingLabel( $value, string $destination, bool $new_window, string $wrapper ): string {
		$text = Values::text( $value );
		if ( false !== strpos( $text, '<' ) && preg_match( '/<(?:h[1-6]|p)\b/i', $wrapper ) &&
			preg_match( '/<\/?(?:h[1-6]|p|div|section|article|blockquote|table|ol|ul|figure)\b/i', $text ) ) {
			$text = self::inline( $text, true );
		} else {
			$text = wp_kses_post( $text );
		}
		if ( '' !== $destination && ! preg_match( '/<a(?:\s|>)/i', $text ) ) {
			return self::link( $destination, $text, $new_window );
		}
		return $text;
	}

	public static function title( $text, array $args = array(), string $destination = '', bool $new_window = false ): string {
		if ( ! is_scalar( $text ) || trim( (string) $text ) === '' ) {
			return '';
		}
		// In 1.x an authored heading was post content. Plain-label theme
		// filters (including Vantage's) can turn tags into visible characters.
		// Escaped text remains text, including titles that show code samples.
		$title = (string) $text;
		if ( false === strpos( $title, '<' ) ) {
			$title = apply_filters( 'widget_title', $title, $args['instance'] ?? array(), $args['id_base'] ?? '' );
		}
		$before = $args['before_title'] ?? '<h3 class="widget-title">';
		return $before . self::headingLabel( $title, $destination, $new_window, $before ) . ( $args['after_title'] ?? '</h3>' );
	}

	public static function rich( $content, $autop = false, $dynamic = true ): string {
		$content = wp_kses_post( SummarySource::prose( Values::text( $content ) ) );
		if ( $autop ) {
			$content = wpautop( $content );
		}
		return $dynamic && self::live() ? do_shortcode( shortcode_unautop( $content ) ) : $content;
	}

	public static function live(): bool {
		return ! Context::portable() && empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) &&
			empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) &&
			empty( $GLOBALS['SITEORIGIN_PANELS_PREVIEW_RENDER'] ) &&
			! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) &&
			! Context::isPreview();
	}

	/** A destination shortcode may return a URL, never the button markup. */
	public static function buttonUrl( $value ): string {
		$value = trim( Values::text( $value ) );
		if ( ! Values::shortcodeLink( $value ) ) {
			return self::url( $value );
		}
		$widget = Context::active();
		if ( ! $widget || ! self::live() || empty( $widget->form_options()['url']['allow_shortcode'] ) || strpbrk( $value, '<>' ) !== false ) {
			return '';
		}
		// Earlier Link fields escaped quotes when storing the shortcode.
		$value = str_replace( array( '&quot;', '&#034;', '&#34;', '&#039;', '&#39;', '&apos;' ), array( '"', '"', '"', "'", "'", "'" ), $value );
		ob_start();
		try {
			$url = trim( do_shortcode( $value, true ) );
		} finally {
			ob_end_clean();
		}
		if ( Values::shortcodeLink( $url ) || strpbrk( $url, '<>' ) !== false ) {
			return '';
		}
		return self::url( $url );
	}

	public static function url( $value ): string {
		$value = trim( Values::text( $value ) );
		if ( preg_match( '/^post:\s*(\d+)$/', $value, $parts ) ) {
			$id = Values::id( $parts[1] );
			if ( ! $id || ( Context::portable() && 'attachment' === get_post_type( $id ) && PortableMedia::restricted( $id ) ) ) {
				return '';
			}
			$value = get_permalink( $id ) ?: '';
		}
		return sow_esc_url_raw( $value );
	}

	public static function link( $url, $label, $new = false, array $attrs = array() ): string {
		$url = self::url( $url );
		if ( $url === '' ) {
			return $label;
		}
		$attrs['href'] = $url;
		if ( $new ) {
			$attrs['target'] = '_blank';
			$tokens          = trim( Values::text( $attrs['rel'] ?? '' ) . ' noopener noreferrer' );
			$attrs['rel']    = implode( ' ', array_unique( preg_split( '/\s+/', $tokens ) ) );
		}
		return self::tag( 'a', $attrs, $label );
	}

	public static function image( $id, $fallback, $size = 'full', array $attrs = array(), bool $native_size = false ): string {
		// Raw attachment pairs from direct widgets choose an intermediate
		// crop through WordPress, which supplies its own final dimensions.
		if ( $native_size && is_array( $size ) ) {
			$size = array_map( 'absint', Values::imageSize( $size ) );
		} elseif ( is_array( $size ) ) {
			$size = Values::imageSize( $size );
			if ( ! $size[0] || ! $size[1] ) {
				$size = ImageSize::proportional( $id, $size );
			}
			foreach ( array( 'width', 'height' ) as $index => $key ) {
				if ( $size[ $index ] > 0 && ( ! is_numeric( $attrs[ $key ] ?? null ) || $attrs[ $key ] <= 0 ) ) {
					$attrs[ $key ] = $size[ $index ];
				}
			}
			if ( ! $size[0] || ! $size[1] ) {
				$size = 'full';
			}
		}
		$attachment = Values::id( $id );
		if ( $attachment ) {
			// Core escapes image attribute values. Retain the same attribute
			// name rules here as on an image with an external source.
			foreach ( $attrs as $name => $value ) {
				if ( ! is_string( $name ) || ! preg_match( '/^[a-z][a-z0-9_:-]*$/iD', $name ) || 0 === stripos( $name, 'on' ) ) {
					unset( $attrs[ $name ] );
				} elseif ( 'class' === $name && is_array( $value ) ) {
					$attrs[ $name ] = implode( ' ', array_map( 'sanitize_html_class', array_filter( $value, 'is_string' ) ) );
				} elseif ( 'style' === $name && is_array( $value ) ) {
					$attrs[ $name ] = Css::style( $value );
				} elseif ( ! is_scalar( $value ) ) {
					unset( $attrs[ $name ] );
				}
			}
			// Before 6.8.2 core wrote dimensions ahead of all supplied attributes.
			// Apply intentional overrides to the existing dimensions, exactly once.
			$dimensions = array();
			if ( ( isset( $attrs['width'] ) || isset( $attrs['height'] ) ) && version_compare( $GLOBALS['wp_version'], '6.8.2', '<' ) ) {
				foreach ( array( 'width', 'height' ) as $axis ) {
					if ( isset( $attrs[ $axis ] ) && is_numeric( $attrs[ $axis ] ) && $attrs[ $axis ] > 0 ) {
						$dimensions[ $axis ] = absint( $attrs[ $axis ] );
					}
					unset( $attrs[ $axis ] );
				}
			}
			$src = wp_get_attachment_image( $attachment, $size ?: 'full', false, $attrs );
			if ( $src ) {
				if ( $dimensions ) {
					$image = new \WP_HTML_Tag_Processor( $src );
					if ( $image->next_tag( 'IMG' ) ) {
						foreach ( $dimensions as $key => $value ) {
							if ( $value !== (int) $image->get_attribute( $key ) ) {
								$image->set_attribute( $key, (string) $value );
							}
						}
						$src = $image->get_updated_html();
					}
				}
				return $src;
			}
		}
		$url = esc_url_raw( Values::text( $fallback ?: $id ), array( 'https', 'http' ) );
		if ( ! $url || is_numeric( $id ) && ! $fallback ) {
			return '';
		}
		return '<img' . self::attrs(
			array( 'src' => $url ) + $attrs + array(
				'alt'      => '',
				'loading'  => 'lazy',
				'decoding' => 'async',
			)
		) . '>';
	}
}
