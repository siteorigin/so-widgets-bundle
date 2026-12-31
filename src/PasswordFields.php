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

	/** Empty arrays and objects, unlike an empty scalar, select a widget-wide preset in JavaScript. */
	private static function widgetScope( string $scope, $option ): bool {
		if ( '' !== $scope ) {
			return 'widget' === $scope;
		}
		$changes = $option instanceof \stdClass ? ( $option->values ?? null ) : ( is_array( $option ) ? ( $option['values'] ?? null ) : null );
		return ! in_array( $changes, array( null, false, '', 0, 0.0 ), true );
	}

	private static function changes( $updates, array $paths ) {
		return self::group(
			$updates,
			array(
				'rows'   => false,
				'fields' => $paths,
			)
		);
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
			$scope   = Values::text( $field['preset_scope'] ?? '' );
			$options = $field['options'] ?? array();
			$items   = is_array( $options ) || $options instanceof \stdClass ? Values::data( $options ) : array();
			foreach ( array( 'presets', 'values' ) as $property ) {
				$source = $field[ $property ] ?? null;
				if ( ! is_array( $source ) && ! $source instanceof \stdClass ) {
					continue;
				}
				$map = Values::data( $source );
				foreach ( $map as $id => $changes ) {
					$global     = self::widgetScope( $scope, $items[ $id ] ?? null );
					$map[ $id ] = self::changes( $changes, $global ? $root : $paths );
				}
				$fields[ $key ][ $property ] = is_array( $source ) ? $map : (object) $map;
			}
			foreach ( $items as $id => $option ) {
				if ( ! is_array( $option ) && ! $option instanceof \stdClass ) {
					continue;
				}
				$entry = Values::data( $option );
				if ( isset( $entry['values'] ) ) {
					$entry['values'] = self::changes( $entry['values'], self::widgetScope( $scope, $entry ) ? $root : $paths );
					$items[ $id ]    = is_array( $option ) ? $entry : (object) $entry;
				}
			}
			if ( $items ) {
				$fields[ $key ]['options'] = is_array( $options ) ? $items : (object) $items;
			}
		}
		return $fields;
	}
}
