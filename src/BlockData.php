<?php
use SiteOrigin\Widgets\RepeaterRows;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Normalize structured edits at a separate boundary from normal WP editing.
 * A partial patch never needs to re-interpret saved HTML as new input.
 */
class SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data {
	const MAX_DEPTH = 16;

	/**
	 * Square brackets encoded as named, decimal or hexadecimal entities.
	 * Only a complete numeric character reference can match. An encoded
	 * ampersand can precede it after repeated HTML serialization.
	 */
	const ENCODED_BRACKET = '~&(?:(?:amp|#(?:0*38|x0*26));)*+(?:[lr](?:sqb|brack);|#(?:0*9[13](?![0-9])|x0*5[bd](?![a-f0-9]));?)~i';

	public static function neutralize_shortcodes( $text ) {
		if ( ! is_string( $text ) ) {
			return $text;
		}
		$text = preg_replace_callback(
			self::ENCODED_BRACKET,
			static function ( $item ) {
				return preg_match( '/(?:#0*91|#x0*5b|lbrack|lsqb);?$/iD', $item[0] ) ? '[' : ']';
			},
			$text
		);
		return strtr(
			$text,
			array(
				'[' => '［',
				']' => '］',
			)
		);
	}

	public static function normalize( $value, $depth = 0 ) {
		if ( $depth > self::MAX_DEPTH ) {
			throw new InvalidArgumentException( 'Too many levels in the supplied widget.' );
		}
		if ( $value instanceof JsonSerializable ) {
			return self::normalize( $value->jsonSerialize(), $depth + 1 );
		}
		if ( $value instanceof stdClass ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? $value : null;
		}
		$result = array();
		foreach ( $value as $key => $item ) {
			$normalized = self::normalize( $item, $depth + 1 );
			if ( $normalized !== null ) {
				$result[ $key ] = $normalized;
			}
		}
		return $result;
	}

	public static function assert_patch_keys( array $patch, $depth = 0 ) {
		if ( $depth > self::MAX_DEPTH ) {
			throw new InvalidArgumentException( 'Too many levels in the supplied widget.' );
		}
		foreach ( $patch as $key => $value ) {
			if ( ! preg_match( '/^[a-z0-9_-]+$/iD', $key ) || in_array( $key, array( '__proto__', 'constructor', 'prototype' ), true ) ) {
				throw new InvalidArgumentException( 'Unknown field name.' );
			}
			if ( is_array( $value ) ) {
				self::assert_patch_keys( $value, $depth + 1 );
			}
		}
	}

	public static function merge( array $stored, array $patch ): array {
		foreach ( $patch as $key => $value ) {
			if ( $value && is_array( $value ) && isset( $stored[ $key ] ) && is_array( $stored[ $key ] ) ) {
				$stored[ $key ] = self::merge( $stored[ $key ], $value );
			} else {
				$stored[ $key ] = $value;
			}
		}
		return $stored;
	}

	public static function leaf_paths( array $patch, array $prefix = array() ): array {
		$paths = array();
		foreach ( $patch as $key => $value ) {
			$path = array_merge( $prefix, array( $key ) );
			if ( is_array( $value ) && $value ) {
				foreach ( self::leaf_paths( $value, $path ) as $child ) {
					$paths[] = $child;
				}
			} else {
				$paths[] = $path;
			}
		}
		return $paths;
	}

	public static function paths_overlap( array $path, array $paths ) {
		foreach ( $paths as $candidate ) {
			$length = min( count( $path ), count( $candidate ) );
			if ( array_slice( $candidate, 0, $length ) === array_slice( $path, 0, $length ) ) {
				return true;
			}
		}
		return false;
	}

