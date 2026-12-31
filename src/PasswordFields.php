<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Extensions can name a password control anything. Follow declared fields,
 * including their copies in group defaults and preset updates.
 */
final class PasswordFields {
	public static function paths( array $fields, $widget = null, array $parents = array(), int $depth = 0 ): array {
		$paths = array();
		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$type = $field['type'] ?? '';
			if ( 'password' === $type ) {
				$paths[ $key ] = true;
				continue;
			}
			if ( ! in_array( $type, array( 'widget', 'section', 'tabs', 'toggle', 'repeater' ), true ) ) {
				continue;
			}
			$child  = $widget;
			$stack  = $parents;
			$nested = (array) ( $field['fields'] ?? array() );
			// The editor has already resolved widget controls and applied each
			// form filter. Only raw schemas need the child widget lookup.
			if ( 'widget' === $type && $widget && ! empty( $field['class'] ) ) {
				if ( in_array( $field['class'], $stack, true ) ) {
					$paths[ $key ] = true;
					continue;
				}
				$stack[] = $field['class'];
				$nested  = Values::children( $field, $widget );
				$child   = Catalog::widget( $field['class'] );
			}
			if ( $depth + 1 >= Values::MAX_DEPTH ) {
				$paths[ $key ] = true;
				continue;
			}
			if ( ! $nested ) {
				continue;
			}
			$children = self::paths( $nested, $child, $stack, $depth + 1 );
			if ( $children ) {
				$paths[ $key ] = array(
					'rows'   => 'repeater' === $type,
					'fields' => $children,
				);
			}
		}
		return $paths;
	}

	/** Preserve sparse row keys and explicit JSON object and array shapes. */
	private static function group( $value, array $path ) {
		$encoded = is_string( $value ) && in_array( substr( ltrim( $value ), 0, 1 ), array( '[', '{' ), true );
		if ( $encoded ) {
			$value = json_decode( $value );
		}
		if ( ! is_array( $value ) && ! $value instanceof \stdClass ) {
			return is_scalar( $value ) ? $value : null;
		}
		$items = Values::data( $value );
		if ( $path['rows'] ) {
			foreach ( $items as $key => $row ) {
				$items[ $key ] = self::group(
					$row,
					array(
						'rows'   => false,
						'fields' => $path['fields'],
					)
				);
			}
		} else {
			$items = self::omit( $items, $path['fields'] );
		}
		$result = is_array( $value ) ? $items : (object) $items;
		return $encoded ? wp_json_encode( $result ) : $result;
	}

	public static function omit( array $data, array $paths ): array {
		foreach ( $paths as $key => $path ) {
			if ( true === $path ) {
				unset( $data[ $key ] );
			} elseif ( isset( $data[ $key ] ) ) {
				$data[ $key ] = self::group( $data[ $key ], $path );
			}
		}
		return $data;
	}

	public static function schema( array $fields ): array {
		$paths = self::paths( $fields );
		return $paths ? self::controls( $fields, $paths, $paths ) : $fields;
	}

	private static function controls( array $fields, array $paths, array $root ): array {
		foreach ( $fields as $key => $field ) {
			$path = $paths[ $key ] ?? null;
			if ( true === $path ) {
				unset( $fields[ $key ]['default'], $fields[ $key ]['presets'], $fields[ $key ]['values'], $fields[ $key ]['options'] );
				continue;
			}
			if ( $path && isset( $field['default'] ) ) {
				$fields[ $key ]['default'] = self::group( $field['default'], $path );
			}
			if ( ! empty( $field['fields'] ) ) {
				$fields[ $key ]['fields'] = self::controls( $field['fields'], $path['fields'] ?? array(), $root );
			}
			// Match applyPreset in the editor. A preset can target sibling
			// fields or the entire widget even when the selector is nested.
			$scope = $field['preset_scope'] ?? '';
			foreach ( array( 'presets', 'values' ) as $property ) {
				if ( ! is_array( $field[ $property ] ?? null ) ) {
					continue;
				}
				foreach ( $field[ $property ] as $id => $changes ) {
					$global                             = 'widget' === $scope || ( ! $scope && isset( $field['options'][ $id ]['values'] ) );
					$fields[ $key ][ $property ][ $id ] = self::group(
						$changes,
						array(
							'rows'   => false,
							'fields' => $global ? $root : $paths,
						)
					);
				}
			}
			foreach ( (array) ( $field['options'] ?? array() ) as $id => $option ) {
				if ( is_array( $field['options'] ) && is_array( $option ) && isset( $option['values'] ) ) {
					$fields[ $key ]['options'][ $id ]['values'] = self::group(
						$option['values'],
						array(
							'rows'   => false,
							'fields' => 'siblings' === $scope ? $paths : $root,
						)
					);
				}
			}
		}
		return $fields;
	}
}
