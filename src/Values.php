<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Interpret the same data contract in blocks, classic widgets, Page Builder
 * and widget previews. Expansion is a read operation and never saves defaults.
 */
final class Values {
	const MAX_DEPTH      = 24;
	const MULTIPLE_MEDIA = array( 'multiple_media', 'multiple-media' );

	public static function text( $value ): string {
		return is_scalar( $value ) ? (string) $value : '';
	}

	/**
	 * Reject unrepresentable selections before casting. Older PHP builds
	 * clamp to PHP_INT_MAX and newer builds also emit a warning.
	 */
	public static function id( $value ): int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : 0;
		}
		if ( ! is_string( $value ) || ! ctype_digit( $value ) ) {
			return 0;
		}
		$digits = ltrim( $value, '0' );
		$limit  = (string) PHP_INT_MAX;
		$width  = strlen( $digits );
		if ( ! $width || $width > strlen( $limit ) || ( $width === strlen( $limit ) && strcmp( $digits, $limit ) > 0 ) ) {
			return 0;
		}
		return (int) $digits;
	}

	/** Direct controls post CSV. Widget data contains an ordered list, including repeats. */
	public static function mediaList( $value ): array {
		if ( is_string( $value ) ) {
			$raw   = trim( $value );
			$value = '[' === substr( $raw, 0, 1 ) ? self::data( $raw ) : explode( ',', $raw );
		}
		$ids = array();
		foreach ( is_array( $value ) ? $value : array( $value ) as $item ) {
			$id = self::id( is_string( $item ) ? trim( $item ) : $item );
			if ( $id ) {
				$ids[] = $id;
			}
		}
		return $ids;
	}

	public static function data( $value ): array {
		if ( is_string( $value ) && $value !== '' ) {
			$value = json_decode( $value, true, 64 );
		}
		return $value instanceof \stdClass ? get_object_vars( $value ) : ( is_array( $value ) ? $value : array() );
	}

	public static function yes( $value ): bool {
		return in_array( $value, array( true, 1, '1', 'on', 'true', 'yes', 'enabled' ), true );
	}

	public static function choices( $value, array $options, $default = '' ) {
		return in_array( $value, $options, true ) ? $value : $default;
	}

	public static function number( $value, $min, $max, $default ) {
		return is_numeric( $value ) && is_finite( (float) $value ) ? min( $max, max( $min, $value + 0 ) ) : $default;
	}

	/** The number field historically applies absolute value after its signed limits. */
	public static function fieldNumber( $input, array $field ) {
		if ( null === $input || '' === $input ) {
			return '';
		}
		if ( ! is_numeric( $input ) || ! is_finite( (float) $input ) ) {
			return false;
		}
		$min = $field['min'] ?? null;
		$max = $field['max'] ?? null;
		if ( is_numeric( $min ) && is_finite( (float) $min ) && $input < $min ) {
			$input = $min;
		}
		if ( ! empty( $input ) && is_numeric( $max ) && is_finite( (float) $max ) && $input > $max ) {
			$input = $max;
		}
		$value = self::number( $input, -PHP_INT_MAX, PHP_INT_MAX, 0 );
		return empty( $field['abs'] ) ? $value : abs( $value );
	}

	/** Preserve historical [width, height] values, including one intentionally blank axis. */
	public static function imageSize( $value ) {
		if ( ! is_array( $value ) ) {
			return sanitize_text_field( self::text( $value ) );
		}
		$pair = array();
		foreach ( array( 'width', 'height' ) as $index => $key ) {
			$axis   = $value[ $index ] ?? $value[ $key ] ?? '';
			$pair[] = is_numeric( $axis ) ? (int) self::number( $axis, 0, 65535, 0 ) : '';
		}
		return $pair;
	}

	public static function children( array $field, $widget = null ): array {
		if ( ( $field['type'] ?? '' ) === 'widget' && isset( $field['class'] ) ) {
			$child = Catalog::widget( $field['class'] );
			if ( $child ) {
				$fields = $child->form_options( $widget );
				if ( isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
					$fields = array_replace( $fields, $field['fields'] );
				}
				if ( is_callable( $field['form_filter'] ?? null ) ) {
					$fields = (array) call_user_func( $field['form_filter'], $fields, $child );
				}
				return $fields;
			}
		}
		if ( ( $field['type'] ?? '' ) === 'toggle' && ! empty( $field['fields'] ) ) {
			return array( 'enabled' => array( 'type' => 'checkbox' ) ) + (array) $field['fields'];
		}
		return (array) ( $field['fields'] ?? array() );
	}

	/** Nested toggles were stored as a container with an open or closed state. */
	private static function toggle( $value, array $field ): array {
		$data                             = self::data( $value );
		$default                          = $field['default'] ?? ( $field['state'] ?? false );
		$defaults                         = self::data( $default );
		$initial                          = $defaults['enabled'] ?? $defaults['state'] ?? $defaults['so_field_container_state'] ?? $default;
		$state                            = $data['enabled'] ?? $data['state'] ?? $data['so_field_container_state'] ?? ( is_scalar( $value ) && $value !== '' ? $value : $initial );
		$data['enabled']                  = $state === 'open' || self::yes( $state );
		$data['so_field_container_state'] = $data['enabled'] ? 'open' : 'closed';
		return $data;
	}

	/** Normalize container types before old instance migrations run. */
	public static function containers( array $fields, $value, int $depth = 0, $widget = null ): array {
		$data = self::data( $value );
		if ( $depth >= self::MAX_DEPTH ) {
			return array();
		}
		foreach ( $fields as $name => $field ) {
			if ( ! isset( $data[ $name ] ) || ! is_array( $field ) ) {
				continue;
			}
			$kind = $field['type'] ?? '';
			if ( $kind === 'repeater' ) {
				$items = array();
				foreach ( self::data( $data[ $name ] ) as $key => $item ) {
					if ( is_array( $item ) || $item instanceof \stdClass ) {
						$items[ $key ] = self::containers( self::children( $field, $widget ), $item, $depth + 1, $widget );
					}
				}
				$data[ $name ] = $items;
			} elseif ( in_array( $kind, array( 'section', 'widget', 'tabs' ), true ) || $kind === 'toggle' && ! empty( $field['fields'] ) ) {
				$source        = $kind === 'toggle' ? self::toggle( $data[ $name ], $field ) : $data[ $name ];
				$data[ $name ] = self::containers( self::children( $field, $widget ), $source, $depth + 1, $widget );
				// Saving the parent also sanitizes nested values. Recover the
				// old Button units before a measurement field assigns pixels.
				if ( $kind === 'widget' && ( $field['class'] ?? '' ) === 'SiteOrigin_Widget_Button_Widget' ) {
					$data[ $name ] = Legacy::upgrade( 'button', $data[ $name ], true );
				}
			}
		}
		return $data;
	}

	/** A compatibility alias cannot replace a real choice or supply a custom value. */
	private static function alias( array $field, $value ) {
		if ( ! is_scalar( $value ) || empty( $field['value_aliases'] ) || ! is_array( $field['value_aliases'] ) ) {
			return $value;
		}
		$alias   = $field['value_aliases'][ (string) $value ] ?? null;
		$options = (array) ( $field['options'] ?? array() );
		if ( is_scalar( $alias ) && ! array_key_exists( (string) $value, $options ) && array_key_exists( (string) $alias, $options ) ) {
			return (string) $alias;
		}
		return $value;
	}

	public static function defaults( array $fields, $value, int $depth = 0, $widget = null ): array {
		if ( $depth >= self::MAX_DEPTH ) {
			return array();
		}
		$data = self::data( $value );
		foreach ( $fields as $name => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$kind = $field['type'] ?? 'text';
			$raw  = $data[ $name ] ?? $field['default'] ?? '';
			if ( $kind === 'repeater' ) {
				$items = array();
				foreach ( self::data( $raw ) as $key => $item ) {
					if ( is_array( $item ) || $item instanceof \stdClass ) {
						$items[ $key ] = self::defaults( self::children( $field, $widget ), $item, $depth + 1, $widget );
					}
				}
				$raw = $items;
			} elseif ( in_array( $kind, array( 'section', 'widget', 'tabs' ), true ) || $kind === 'toggle' && ! empty( $field['fields'] ) ) {
				$source = $kind === 'toggle' ? self::toggle( $raw, $field ) : $raw;
				$raw    = self::defaults( self::children( $field, $widget ), $source, $depth + 1, $widget );
			} elseif ( $kind === 'builder' && $widget && Context::active() === $widget ) {
				$raw = BuilderField::display( $raw );
			} elseif ( in_array( $kind, array( 'checkbox', 'toggle' ), true ) ) {
				$raw = self::yes( $raw );
			} elseif ( 'autocomplete' === $kind ) {
				$raw = self::selection( $raw );
			} elseif ( in_array( $kind, self::MULTIPLE_MEDIA, true ) && empty( $field['repeater'] ) ) {
				$raw = self::mediaList( $raw );
			} elseif ( 'order' === $kind ) {
				$raw = self::order( $raw, $field );
			} elseif ( in_array( $kind, array( 'date-range', 'date_range' ), true ) && DateRange::mode( $field ) ) {
				$raw = DateRange::clean( $raw, DateRange::mode( $field ) );
			} elseif ( in_array( $kind, array( 'checkboxes', 'multi-select', 'date-range', 'date_range' ), true ) || ! empty( $field['multiple'] ) ) {
				$raw = self::data( $raw );
			} elseif ( 'measurement' === $kind && is_numeric( $raw ) && ! empty( $data[ $name . '_unit' ] ) ) {
				$raw = Measurement::clean( $raw, $field, $data[ $name . '_unit' ] );
			} elseif ( 'select' === $kind && is_scalar( $raw ) ) {
				$raw = self::alias( $field, $raw );
			} elseif ( in_array( $kind, array( 'image-size', 'image_size' ), true ) && is_array( $raw ) ) {
				$raw = self::imageSize( $raw );
			} elseif ( ! is_scalar( $raw ) && ! in_array( $kind, array( 'posts', 'location', 'builder' ), true ) ) {
				$raw = '';
			}
			$data[ $name ] = $raw;
		}
		return $data;
	}

	/** A field not in the active schema cannot write new data. */
	public static function clean( array $fields, array $data, array $stored = array(), int $depth = 0, $widget = null, array $passwords = array() ): array {
		if ( $depth >= self::MAX_DEPTH ) {
			return array();
		}
		$out = array();
		foreach ( $fields as $name => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$kind = $field['type'] ?? 'text';
			if ( $kind === 'html' && isset( $field['markup'] ) ) {
				// Instructions are supplied by the extension and have no input value.
				continue;
			}
			$old = $stored[ $name ] ?? null;
			if ( array_key_exists( $name, $data ) ) {
				$value  = $data[ $name ];
				$custom = self::extension( $kind, $widget, $name, $field );
				if ( $custom ) {
					$out[ $name ] = $custom->sanitize( $value, $data, $old );
					$extra        = $custom->sanitize_instance( $data );
					foreach ( $custom->get_related_instance_keys() as $key ) {
						if ( is_string( $key ) && isset( $extra[ $key ] ) && ! isset( $fields[ $key ] ) ) {
							$out[ $key ] = self::safeTree( $extra[ $key ] );
						}
					}
					continue;
				}
				if ( $kind === 'repeater' ) {
					$list     = array();
					$children = self::children( $field, $widget );
					$accounts = 'networks' === $name && 'sow-social-media-buttons' === ( $widget->id_base ?? '' );
					$keyed    = RepeaterRows::keyed( $widget );
					if ( $keyed ) {
						$rows     = array_filter( self::data( $value ), 'is_array' );
						$previous = self::data( $old );
					} else {
						list( $rows, $previous ) = RepeaterRows::align( self::data( $value ), self::data( $old ), $children, $accounts );
					}
					$tracking = $passwords[ $name ]['fields'] ?? array();
					foreach ( $rows as $key => $row ) {
						$item = self::clean( $children, $row, self::data( $previous[ $key ] ?? array() ), $depth + 1, $widget, $tracking );
						if ( $tracking ) {
							// Follow the submitted row even when a sanitizer changes its order.
							$item[ SettingsPasswords::ROW ] = count( $list );
						}
						$list[ $keyed ? $key : count( $list ) ] = $item;
					}
					$out[ $name ] = $list;
				} elseif ( in_array( $kind, array( 'section', 'widget', 'tabs' ), true ) || $kind === 'toggle' && ! empty( $field['fields'] ) ) {
					$source       = $kind === 'toggle' ? self::toggle( $value, $field ) : self::data( $value );
					$out[ $name ] = self::clean( self::children( $field, $widget ), $source, self::data( $old ), $depth + 1, $widget, $passwords[ $name ]['fields'] ?? array() );
				} elseif ( 'measurement' === $kind && isset( $data[ $name . '_unit' ] ) ) {
					$out[ $name ] = Measurement::clean( $value, $field, $data[ $name . '_unit' ] );
				} elseif ( empty( $field['repeater'] ) || ! in_array( $kind, self::MULTIPLE_MEDIA, true ) ) {
					$out[ $name ] = self::field( $value, $field, $old );
				}
				if ( ! empty( $field['sanitize'] ) && array_key_exists( $name, $out ) ) {
					$out[ $name ] = \SiteOrigin_Widget_Field_Factory::filter_value( $out[ $name ], $field['sanitize'], $old );
				}
			}
			if ( in_array( $kind, array( 'image-size', 'image_size' ), true ) ) {
				foreach ( array( '_width', '_height', '_enforce' ) as $suffix ) {
					$companion = $name . $suffix;
					if ( isset( $data[ $companion ] ) ) {
						$out[ $companion ] = $suffix === '_enforce' ? self::yes( $data[ $companion ] ) : (int) self::number( $data[ $companion ], 0, 65535, 0 );
					}
				}
			}
			if ( $kind === 'media' && isset( $data[ $name . '_fallback' ] ) ) {
				$out[ $name . '_fallback' ] = esc_url_raw( self::text( $data[ $name . '_fallback' ] ), array( 'https', 'http' ) );
			}
			if ( $kind === 'tinymce' && isset( $data[ $name . '_selected_editor' ] ) ) {
				$out[ $name . '_selected_editor' ] = self::choices( $data[ $name . '_selected_editor' ], array( 'html', 'tinymce' ), 'tinymce' );
			}
		}
		foreach ( array( '_sow_form_id', 'so_field_container_state' ) as $key ) {
			if ( isset( $data[ $key ] ) ) {
				$out[ $key ] = sanitize_text_field( self::text( $data[ $key ] ) );
			}
		}
		// A preview or a newly imported block may not have a previous instance.
		// Keep the active source even without the optional layout field provider.
		if ( isset( $fields['content_text'], $data['content_type'] ) &&
			in_array( $widget->id_base ?? '', array( 'sow-accordion', 'sow-tabs', 'sow-anything-carousel' ), true ) &&
			in_array( $data['content_type'], array( 'text', 'layout' ), true ) ) {
			if ( ! isset( $fields['content_type'] ) ) {
				$out['content_type'] = $data['content_type'];
			}
			if ( ! isset( $fields['content_layout'] ) && isset( $data['content_layout'] ) ) {
				$out['content_layout'] = BuilderField::sanitize( $data['content_layout'], $stored['content_layout'] ?? null, true );
			}
		}
		// Keep unchanged fields from an unavailable extension on a genuine update.
		foreach ( array_diff_key( $stored, $fields ) as $key => $old ) {
			if ( 'panels_info' === $key || ! array_key_exists( $key, $data ) || isset( $out[ $key ] ) ) {
				continue;
			}
			// Author Box can outlive its optional Recent Posts control. KSES
			// runs both before the comparison and while cleaning this tree.
			$recent = 'recent_posts_widget' === $key && 'sow-author-box' === ( $widget->id_base ?? '' ) &&
				is_array( $old ) && is_array( $data[ $key ] ) && isset( $old['recent_query'], $data[ $key ]['recent_query'] );
			if ( $recent ) {
				$data[ $key ]['recent_query'] = Queries::retained( $data[ $key ]['recent_query'], $old['recent_query'] );
			}
			if ( $old === $data[ $key ] ) {
				$out[ $key ] = self::safeTree( $old );
				if ( $recent ) {
					$out[ $key ]['recent_query'] = Queries::retained( $out[ $key ]['recent_query'], $old['recent_query'] );
				}
			}
		}
		if ( isset( $out['on_click'] ) && ! empty( $fields['on_click']['hidden'] ) &&
			( isset( $fields['id'], $fields['classes'] ) || isset( $fields['submit_id'], $fields['submit_text'] ) ) ) {
			$out = ClickAction::saved( $data, $stored, $out );
		}
		if ( 0 === $depth && is_object( $widget ) && 'SiteOrigin_Widget_Author_Box_Widget' === get_class( $widget ) ) {
			return ImportedAuthor::clean( $fields, $data, $out );
		}
		return $out;
	}

	private static function extension( $kind, $widget, $name, array $options ) {
		if ( ! $widget instanceof \SiteOrigin_Widget ) {
			return null;
		}
		$factory = \SiteOrigin_Widget_Field_Factory::single();
		$class   = $factory->class_name( $kind );
		if ( ! $class || ( new \ReflectionClass( $class ) )->getFileName() === SOW_BUNDLE_DIR . 'src/Fields.php' ) {
			return null;
		}
		return $factory->create_field( $name, $options, $widget );
	}

	public static function safeTree( $value, int $level = 0, bool $layout = false ) {
		if ( $layout && $value instanceof \stdClass ) {
			$value = get_object_vars( $value );
		}
		if ( $level >= self::MAX_DEPTH || is_object( $value ) || is_resource( $value ) ) {
			return null;
		}
		if ( is_array( $value ) ) {
			$clean = array();
			foreach ( $value as $key => $item ) {
				if ( ! in_array( $key, array( '__proto__', 'prototype', 'constructor' ), true ) ) {
					$clean[ $key ] = self::safeTree( $item, $level + 1, $layout );
				}
			}
			return $clean;
		}
		if ( ! is_string( $value ) ) {
			return $value;
		}
		$clean = wp_kses_post( $value );
		// The child widget will escape a plain title, address or query later.
		// Keep literal ampersands only when KSES changed nothing else.
		if ( $layout && false === strpos( $value, '<' ) && $clean === str_replace( '&', '&amp;', $value ) ) {
			return $value;
		}
		return $clean;
	}

	/**
	 * Some older destination controls use text inputs rather than a post
	 * picker. sanitize_text_field() removes URL-encoded bytes. Keep custom
	 * protocols on links, media protocols on sources and bare contact values
	 * until the selected network determines their scheme.
	 */
	private static function destination( string $text, string $format ): string {
		$text = trim( $text );
		if ( 'web' === $format ) {
			return esc_url_raw( $text, array( 'https', 'http' ) );
		}
		if ( 'social' === $format && ( is_email( $text ) || preg_match( '/^\+?[\d ().-]+$/D', $text ) ) ) {
			return $text;
		}
		if ( preg_match( '/^post:\s*(\d+)$/', $text, $post ) ) {
			return 'post: ' . $post[1];
		}
		$url = sow_esc_url_raw( $text );
		return ( 'http://' . $text ) === $url ? $text : $url;
	}

	/**
	 * A shortcode can be the entire URL or one piece of a path or query.
	 * Array query keys and bracketed IPv6 hosts are ordinary URL syntax.
	 */
	public static function shortcodeLink( string $value ): bool {
		return false !== strpos( $value, '[' ) && preg_match( '/\[[\p{L}_][\p{L}\p{N}_.-]*(?:\s+[^\[\]]*)?\/?\](?![=\[])/u', $value );
	}

	/** Even the multi-value autocomplete control stores one comma-delimited string. */
	public static function selection( $input ): string {
		return is_array( $input ) ? implode( ',', array_filter( array_map( array( self::class, 'text' ), $input ), 'strlen' ) ) : self::text( $input );
	}

	/** The 1.x order control submitted CSV and stored an array, sometimes with gaps. */
	public static function order( $input, array $field ): array {
		if ( is_string( $input ) ) {
			$list  = ltrim( $input );
			$input = preg_match( '/^[\[{]/', $list ) ? self::data( $list ) : explode( ',', $list );
		}
		$options = (array) ( $field['options'] ?? array() );
		$result  = array();
		foreach ( (array) $input as $index => $item ) {
			$key = trim( self::text( $item ) );
			if ( is_int( $index ) && $index >= 0 && '' !== $key && ( ! $options || array_key_exists( $key, $options ) ) ) {
				$result[ $index ] = sanitize_text_field( $key );
			}
		}
		return $result;
	}

	public static function field( $value, array $field, $old = null ) {
		$type    = $field['type'] ?? 'text';
		$text    = self::text( $value );
		$options = (array) ( $field['options'] ?? array() );
		if ( 'autocomplete' === $type ) {
			// Term slugs may contain percent-encoded non-Latin characters.
			return wp_strip_all_tags( wp_kses_no_null( wp_check_invalid_utf8( self::selection( $value ) ) ), true );
		}
		if ( in_array( $type, self::MULTIPLE_MEDIA, true ) ) {
			return '' === $value || null === $value ? '' : self::mediaList( $value );
		}
		if ( 'order' === $type ) {
			return '' === $value || null === $value ? '' : self::order( $value, $field );
		}
		if ( ! empty( $field['multiple'] ) || $type === 'checkboxes' || $type === 'multi-select' ) {
			$result = array();
			foreach ( (array) $value as $selection ) {
				if ( is_scalar( $selection ) && ( ! $options || array_key_exists( $selection, $options ) ) ) {
					$result[] = sanitize_text_field( (string) $selection );
				}
			}
			return array_values( array_unique( $result ) );
		}
		switch ( $type ) {
			case 'checkbox':
			case 'toggle':
				return self::yes( $value );
			case 'number':
				$number = self::fieldNumber( $value, $field );
				return false === $number ? '' : $number;
			case 'slider':
				if ( ! empty( $field['abs'] ) && is_numeric( $value ) ) {
					$value = abs( $value + 0 );
				}
				return self::number( $value, $field['min'] ?? -PHP_INT_MAX, $field['max'] ?? PHP_INT_MAX, '' );
			case 'link':
				if ( ! empty( $field['allow_shortcode'] ) && self::shortcodeLink( $text ) ) {
					// These are instructions for the destination provider. Let it see
					// the original quotes, spaces and percent escapes at render time.
					$text = trim( wp_check_invalid_utf8( $text ) );
					if ( preg_match( '/[<>\x00-\x1F]/', $text ) ) {
						return '';
					}
					return ( '[' === $text[0] || sow_esc_url_raw( $text ) ) ? $text : '';
				}
				// Older selectors also stored the bare ID. Do not turn it into a hostname.
				if ( ( ! empty( $field['single'] ) || ! empty( $field['readonly'] ) ) && self::id( $text ) ) {
					return $text;
				}
				return preg_match( '/^post:\s*(\d+)$/', trim( $text ), $post ) ? 'post: ' . $post[1] : sow_esc_url_raw( $text );
			case 'image_shape':
			case 'image-shape':
				// An inactive provider can return on a subsequent edit. A dormant
				// name alone can never select a file or cause a mask to render.
				if ( $old === $text && preg_match( '/^[a-zA-Z0-9_-]+$/D', $text ) ) {
					return $text;
				}
				return \SiteOrigin_Widget_Image_Shapes::single()->is_valid_shape( $text ) ? $text : 'circle';
			case 'image-size':
			case 'image_size':
				return self::imageSize( $value );
			case 'media':
				return is_numeric( $text ) ? self::id( $value ) : esc_url_raw( $text, array( 'http', 'https' ) );
			case 'icon':
				return sanitize_html_class( $text );
			case 'color':
				return Css::color( $text );
			case 'measurement':
				return Measurement::clean( $text, $field );
			case 'multi_measurement':
			case 'multi-measurement':
				return Css::length( $text, 4 );
			case 'radio':
			case 'image-radio':
			case 'image_radio':
			case 'presets':
			case 'select':
				if ( 'select' === $type && $old !== $text ) {
					$text = self::alias( $field, $text );
				}
				if ( ! empty( $field['allow_missing_taxonomy'] ) && Terms::missing( $text, $options ) ) {
					return $text;
				}
				if ( $options && ! array_key_exists( $text, $options ) && $old !== $text ) {
					return 'select' === $type ? self::alias( $field, $field['default'] ?? '' ) : ( $field['default'] ?? '' );
				}
				return sanitize_text_field( $text );
			case 'tinymce':
			case 'html':
			case 'code':
				return current_user_can( 'unfiltered_html' ) ? $text : wp_kses_post( $text );
			case 'textarea':
				return empty( $field['allow_html'] ) ? sanitize_textarea_field( $text ) : wp_kses_post( $text );
			case 'posts':
				if ( is_array( $value ) ) {
					// The additional query needs its literal ampersand separators.
					return self::safeTree( Queries::retained( $value, $old ), 0, true );
				}
				// Preserve percent-encoded query values and the legacy separator.
				return wp_strip_all_tags( Queries::retained( $text, $old ) );
			case 'date-range':
			case 'date_range':
				return DateRange::clean( $value, DateRange::mode( $field ) );
			case 'location':
				return self::safeTree( $value );
			case 'builder':
				return BuilderField::sanitize( $value, $old );
			default:
				if ( 'text' === $type && ! empty( $field['url_format'] ) ) {
					return self::destination( $text, self::text( $field['url_format'] ) );
				}
				if ( empty( $field['allow_html'] ) ) {
					return sanitize_text_field( $text );
				}
				// Preserve literal percent sequences, repeated spaces and raw or
				// encoded ampersands when a plain label passes through the editor.
				return false === strpos( $text, '<' ) ? wp_kses_no_null( wp_check_invalid_utf8( $text ) ) : wp_kses_post( $text );
		}
	}
}
