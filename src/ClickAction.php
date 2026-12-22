<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Recognize a few historical integrations as inert data. This is deliberately
 * not a JavaScript parser. No callback, selector or executable text comes from
 * the widget. The browser adapter supplies each call and rechecks its inputs.
 */
final class ClickAction {
	const PROVIDERS = array(
		'PUM.open'                 => 'popup',
		'Calendly.initPopupWidget' => 'calendar',
		'ga'                       => 'analytics',
		'gtag'                     => 'tag',
		'fbq'                      => 'pixel',
		'dataLayer.push'           => 'layer',
	);

	/** The original reader checks the older field first when both are present. */
	public static function source( array $settings ) {
		return $settings['onclick'] ?? $settings['on_click'] ?? '';
	}

	/** Recover an older value without removing the key before a complete edit. */
	public static function upgrade( string $slug, array $data ): array {
		$group    = 'button' === $slug ? 'attributes' : 'settings';
		$settings = $data[ $group ] ?? array();
		if ( is_array( $settings ) && ! array_key_exists( 'on_click', $settings ) && isset( $settings['onclick'] ) ) {
			$data[ $group ]['on_click'] = $settings['onclick'];
		}
		return $data;
	}

	/** A neighboring edit should never rewrite an opaque historical value. */
	public static function saved( array $input, array $old, array $clean ): array {
		$value = $input['on_click'] ?? null;
		if ( ! is_string( $value ) || ! isset( $clean['on_click'] ) ) {
			return $clean;
		}
		$before = $old['on_click'] ?? $old['onclick'] ?? null;
		if ( null === $before && isset( $input['onclick'] ) && is_string( $input['onclick'] ) ) {
			// An imported 1.x document has no persisted baseline yet.
			$value             = $input['onclick'];
			$clean['on_click'] = sanitize_text_field( $value );
		}
		if ( $value === $before ) {
			$clean['on_click'] = $before;
			return $clean;
		}
		// Keep whitespace and literal percent signs when importing plain text.
		// A sanitizer must not turn an unrecognized expression into an action.
		$plain = wp_kses_no_null( wp_check_invalid_utf8( $value ) );
		if ( $plain === $value && false === strpos( $plain, '<' ) ) {
			$clean['on_click'] = $plain;
		} elseif ( self::parse( $clean['on_click'] ) ) {
			$clean['on_click'] = '';
		}
		unset( $clean['onclick'] );
		return $clean;
	}

	private static function literal( string $text ): string {
		return preg_match( '~^\s*(["\'])([a-zA-Z0-9_ .:&/+-]{1,128})\1\s*$~D', $text, $match ) ? $match[2] : '';
	}

	/** One or two named string values only. No unescaping or evaluation. */
	private static function fields( string $text, array $names ): array {
		if ( ! preg_match( '~^\s*\{([^{}]+)\}\s*$~D', $text, $body ) ) {
			return array();
		}
		$result = array();
		foreach ( explode( ',', $body[1] ) as $pair ) {
			$parts = explode( ':', $pair, 2 );
			$key   = self::literal( $parts[0] ) ?: trim( $parts[0] );
			$value = self::literal( $parts[1] ?? '' );
			if ( '' === $value || ! in_array( $key, $names, true ) || isset( $result[ $key ] ) ) {
				return array();
			}
			$result[ $key ] = $value;
		}
		return $result;
	}

	private static function event( string $name ): bool {
		return (bool) preg_match( '/^[a-zA-Z][a-zA-Z0-9_-]{0,63}$/D', $name );
	}

	private static function parameters( string $provider, string $body ): array {
		switch ( $provider ) {
			case 'popup':
				$id = self::literal( $body ) ?: trim( $body );
				return preg_match( '/^[1-9][0-9]{0,8}$/D', $id ) ? array( (int) $id ) : array();
			case 'calendar':
				$url = self::fields( $body, array( 'url' ) )['url'] ?? '';
				return preg_match( '~^https://calendly\.com/[a-zA-Z0-9_-]+(?:/[a-zA-Z0-9_-]+)?/?$~D', $url ) ? array( $url ) : array();
			case 'analytics':
				$parts = array_map( array( self::class, 'literal' ), explode( ',', $body ) );
				if ( in_array( count( $parts ), array( 4, 5 ), true ) && array( 'send', 'event' ) === array_slice( $parts, 0, 2 ) && ! in_array( '', $parts, true ) ) {
					return array_slice( $parts, 2 );
				}
				break;
			case 'tag':
				$parts = explode( ',', $body, 3 );
				$name  = self::literal( $parts[1] ?? '' );
				if ( 'event' === self::literal( $parts[0] ) && self::event( $name ) ) {
					if ( ! isset( $parts[2] ) ) {
						return array( $name );
					}
					$values = self::fields( $parts[2], array( 'event_category', 'event_label' ) );
					if ( $values ) {
						return array( $name, $values );
					}
				}
				break;
			case 'pixel':
				$parts = explode( ',', $body, 2 );
				$name  = self::literal( $parts[1] ?? '' );
				if ( 'track' === self::literal( $parts[0] ) && self::event( $name ) ) {
					return array( $name );
				}
				break;
			case 'layer':
				$name = self::fields( $body, array( 'event' ) )['event'] ?? '';
				if ( self::event( $name ) ) {
					return array( $name );
				}
				break;
		}
		return array();
	}

	public static function parse( $source, bool $check_policy = false ): array {
		if ( ! is_string( $source ) || '' === $source || strlen( $source ) > 1024 ||
			! preg_match( '~^\s*([a-zA-Z.]+)\s*\(([^()]*)\)\s*(?:;\s*(return\s+false\s*;?)?)?\s*$~D', $source, $parts ) ) {
			return array();
		}
		$provider   = self::PROVIDERS[ $parts[1] ] ?? '';
		$parameters = self::parameters( $provider, $parts[2] );
		if ( ! $parameters ) {
			return array();
		}
		// The historical filter may restrict the recognized list. New names
		// cannot register code or change which browser methods are called.
		if ( $check_policy ) {
			$known   = array_map( 'strtolower', array_keys( self::PROVIDERS ) );
			$allowed = apply_filters( 'siteorigin_widgets_onclick_allowlist_functions', $known );
			if ( ! is_array( $allowed ) || ! in_array( strtolower( $parts[1] ), $allowed, true ) ) {
				return array();
			}
		}
		return array_merge( array( $provider, ! empty( $parts[3] ) ), $parameters );
	}

	public static function attributes( $source ): array {
		if ( ! $source || Context::portable() || Context::isPreview() || is_admin() || Context::amp() || ( did_action( 'wp' ) && is_feed() ) ) {
			return array();
		}
		$action = self::parse( $source, true );
		if ( ! $action ) {
			return array();
		}
		wp_enqueue_script( 'sowb-click-actions' );
		return array( 'data-sow-action' => wp_json_encode( $action, JSON_HEX_AMP ) );
	}
}