	public static function get_path( array $data, array $path, &$found ) {
		$found = false;
		foreach ( $path as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return null;
			}
			$data = $data[ $key ];
		}
		$found = true;
		return $data;
	}

	private static function confidential( $name ): bool {
		return (bool) preg_match( '/(^|_)(secret|secretkey|api_key|password|token|authorization)(_|$)/i', $name );
	}

	public static function redact( array $values ): array {
		foreach ( $values as $key => $item ) {
			if ( self::confidential( $key ) ) {
				unset( $values[ $key ] );
			} elseif ( is_array( $item ) ) {
				$values[ $key ] = self::redact( $item );
			}
		}
		return $values;
	}

	private static function scrub( array $schema, array $patch ): array {
		$out = array();
		foreach ( $patch as $name => $input ) {
			$field = $schema[ $name ] ?? array();
			if ( ! $field && substr( $name, -9 ) === '_fallback' && ( $schema[ substr( $name, 0, -9 ) ]['type'] ?? '' ) === 'media' ) {
				$field = array( 'type' => 'link' );
			}
			$type = $field['type'] ?? '';
			if ( ! $type || ! empty( $field['hidden'] ) || self::confidential( $name ) ||
				in_array( $name, array( 'on_click', 'onclick', 'panels_info' ), true ) ||
				in_array( $type, array( 'builder', 'code', 'hidden', 'html', 'password' ), true ) ) {
				throw new InvalidArgumentException( 'This setting cannot be updated here.' );
			}
			if ( in_array( $type, Values::MULTIPLE_MEDIA, true ) ) {
				// Keep partial-update positions until the submitted IDs have been
				// merged with the stored list. Repeater buttons have no data.
				if ( ! empty( $field['repeater'] ) || ! is_array( $input ) ) {
					throw new InvalidArgumentException( 'A list of attachment IDs was expected.' );
				}
				$out[ $name ] = array();
				foreach ( $input as $offset => $item ) {
					$id = Values::id( $item );
					if ( ! is_int( $offset ) || $offset < 0 || ! $id ) {
						throw new InvalidArgumentException( 'Invalid attachment selection.' );
					}
					$out[ $name ][ $offset ] = $id;
				}
			} elseif ( $type === 'repeater' ) {
				if ( ! is_array( $input ) ) {
					throw new InvalidArgumentException( 'A collection was expected.' );
				}
				$out[ $name ] = array();
				foreach ( $input as $offset => $item ) {
					if ( ! is_int( $offset ) || $offset < 0 || ! is_array( $item ) ) {
						throw new InvalidArgumentException( 'Invalid collection item.' );
					}
					$out[ $name ][ $offset ] = self::scrub( Values::children( $field ), $item );
				}
			} elseif ( in_array( $type, array( 'section', 'tabs', 'widget' ), true ) || $type === 'toggle' && ! empty( $field['fields'] ) ) {
				if ( ! is_array( $input ) ) {
					throw new InvalidArgumentException( 'A group of settings was expected.' );
				}
				$out[ $name ] = self::scrub( Values::children( $field ), $input );
			} else {
				if ( is_string( $input ) ) {
					$input = self::neutralize_shortcodes( wp_kses_post( $input ) );
				} elseif ( is_array( $input ) ) {
					if ( empty( $field['multiple'] ) && ! in_array( $type, array( 'checkboxes', 'order', 'multi-select', 'date-range', 'date_range' ), true ) ) {
						throw new InvalidArgumentException( 'A single field value was expected.' );
					}
					foreach ( $input as &$item ) {
						$item = self::neutralize_shortcodes( sanitize_text_field( Values::text( $item ) ) );
					}
					unset( $item );
				}
				$out[ $name ] = Values::field( $input, $field );
			}
		}
		return $out;
	}

	/**
	 * Keep the distinction between omission and submission throughout update().
	 * Walk its output, so a field a widget deliberately removed stays absent.
	 * The timestamp belongs to the widget, never to the caller.
	 */
	private static function reconcile( array $updated, array $stored, array $sent, int $depth = 0 ): array {
		if ( $depth > self::MAX_DEPTH ) {
			throw new InvalidArgumentException( 'Too many levels in the updated widget.' );
		}
		foreach ( $updated as $name => $value ) {
			$provided = array_key_exists( $name, $sent );
			$existed  = array_key_exists( $name, $stored );
			if ( ! $provided && $existed && '_sow_form_timestamp' !== $name && ( ! is_array( $stored[ $name ] ) || ! is_array( $value ) ) ) {
				// Preserve original line endings, checkbox representations and
				// array keys, even for legacy sparse repeated fields.
				$updated[ $name ] = $stored[ $name ];
			} elseif ( is_array( $value ) ) {
				$updated[ $name ] = self::reconcile(
					$value,
					isset( $stored[ $name ] ) && is_array( $stored[ $name ] ) ? $stored[ $name ] : array(),
					isset( $sent[ $name ] ) && is_array( $sent[ $name ] ) ? $sent[ $name ] : array(),
					$depth + 1
				);
			} elseif ( is_string( $value ) ) {
				$updated[ $name ] = self::neutralize_shortcodes( wp_kses_post( $value ) );
			} elseif ( ! is_scalar( $value ) && null !== $value ) {
				throw new InvalidArgumentException( 'Invalid widget result.' );
			}
		}
		return $updated;
	}

	public static function patch( array $attrs, $changes ) {
		$class  = Values::text( $attrs['widgetClass'] ?? '' );
		$widget = SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $class );
		if ( ! $widget instanceof SiteOrigin_Widget ) {
			return new WP_Error( 'sowb_widget_unavailable', __( 'The widget is unavailable.', 'so-widgets-bundle' ), array( 'status' => 404 ) );
		}
		try {
			$raw = self::normalize( $changes );
			if ( ! is_array( $raw ) || ! $raw ) {
				throw new InvalidArgumentException( 'Provide widget fields to change.' );
			}
			self::assert_patch_keys( $raw );
			$patch   = self::scrub( $widget->form_options(), $raw );
			$stored  = Values::data( $attrs['widgetData'] ?? array() );
			$updated = RepeaterRows::updatePatch( $widget, self::merge( $stored, $patch ), $stored );
			if ( ! is_array( $updated ) ) {
				throw new InvalidArgumentException( 'Invalid widget result.' );
			}
			$attrs['widgetData'] = self::reconcile( $updated, $stored, $patch );
		} catch ( InvalidArgumentException $failure ) {
			return new WP_Error( 'sowb_widget_data_invalid', __( 'Provide valid editable widget fields.', 'so-widgets-bundle' ), array( 'status' => 400 ) );
		}
		$attrs['widgetMarkup'] = '';
		$attrs['widgetIcons']  = array();
		return $attrs;
	}
}
