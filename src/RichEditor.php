<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Build options for the classic visual editor shipped with this WordPress. */
final class RichEditor {
	public static function filter( $hook, array $field, $value, $id ) {
		if ( ! is_string( $hook ) || ! preg_match( '/^(?:mce_buttons(?:_[1-4])?|quicktags_settings)$/D', $hook ) ) {
			return null;
		}
		$callback = $field['button_filters'][ $hook ] ?? null;
		if ( is_array( $callback ) && is_string( $callback[0] ?? null ) && is_subclass_of( $callback[0], \SiteOrigin_Widget::class ) && ! is_callable( $callback ) ) {
			$callback[0] = Catalog::widget( $callback[0] );
		}
		return is_callable( $callback ) ? call_user_func( $callback, $value, $id ) : null;
	}

	public static function tags( $value ): array {
		$tags = is_array( $value ) ? $value : explode( ',', Values::text( $value ) );
		return array_values( array_diff( array_map( 'sanitize_key', array_filter( $tags, 'is_string' ) ), array( '', 'dfw', 'fullscreen' ) ) );
	}

	public static function quicktags( $id, array $field ): array {
		$buttons  = $field['quicktags_buttons'] ?? 'strong,em,link,block,del,ins,img,ul,ol,li,code,more,close';
		$options  = array( 'buttons' => implode( ',', self::tags( $buttons ) ) );
		$filtered = apply_filters( 'quicktags_settings', $options, $id );
		$selected = self::filter( 'quicktags_settings', $field, $filtered, $id ) ?? $filtered;
		return self::tags( $selected['buttons'] ?? $options['buttons'] );
	}

	private static function toolbar( $hook, array $buttons, $id, array $field ) {
		$names = apply_filters( $hook, $buttons, $id );
		$names = self::filter( $hook, $field, $names, $id ) ?? $names;
		return implode( ',', array_diff( array_filter( is_array( $names ) ? $names : $buttons, 'is_string' ), array( 'fullscreen', 'dfw' ) ) );
	}

	/** Return local, installed plugin resources only. */
	private static function plugins( $list ) {
		$urls  = array();
		$hosts = array_filter( array( wp_parse_url( site_url(), PHP_URL_HOST ), wp_parse_url( home_url(), PHP_URL_HOST ), wp_parse_url( content_url(), PHP_URL_HOST ) ) );
		foreach ( (array) $list as $name => $url ) {
			if ( ! is_string( $name ) || ! is_string( $url ) || ! in_array( wp_parse_url( $url, PHP_URL_HOST ), $hosts, true ) ) {
				continue;
			}
			$url = esc_url_raw( $url, array( 'http', 'https' ) );
			if ( $url ) {
				$urls[ sanitize_key( $name ) ] = $url;
			}
		}
		return $urls;
	}

