<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A submission can address only the form already selected by the page.
 * Field names, allowed choices and mail destinations come from that instance.
 */
final class ContactSubmission {
	private static $processed = array();

	public static function read( string $id, array $form, array $fields ): array {
		$empty = array(
			'success'   => false,
			'submitted' => false,
			'errors'    => array(),
			'values'    => array(),
		);
		if ( ( $_SERVER['REQUEST_METHOD'] ?? '' ) !== 'POST' || is_admin() || is_preview() || wp_doing_ajax() ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) || Context::isPreview() ||
			( $_POST['sowb_contact'] ?? '' ) !== $id ) {
			return $empty;
		}
		if ( isset( self::$processed[ $id ] ) ) {
			return self::$processed[ $id ];
		}
		$result                 = $empty;
		$result['submitted']    = true;
		self::$processed[ $id ] = $result;
		$posted                 = wp_unslash( $_POST );
		if ( ! wp_verify_nonce( Values::text( $posted['sowb_check'] ?? '' ), 'sowb_contact_' . $id ) ) {
			$result['errors']['form'] = __( 'The form has expired. Reload the page to try again.', 'so-widgets-bundle' );
			self::$processed[ $id ]   = $result;
			return $result;
		}

		$mail     = array( 'message' => array() );
		$settings = $form['settings'];
		foreach ( $fields as $key => $field ) {
			// Older extensions observed this as an action and returned nothing.
			$original  = $posted[ $key ] ?? '';
			$input     = apply_filters( 'siteorigin_widgets_contact_post_var_field', $original, $field ) ?? $original;
			$values    = array();
			$choices   = array();
			$selected  = array();
			$is_choice = in_array( $field['type'], array( 'checkboxes', 'radio', 'select' ), true );
			if ( $is_choice ) {
				foreach ( (array) $field['options'] as $choice ) {
					$identity             = Contact::optionValue( $choice['value'] ?? '' );
					$choices[ $identity ] = sanitize_text_field( wp_strip_all_tags( $identity ) );
				}
			}
			foreach ( (array) $input as $item ) {
				if ( $is_choice ) {
					$key_text = str_replace( array( "\r\n", "\r" ), "\n", Values::text( $item ) );
					if ( $key_text === '' ) {
						continue;
					}
					if ( ! isset( $choices[ $key_text ] ) ) {
						$result['errors'][ $key ] = __( 'Choose one of the available options.', 'so-widgets-bundle' );
						continue;
					}
					$selected[] = $key_text;
					$values[]   = $choices[ $key_text ];
					continue;
				}
				$entry = $field['type'] === 'textarea' ? sanitize_textarea_field( Values::text( $item ) ) : sanitize_text_field( Values::text( $item ) );
				if ( $entry !== '' ) {
					$values[] = $entry;
				}
			}
			$values = array_values( array_unique( $values ) );
			$answer = implode( ', ', $values );
			// Keep display values separate from the normalized email text.
			$result['values'][ $key ] = $is_choice ? $selected : ( is_string( $input ) ? array( wp_check_invalid_utf8( $input ) ) : $values );
			if ( $answer === '' ) {
				if ( $field['required']['required'] && ! isset( $result['errors'][ $key ] ) ) {
					$result['errors'][ $key ] = $field['required']['missing_message'] ?: __( 'This field is required.', 'so-widgets-bundle' );
				}
				continue;
			}
			$multiple = in_array( $field['type'], array( 'checkboxes', 'datepicker', 'location', 'builder' ), true ) || ( $field['type'] === 'select' && $field['multiple_select'] );
			if ( ! $multiple && count( $values ) !== 1 || strlen( $answer ) > 20000 ) {
				$result['errors'][ $key ] = __( 'Please check this answer.', 'so-widgets-bundle' );
			}
			switch ( $field['type'] ) {
				case 'email':
					if ( ! is_email( $answer ) ) {
						$result['errors'][ $key ] = __( 'Enter a valid email address.', 'so-widgets-bundle' );
					}
					break;
				case 'tel':
					if ( strlen( preg_replace( '/\D/', '', $answer ) ) < 3 ) {
						$result['errors'][ $key ] = __( 'Enter a valid phone number.', 'so-widgets-bundle' );
					}
					break;
				case 'number':
					if ( ! is_numeric( $answer ) ) {
						$result['errors'][ $key ] = __( 'Enter a number.', 'so-widgets-bundle' );
					}
					break;
			}
			if ( in_array( $field['type'], array( 'name', 'email', 'subject' ), true ) && empty( $mail[ $field['type'] ] ) ) {
				$mail[ $field['type'] ] = $answer;
			} else {
				$mail['message'][] = array(
					'label' => $field['label'],
					'value' => $answer,
				);
			}
		}
		$mail['subject'] = trim( $settings['subject_prefix'] . ' ' . ( $mail['subject'] ?? ( $settings['default_subject'] ?: get_bloginfo( 'name' ) ) ) );
		$mail['email']   = $mail['email'] ?? $settings['from'];
		$errors          = $result['errors'];
		if ( ! $errors ) {
			$errors = self::spam( $posted, $mail, $form, $id );
			if ( isset( $errors['akismet'] ) && $form['spam']['akismet']['spam_action'] === 'tag' ) {
				unset( $errors['akismet'] );
				$mail['subject'] = '[spam] ' . $mail['subject'];
			}
		}
		$errors = (array) apply_filters( 'siteorigin_widgets_contact_validation', $errors, $posted, $mail, $form );
		if ( ! $errors ) {
			$mail    = (array) apply_filters( 'siteorigin_widgets_contact_email_fields', $mail, $posted, $form );
			$receipt = 'sowb_receipt_' . wp_hash( wp_json_encode( array( $id, $mail ) ) );
			if ( get_transient( $receipt ) ) {
				$result['success'] = true;
			} elseif ( self::send( $mail, $form ) ) {
				$result['success'] = true;
				set_transient( $receipt, 1, 5 * MINUTE_IN_SECONDS );
				do_action( 'siteorigin_widgets_contact_sent', $form, $mail );
			} else {
				$errors['form'] = __( 'We could not send your message. Please try again later.', 'so-widgets-bundle' );
			}
		}
		if ( $errors ) {
			do_action( 'siteorigin_widgets_contact_error', $form, $mail, $errors );
		}
		$result['errors']       = $errors;
		self::$processed[ $id ] = $result;
		return $result;
	}

	public static function spam( array $posted, array $mail, array $form, string $id ): array {
		$checks   = $form['spam'];
		$errors   = array();
		$rejected = __( 'We could not verify the submission. Please reload and try again.', 'so-widgets-bundle' );
		if ( $checks['honeypot'] && ! empty( $posted['sowb_leave_blank'] ) || $checks['browser_check'] && ( $posted['sowb_browser'] ?? '' ) !== '1' ) {
			$errors['browser'] = $rejected;
		}
		$limit = (int) apply_filters( 'siteorigin_widgets_contact_submission_limit', 10, $form );
		if ( $limit > 0 ) {
			$key   = 'sowb_count_' . wp_hash( $id . '|' . ( $_SERVER['REMOTE_ADDR'] ?? '' ) . '|' . floor( time() / 300 ) );
			$count = (int) get_transient( $key );
			if ( $count >= $limit ) {
				$errors['rate'] = __( 'Too many messages. Please wait a few minutes.', 'so-widgets-bundle' );
			} else {
				set_transient( $key, $count + 1, 5 * MINUTE_IN_SECONDS );
			}
		}
		if ( ! $errors && $checks['simple']['enabled'] ) {
			$captcha = Contact::simpleProvider( $checks['simple'] );
			$prefix  = Values::text( $posted['sowb_simple_id'] ?? '' );
			if ( ! $captcha || ! ctype_digit( $prefix ) || ! $captcha->check( $prefix, sanitize_text_field( Values::text( $posted['sowb_simple_answer'] ?? '' ) ) ) ) {
				$errors['simple'] = $rejected;
			} else {
				$captcha->remove( $prefix );
			}
		}
		$captcha = $checks['recaptcha'];
		$version = $captcha['use_captcha'];
		if ( ! $errors && in_array( $version, array( 'v2', 'v3' ), true ) ) {
			$secret = $version === 'v3' ? $captcha['secret_key_v3'] : $captcha['secret_key'];
			$answer = Values::text( $posted['g-recaptcha-response'] ?? '' );
			$check  = array();
			if ( $secret && $answer ) {
				$response = wp_safe_remote_post(
					'https://www.google.com/recaptcha/api/siteverify',
					array(
						'timeout'     => 6,
						'redirection' => 0,
						'body'        => array(
							'secret'   => $secret,
							'response' => $answer,
						),
					)
				);
				$check    = Values::data( wp_remote_retrieve_body( $response ) );
			}
			$threshold = Values::number( apply_filters( 'siteorigin_widgets_contact_recaptcha_threshold', 0.5 ), 0, 1, 0.5 );
			if ( empty( $check['success'] ) || ( $version === 'v3' && ( ( $check['action'] ?? '' ) !== 'sowb_contact' || ( $check['score'] ?? 0 ) < $threshold ) ) ) {
				$errors['recaptcha'] = __( 'Please complete the CAPTCHA before sending.', 'so-widgets-bundle' );
			}
		}
		if ( ! $errors && $checks['akismet']['use_akismet'] && is_callable( array( 'Akismet', 'http_post' ) ) && is_callable( array( 'Akismet', 'get_api_key' ) ) && \Akismet::get_api_key() ) {
			$payload = array(
				'blog'                 => home_url(),
				'user_ip'              => $_SERVER['REMOTE_ADDR'] ?? '',
				'user_agent'           => $_SERVER['HTTP_USER_AGENT'] ?? '',
				'comment_type'         => 'contact-form',
				'comment_author'       => $mail['name'] ?? '',
				'comment_author_email' => $mail['email'],
				'comment_content'      => $mail['subject'] . "\n" . implode( "\n", wp_list_pluck( $mail['message'], 'value' ) ),
			);
			$report  = \Akismet::http_post( http_build_query( $payload ), 'comment-check' );
			if ( isset( $report[1] ) && trim( $report[1] ) === 'true' ) {
				$errors['akismet'] = $rejected;
			}
		}
		return (array) apply_filters( 'siteorigin_widgets_contact_spam_check', $errors, $posted, $mail, $form );
	}

	public static function send( array $mail, array $form ): bool {
		$settings     = $form['settings'];
		$to           = trim( Values::text( $settings['to'] ?? '' ) ) ?: get_option( 'admin_email' );
		$destinations = array_filter( array_map( 'trim', preg_split( '/[,;]/', $to ) ), 'is_email' );
		if ( ! $destinations ) {
			return false;
		}
		$headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$sender  = Values::text( $settings['from'] ?? '' );
		if ( ! is_email( $sender ) ) {
			$domain = preg_replace( '/^www\./i', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
			$sender = Values::text( apply_filters( 'siteorigin_widgets_contact_default_email', 'wordpress@' . $domain ) );
		}
		$reply = Values::text( $mail['email'] ?? '' );
		if ( is_email( $sender ) ) {
			$headers[] = 'From: ' . $sender;
		}
		if ( is_email( $reply ) ) {
			$headers[] = 'Reply-To: ' . $reply;
		}
		$headers = apply_filters( 'siteorigin_widgets_contact_email_headers', $headers );
		$body    = '<p>' . esc_html( trim( Values::text( $mail['name'] ?? '' ) . ' ' . $reply ) ) . '</p>';
		foreach ( (array) ( $mail['message'] ?? array() ) as $entry ) {
			$body .= '<p><strong>' . esc_html( Values::text( $entry['label'] ?? '' ) ) . '</strong><br>' . nl2br( esc_html( Values::text( $entry['value'] ?? '' ) ) ) . '</p>';
		}
		if ( ! empty( $settings['log_ip_address'] ) && ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$body .= '<p>' . esc_html( $_SERVER['REMOTE_ADDR'] ) . '</p>';
		}
		$subject = \SiteOrigin_Widgets_ContactForm_Widget::sanitize_header( $mail['subject'] ?? '' );
		$body    = apply_filters( 'siteorigin_widgets_contact_body', $body, $subject, $form ) ?: $body;
		return (bool) wp_mail( array_values( $destinations ), $subject, $body, $headers );
	}
}
