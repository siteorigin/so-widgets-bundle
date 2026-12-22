<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A posted repeater uses its new order. Pair each item with at most one
 * stored item before the ordinary field validators inspect prior values.
 */
final class RepeaterRows {
	private static $partial;

	/** Partial requests address saved indices. They never imply a reorder. */
	public static function updatePatch( \SiteOrigin_Widget $widget, array $merged, array $stored ) {
		$before        = self::$partial;
		self::$partial = $widget;
		try {
			return BuilderField::updateBlock( $widget, $merged, $stored );
		} finally {
			self::$partial = $before;
		}
	}

	public static function keyed( $widget ): bool {
		return null !== $widget && self::$partial === $widget;
	}

	private static function extra( array $row, array $fields ): array {
		$values = array_diff_key( $row, $fields );
		unset( $values['panels_info'], $values['icon_name'], $values['so_field_container_state'] );
		foreach ( $values as $name => $unused ) {
			if ( ! is_string( $name ) || preg_match( '/^(?:_sow_|sowb_)|_(?:unit|fallback|selected_editor)$/D', $name ) ) {
				unset( $values[ $name ] );
			}
		}
		ksort( $values );
		return $values;
	}

	/** A repeated signature on either side is deliberately inconclusive. */
	private static function signatures( array $rows, array $fields, bool $accounts ): array {
		$keys = array();
		foreach ( $rows as $index => $row ) {
			$extra  = self::extra( $row, $fields );
			$tokens = array();
			if ( $accounts ) {
				$name = Legacy::networkName( $row['name'] ?? '' );
				$url  = trim( Values::text( $row['url'] ?? '' ) );
				if ( '' !== $name ) {
					if ( '' !== $url ) {
						$tokens['account'] = array( $name, $url );
					}
					$tokens['network'] = $name;
				}
			}
			if ( $extra ) {
				$tokens['extra'] = $extra;
			}
			foreach ( $tokens as $kind => $token ) {
				$json = wp_json_encode( $token );
				if ( ! is_string( $json ) ) {
					continue;
				}
				$key                   = hash( 'sha256', $json );
				$keys[ $kind ][ $key ] = array_key_exists( $key, $keys[ $kind ] ?? array() ) ? null : $index;
			}
		}
		return $keys;
	}

	public static function align( array $rows, array $prior, array $fields, bool $accounts ): array {
		$rows  = array_filter( $rows, 'is_array' );
		$prior = array_filter( $prior, 'is_array' );
		if ( ! $rows || ! $prior || $rows === $prior ) {
			return array( $rows, $prior );
		}
		$original = self::signatures( $prior, $fields, $accounts );
		if ( ! $original ) {
			return array( $rows, $prior );
		}
		$current = self::signatures( $rows, $fields, $accounts );
		$result  = array();
		$used    = array();
		foreach ( array( 'account', 'network', 'extra' ) as $kind ) {
			foreach ( $current[ $kind ] ?? array() as $signature => $index ) {
				$key = $original[ $kind ][ $signature ] ?? null;
				if ( null === $index || null === $key || isset( $result[ $index ] ) || isset( $used[ $key ] ) ) {
					continue;
				}
				$source = $prior[ $key ];
				if ( 'network' === $kind && ! empty( $source['url'] ) && ! empty( $rows[ $index ]['url'] ) ) {
					continue;
				}
				if ( $accounts && 'extra' === $kind && Legacy::networkName( $source['name'] ?? '' ) !== Legacy::networkName( $rows[ $index ]['name'] ?? '' ) ) {
					continue;
				}
				if ( 'extra' !== $kind ) {
					// An older Social Media Buttons form may omit extension
					// controls. Only data from this stored account may fill them.
					$rows[ $index ] = self::extra( $source, $fields ) + $rows[ $index ];
				}
				$result[ $index ] = $source;
				$used[ $key ]     = true;
			}
		}
		foreach ( $rows as $key => $row ) {
			if ( ! isset( $result[ $key ] ) && ! isset( $used[ $key ] ) && isset( $prior[ $key ] ) ) {
				// A new or ambiguous network must not inherit hidden fields
				// simply because it occupies the old account's position.
				$result[ $key ] = $accounts ? array_intersect_key( $prior[ $key ], $fields ) : $prior[ $key ];
			}
		}
		return array( $rows, $result );
	}
}
