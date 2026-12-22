<?php
/** Verify the optional spam checks without external HTTP calls, live keys or mail. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) || ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Use a disposable loopback site with a local administrator.' );
}
$checks   = 0;
$expect   = static function ( $value, $message ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$widget   = Catalog::widget( 'contact' );
$admin    = get_current_user_id();
$ids      = array();
$sent     = 0;
$requests = array();
$body     = array( 'success' => true );
$code     = 200;
$blocked  = static function ( $result, $args, $url ) use ( &$requests, &$body, &$code ) {
	$requests[] = array( $url, $args );
	if ( is_wp_error( $body ) ) {
		return $body;
	}
	return array(
		'headers'  => array(),
		'body'     => is_string( $body ) ? $body : wp_json_encode( $body ),
		'response' => array(
			'code'    => $code,
			'message' => 'Local fixture',
		),
		'cookies'  => array(),
	);
};
$local    = static function () use ( &$sent ) {
	++$sent;
	return true;
};
$site     = 'fixture-display-two';
$private  = 'fixture-stored-two';
$three    = 'fixture-stored-three';
$managed  = 'fixture-held-by-server';
$seen     = array();
$lookup   = static function ( $prior, $public, $version ) use ( $managed, &$seen ) {
	$seen[] = func_get_args();
	return 'v3' === $version && 'fixture-display-three' === $public ? $managed : $prior;
};
$clean    = static function ( $value, $stage ) use ( $private, $three, $managed, $expect ) {
	$html = is_string( $value ) ? $value : wp_json_encode( $value );
	foreach ( array( $private, $three, $managed ) as $token ) {
		$expect( false === strpos( $html, $token ), 'Keep credentials out of ' . $stage );
	}
};
$settings = array(
	'use_captcha'   => 'v2',
	'site_key'      => $site,
	'secret_key'    => $private,
	'site_key_v3'   => 'fixture-display-three',
	'secret_key_v3' => $three,
);
$sample   = array(
	'title'  => 'Walk information',
	'fields' => array(
		array(
			'label' => 'Your name',
			'type'  => 'name',
		),
		array(
			'label' => 'Your email',
			'type'  => 'email',
		),
		array(
			'label' => 'Visit date',
			'type'  => 'text',
		),
	),
	'spam'   => array(
		'recaptcha' => $settings,
		'akismet'   => array( 'use_akismet' => false ),
	),
);
$post     = array(
	'sowb_browser'         => '1',
	'g-recaptcha-response' => 'fixture-challenge',
);
$mail     = array(
	'name'    => 'Harbour visitor',
	'email'   => 'walker@example.test',
	'subject' => 'Visitor times',
	'message' => array(
		array(
			'label' => 'Visit date',
			'value' => 'Friday morning',
		),
	),
);
$pass     = static function ( $config, $inputs = null ) use ( $widget, $sample, $post, $mail ) {
	$data                      = $sample;
	$data['spam']['recaptcha'] = $config;
	return $widget->spam_check( $inputs ?? $post, $mail, $data );
};

add_filter( 'pre_http_request', $blocked, PHP_INT_MAX, 3 );
add_filter( 'pre_wp_mail', $local, PHP_INT_MAX );
add_filter( 'siteorigin_widgets_contact_submission_limit', '__return_zero', PHP_INT_MAX );
add_filter( 'siteorigin_widgets_contact_recaptcha_secret', $lookup, 10, 3 );
try {
	$expect( $widget::is_recaptcha_enabled( $settings ) && ! $widget::is_recaptcha_enabled( $settings, true ), 'Select the v2 pair even with prior v3 values.' );
	$old                = $settings;
	$old['use_captcha'] = true;
	$saved              = $widget->update( array( 'spam' => array( 'recaptcha' => $old ) ), array() );
	$expect( 'v2' === $saved['spam']['recaptcha']['use_captcha'], 'A pre-version checkbox still selects v2.' );
	$expect( $private === $saved['spam']['recaptcha']['secret_key'] && $three === $saved['spam']['recaptcha']['secret_key_v3'], 'Keep both saved credential slots on migration.' );
	$disabled                = $settings;
	$disabled['use_captcha'] = '';
	$expect( ! $pass( $disabled ) && ! $requests, 'A disabled challenge does not call an old provider.' );
	$expect( isset( $pass( $settings, array( 'sowb_browser' => '1' ) )['recaptcha'] ) && ! $requests, 'Missing responses fail locally.' );
	$expect( isset( $pass( $settings, $post + array( 'sowb_leave_blank' => 'filled' ) )['browser'] ) && ! $requests, 'Check the local field before sending the token.' );
	$incomplete = $settings;
	unset( $incomplete['secret_key'] );
	$expect( ! $widget::is_recaptcha_enabled( $incomplete ) && isset( $pass( $incomplete )['recaptcha'] ) && ! $requests, 'An incomplete pair cannot use another version.' );
	$expect( ! $pass( $settings ) && 1 === count( $requests ), 'Verify the v2 response once.' );
	list( $url, $argument ) = array_pop( $requests );
	$expect( 'https://www.google.com/recaptcha/api/siteverify' === $url && 'POST' === $argument['method'] && 0 === $argument['redirection'], 'Submit only to the configured verification endpoint.' );
	$expect(
		array(
			'secret'   => $private,
			'response' => 'fixture-challenge',
		) === $argument['body'],
		'Keep message text, addresses and IPs out of the verification request.'
	);
	$next                = $settings;
	$next['use_captcha'] = 'v3';
	$body                = array(
		'success' => true,
		'score'   => 0.5,
		'action'  => 'sowb_contact',
	);
	$expect( ! $pass( $next ) && 1 === count( $requests ), 'The configured v3 threshold is inclusive.' );
	$expect( $managed === array_pop( $requests )[1]['body']['secret'], 'Use a matching server-side value without changing the saved choice.' );
	unset( $next['secret_key_v3'] );
	$expect( ! $pass( $next ) && $managed === array_pop( $requests )[1]['body']['secret'], 'A site may keep its credential entirely outside the post.' );
	$positive = $body;
	add_filter( 'siteorigin_widgets_contact_recaptcha_threshold', '__return_zero' );
	try {
		$body['score'] = 0;
		$expect( ! $pass( $next ), 'A site can explicitly choose a zero score threshold.' );
		unset( $body['score'] );
		$expect( isset( $pass( $next )['recaptcha'] ), 'A threshold cannot replace a missing score.' );
	} finally {
		remove_filter( 'siteorigin_widgets_contact_recaptcha_threshold', '__return_zero' );
	}
	foreach ( array(
		array( 'success' => false ) + $positive,
		array( 'success' => 'false' ) + $positive,
		array( 'score' => 0.49 ) + $positive,
		array( 'score' => 1.1 ) + $positive,
		array( 'score' => 'unknown' ) + $positive,
		array( 'action' => 'other' ) + $positive,
		'not a response',
		new WP_Error( 'local', 'Offline' ),
	) as $body ) {
		$expect( isset( $pass( $next )['recaptcha'] ), 'Require a successful response, valid action and score.' );
	}
	$code = 503;
	$body = $positive;
	$expect( isset( $pass( $next )['recaptcha'] ), 'A failed HTTP status cannot confirm a challenge.' );
	$code                        = 200;
	$requests                    = array();
	$active                      = $sample;
	$active['spam']['recaptcha'] = $next;
	foreach ( array( $sample, $active ) as $form ) {
		$vars = $widget->get_template_variables( $form, array() );
		$clean( $vars, 'public contact template variables' );
		$markup = $widget->html( $form );
		$clean( $markup, 'live form HTML' );
		$version = $form['spam']['recaptcha']['use_captcha'];
		$expect( false !== strpos( $markup, 'data-version="' . $version . '"' ), 'Expose just the enabled challenge.' );
		$preview = Context::preview(
			static function () use ( $widget, $form ) {
				return $widget->html( $form );
			}
		);
		$copy    = $widget->html( $form, array(), true );
		$clean( $preview, 'editor preview' );
		$clean( $copy, 'saved copy' );
		$expect( false === strpos( $preview . $copy, 'data-sitekey' ), 'Preview and fallback do not load a challenge.' );
	}
	$expect( ! $requests, 'No verification request during preview, copy or live page generation.' );
	$expect( (bool) $seen, 'An administrator can supply the server setting.' );
	foreach ( $seen as $args ) {
		$expect( 3 === count( $args ) && null === $args[0] && in_array( $args[1], array( $site, 'fixture-display-three' ), true ) && in_array( $args[2], array( 'v2', 'v3' ), true ), 'Only the public identity selects a server credential.' );
	}
	$class     = get_class( $widget );
	$make      = static function ( $block, $form ) use ( $class ) {
		return '<!-- wp:' . $block . ' ' . serialize_block_attributes(
			array(
				'widgetClass' => $class,
				'widgetData'  => $form,
			)
		) . ' /-->';
	};
	$create    = static function ( $route, $content ) use ( $expect, &$ids, $managed ) {
		$create = new WP_REST_Request( 'POST', '/wp/v2/' . $route );
		$create->set_body_params(
			array(
				'title'   => 'Temporary verification test ' . wp_generate_password( 12, false, false ),
				'content' => $content,
				'status'  => 'publish',
			)
		);
		$response = rest_do_request( $create );
		$id       = (int) ( $response->get_data()['id'] ?? 0 );
		if ( $id ) {
			$ids[] = $id;
		}
		$expect( 201 === $response->get_status() && $id && 'publish' === get_post_status( $id ), 'Create a temporary published ' . $route . ' item.' );
		$expect( false === strpos( get_post_field( 'post_content', $id, 'raw' ), $managed ), 'Never write the server setting to an editable record.' );
		return $id;
	};
	$read      = static function ( $route, $context, $params = array() ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/' . $route );
		$request->set_query_params( array( 'context' => $context ) + $params );
		return rest_do_request( $request );
	};
	$legacy    = $make( Blocks::LEGACY, $sample );
	$new       = $make( Catalog::block( $class ), $active );
	$shortcode = '[siteorigin_widget_vc so_widget_data="' . SiteOrigin_Widgets_Bundle_Visual_Composer::encode(
		array(
			'widget_class' => $class,
			'widget_data'  => $sample,
		)
	) . '"]';
	$pair      = $shortcode . 'Middle[/siteorigin_widget_vc]';
	$json      = '[siteorigin_widget_vc so_widget_data=\'' . wp_json_encode( $sample ) . '\']';
	$unrelated = 'Example [siteorigin_widget_vc] and [fixture param="so_widget_data"]';
	foreach ( array(
		$shortcode                            => '',
		$pair                                 => 'Middle',
		strtr(
			$pair,
			array(
				'[' => '&#x5B;',
				']' => '&#x5D;',
			)
		)                                     => 'Middle',
		strtr(
			$shortcode,
			array(
				'[' => '&#91;',
				']' => '&#93;',
			)
		)                                     => '',
		str_replace( ']', ' /]', $shortcode ) => '',
		esc_html( $shortcode )                => '',
		$json                                 => '',
		str_replace( 'Walk information', '[siteorigin_widget_vc] and [sample]', $json ) => '',
		$unrelated                            => $unrelated,
		$shortcode . 'Between' . $pair        => 'BetweenMiddle',
	) as $source => $text ) {
		$projected = SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( 'Before ' . $source . ' After' );
		$expect( 'Before ' . $text . ' After' === $projected, 'Preserve outside text and paired content without editor parameters.' );
		$clean( $projected, 'a shortened plain-text copy' );
	}
	// Older content filters can flatten the attribute delimiters and the
	// quotes around JSON keys into the same HTML entity. The first ] in
	// a list or within a label is not the end of that parameter.
	foreach ( array( 'Name', 'See [siteorigin_widget_vc]', 'End } with "quotes" /]', '&quot; and &#93;', '&quot;name&quot;: details', 'A &quot; ]', "Owner's notes", 'Text "\\"]' ) as $label ) {
		$body     = wp_json_encode(
			array(
				'fields' => array( array( 'label' => $label ) ),
				'next'   => 'studio',
			)
		);
		$single   = htmlspecialchars( $body, ENT_QUOTES, 'UTF-8' );
		$multiple = htmlspecialchars(
			strtr(
				$single,
				array(
					'[' => '&#91;',
					']' => '&#93;',
				)
			),
			ENT_QUOTES,
			'UTF-8'
		);
		foreach ( array( "'" . $body . "'", '"' . $single . '"', '"' . $multiple . '"' ) as $value ) {
			$source = '[siteorigin_widget_vc title="A [guide]" so_widget_data=' . $value . ' end="[subject]" /]';
			foreach ( array(
				$source,
				esc_html( $source ),
				strtr(
					$source,
					array(
						'[' => '&#91;',
						']' => '&#93;',
					)
				),
			) as $shape ) {
				$copy = SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( 'Before' . $shape . 'Between' . $pair . 'After' );
				$expect( 'BeforeBetweenMiddleAfter' === $copy, 'Skip the complete settings document and retain all adjacent words.' );
			}
		}
	}
	$editor  = Catalog::widget( 'editor' );
	$quote   = array(
		'text'  => 'Before ' . $pair . ' After',
		'autop' => false,
	);
	$preview = Context::preview(
		static function () use ( $editor, $quote ) {
			return $editor->html( $quote );
		}
	);
	$clean( $preview, 'the shortcode preview' );
	$copy = $editor->html( $quote, array(), true );
	$clean( $copy, 'a widget containing an embedded contact control' );
	$expect( false !== strpos( $copy, 'Before Middle After' ), 'The disabled copy retains both sides and the body of a parameterized shortcode.' );
	$classic   = $create( 'posts', $shortcode );
	$pattern   = $create( 'blocks', $legacy );
	$published = $create( 'posts', $new . "\n\n" . $legacy );
	$nested    = $create( 'pages', '<!-- wp:group --><div class="wp-block-group"><!-- wp:block {"ref":' . $pattern . '} /--></div><!-- /wp:group -->' );
	foreach ( array(
		array( 'blocks', $pattern ),
		array( 'posts', $published ),
		array( 'posts', $classic ),
		array( 'pages', $nested ),
	) as $entry ) {
		list( $type, $id ) = $entry;
		$route             = $type . '/' . $id;
		$authorized        = $read( $route, 'edit' );
		$raw               = $authorized->get_data()['content']['raw'] ?? '';
		$expect( 200 === $authorized->get_status() && '' !== $raw, 'The authorized editor can load ' . $type );
		if ( 'pages' !== $type ) {
			$expect( false !== strpos( $raw, $private ) && false !== strpos( $raw, $three ), 'Administrator sees both saved slots in ' . $type );
		}
		$expect( false === strpos( $raw, $managed ), 'The editor cannot read a managed credential from ' . $type );
		$update = new WP_REST_Request( 'POST', '/wp/v2/' . $route );
		$update->set_body_params( array( 'content' => $raw ) );
		$saved = rest_do_request( $update );
		$expect( 200 === $saved->get_status() && $raw === $saved->get_data()['content']['raw'], 'A second editor save keeps the same source in ' . $type );
		wp_set_current_user( 0 );
		try {
			$expect( $read( $route, 'edit' )->get_status() >= 400, 'Visitors cannot read the editable source of ' . $type );
			$clean( $classic === $id ? do_shortcode( $raw ) : do_blocks( $raw ), 'front end of ' . $type );
			foreach ( array( 'view', 'embed' ) as $mode ) {
				$requires_access = false;
				foreach ( array( true, false ) as $single ) {
					$public = $single ? $read( $route, $mode ) : $read( $type, $mode, array( 'include' => array( $id ) ) );
					if ( 'blocks' === $type && in_array( $public->get_status(), array( 401, 403 ), true ) ) {
						$requires_access = true;
						continue;
					}
					$expect( 200 === $public->get_status(), 'Read ' . $type . ' in public ' . $mode . ' context.' );
					$result = $public->get_data();
					$clean( $result, $type . ' REST ' . $mode );
					if ( 'blocks' !== $type && 'view' === $mode ) {
						$content = $single ? $result['content'] : $result[0]['content'];
						$expect( ! isset( $content['raw'] ) && false !== strpos( $content['rendered'], 'sow-contact-form' ), 'The public renderer returned the actual form without editor source.' );
					}
					if ( ! $single && $requires_access ) {
						$expect( array() === $result, 'Private pattern routes do not include the protected item in lists.' );
					} elseif ( ! $single ) {
						$expect( 1 === count( $result ) && $id === $result[0]['id'], 'Check the requested record in the public list for ' . $type . ' ' . $mode . ' (' . count( $result ) . ' items).' );
					}
				}
			}
		} finally {
			wp_set_current_user( $admin );
		}
	}
	$requests                                  = array();
	$akismet                                   = $sample;
	$akismet['spam']['recaptcha']              = $disabled;
	$akismet['spam']['akismet']['use_akismet'] = true;
	if ( is_callable( array( 'Akismet', 'http_post' ) ) ) {
		$key = static function () {
			return 'localfixture';
		};
		add_filter( 'akismet_get_api_key', $key, PHP_INT_MAX );
		try {
			foreach ( array( 'true', 'false' ) as $body ) {
				$errors = $widget->spam_check( $post, $mail, $akismet );
				$expect( ( 'true' === $body ) === isset( $errors['akismet'] ), 'Propagate the Akismet classification.' );
				$expect( 1 === count( $requests ), 'Make one filtered Akismet request.' );
				list( $url, $args ) = array_pop( $requests );
				$expect( '/1.1/comment-check' === wp_parse_url( $url, PHP_URL_PATH ), 'Use the comment classification API.' );
				parse_str( $args['body'], $fields );
				$expect( 'contact-form' === $fields['comment_type'] && 'Harbour visitor' === $fields['comment_author'] && 'walker@example.test' === $fields['comment_author_email'], 'Use the form author and address for classification.' );
				$expect( "Visitor times\nFriday morning" === $fields['comment_content'], 'Pass the subject and submitted answers only.' );
				$clean( $fields, 'Akismet payload' );
			}
		} finally {
			remove_filter( 'akismet_get_api_key', $key, PHP_INT_MAX );
		}
	} else {
		$expect( ! $widget->spam_check( $post, $mail, $akismet ) && ! $requests, 'Unavailable Akismet does not start an HTTP request.' );
	}
	$expect( 0 === $sent, 'No form was submitted by a public read or validation call.' );
} finally {
	wp_set_current_user( $admin );
	foreach ( array_reverse( $ids ) as $id ) {
		wp_delete_post( $id, true );
	}
	remove_filter( 'siteorigin_widgets_contact_recaptcha_secret', $lookup, 10 );
	remove_filter( 'siteorigin_widgets_contact_submission_limit', '__return_zero', PHP_INT_MAX );
	remove_filter( 'pre_wp_mail', $local, PHP_INT_MAX );
	remove_filter( 'pre_http_request', $blocked, PHP_INT_MAX );
}
WP_CLI::success( $checks . ' local contact verification checks.' );
