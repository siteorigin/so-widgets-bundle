<?php
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\PasswordFields;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Describe data only. Field callbacks and widget instances stay server-side. */
class SiteOrigin_Widgets_Widget_Describer {
	const MAX_WIDGET_DEPTH = 3;

	private $root;
	private $nesting = 0;
	private $stack   = array();

	public static function single() {
		static $describer;
		if ( ! $describer ) {
			$describer = new self();
		}
		return $describer;
	}

	public function get_schema( $widget ) {
		$previous    = array( $this->root, $this->stack );
		$this->root  = $widget;
		$this->stack = array( get_class( $widget ) );
		try {
			return $this->translate_form( $widget->form_options() );
		} finally {
			list( $this->root, $this->stack ) = $previous;
		}
	}

	public function translate_form( $form_options, $depth = 0 ) {
		// Ordinary sections do not count towards the widget-in-widget limit.
		// Their own bound also protects forms with recursive PHP references.
		if ( $this->nesting >= Values::MAX_DEPTH ) {
			return array( 'type' => 'object' );
		}
		++$this->nesting;
		try {
			return $this->fields( (array) $form_options, $depth );
		} finally {
			--$this->nesting;
		}
	}

	private function fields( array $form_options, $depth ) {
		$properties = array();
		foreach ( $form_options as $key => $field ) {
			if ( ! is_array( $field ) || ! empty( $field['hidden'] ) ) {
				continue;
			}
			$schema = $this->translate_field( $field, $depth );
			if ( ! $schema ) {
				continue;
			}
			$properties[ $key ] = $schema;
			if ( ( $field['type'] ?? '' ) === 'media' && ! isset( $form_options[ $key . '_fallback' ] ) ) {
				$properties[ $key . '_fallback' ] = array(
					'type'              => 'string',
					'x-sowb-field-type' => 'media-fallback',
					'description'       => __( 'Alternative file URL when the media ID is unavailable.', 'so-widgets-bundle' ),
				);
			}
		}
		return array(
			'type'       => 'object',
			'properties' => $properties ?: new stdClass(),
		);
	}

	public function translate_field( $field, $depth = 0 ) {
		$type   = $field['type'] ?? '';
		$schema = array( 'type' => 'string' );
		switch ( $type ) {
			case '':
			case 'builder':
			case 'password':
			case 'presets':
			case 'html':
			case 'multiplemedia':
			case 'message':
			case 'label':
				return null;
			case 'toggle':
			case 'section':
			case 'tabs':
				$schema = $this->translate_form( $field['fields'] ?? array(), $depth );
				break;
			case 'widget':
				$class  = $field['class'] ?? '';
				$schema = array( 'type' => 'object' );
				$widget = $depth < self::MAX_WIDGET_DEPTH && is_string( $class ) && ! in_array( $class, $this->stack, true ) ? Catalog::widget( $class ) : null;
				if ( ! $widget ) {
					$schema['description'] = __( 'Embedded widget settings.', 'so-widgets-bundle' );
				} else {
					$this->stack[] = $class;
					try {
						$schema = $this->translate_form( Values::children( $field, $this->root ), $depth + 1 );
					} finally {
						array_pop( $this->stack );
					}
				}
				break;
			case 'repeater':
				$schema = array(
					'type'  => 'array',
					'items' => $this->translate_form( $field['fields'] ?? array(), $depth ),
				);
				break;
			case 'checkbox':
				$schema['type'] = 'boolean';
				break;
			case 'slider':
			case 'number':
				$schema['type'] = 'number';
				foreach ( array(
					'min' => 'minimum',
					'max' => 'maximum',
				) as $attr => $limit ) {
					if ( isset( $field[ $attr ] ) && is_numeric( $field[ $attr ] ) ) {
						$schema[ $limit ] = $field[ $attr ] + 0;
					}
				}
				break;
			case 'media':
				$schema['type']        = 'integer';
				$schema['description'] = __( 'Attachment ID.', 'so-widgets-bundle' );
				break;
			case 'multiple-media':
			case 'multiple_media':
				// An add-to-repeater button updates the target rows, not its own value.
				if ( ! empty( $field['repeater'] ) ) {
					return null;
				}
				$schema = array(
					'type'  => 'array',
					'items' => array( 'type' => 'integer' ),
				);
				break;
			case 'image-radio':
			case 'select':
			case 'radio':
			case 'checkboxes':
			case 'order':
			case 'multi-select':
				if ( ! empty( $field['options'] ) ) {
					$schema['enum'] = array_map( 'strval', array_keys( (array) $field['options'] ) );
				}
				if ( ! empty( $field['multiple'] ) || in_array( $type, array( 'checkboxes', 'order', 'multi-select' ), true ) ) {
					$schema = array(
						'type'  => 'array',
						'items' => $schema,
					);
				}
				break;
			case 'tinymce':
				$schema['format']      = 'html';
				$schema['x-sowb-text'] = true;
				break;
			case 'text':
			case 'textarea':
				$schema['x-sowb-text'] = true;
				break;
			case 'color':
				$schema['format'] = 'color';
				break;
			case 'measurement':
				$schema['pattern'] = '^(?:0|-?(?:0|[1-9][0-9]*)(?:\.[0-9]*[1-9])?(?:px|%|in|cm|mm|em|rem|pt|pc|ex|ch|vw|vh|vmin|vmax))$';
				break;
		}
		$schema['x-sowb-field-type'] = $type;
		foreach ( array(
			'label'       => 'title',
			'description' => 'description',
		) as $key => $attribute ) {
			if ( ! empty( $field[ $key ] ) && is_string( $field[ $key ] ) ) {
				$schema[ $attribute ] = wp_strip_all_tags( $field[ $key ] );
			}
		}
		if ( isset( $field['default'] ) && $schema['type'] !== 'object' && $type !== 'hidden' ) {
			$value = $field['default'];
			if ( in_array( $type, Values::MULTIPLE_MEDIA, true ) ) {
				$schema['default'] = Values::mediaList( $value );
			} elseif ( $schema['type'] === 'boolean' ) {
				$schema['default'] = Values::yes( $value );
			} elseif ( $schema['type'] === 'string' && is_scalar( $value ) ) {
				$schema['default'] = (string) $value;
			} elseif ( $schema['type'] === 'array' && is_array( $value ) ) {
				if ( 'repeater' === $type ) {
					$paths = PasswordFields::paths( array( $field ), $this->root );
					$value = PasswordFields::omit( array( $value ), $paths )[0] ?? array();
				}
				$schema['default'] = Values::safeTree( $value );
			} elseif ( is_numeric( $value ) ) {
				$schema['default'] = $value + 0;
			}
		}
		return $schema;
	}
}