	/**
	 * Preserve registered controls beside the native media picker. The core
	 * control already has an accessible React equivalent. Do not initialize
	 * the media library for schema-only reads outside the editing screens.
	 */
	public static function media( string $id, array $field ): array {
		$enabled = current_user_can( 'upload_files' ) && Values::yes( $field['media_buttons'] ?? true );
		$options = array( 'media_buttons' => $enabled );
		if ( ! $enabled || ! is_admin() || '' === $id || doing_action( 'media_buttons' ) ) {
			return $options;
		}
		$custom = false;
		foreach ( $GLOBALS['wp_filter']['media_buttons']->callbacks ?? array() as $group ) {
			foreach ( $group as $listener ) {
				if ( 'media_buttons' !== $listener['function'] ) {
					$custom = true;
					break 2;
				}
			}
		}
		if ( ! $custom ) {
			return $options;
		}
		if ( ! function_exists( 'media_buttons' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		$common         = array_fill_keys(
			array(
				'id',
				'class',
				'title',
				'data-*',
				'role',
				'tabindex',
				'aria-label',
				'aria-hidden',
				'aria-haspopup',
				'aria-controls',
				'aria-pressed',
				'aria-expanded',
				'aria-describedby',
				'aria-labelledby',
			),
			true
		);
		$tags           = array_fill_keys( array( 'i', 'b', 'em', 'strong', 'span' ), $common );
		$tags['a']      = array( 'href' => true ) + $common;
		$tags['button'] = array( 'disabled' => true ) + $common;
		$markup         = wp_kses( Html::action( 'media_buttons', $id ), $tags, array( 'http', 'https' ) );
		if ( '' !== trim( $markup ) ) {
			$options['media_tools'] = array(
				'target' => $id,
				'html'   => $markup,
			);
		}
		return $options;
	}

	/** WordPress skips the theme stylesheet filter for late-mounted editors. */
	private static function styles(): string {
		if ( empty( $GLOBALS['editor_styles'] ) && ! has_filter( 'editor_stylesheets' ) && ! has_filter( 'mce_css' ) ) {
			return '';
		}

		$files  = array(
			'css/dashicons' . ( defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min' ) . '.css',
			'js/tinymce/skins/wordpress/wp-content.css',
		);
		$styles = array();
		foreach ( $files as $file ) {
			$styles[] = add_query_arg( 'ver', get_bloginfo( 'version' ), includes_url( $file ) );
		}
		foreach ( (array) get_editor_stylesheets() as $url ) {
			if ( is_string( $url ) ) {
				$styles[] = str_replace( ',', '%2C', $url );
			}
		}
		return Values::text( apply_filters( 'mce_css', implode( ',', $styles ) ) );
	}

	/** Match the configured site and static asset origins, including ports. */
	private static function localStyles( $value ): string {
		$list    = array();
		$origins = array();
		foreach ( array( site_url(), home_url(), content_url(), includes_url(), plugins_url() ) as $url ) {
			$origin = wp_parse_url( $url );
			if ( ! empty( $origin['host'] ) ) {
				$origins[] = strtolower( $origin['host'] ) . ':' . ( $origin['port'] ?? '' );
			}
		}
		foreach ( explode( ',', Values::text( $value ) ) as $url ) {
			$url = esc_url_raw( trim( $url ), array( 'https', 'http' ) );
			if ( '' === $url ) {
				continue;
			}
			$parts = wp_parse_url( $url );
			if ( ! is_array( $parts ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
				continue;
			}
			if ( ! empty( $parts['host'] ) ) {
				$address = strtolower( $parts['host'] ) . ':' . ( $parts['port'] ?? '' );
				if ( ! in_array( $address, $origins, true ) ) {
					continue;
				}
			} elseif ( '/' !== $url[0] || '//' === substr( $url, 0, 2 ) ) {
				continue;
			}
			$list[ $url ] = $url;
		}
		return implode( ',', $list );
	}

	public static function settings( string $id, array $field ): array {
		if ( ! user_can_richedit() ) {
			return array();
		}
		$rows = array(
			array( 'formatselect', 'bold', 'italic', 'bullist', 'numlist', 'blockquote', 'alignleft', 'aligncenter', 'alignright', 'link', 'unlink', 'wp_more', 'wp_adv' ),
			array( 'strikethrough', 'hr', 'forecolor', 'pastetext', 'removeformat', 'charmap', 'outdent', 'indent', 'undo', 'redo', 'wp_help' ),
			array(),
			array(),
		);
		foreach ( $rows as $index => $defaults ) {
			$hook = $index ? 'mce_buttons_' . ( $index + 1 ) : 'mce_buttons';
			if ( isset( $field[ $hook ] ) && is_array( $field[ $hook ] ) ) {
				$rows[ $index ] = $field[ $hook ];
			}
		}
		$resources = (array) ( $field['mce_external_plugins'] ?? array() );
		if ( class_exists( 'WC_Shortcodes_Admin' ) || class_exists( 'WC_Shortcodes_TinyMCE_Buttons' ) ) {
			$control = new \SiteOrigin_Widget_Field_TinyMCE( 'body', $id, $id, $field );
			if ( class_exists( 'WC_Shortcodes_Admin' ) ) {
				$resources = $control->add_wc_shortcodes_plugin( $resources );
				$rows[0]   = $control->register_wc_shortcodes_button( $rows[0] );
			}
			if ( class_exists( 'WC_Shortcodes_TinyMCE_Buttons' ) ) {
				$resources = $control->add_wpc_shortcodes_plugin( $resources );
				$rows[0]   = $control->register_wpc_shortcodes_button( $rows[0] );
			}
		}
		$initial = array();
		foreach ( $rows as $index => $buttons ) {
			$number                         = $index + 1;
			$initial[ 'toolbar' . $number ] = self::toolbar( $index ? 'mce_buttons_' . $number : 'mce_buttons', $buttons, $id, $field );
		}
		$initial['plugins'] = '';
		if ( ! empty( $field['mce_plugins'] ) && is_array( $field['mce_plugins'] ) ) {
			$plugins = apply_filters( 'tiny_mce_plugins', $field['mce_plugins'], $id );
			if ( is_array( $plugins ) ) {
				$initial['plugins'] = implode( ',', array_filter( $plugins, 'is_string' ) );
			}
		}
		$initial['external_plugins'] = apply_filters( 'mce_external_plugins', $resources, $id );
		$initial['content_css']      = self::styles();
		$filtered                    = apply_filters( 'tiny_mce_before_init', $initial, $id );
		$result                      = array(
			'wpautop' => ! isset( $field['wpautop'] ) || Values::yes( $field['wpautop'] ),
			'height'  => min( 440, max( 130, (int) ( $field['rows'] ?? 8 ) * 21 ) ),
		);
		if ( ! is_array( $filtered ) && ! $filtered instanceof \Traversable ) {
			$filtered = $initial;
		}
		foreach ( $filtered as $key => $value ) {
			// A deliberate false exposes all rows even without the toggle.
			if ( empty( $value ) && ! ( $key === 'wordpress_adv_hidden' && $value === false ) ) {
				continue;
			}
			if ( is_string( $value ) && preg_match( '/^\s*[\[{]/', $value ) ) {
				$decoded = json_decode( $value, true, 32 );
				if ( is_array( $decoded ) ) {
					$value = $decoded;
				}
			}
			if ( 'content_css' === $key ) {
				$value = self::localStyles( $value );
				if ( '' === $value ) {
					continue;
				}
			}
			if ( $key === 'external_plugins' ) {
				$value = self::plugins( $value );
				if ( ! $value ) {
					continue;
				}
			}
			if ( ! is_string( $key ) || ! preg_match( '/^[a-zA-Z][a-zA-Z0-9_]*$/D', $key ) ||
				in_array( $key, array( 'selector', 'target', 'setup', 'init_instance_callback', 'inline', 'elements' ), true ) ) {
				continue;
			}
			if ( is_array( $value ) || is_scalar( $value ) ) {
				$result[ $key ] = $value;
			}
		}
		return $result;
	}
}
