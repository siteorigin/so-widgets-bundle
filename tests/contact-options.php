<?php
/** Round-trip contact text, rich consent choices and link descriptions without sending mail. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) || ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Use a local administrator on a disposable WordPress installation.' );
}
$checks     = 0;
$expect     = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$widget     = Catalog::widget( 'contact' );
$messages   = array();
$local      = static function ( $response, $message ) use ( &$messages ) {
	$messages[] = $message;
	return true;
};
$submission = static function ( array $form, bool $complete ) use ( $widget, $expect ) {
	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_POST                     = array();
	$markup                    = $widget->html( $form );
	$fields                    = array( 'sowb_browser' => '1' );
	$parser                    = new WP_HTML_Tag_Processor( $markup );
	while ( $parser->next_tag( 'input' ) ) {
		$name = $parser->get_attribute( 'name' );
		if ( in_array( $name, array( 'sowb_contact', 'sowb_check' ), true ) ) {
			$fields[ $name ] = $parser->get_attribute( 'value' );
		} elseif ( $name === 'agreement-1[]' ) {
			$fields['agreement-1'][] = $parser->get_attribute( 'value' );
		} elseif ( $name === 'time-1' ) {
			$fields['time-1'] = $parser->get_attribute( 'value' );
		}
	}
	$expect( count( $fields['agreement-1'] ) === 2, 'A browser can submit both configured checkboxes.' );
	$expect( $fields['agreement-1'][1] === 'Acacia & Pine', 'The browser decodes an ampersand once.' );
	$expect( $fields['time-1'] === '0', 'A zero-valued answer remains selectable.' );
	if ( $complete ) {
		$fields['full-name-1'] = 'Harbour Visitor';
	}
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = wp_slash( $fields );
	return $widget->html( $form );
};
$sample     = array(
	'settings' => array(
		'to'              => 'guides@example.test',
		'default_subject' => wp_unique_id( 'Visiting the harbour ' ) . wp_rand(),
	),
	'spam'     => array( 'akismet' => array( 'use_akismet' => false ) ),
	'fields'   => array(
		array(
			'type'        => 'checkboxes',
			'label'       => 'Agreement',
			'description' => 'Read the <a href="/trip-guide/">guide</a>.',
			'required'    => array( 'required' => true ),
			'options'     => array(
				array( 'value' => 'I accept the <a href="/terms/" target="_blank">conditions</a> <strong>today</strong>.' ),
				array( 'value' => 'Acacia & Pine' ),
			),
		),
		array(
			'type'    => 'radio',
			'label'   => 'Time',
			'options' => array( array( 'value' => '0' ) ),
		),
		array(
			'type'     => 'name',
			'label'    => 'Full Name',
			'required' => array(
				'required'        => true,
				'missing_message' => 'Please add a name',
			),
		),
	),
);
$initial    = $widget->update_without_saving( $sample );
$editable   = $widget->update( $initial, $initial );
$expect( $initial['fields'] === $editable['fields'], 'An unchanged saved choice round-trips exactly.' );
$before = $_POST;
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
add_filter( 'pre_wp_mail', $local, PHP_INT_MAX, 2 );
try {
	// A site's custom CSS often targets a particular field. Keep those IDs
	// independent of the form signature, per-copy position and submitted names.
	$classic = static function () {
		return 'legacy';
	};
	add_filter( 'siteorigin_css_mode', $classic, PHP_INT_MAX );
	try {
		$repeat                                 = $editable;
		$repeat['settings']['default_subject'] .= ' selector checks';
		$repeat['fields'][]                     = $editable['fields'][2];
		$repeat['fields'][]                     = array(
			'label' => 'Agreement 1',
			'type'  => 'text',
		);
		$repeat['fields'][1]['required']        = array( 'required' => true );
		$repeat['fields'][1]['description']     = 'Choose your time.';
		$repeat['fields'][]                     = array(
			'label' => '',
			'type'  => 'text',
		);
		$preview                                = SiteOrigin\Widgets\Context::preview(
			static function () use ( $widget, $repeat ) {
				return $widget->html( $repeat );
			}
		);
		$prefix                                 = 'sow-contact-form-field-';
		$expect( false === strpos( $preview, 'id="' . $prefix ), 'Preview controls do not consume published IDs.' );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$first                     = $widget->html( $repeat );
		$next                      = $widget->html( $repeat );
		$expect( false !== strpos( $first, 'id="' . $prefix . 'agreement-1-0"' ) && false !== strpos( $first, 'id="' . $prefix . 'time-1-0"' ), 'The first checkbox and radio use the original zero-based suffix.' );
		$expect( false !== strpos( $first, 'for="' . $prefix . 'full-name-1"' ) && false !== strpos( $first, 'for="' . $prefix . 'full-name-2"' ), 'Both names retain their Classic labels.' );
		$expect( false !== strpos( $next, 'id="' . $prefix . 'full-name-3"' ) && false !== strpos( $next, 'id="' . $prefix . 'full-name-4"' ), 'Numbering continues on the second form.' );
		$expect( false !== strpos( $next, 'name="full-name-1"' ) && false !== strpos( $next, 'name="full-name-2"' ), 'Repeated fields keep form-local submission names.' );
		$expect( false !== strpos( $first, 'name="5-1"' ) && false !== strpos( $first, 'id="' . $prefix . '5-1"' ), 'A field without a label falls back to its original position.' );
		$posted = array(
			'sowb_browser' => '1',
			'full-name-1'  => 'Coastal guide',
		);
		$reader = new WP_HTML_Tag_Processor( $next );
		while ( $reader->next_tag( 'input' ) ) {
			$key = $reader->get_attribute( 'name' );
			if ( in_array( $key, array( 'sowb_contact', 'sowb_check', 'sowb_position' ), true ) ) {
				$posted[ $key ] = $reader->get_attribute( 'value' );
			}
		}
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( $posted );
		$unsubmitted               = $widget->html( $repeat );
		$invalid                   = $widget->html( $repeat );
		$expect( false === strpos( $unsubmitted, 'Coastal guide' ) && false !== strpos( $invalid, 'Coastal guide' ) && ! $messages, 'A partial reply stays in the submitted Classic copy only.' );
		$expect( false !== strpos( $invalid, 'href="#' . $prefix . 'time-4-0"' ) && false !== strpos( $invalid, 'href="#' . $prefix . 'full-name-8"' ), 'Errors link to the first choice and the missing duplicate text field.' );
		$ids = array();
		foreach ( array( $first, $next, $unsubmitted, $invalid ) as $form ) {
			$local_ids = array();
			$links     = array();
			$reader    = new WP_HTML_Tag_Processor( $form );
			while ( $reader->next_tag() ) {
				$id = $reader->get_attribute( 'id' );
				if ( $id ) {
					$expect( ! isset( $ids[ $id ] ), 'No duplicate field or choice ID, including a label ending in 1.' );
					$local_ids[ $id ] = true;
					$ids[ $id ]       = true;
				}
				foreach ( array( 'for', 'aria-labelledby', 'aria-describedby' ) as $attribute ) {
					$links[] = $reader->get_attribute( $attribute );
				}
			}
			foreach ( array_unique( array_filter( explode( ' ', implode( ' ', $links ) ) ) ) as $link ) {
				$expect( isset( $local_ids[ $link ] ), 'Each control and description belongs to its own form, including ' . $link );
			}
		}
	} finally {
		remove_filter( 'siteorigin_css_mode', $classic, PHP_INT_MAX );
		$_POST                     = $before;
		$_SERVER['REQUEST_METHOD'] = $method;
	}
	$markup = $widget->html( $editable );
	$expect( ! wp_script_is( 'sowb-contact-select', 'enqueued' ) && ! wp_style_is( 'sowb-front-contact-select', 'enqueued' ), 'Ordinary fields skip the search script and its styles.' );
	$variables                      = $sample;
	$variables['fields'][0]['type'] = 'select';
	$widget->html( $variables );
	$expect( ! wp_script_is( 'sowb-contact-select', 'enqueued' ) && ! wp_style_is( 'sowb-front-contact-select', 'enqueued' ), 'Single selection keeps the native browser control.' );
	$variables['fields'][0]['multiple_select'] = true;
	$multiselect                               = $widget->html( $variables );
	$expect( wp_script_is( 'sowb-contact-select', 'enqueued' ) && wp_style_is( 'sowb-front-contact-select', 'enqueued' ), 'Multiple selection loads its own assets.' );
	$expect( false !== strpos( $multiselect, 'data-sow-choices=' ) && false !== strpos( $multiselect, ' multiple' ), 'Multiple selection has a usable native field before the script runs.' );
	$expect( strpos( $markup, 'href="/terms/"' ) !== false && strpos( $markup, 'rel="noopener"' ) !== false, 'The external-window checkbox link remains separate and opener-safe.' );
	$expect( strpos( $markup, '<strong>today</strong>' ) !== false && strpos( $markup, 'href="/trip-guide/"' ) !== false, 'Inline emphasis and the guide link survive.' );
	$expect( preg_match( '~<input [^>]*type="checkbox"[^>]*>\s*<label for="[^"]+">I accept~', $markup ), 'Each linked label is a sibling of its input.' );
	$issue = $submission( $editable, false );
	$expect( ! $messages && strpos( $issue, 'Please add a name' ) !== false, 'A different missing field prevents delivery.' );
	$expect( strpos( $issue, 'Choose one of the available options' ) === false, 'Linked choices validate against their configured browser values.' );
	$parser  = new WP_HTML_Tag_Processor( $issue );
	$checked = 0;
	while ( $parser->next_tag( 'input' ) ) {
		if ( in_array( $parser->get_attribute( 'type' ), array( 'checkbox', 'radio' ), true ) && $parser->get_attribute( 'checked' ) !== null ) {
			++$checked;
		}
	}
	$expect( $checked === 3, 'Validation restores both linked checkbox choices and the chosen time.' );
	$editable['settings']['default_subject'] .= ' next request';
	$reply                                    = $submission( $editable, true );
	$expect( count( $messages ) === 1 && strpos( $reply, 'sow-contact-form-success' ) !== false, 'A completed form reaches the in-process mail filter.' );
	$expect( strpos( $reply, 'border-width' ) === false && strpos( $reply, 'border-style' ) === false, 'The success message uses no implicit border when its color is unset.' );
	$editable['settings']['default_subject'] .= ' styled confirmation';
	$editable['design']['success']            = array(
		'font'             => 'Georgia',
		'background_color' => '#e4ffeb',
		'border_color'     => '#175943',
		'border_style'     => 'double',
		'border_width'     => '3px',
	);
	$styled                                   = $submission( $editable, true );
	$expect( count( $messages ) === 2 && strpos( $styled, 'sow-contact-form-success' ) !== false, 'A second local confirmation can use its saved design.' );
	$expect( strpos( $styled, 'border-color:#175943' ) !== false && strpos( $styled, 'border-style:double' ) !== false && strpos( $styled, 'border-width:3px' ) !== false, 'The configured success border uses all three controls.' );
	$expect( strpos( $styled, 'background-color:#e4ffeb' ) !== false && strpos( $styled, 'font-family:Georgia, Times' ) !== false, 'The success message uses its own background and local font stack.' );
	$text = html_entity_decode( wp_strip_all_tags( $messages[0]['message'] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	$expect( strpos( $text, 'I accept the conditions today., Acacia & Pine' ) !== false, 'Email contains the readable answer and decoded ampersand.' );
	$expect( strpos( $messages[0]['message'], '/terms/' ) === false, 'A presentation link is not part of the submitted answer.' );
	// Sparse widgets, malformed zero sizes and intentionally supplied text.
	$language    = static function ( $translated, $original ) {
		return 'Contact Us' === $original ? 'Nous contacter' : $translated;
	};
	$appearance  = 'legacy';
	$select_mode = static function () use ( &$appearance ) {
		return $appearance;
	};
	add_filter( 'gettext_so-widgets-bundle', $language, 10, 2 );
	add_filter( 'siteorigin_css_mode', $select_mode, PHP_INT_MAX );
	Catalog::clearLocale();
	try {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		foreach ( array( 'legacy', 'modern' ) as $appearance ) {
			foreach ( array( null, '', 'default', '0px', 0, '18px' ) as $size ) {
				$styled  = array(
					'fields'   => array(
						array(
							'type'  => 'text',
							'label' => 'Route',
						),
					),
					'settings' => array( 'to' => 'forms@example.test' ),
				);
				$defined = '18px' === $size;
				$caption = $defined ? 'Send booking' : 'Nous contacter';
				if ( null !== $size ) {
					$styled['design']['labels']['size']      = $size;
					$styled['design']['submit']['styled']    = true;
					$styled['design']['submit']['font_size'] = $size;
					$styled['settings']['submit_text']       = $defined ? $caption : '';
				}
				$attrs  = array(
					'widgetClass' => get_class( $widget ),
					'widgetData'  => $styled,
				);
				$native = do_blocks( get_comment_delimited_block_content( Catalog::block( get_class( $widget ) ), $attrs, '' ) );
				foreach ( array(
					'direct' => $widget->html( $styled ),
					'block'  => $native,
				) as $mode => $markup ) {
					$expect( false !== strpos( $markup, '>' . $caption . '</button>' ), "Readable translated or explicit $mode submit text for size '$size'." );
					$expect( ! preg_match( '/font-size:\s*0(?:px|em|rem|%|;|")/', $markup ), "Readable $mode font sizes for '$size'." );
					if ( null === $size ) {
						$theme = 'legacy' === $appearance && 'block' === $mode;
						$expect( $theme === ( false === strpos( $markup, 'sow-submit-styled' ) ), "Unstyled submit only for sparse Classic blocks in $appearance $mode." );
						$expect( $theme === ( false === strpos( $markup, 'background-color:#f2f2f2' ) ), "Sparse Classic blocks use the theme background in $appearance $mode." );
						$expect( $theme === ( false === strpos( $markup, 'margin:0px 0px 15px 0px' ) ), "Sparse Classic blocks omit unconfigured field margins in $appearance $mode." );
					}
					if ( $defined ) {
						$expect( 2 <= substr_count( $markup, 'font-size:18px' ), "Both chosen sizes remain in $mode." );
					}
				}
			}
		}
	} finally {
		remove_filter( 'gettext_so-widgets-bundle', $language );
		remove_filter( 'siteorigin_css_mode', $select_mode, PHP_INT_MAX );
		Catalog::clearLocale();
	}
	// A visitor can quote a shortcode in a message. Even if the theme
	// prints the form with a shortcode, a second parse must keep that
	// message and the field names exactly as the visitor entered them.
	$display                                 = $editable;
	$display['settings']['default_subject'] .= ' quotation';
	$display['fields'][]                     = array(
		'type'  => 'textarea',
		'label' => 'Notes',
	);
	$literal                                 = 'The [sowb_fixture_place] stairs & the terrace.';
	$posted                                  = array(
		'sowb_browser' => '1',
		'notes-1'      => $literal,
		'full-name-1'  => $literal,
	);
	$_POST                                   = array();
	$_SERVER['REQUEST_METHOD']               = 'GET';
	$parser                                  = new WP_HTML_Tag_Processor( $widget->html( $display ) );
	while ( $parser->next_tag( 'input' ) ) {
		$name = $parser->get_attribute( 'name' );
		if ( in_array( $name, array( 'sowb_contact', 'sowb_check' ), true ) ) {
			$posted[ $name ] = $parser->get_attribute( 'value' );
		}
	}
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST                     = wp_slash( $posted );
	add_shortcode(
		'sowb_fixture_place',
		static function () {
			return 'harbour';
		}
	);
	add_shortcode(
		'sowb_fixture_form',
		static function () use ( $widget, $display ) {
			$allowed             = wp_kses_allowed_html( 'post' );
			$allowed['input']    = array(
				'name'  => true,
				'value' => true,
				'type'  => true,
			);
			$allowed['textarea'] = array( 'name' => true );
			return wp_kses( $widget->html( $display ), $allowed );
		}
	);
	try {
		$count  = count( $messages );
		$markup = do_shortcode( '[sowb_fixture_form]' );
		foreach ( array( 1, 2, 3 ) as $pass ) {
			$parser = new WP_HTML_Tag_Processor( $markup );
			$value  = '';
			while ( $parser->next_tag( 'input' ) ) {
				if ( 'full-name-1' === $parser->get_attribute( 'name' ) ) {
					$value = $parser->get_attribute( 'value' );
				}
			}
			$expect( $literal === $value, 'Submitted field text after content pass ' . $pass );
			$expect( false !== strpos( $markup, 'sow-form-errors' ) && preg_match( '/<textarea\b[^>]*>(.*?)<\/textarea>/is', $markup, $matches ) && $literal === html_entity_decode( $matches[1], ENT_QUOTES, 'UTF-8' ), 'Submitted message after content pass ' . $pass );
			$expect( $count === count( $messages ), 'Incomplete forms do not send a message.' );
			$markup = do_shortcode( $markup . ' [sowb_fixture_place]' );
			$expect( 'harbour' === substr( $markup, -7 ), 'An independent shortcode still renders.' );
		}
	} finally {
		remove_shortcode( 'sowb_fixture_place' );
		remove_shortcode( 'sowb_fixture_form' );
	}

	// #471. Only the submitted copy should echo answers or a confirmation.
	foreach ( array( false, true ) as $complete ) {
		$duplicate                                 = $editable;
		$duplicate['settings']['default_subject'] .= $complete ? ' complete' : ' missing';
		$_POST                                     = array();
		$_SERVER['REQUEST_METHOD']                 = 'GET';
		$posted                                    = array(
			'sowb_browser' => '1',
			'agreement-1'  => array( 'Acacia & Pine' ),
		);
		if ( $complete ) {
			$posted['full-name-1'] = 'Harbour Visitor';
		}
		foreach ( array( '1', '2' ) as $position ) {
			$form   = $widget->html( $duplicate );
			$parser = new WP_HTML_Tag_Processor( $form );
			while ( $parser->next_tag( 'input' ) ) {
				$name = $parser->get_attribute( 'name' );
				if ( in_array( $name, array( 'sowb_contact', 'sowb_check', 'sowb_position' ), true ) ) {
					$posted[ $name ] = $parser->get_attribute( 'value' );
				}
			}
			$expect( $position === $posted['sowb_position'], 'Identical copies provide distinct ordinals.' );
		}
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( $posted );
		$count                     = count( $messages );
		$first_copy                = $widget->html( $duplicate );
		$expect( $count === count( $messages ) && false === strpos( $first_copy, 'sow-contact-form-success' ) && false === strpos( $first_copy, 'sow-form-errors' ) && false === strpos( $first_copy, 'checked=' ), 'The first copy remains untouched when the second is submitted.' );
		$second_copy = $widget->html( $duplicate );
		$expect( false !== strpos( $second_copy, $complete ? 'sow-contact-form-success' : 'Please add a name' ), 'Only the submitted copy shows feedback.' );
		$expect( count( $messages ) === $count + ( $complete ? 1 : 0 ), 'Duplicate forms deliver exactly one complete message.' );
	}
} finally {
	remove_filter( 'pre_wp_mail', $local, PHP_INT_MAX );
	$_SERVER['REQUEST_METHOD'] = $method;
	$_POST                     = $before;
}
WP_CLI::success( $checks . ' local consent and selection checks.' );
