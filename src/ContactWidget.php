<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Contact;
use SiteOrigin\Widgets\ContactSubmission;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Recaptcha;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Public template API. Submissions and field markup use the same paths as the live widget. */
class SiteOrigin_Widgets_ContactForm_Widget extends SiteOrigin_Bundled_Widget {
	const DESIGN_SECTIONS = array( 'container', 'labels', 'fields', 'descriptions', 'errors', 'submit', 'focus', 'success' );

	public $instance_hash;
	private $label_counts = array();

	public function get_widget_form() {
		$schema                              = parent::get_widget_form();
		$fields                              = &$schema['fields']['fields'];
		$fields['label']['allow_html']       = true;
		$fields['description']['allow_html'] = true;
		$fields['options']['fields']['value']['allow_html'] = true;
		$credential_notice                                  = __( 'A key entered here is saved with the form and visible to its editors. Leave this blank if your site supplies a server-side key.', 'so-widgets-bundle' );
		foreach ( array( 'secret_key', 'secret_key_v3' ) as $key ) {
			$schema['spam']['fields']['recaptcha']['fields'][ $key ]['description'] = $credential_notice;
		}
		return $schema;
	}

	public function initialize() {
		// Extensions may replace the body filter or remove it entirely.
		static $registered = false;
		if ( ! $registered ) {
			add_filter( 'siteorigin_widgets_contact_body', array( $this, 'format_email_body' ), 10, 2 );
			$registered = true;
		}
	}

	public static function single() {
		return Catalog::widget( 'contact' );
	}

	public function enqueue_widget_scripts() {
		Assets::frontend( 'contact' );
	}

