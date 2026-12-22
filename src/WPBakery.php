<?php

use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Builders;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Public shortcode and parameter names from the WPBakery integration. */
class SiteOrigin_Widgets_Bundle_Visual_Composer {
	const SHORTCODE     = 'siteorigin_widget_vc';
	const PARAMETER     = 'so_widget_data';
	const AJAX          = 'sowb_vc_widget_render_form';
	private $registered = false;

	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		add_action( 'vc_after_init', array( $this, 'init' ) );
		add_action( 'init', array( $this, 'register_shortcode' ), 20 );
	}

	/** A saved shortcode remains readable when the other editor is inactive. */
	public function register_shortcode() {
		if ( ! shortcode_exists( self::SHORTCODE ) ) {
			add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
		}
	}

	public function init() {
		if ( $this->registered || ! function_exists( 'vc_map' ) || ! function_exists( 'vc_add_shortcode_param' ) ) {
			return;
		}
		$this->registered = true;
		add_action( 'wp_ajax_' . self::AJAX, array( $this, 'sowb_vc_widget_render_form' ) );
		add_action( 'vc_backend_editor_enqueue_js_css', array( $this, 'enqueue_active_widgets_scripts' ) );
		add_action( 'vc_frontend_editor_enqueue_js_css', array( $this, 'enqueue_active_widgets_scripts' ) );
		add_action( 'admin_print_scripts-post.php', array( $this, 'enqueue_active_widgets_scripts' ) );
		add_action( 'admin_print_scripts-post-new.php', array( $this, 'enqueue_active_widgets_scripts' ) );
		add_filter( 'content_save_pre', array( $this, 'update_widget_data' ) );
		vc_add_shortcode_param( 'sowb_json_escaped', array( $this, 'siteorigin_widget_form' ) );
		vc_map(
			array(
				'name'        => __( 'SiteOrigin Widget', 'so-widgets-bundle' ),
				'base'        => self::SHORTCODE,
				'category'    => 'SiteOrigin',
				'description' => __( 'Choose a widget and edit its settings.', 'so-widgets-bundle' ),
				'params'      => array(
					array(
						'type'       => 'sowb_json_escaped',
						'param_name' => self::PARAMETER,
						'heading'    => __( 'Widget', 'so-widgets-bundle' ),
						'value'      => '',
					),
				),
			)
		);
		add_shortcode( self::SHORTCODE, array( $this, 'shortcode' ) );
	}

	public function enqueue_active_widgets_scripts() {
		Builders::editor();
	}

	/**
	 * Existing posts can pass a decoded value or several layers of HTML
	 * escaping. Stop as soon as the outer document parses. Further decoding
	 * would corrupt literal entities stored inside rich content or map JSON.
	 */
	public static function decode( $value ) {
		if ( ! is_string( $value ) || $value === '' ) {
			return null;
		}
		for ( $layer = 0; $layer <= 3; $layer++ ) {
			$data = json_decode( $value, true, 64 );
			if ( ! is_array( $data ) && strpos( $value, '\"' ) !== false ) {
				$data = json_decode( wp_unslash( $value ), true, 64 );
			}
			if ( is_array( $data ) ) {
				if ( ! is_string( $data['widget_class'] ?? null ) || ! is_array( $data['widget_data'] ?? null ) ) {
					return null;
				}
				return $data;
			}
			$decoded = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( $decoded === $value ) {
				break;
			}
			$value = $decoded;
		}
		return null;
	}

	public static function encode( array $data ): string {
		$json = wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE, 64 );
		if ( ! $json ) {
			return '';
		}
		$escaped = htmlspecialchars( $json, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
		$escaped = strtr(
			$escaped,
			array(
				'['  => '&#91;',
				']'  => '&#93;',
				'\\' => '&#92;',
			)
		);
		return htmlspecialchars( $escaped, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
	}

	/**
	 * Remove WPBakery widget parameters from non-executing copies. The
	 * parameter is an editor document, potentially with saved credentials.
	 * Preserve adjacent text, other shortcode examples and paired bodies.
	 */
	public static function without_settings( $content ): string {
		$content = Values::text( $content );
		if ( false === stripos( $content, self::SHORTCODE ) || false === stripos( $content, self::PARAMETER ) ) {
			return $content;
		}
		$open  = '(?:\[|&#(?:0*91|x0*5b);)';
		$close = '(?:\]|&#(?:0*93|x0*5d);)';
		$token = '~' . $open . '/?' . self::SHORTCODE . '(?=\s|' . $close . ')~i';
		$pos   = 0;
		$depth = 0;
		$copy  = '';
		while ( preg_match( $token, $content, $marker, PREG_OFFSET_CAPTURE, $pos ) ) {
			list( $tag, $start )                = $marker[0];
			$copy                              .= substr( $content, $pos, $start - $pos );
			$pos                                = $start + strlen( $tag );
			list( $settings, $close_at, $next ) = self::parameters( $content, $pos, $close );
			if ( null === $close_at ) {
				return $settings ? $copy : $copy . substr( $content, $start );
			}
			$attributes = trim( substr( $content, $pos, $close_at - $pos ) );
			$pos        = $next;
			if ( false !== stripos( $tag, '/' . self::SHORTCODE ) ) {
				if ( $depth && '' === $attributes ) {
					--$depth;
				} else {
					$copy .= substr( $content, $start, $next - $start );
				}
			} elseif ( ! $settings ) {
				$copy .= substr( $content, $start, $next - $start );
			} elseif ( '/' !== substr( $attributes, -1 ) ) {
				++$depth;
			}
		}
		return $copy . substr( $content, $pos );
	}

	/** Respect quoted attributes on either side of the widget parameter. */
	private static function parameters( string $source, int $offset, string $close ): array {
		$settings = false;
		$pattern  = '~' . $close . '|\s+([\w:-]+)\s*=\s*(["\']|&quot;|&apos;|&#(?:0*3[49]|x0*2[27]);)?~i';
		while ( preg_match( $pattern, $source, $part, PREG_OFFSET_CAPTURE, $offset ) ) {
			list( $marker, $start ) = $part[0];
			$offset                 = $start + strlen( $marker );
			if ( ! isset( $part[1] ) ) {
				return array( $settings, $start, $offset );
			}
			if ( 0 === strcasecmp( self::PARAMETER, $part[1][0] ) ) {
				$settings = true;
				$offset   = self::after_document( $source, $offset );
				if ( $offset < 0 ) {
					break;
				}
			}
			if ( isset( $part[2] ) ) {
				$quote  = $part[2][0];
				$finish = strpos( $source, $quote, $offset );
				if ( false === $finish ) {
					break;
				}
				$offset = $finish + strlen( $quote );
			}
		}
		return array( $settings, null, null );
	}

	/**
	 * Skip a complete object before looking for the shortcode delimiter.
	 * esc_html() can fold the envelope and inner quotes to the same &quot;.
	 * Keep offsets in the original bytes, including WPBakery's escaped
	 * backslashes. Never parse or execute values for a static projection.
	 */
	private static function after_document( string $source, int $offset ): int {
		if ( ! preg_match( '~\G\s*\{~', $source, $opening, 0, $offset ) ) {
			return $offset;
		}
		$offset += strlen( $opening[0] );
		$depth   = 1;
		$string  = false;
		$quote   = '';
		$escape  = -1;
		$pattern = '~[{}"\\\\]|&(?:amp;){0,3}(?:quot|bsol|#(?:0*(?:34|92)|x0*(?:22|5c)));~i';
		// A quoted label can itself contain &quot; followed by punctuation.
		// Check the start of the next value or the separator after the list.
		$list_end  = '(?:\]|&(?:amp;){0,3}#(?:0*93|x0*5d);)';
		$continues = '~\G\s*(?:}|[:,]\s*(?:[-0-9"{\[&]|(?:true|false|null)\b)|' . $list_end . '\s*(?:[,}]|' . $list_end . '))~i';
		while ( preg_match( $pattern, $source, $piece, PREG_OFFSET_CAPTURE, $offset ) ) {
			list( $value, $start ) = $piece[0];
			$offset                = $start + strlen( $value );
			if ( $escape === $start ) {
				continue;
			}
			if ( '{' === $value || '}' === $value ) {
				if ( ! $string ) {
					$depth += '{' === $value ? 1 : -1;
					if ( 0 === $depth ) {
						return $offset;
					}
				}
			} elseif ( '\\' === $value || preg_match( '~(?:bsol|92|5c);$~i', $value ) ) {
				$escape = $offset;
			} else {
				// A literal entity in a text field can be one layer deeper.
				$quote = $quote ?: $value;
				if ( $quote === $value ) {
					// esc_html preserves literal entities too. Only a quote
					// followed by JSON punctuation can close a string.
					if ( $string && ! preg_match( $continues, $source, $next, 0, $offset ) ) {
						continue;
					}
					$string = ! $string;
				}
			}
		}
		return -1;
	}

	private static function clean( $data ) {
		if ( ! $data || ! isset( Catalog::enrolled()[ $data['widget_class'] ] ) ) {
			return null;
		}
		$widget = Catalog::widget( $data['widget_class'] );
		if ( ! $widget ) {
			return null;
		}
		$data['widget_data'] = $widget->update( $data['widget_data'], $data['widget_data'] );
		return $data;
	}

	public function shortcode( $attributes ) {
		$data = self::clean( self::decode( $attributes[ self::PARAMETER ] ?? '' ) );
		if ( ! $data ) {
			return '';
		}
		return Catalog::widget( $data['widget_class'] )->html( $data['widget_data'] );
	}

	public function siteorigin_widget_form( $settings, $value ) {
		$this->enqueue_active_widgets_scripts();
		$value    = Values::text( $value );
		$data     = self::decode( $value );
		$metadata = array(
			'class'            => 'sowb-mount sowb-bakery',
			'data-sow-type'    => 'wpbakery',
			'data-sow-invalid' => ! $data && $value !== '' ? '1' : '',
			'data-sow-value'   => wp_json_encode( $data ?: array(), JSON_HEX_AMP | JSON_HEX_TAG ),
		);
		$field    = array(
			'type'  => 'hidden',
			'name'  => self::PARAMETER,
			'class' => 'wpb_vc_param_value sowb_json_escaped sowb-value',
			'value' => htmlspecialchars( $data ? self::encode( $data ) : $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' ),
		);
		return Html::tag( 'div', $metadata, '<input' . Html::attrs( $field ) . '><div class="sowb-fields-root"></div>' );
	}

	public function sowb_vc_widget_render_form() {
		siteorigin_verify_request_permissions( 'edit_posts', '_sowbnonce', self::AJAX );
		$name   = SiteOrigin_Widgets_Bundle_Actions::request( 'widget' );
		$widget = isset( Catalog::enrolled()[ $name ] ) ? Catalog::widget( $name ) : null;
		if ( ! $widget ) {
			wp_die( '', '', array( 'response' => 404 ) );
		}
		$widget->form( array() );
		wp_die();
	}

	public function update_widget_data( $content ) {
		if ( ! is_string( $content ) || strpos( $content, '[' . self::SHORTCODE ) === false ) {
			return $content;
		}
		// WordPress applies content_save_pre to a slashed string.
		$plain   = wp_unslash( $content );
		$pattern = '~' . get_shortcode_regex( array( self::SHORTCODE ) ) . '~s';
		$updated = preg_replace_callback( $pattern, array( $this, 'update_shortcode' ), $plain );
		return $updated === null || $updated === $plain ? $content : wp_slash( $updated );
	}

	public function update_shortcode( $shortcode ) {
		if ( is_array( $shortcode ) ) {
			if ( ( $shortcode[1] ?? '' ) === '[' && ( $shortcode[6] ?? '' ) === ']' ) {
				return $shortcode[0];
			}
			$shortcode = $shortcode[0] ?? '';
		}
		$result = preg_replace_callback(
			'~(\sso_widget_data\s*=\s*)(["\'])(.*?)\2~s',
			static function ( $match ) {
				$data  = self::decode( $match[3] );
				$clean = self::clean( $data );
				if ( ! $clean || $clean === $data ) {
					return $match[0];
				}
				$encoded = self::encode( $clean );
				return $encoded !== '' ? $match[1] . $match[2] . $encoded . $match[2] : $match[0];
			},
			Values::text( $shortcode ),
			1
		);
		return $result ?? $shortcode;
	}
}
