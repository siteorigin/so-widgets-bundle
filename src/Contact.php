<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Contact {
	const CLASSIC_PREFIX = 'sow-contact-form-field';

	/** Terms and recipients can be identical for multiple visible copies. */
	private static function position( string $signature, bool $advance ): string {
		static $counts = array();
		$request       = ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' ? 'submit' : 'show';
		$key           = get_current_blog_id() . ':' . $request . ':' . $signature;
		$slot          = 1 + ( $counts[ $key ] ?? 0 );
		if ( $advance ) {
			$counts[ $key ] = $slot;
		}
		return (string) $slot;
	}

	/** Template variables are requested before a form's controls are emitted. */
	public static function acceptsNext( string $signature ): bool {
		return ! isset( $_POST['sowb_position'] ) || $_POST['sowb_position'] === self::position( $signature, false );
	}

	/** Stable names for HTTP, unique element IDs for each occurrence on the page. */
	public static function named( array $fields, $namer = null ): array {
		$rows = apply_filters( 'siteorigin_widgets_contact_fields', $fields );
		$rows = Values::defaults( array( 'fields' => Catalog::schema( 'contact' )['fields'] ), array( 'fields' => $rows ) )['fields'];
		$list = array();
		$seen = array();
		foreach ( $rows as $index => $field ) {
			// WordPress encodes non-Latin slugs. Those percent escapes also
			// belong in the HTTP field name sent back by the browser.
			$label         = $field['label'] ?: (string) $index;
			$slug          = sanitize_title( $label );
			$seen[ $slug ] = 1 + ( $seen[ $slug ] ?? 0 );
			$name          = $namer ? $namer( $label ) : $slug . '-' . $seen[ $slug ];
			$list[ $name ] = $field;
		}
		return $list;
	}

	public static function signature( array $data, array $fields ): string {
		foreach ( $fields as $key => $field ) {
			// A prefill is transient and can change when the form is submitted.
			unset( $fields[ $key ]['value'] );
		}
		return substr( wp_hash( get_the_ID() . '|' . wp_json_encode( array( $data['settings'], $fields ) ) ), 0, 20 );
	}

	/** HTTP names are local to a form. Theme selectors and label targets
	 * must be unique across all forms, including those printed by templates.
	 * A label like "Trip 1" can also collide with an option of "Trip". */
	public static function controlId( string $prefix, string $name, array $field ): string {
		static $reserved = array();
		static $next     = array();
		$stem            = $prefix . '-' . preg_replace( '/-[0-9]+$/D', '', $name );
		$id              = $prefix . '-' . $name;
		$group           = in_array( $field['type'], array( 'checkboxes', 'radio' ), true );
		$search          = 'select' === $field['type'] && ! empty( $field['multiple_select'] );
		$count           = ( $group || $search ) ? count( $field['options'] ?? array() ) : 0;
		while ( true ) {
			$keys = array( $id => true );
			for ( $index = 0; $index < $count; ++$index ) {
				$keys[ $id . ( $search ? '-choice-' : '-' ) . $index ] = true;
			}
			if ( ! array_intersect_key( $keys, $reserved ) ) {
				$reserved += $keys;
				return $id;
			}
			$next[ $stem ] = ( $next[ $stem ] ?? 1 ) + 1;
			$id            = $stem . '-' . $next[ $stem ];
		}
	}

	private static function choiceId( string $id, int $index ): string {
		// Extensions can also instantiate a single control with its own ID.
		$numbered = 0 === strpos( $id, self::CLASSIC_PREFIX . '-' );
		return 0 === $index && ! $numbered ? $id : $id . '-' . $index;
	}

	public static function controls( array $data, array $fields, string $id, $result, array &$targets = array() ): string {
		$override = apply_filters( 'siteorigin_widgets_contact_form_field_output', '', array_values( $fields ), ContactSubmission::feedback( $result ), $data );
		if ( is_string( $override ) && $override !== '' ) {
			return $override;
		}
		$body = '';
		foreach ( $fields as $name => $field ) {
			$control          = self::controlId( $id, $name, $field );
			$targets[ $name ] = in_array( $field['type'], array( 'checkboxes', 'radio' ), true ) ? self::choiceId( $control, 0 ) : $control;
			$body            .= self::field( $data, $field, $name, $control, (array) $result );
		}
		return $body;
	}

	public static function view( array $data, array $args, bool $portable ): string {
		$title  = $data['display_title'] ? Html::title( $data['title'], $args ) : '';
		$fields = self::named( $data['fields'] );
		if ( ! $portable && Context::amp() && function_exists( 'amp_is_canonical' ) && ! amp_is_canonical() ) {
			$destination = get_permalink();
			if ( $destination ) {
				return $title . Html::link( $destination, esc_html__( 'Open the contact form', 'so-widgets-bundle' ), false, array( 'rel' => 'noamphtml' ) );
			}
		}
		if ( $portable ) {
			$message = __( 'The contact form is currently unavailable.', 'so-widgets-bundle' );
			return $title . Html::tag( 'p', array(), esc_html( apply_filters( 'siteorigin_widgets_contact_fallback', $message, $data ) ) );
		}
		$preview = is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || Context::isPreview();
		$hash    = self::signature( $data, $fields );
		$widget  = Context::active();
		if ( $widget instanceof \SiteOrigin_Widgets_ContactForm_Widget ) {
			$widget->instance_hash = $hash;
		}
		$id = wp_unique_id( 'contact-form-' . $hash . '-' );
		// The ordinal only routes the response to its copy. The server-side
		// form signature and WordPress nonce still select and validate the form.
		$slot          = $preview ? '' : self::position( $hash, true );
		$for_this_copy = ! isset( $_POST['sowb_position'] ) || $_POST['sowb_position'] === $slot;
		$result        = $preview || ! $for_this_copy ? array(
			'success'   => false,
			'errors'    => array(),
			'values'    => array(),
			'submitted' => false,
		) : ContactSubmission::read( $hash, $data, $fields );
		$settings      = $data['settings'];
		$design        = $data['design'];
		$global        = Catalog::widget( 'contact' )->get_global_settings();
		$scroll        = empty( $global['scrollto'] ) ? '0' : '1';
		$offset        = Css::length( apply_filters( 'siteorigin_widgets_contact_scrollto_offset', 0 ) );
		if ( $result['success'] ) {
			$message = apply_filters( 'siteorigin_widgets_contact_success_message', $settings['success_message'], $data );
			return $title . Html::wrap(
				'sow-contact-form-success sow-contact-submitted',
				wp_kses_post( $message ),
				ContactStyle::typography( $design['success'] ) + self::box( $design['success'], true ) + array( 'scroll-margin-top' => $offset ),
				array(
					'id'          => $id,
					'role'        => 'status',
					'data-scroll' => $scroll,
					'tabindex'    => '-1',
				)
			);
		}
		$body = '';
		if ( ! $preview ) {
			$body .= self::hidden( 'sowb_contact', $hash );
			$body .= self::hidden( 'sowb_position', $slot );
			$body .= self::hidden( 'sowb_check', wp_create_nonce( 'sowb_contact_' . $hash ) );
		}
		$prefix   = ! $preview && Context::legacy() ? self::CLASSIC_PREFIX : $id;
		$targets  = array();
		$controls = self::controls( $data, $fields, $prefix, $result, $targets );
		$errors   = $result['errors'];
		if ( $errors ) {
			$summary = '';
			foreach ( $errors as $name => $message ) {
				$text = esc_html( Values::text( $message ) );
				if ( isset( $fields[ $name ] ) ) {
					$target = $targets[ $name ] ?? $id . '-' . $name;
					$text   = Html::link( '#' . $target, esc_html( $fields[ $name ]['label'] ) . ' — ' . $text );
				}
				$summary .= '<li>' . $text . '</li>';
			}
			$body .= Html::wrap(
				'sow-form-errors',
				'<ul>' . $summary . '</ul>',
				self::errorStyle( $design['errors'] ) + array( 'scroll-margin-top' => $offset ),
				array(
					'role'     => 'alert',
					'tabindex' => '-1',
				)
			);
		}
		if ( $settings['required_field_indicator'] ) {
			$notice = esc_html( $settings['required_field_indicator_message'] );
			$body  .= '<p class="sow-required-message">' . ( Context::legacy() ? '<em>' . $notice . '</em>' : $notice ) . '</p>';
		}
		$body .= $controls;
		if ( ! $preview ) {
			$body    .= self::spamControls( $data['spam'] );
			$feedback = ContactSubmission::feedback( $result );
			$body    .= Html::action( 'siteorigin_widgets_contact_before_submit', $data, $feedback );
		}
		$submit  = $design['submit'];
		$styled  = Values::yes( $submit['styled'] );
		$wrapper = 'sow-submit-wrapper';
		if ( $styled ) {
			$wrapper .= ' sow-submit-styled';
			if ( Context::legacy() && '' === Values::text( $submit['background_gradient'] ) ) {
				// A clear setting left the background to the theme. Zero is an
				// explicit request for a solid fill.
				$wrapper .= ' sow-submit-theme-background';
			}
			if ( ContactStyle::percent( $submit['inset_highlight'] ) ) {
				$wrapper .= ' sow-submit-highlight';
			}
		}
		$caption = Values::text( $settings['submit_text'] );
		if ( '' === trim( $caption ) ) {
			$caption = __( 'Contact Us', 'so-widgets-bundle' );
		}
		$button = Html::tag(
			'button',
			array(
				'type'     => 'submit',
				'class'    => 'sow-submit',
				'disabled' => $preview,
				'style'    => $styled ? self::button( $submit ) : array(),
			) + ( $preview ? array() : ClickAction::attributes( ClickAction::source( $settings ) ) ) + ( $data['_sow_submit'] ?? array() ),
			esc_html( $caption )
		);
		$body  .= Html::wrap( $wrapper, $button, Context::legacy() && ! $styled ? array() : array( 'text-align' => Css::align( $submit['align'] ) ) );
		if ( ! $preview ) {
			$body .= Html::action( 'siteorigin_widgets_contact_after_submit', $data, $feedback );
		}
		$style = self::box( $design['container'] ) + array(
			'color'             => Css::color( $design['container']['text_color'] ),
			'--sow-focus-width' => Css::length( $design['focus']['width'] ),
			'--sow-focus-color' => Css::color( $design['focus']['color'] ),
			'--sow-focus-style' => self::border( $design['focus']['style'] ),
		);
		if ( Context::legacy() ) {
			$style['--sow-option-width'] = Css::length( $design['labels']['width'] );
			$style['--sow-option-color'] = Css::color( $design['labels']['color'] );
			$style['--sow-option-align'] = Css::align( $design['labels']['align'] );
			$style['padding']            = $style['padding'] === '' ? '10px' : $style['padding'];
			$style['border-width']       = $style['border-width'] === '' ? '1px' : $style['border-width'];
			$style['border-color']       = $style['border-color'] ?: '#c0c0c0';
		}
		$label      = Values::choices( $design['labels']['position'], array( 'left', 'right', 'above', 'below', 'inside' ), 'above' );
		$responsive = Responsive::classes( 'contact', $data );
		return $title . Html::tag(
			$preview ? 'div' : 'form',
			array(
				'id'          => $id,
				'class'       => 'sow-contact-form sow-labels-' . $label . $responsive . ( Context::legacy() ? ' sow-contact-classic' : '' ) . ( $result['submitted'] ? ' sow-contact-submitted' : '' ),
				'method'      => $preview ? '' : 'post',
				'data-scroll' => $scroll,
				'aria-label'  => $data['title'] ?: __( 'Contact', 'so-widgets-bundle' ),
				'style'       => $style,
			),
			$body
		);
	}

	public static function encodeBrackets( string $control ): string {
		return Html::literalBrackets( $control );
	}

	/** Links in a consent choice belong outside the input and retain their own hit target. */
	public static function inline( string $value ): string {
		$allowed         = array_fill_keys( array( 'b', 'br', 'code', 'em', 'i', 'small', 'strong', 'sub', 'sup', 'u' ), array() );
		$allowed['a']    = array_fill_keys( array( 'href', 'title', 'target', 'rel' ), true );
		$allowed['span'] = array( 'class' => true );
		$safe            = wp_kses( $value, $allowed );
		if ( stripos( $safe, '<a' ) === false ) {
			return $safe;
		}
		$links = new \WP_HTML_Tag_Processor( $safe );
		while ( $links->next_tag( 'A' ) ) {
			$target = $links->get_attribute( 'target' );
			if ( $target === '_blank' ) {
				$rel = preg_split( '/\s+/', strtolower( Values::text( $links->get_attribute( 'rel' ) ) ), -1, PREG_SPLIT_NO_EMPTY );
				$links->set_attribute( 'rel', implode( ' ', array_unique( array_merge( array( 'noopener' ), array_diff( $rel, array( 'opener' ) ) ) ) ) );
			} elseif ( $target !== '_self' && $target !== null ) {
				$links->remove_attribute( 'target' );
			}
		}
		return $links->get_updated_html();
	}

	/** Compare exactly what the browser receives, including entities and line breaks. */
	public static function optionValue( $value ): string {
		$raw = wp_check_invalid_utf8( Values::text( $value ) );
		return str_replace( array( "\r\n", "\r" ), "\n", html_entity_decode( $raw, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	public static function label( string $id, string $label, array $settings, bool $required, bool $group = false, bool $hidden = false ): string {
		$position = sanitize_html_class( Values::text( $settings['position'] ?? 'above' ) );
		$marker   = '<span class="sow-form-field-required" aria-hidden="true">*</span>';
		$content  = esc_html( $label ) . ( $required ? ' ' . $marker : '' );
		$type     = ContactStyle::typography( $settings );
		if ( Context::legacy() ) {
			// Earlier labels inherited the line box of the theme. Only the text
			// inside the label used the chosen family, weight and size.
			$content = Html::tag( 'strong', array( 'style' => $type ), $content );
			$type    = array( 'color' => $type['color'] );
		}
		$group_label = $group && Context::legacy();
		return Html::tag(
			$group ? ( $group_label ? 'span' : 'legend' ) : 'label',
			array(
				'id'    => $group_label ? $id . '-group-label' : '',
				'for'   => $group ? '' : $id,
				'class' => 'sow-form-field-label sow-form-field-label-' . $position . ( $hidden ? ' screen-reader-text' : '' ),
				'style' => $type + array(
					'text-align' => Css::align( $settings['align'] ?? '' ),
					'width'      => Css::length( $settings['width'] ?? '' ),
				),
			),
			$content
		);
	}

	public static function field( array $data, array $field, string $name, string $id, array $result ): string {
		$type     = $field['type'];
		$design   = $data['design'];
		$labels   = $design['labels'];
		$options  = $design['fields'];
		$required = $field['required']['required'];
		$group    = in_array( $type, array( 'checkboxes', 'radio' ), true );
		$inside   = $labels['position'] === 'inside' && ! $group && ( Context::legacy() || ! ( $type === 'select' && $field['multiple_select'] ) );
		$multi    = $type === 'select' && $field['multiple_select'] || $type === 'checkboxes';
		$prefill  = empty( $result['submitted'] ) && isset( $field['value'] );
		$values   = (array) ( $result['values'][ $name ] ?? ( $prefill ? $field['value'] : array() ) );
		$values   = array_map( array( Values::class, 'text' ), $values );
		$invalid  = isset( $result['errors'][ $name ] );
		$label    = self::label( $id, $field['label'], $labels, $data['settings']['required_field_indicator'] && $required, $group, $inside && ! $multi );
		$value    = $multi || count( $values ) > 1 ? $values : ( $values ? reset( $values ) : '' );
		$control  = \SiteOrigin_Widget_ContactForm_Field_Base::display(
			$type,
			array(
				'field'            => $field,
				'field_id'         => $id,
				'field_name'       => $name,
				'value'            => $value,
				'show_placeholder' => $inside,
				'label'            => $field['label'] . ( $data['settings']['required_field_indicator'] && $required ? '*' : '' ),
				'has_description'  => $field['description'] !== '',
				'sow_invalid'      => $invalid,
				'sow_has_value'    => ! empty( $result['submitted'] ) || $prefill,
				'sow_style'        => self::box( $options, true ) + ContactStyle::typography( $options ) + array(
					'border-radius'   => TypeStyle::pixels( $options['border_radius'], Context::legacy() ? '' : '0px' ),
					'height'          => ( Context::legacy() && 'select' === $type ) ? '' : Css::length( $type === 'textarea' ? $options['height_textarea'] : $options['height'] ),
					'--sow-field-max' => Css::length( $options['max_width'] ),
				),
			)
		);
		$control  = self::encodeBrackets( $control );
		$control  = apply_filters( 'siteorigin_widgets_contact_field_html', $control, $field, $name, $value, $id, $data );
		if ( $field['description'] ) {
			$description = $design['descriptions'];
			$control    .= Html::tag(
				'small',
				array(
					'id'    => $id . '-description',
					'class' => 'sow-form-field-description',
					'style' => ContactStyle::typography( $description ) + array(
						'font-style' => Values::choices( $description['style'], array( 'normal', 'italic' ) ),
						'margin-top' => Css::length( $description['top_margin'] ),
					),
				),
				self::inline( $field['description'] )
			);
		}
		if ( $invalid ) {
			$control .= Html::wrap( 'sow-error', esc_html( Values::text( $result['errors'][ $name ] ) ), self::errorStyle( $design['errors'] ), array( 'id' => $id . '-error' ) );
		}
		$margin  = array( 'margin' => Css::length( $options['multi_margin'], 4 ) );
		$legacy  = Context::legacy();
		$control = Html::wrap( 'sow-field-container', $control, $legacy ? $margin : array() );
		$below   = $legacy && 'below' === $labels['position'];
		// Named groups let the caption follow the choices in Classic's below
		// layout. A legend would always render before the first choice.
		$role = $group && $legacy ? ( 'radio' === $type ? 'radiogroup' : 'group' ) : '';
		return Html::tag(
			$group && ! $legacy ? 'fieldset' : 'div',
			array(
				'role'            => $role,
				'aria-labelledby' => $role ? $id . '-group-label' : '',
				'class'           => 'sow-form-field sow-form-field-' . sanitize_html_class( $type ),
				'style'           => $legacy ? array() : $margin,
			),
			$below ? $control . $label : $label . $control
		);
	}

	public static function input( string $type, array $args ): string {
		$field          = (array) ( $args['field'] ?? array() );
		$name           = Values::text( $args['field_name'] ?? '' );
		$id             = Values::text( $args['field_id'] ?? '' );
		$required       = ! empty( $field['required']['required'] );
		$group          = in_array( $type, array( 'checkboxes', 'radio' ), true );
		$multi          = $type === 'select' && ! empty( $field['multiple_select'] ) || $type === 'checkboxes';
		$inside         = ! empty( $args['show_placeholder'] );
		$attribute_type = in_array( $type, array( 'tel', 'email', 'number' ), true ) ? 'text' : $type;
		$values         = array_map( array( Values::class, 'text' ), (array) ( $args['value'] ?? array() ) );
		$has_value      = isset( $args['sow_has_value'] ) ? $args['sow_has_value'] : ! empty( $values );
		$common         = array(
			'name'     => $name . ( $multi ? '[]' : '' ),
			'required' => $required && $type !== 'checkboxes',
		) + \SiteOrigin_Widget_ContactForm_Field_Base::attributes( $attribute_type, $args );
		$attr           = $common + array(
			'id'          => $id,
			'class'       => 'sow-text-field',
			'placeholder' => $inside && $type !== 'select' ? Values::text( $args['label'] ?? '' ) : '',
			'style'       => $args['sow_style'] ?? array(),
		);
		$value          = reset( $values );
		$value          = $value === false ? '' : $value;
		if ( $group || $type === 'select' ) {
			$control      = '';
			$selected_any = false;
			foreach ( array_values( (array) ( $field['options'] ?? array() ) ) as $index => $entry ) {
				$option       = Values::text( $entry['value'] ?? '' );
				$identity     = self::optionValue( $option );
				$selected     = $has_value ? in_array( $identity, $values, true ) : ! empty( $entry['default'] );
				$selected_any = $selected_any || $selected;
				if ( $group ) {
					$key   = self::choiceId( $id, $index );
					$input = '<input' . Html::attrs(
						$common + array(
							'id'      => $key,
							'type'    => $type === 'radio' ? 'radio' : 'checkbox',
							'value'   => $option,
							'checked' => $selected,
						)
					) . '>';
					if ( $type === 'checkboxes' ) {
						$label    = Html::tag( 'label', array( 'for' => $key ), self::inline( $option ) );
						$control .= Html::tag( 'span', array( 'class' => 'sow-choice' ), $input . ' ' . $label );
					} else {
						$control .= Html::tag(
							'label',
							array(
								'for'   => $key,
								'class' => 'sow-choice',
							),
							$input . ' ' . esc_html( $option )
						);
					}
				} else {
					$control .= Html::tag(
						'option',
						array(
							'value'    => $option,
							'selected' => $selected,
						),
						esc_html( $option )
					);
				}
			}
			if ( ! $group ) {
				if ( ! $multi ) {
					$caption = $inside ? esc_html( Values::text( $field['label'] ?? '' ) ) : '';
					$control = '<option value=""' . Html::attrs(
						array(
							'selected' => ! $selected_any,
							'disabled' => $required,
						)
					) . '>' . $caption . '</option>' . $control;
				}
				if ( $multi && ! is_admin() && ! Context::amp() && ! Context::isPreview() ) {
					Assets::styles( 'contact-select' );
					wp_enqueue_script( 'sowb-contact-select' );
					// Translators: %s is one selected choice in the contact form.
					$attr['data-sow-choices']     = __( 'Remove %s', 'so-widgets-bundle' );
					$attr['data-sow-empty']       = __( 'No matching choices', 'so-widgets-bundle' );
					$attr['data-sow-required']    = __( 'Select one or more options.', 'so-widgets-bundle' );
					$attr['data-sow-placeholder'] = $inside ? Values::text( $args['label'] ?? '' ) : '';
				}
				$control = Html::tag( 'select', $attr + array( 'multiple' => $multi ), $control );
			}
		} elseif ( $type === 'textarea' ) {
			$control = Html::tag( 'textarea', $attr + array( 'rows' => 10 ), esc_textarea( $value ) );
		} else {
			$control = '<input' . Html::attrs(
				$attr + array(
					'type'         => Values::choices( $type, array( 'tel', 'email', 'number' ), 'text' ),
					'readonly'     => ! empty( $field['readonly'] ),
					'autocomplete' => Values::choices( $type, array( 'name', 'email', 'tel' ) ),
					'value'        => $value,
				)
			) . '>';
		}
		return $control;
	}

	private static function hidden( string $key, string $value ): string {
		return '<input' . Html::attrs(
			array(
				'type'  => 'hidden',
				'name'  => $key,
				'value' => $value,
			)
		) . '>';
	}

	/** Really Simple CAPTCHA accepts RGB triples and provides its own temporary file lifecycle. */
	public static function simpleProvider( array $settings ) {
		if ( empty( $settings['enabled'] ) || ! class_exists( 'ReallySimpleCaptcha' ) || ! function_exists( 'imagettftext' ) ) {
			return null;
		}
		$provider = new \ReallySimpleCaptcha();
		foreach ( array(
			'color'      => 'fg',
			'background' => 'bg',
		) as $key => $property ) {
			$hex = ltrim( sanitize_hex_color( Values::text( $settings[ $key ] ?? '' ) ) ?? '', '#' );
			if ( strlen( $hex ) === 3 ) {
				$hex = preg_replace( '/([a-fA-F0-9])/', '$1$1', $hex );
			}
			if ( strlen( $hex ) === 6 ) {
				$provider->$property = array_map( 'hexdec', str_split( $hex, 2 ) );
			}
		}
		$provider = apply_filters( 'siteorigin_widgets_contact_really_simple_captcha', $provider );
		return $provider instanceof \ReallySimpleCaptcha ? $provider : null;
	}

	private static function simpleImage( array $settings ): string {
		$fallback = '<p role="status">' . esc_html__( 'The image verification service is unavailable. Please try again later.', 'so-widgets-bundle' ) . '</p>';
		$provider = self::simpleProvider( $settings );
		if ( ! $provider ) {
			return $fallback;
		}
		$prefix = (string) wp_rand( 100000000, 999999999 );
		$image  = $provider->generate_image( $prefix, $provider->generate_random_word() );
		if ( ! is_string( $image ) || ! $image ) {
			return $fallback;
		}
		$source  = wp_normalize_path( trailingslashit( $provider->tmp_dir ) . $image );
		$uploads = wp_get_upload_dir();
		$roots   = array(
			$uploads['basedir'] => $uploads['baseurl'],
			WP_PLUGIN_DIR       => plugins_url(),
			WP_CONTENT_DIR      => content_url(),
		);
		foreach ( $roots as $root => $url ) {
			$folder = wp_normalize_path( trailingslashit( $root ) );
			if ( strpos( $source, $folder ) === 0 ) {
				$image_url = trailingslashit( $url ) . substr( $source, strlen( $folder ) );
				return self::hidden( 'sowb_simple_id', $prefix ) . '<label>' . esc_html__( 'Enter the letters shown', 'so-widgets-bundle' ) .
					'<img alt="" src="' . esc_url( $image_url ) . '"><input name="sowb_simple_answer" required autocomplete="off"></label>';
			}
		}
		$provider->remove( $prefix );
		return $fallback;
	}

	private static function spamControls( array $spam ): string {
		$output = '';
		if ( $spam['honeypot'] ) {
			$output .= '<span hidden aria-hidden="true"><input type="text" name="sowb_leave_blank" autocomplete="off" tabindex="-1"></span>';
		}
		if ( $spam['browser_check'] ) {
			$output .= self::hidden( 'sowb_browser', '0' ) . '<noscript>' . self::hidden( 'sowb_browser', '1' ) . '</noscript>';
		}
		if ( $spam['simple']['enabled'] ) {
			$output .= self::simpleImage( $spam['simple'] );
		}
		$options = $spam['recaptcha'];
		$version = Recaptcha::version( $options );
		if ( $version && ! Recaptcha::enabled( $options ) ) {
			return $output . Html::tag( 'p', array( 'class' => 'sow-error' ), esc_html__( 'The verification service is unavailable. Please try again later.', 'so-widgets-bundle' ) );
		}
		if ( $version ) {
			$site    = 'v3' === $version ? $options['site_key_v3'] : $options['site_key'];
			$output .= Html::wrap(
				'sow-recaptcha',
				'',
				array(),
				array(
					'data-error'   => __( 'CAPTCHA could not be loaded. Please reload this page.', 'so-widgets-bundle' ),
					'data-sitekey' => $site,
					'data-version' => $version,
					'data-theme'   => $options['theme'],
					'data-type'    => $options['type'],
					'data-size'    => $options['size'],
				)
			);
		}
		return $output;
	}

	private static function border( $style ): string {
		return Values::choices( $style, array( 'none', 'solid', 'dashed', 'dotted', 'double', 'groove', 'ridge', 'inset', 'outset', 'hidden' ) );
	}

	private static function box( array $settings, bool $complete_border = false ): array {
		$rules = array(
			'padding'          => Css::length( $settings['padding'] ?? '', 4 ),
			'background-color' => Css::color( $settings['background'] ?? $settings['background_color'] ?? '' ),
			'border-style'     => self::border( $settings['border_style'] ?? '' ),
			'border-width'     => Css::length( $settings['border_width'] ?? '' ),
			'border-color'     => Css::color( $settings['border_color'] ?? '' ),
		);
		// Do not introduce a default browser border for an incomplete field or success box.
		if ( $complete_border && ( ! $rules['border-color'] || ! $rules['border-style'] || $rules['border-width'] === '' ) ) {
			unset( $rules['border-color'], $rules['border-style'], $rules['border-width'] );
		}
		return $rules;
	}

	private static function errorStyle( array $settings ): array {
		return self::box( $settings ) + array(
			'margin' => Css::length( $settings['margin'] ),
			'color'  => Css::color( $settings['text_color'] ),
		);
	}

	private static function button( array $settings ): array {
		$depth     = $settings['background_gradient'];
		$highlight = ContactStyle::percent( $settings['inset_highlight'] );
		$box       = self::box( $settings );
		if ( Context::legacy() ) {
			$box['padding'] = ContactStyle::buttonPadding( $box['padding'] );
			if ( '' === Values::text( $depth ) ) {
				unset( $box['background-color'] );
			} elseif ( ContactStyle::gradient( $settings['background_color'], $depth ) ) {
				$box['background-color'] = 'transparent';
			}
		}
		return $box + array(
			'--sow-submit-shade'       => ContactStyle::gradient( $settings['background_color'], $depth ),
			'--sow-submit-hover-shade' => ContactStyle::gradient( $settings['background_color_hover'], $depth ),
			'--sow-submit-inset'       => $highlight ? $highlight / 100 : '',
			'color'                    => Css::color( $settings['text_color'] ),
			'width'                    => Css::length( $settings['width'] ),
			'font-size'                => ContactStyle::readable( $settings['font_size'] ),
			'font-weight'              => Values::choices( $settings['weight'], array( 'normal', '500', 'bold' ) ),
			'border-radius'            => Css::length( $settings['border_radius'] ),
			'--sow-hover-border'       => Css::color( $settings['border_color_hover'] ?: $settings['border_color'] ),
			'--sow-hover-bg'           => Css::color( $settings['background_color_hover'] ?: $settings['background_color'] ),
			'--sow-hover-text'         => Css::color( $settings['text_color_hover'] ?: $settings['text_color'] ),
		);
	}
}
