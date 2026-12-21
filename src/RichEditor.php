<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Build options for the classic visual editor shipped with this WordPress. */
final class RichEditor {
	private static function toolbar( $hook, array $buttons, $id ) {
		$names = apply_filters( $hook, $buttons, $id );
		return implode( ',', array_filter( is_array( $names ) ? $names : $buttons, 'is_string' ) );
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

	public static function settings( string $id, array $field ): array {
		if ( ! user_can_richedit() ) {
			return array();
		}
		$rows    = array(
			array( 'formatselect', 'bold', 'italic', 'bullist', 'numlist', 'blockquote', 'alignleft', 'aligncenter', 'alignright', 'link', 'unlink', 'wp_more', 'wp_adv' ),
			array( 'strikethrough', 'hr', 'forecolor', 'pastetext', 'removeformat', 'charmap', 'outdent', 'indent', 'undo', 'redo', 'wp_help' ),
			array(),
			array(),
		);
		$initial = array();
		foreach ( $rows as $index => $buttons ) {
			$number                         = $index + 1;
			$initial[ 'toolbar' . $number ] = self::toolbar( $index ? 'mce_buttons_' . $number : 'mce_buttons', $buttons, $id );
		}
		$initial['plugins']          = '';
		$initial['external_plugins'] = apply_filters( 'mce_external_plugins', array(), $id );
		$initial['content_css']      = '';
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