	public function get_template_variables( $instance, $args ) {
		$data      = $this->form_data( $instance );
		$captcha   = $data['spam']['recaptcha'];
		$variables = array(
			'onclick'           => '',
			'result'            => false,
			'recaptcha'         => self::is_recaptcha_enabled( $captcha ),
			'submit_attributes' => array( 'data-js-key' => wp_unique_id( 'sow-submit-' ) ),
			'honeypot'          => $data['spam']['honeypot'],
		);
		if ( ! empty( $data['settings']['submit_id'] ) ) {
			$variables['submit_attributes']['id'] = sanitize_html_class( $data['settings']['submit_id'] );
		}
		if ( $variables['recaptcha'] && 'v2' === Recaptcha::version( $captcha ) ) {
			$variables['recaptcha_v2'] = array(
				'sitekey' => $captcha['site_key'],
				'theme'   => $captcha['theme'],
				'type'    => $captcha['type'],
				'size'    => $captcha['size'],
			);
		}
		// A passive rendering (e.g. saving fallback HTML) cannot submit mail.
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) === 'POST' && empty( $args['sow_portable'] ) && ! Context::amp() && ! Context::isPreview() ) {
			$variables['result'] = $this->contact_form_action( $data );
		}
		return $variables;
	}

	public function sanitize_multiple_emails( $value ) {
		return implode( ',', array_map( 'sanitize_email', preg_split( '/[,;]/', Values::text( $value ) ) ) );
	}

	public static function is_recaptcha_enabled( $settings, $use_v3 = false ) {
		$settings = (array) $settings;
		return ( ! $use_v3 || 'v3' === Recaptcha::version( $settings ) ) && Recaptcha::enabled( $settings );
	}

	public function design_setting( $instance, $section, $setting, $default = '' ) {
		$value = $instance['design'][ $section ][ $setting ] ?? null;
		return is_scalar( $value ) ? $value : $default;
	}

	public function name_from_label( $label, $post_vars = array() ) {
		$slug = sanitize_title( Values::text( $label ) );
		if ( $post_vars ) {
			foreach ( array_keys( (array) $post_vars ) as $key ) {
				if ( preg_match( '/^' . preg_quote( $slug, '/' ) . '(?:-[0-9]+)?$/D', (string) $key ) ) {
					return (string) $key;
				}
			}
			return $slug;
		}
		$this->label_counts[ $slug ] = ( $this->label_counts[ $slug ] ?? 0 ) + 1;
		return $slug . '-' . $this->label_counts[ $slug ];
	}

	private function form_data( $instance ) {
		return $this->add_defaults( $this->form_options(), (array) $instance );
	}

	public function render_form_fields( $fields, $result, $instance ) {
		$data = $this->form_data( $instance );
		$rows = Contact::named( (array) $fields, array( $this, 'name_from_label' ) );
		echo Contact::controls( $data, $rows, Contact::CLASSIC_PREFIX, $result );
	}

	public function encode_brackets( $html ) {
		return Contact::encodeBrackets( Values::text( $html ) );
	}

	public function render_form_field( $field, $errors, $label_position, $instance, $indicate_required_fields, $i = 0 ) {
		$data = $this->form_data( array( 'fields' => array( $field ) ) + (array) $instance );
		if ( empty( $data['fields'][0] ) ) {
			return;
		}
		$data['settings']['required_field_indicator'] = (bool) $indicate_required_fields;
		$data['design']['labels']['position']         = Values::text( $label_position );
		$row  = $data['fields'][0];
		$name = Values::text( $row['name'] ?? '' ) ?: $this->name_from_label( $row['label'] ?: $i );
		echo Contact::field(
			$data,
			$row,
			$name,
			Contact::controlId( Contact::CLASSIC_PREFIX, $name, $row ),
			array(
				'errors'    => (array) $errors,
				'submitted' => false,
			)
		);
	}

	public function render_form_label( $field_id, $label, $position, $indicate_as_required = false ) {
		echo Contact::label( Values::text( $field_id ), Values::text( $label ), array( 'position' => Values::text( $position ) ), (bool) $indicate_as_required );
	}

	public function contact_form_action( $instance ) {
		$data                = $this->form_data( $instance );
		$fields              = Contact::named( $data['fields'] );
		$this->instance_hash = Contact::signature( $data, $fields );
		if ( ! Contact::acceptsNext( $this->instance_hash ) ) {
			return false;
		}
		$result = ContactSubmission::read( $this->instance_hash, $data, $fields );
		return ContactSubmission::feedback( $result );
	}

	public function validate_mail( $email_fields ) {
		$errors = array();
		if ( empty( $email_fields['email'] ) ) {
			$errors['email'] = __( 'A valid email is required', 'so-widgets-bundle' );
		} elseif ( ! is_email( Values::text( $email_fields['email'] ) ) ) {
			$errors['email'] = __( 'The email address is invalid', 'so-widgets-bundle' );
		}
		if ( ! isset( $email_fields['subject'] ) ) {
			$errors['subject'] = __( 'Missing subject', 'so-widgets-bundle' );
		}
		return $errors;
	}

	public function spam_check( $post_vars, $email_fields, $instance ) {
		$data = $this->form_data( $instance );
		$mail = (array) $email_fields + array(
			'email'   => '',
			'subject' => '',
			'message' => array(),
		);
		return ContactSubmission::spam( (array) $post_vars, $mail, $data, Contact::signature( $data, Contact::named( $data['fields'] ) ) );
	}

	public function send_mail( $email_fields, $instance ) {
		return ContactSubmission::send( (array) $email_fields, $this->form_data( $instance ) );
	}

	public static function sanitize_header( $value ) {
		return sanitize_text_field( Values::text( $value ) );
	}

	public function format_email_body( $body, $subject ) {
		$charset = get_bloginfo( 'charset' ) ?: 'UTF-8';
		return '<!DOCTYPE html><html lang="' . esc_attr( get_bloginfo( 'language' ) ) . '"><head>' .
			'<meta charset="' . esc_attr( $charset ) . '"><meta name="viewport" content="width=device-width, initial-scale=1">' .
			'<title>' . esc_html( self::sanitize_header( $subject ) ) . '</title></head><body>' .
			wp_kses_post( Values::text( $body ) ) . '</body></html>';
	}
}
