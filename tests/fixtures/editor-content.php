<?php
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

/** A filter should see the same text as a custom widget template. */
return static function ( $expect ) {
	$widget = Catalog::widget( 'editor' );
	$steps  = array();
	$filter = static function ( $text, $fields, $source ) use ( $widget, &$steps ) {
		if ( $source === $widget ) {
			$steps[] = ( $text === $fields['text'] ) ? 'text' : 'mismatch';
			return 'MARK ' . $text;
		}
		return $text;
	};
	$label  = static function ( $link, $name ) use ( &$steps ) {
		$steps[] = 'link';
		return '<a href="#trail">Read ' . $name . '</a>';
	};
	add_shortcode(
		'sowb_test_coast',
		static function () use ( &$steps ) {
			$steps[] = 'shortcode';
			return 'Cliffs';
		}
	);
	$input    = "North\n\n[sowb_test_coast]\n\nSouth";
	$article  = array(
		'text'  => $input,
		'autop' => true,
	);
	$autop    = "<p>MARK North</p>\nCliffs\n<p>South</p>\n";
	$priority = has_filter( 'widget_text', 'do_shortcode' );
	$original = $_POST;
	$template = static function ( $instance ) use ( $widget ) {
		return $widget->get_template_variables( $instance, array() )['text'];
	};
	if ( false === $priority ) {
		add_filter( 'widget_text', 'do_shortcode', 13 );
	}
	add_filter( 'widget_text', $filter, 10, 3 );
	add_filter( 'the_content_more_link', $label, 11, 2 );
	try {
		foreach ( array( false, true ) as $paragraphs ) {
			foreach ( array( '', 'sowb_test_list', 'so_widgets_preview' ) as $action ) {
				$_POST    = $action ? array( 'action' => $action ) : array();
				$steps    = array();
				$expected = $paragraphs ? $autop : "MARK North\n\nCliffs\n\nSouth";
				$output   = $template(
					array(
						'text'  => $input,
						'autop' => $paragraphs,
					)
				);
				$expect( $expected === $output && array( 'text', 'shortcode' ) === $steps, 'Text filters precede paragraph styling and the single shortcode pass.' );
				$expect( ( false === $priority ? 13 : $priority ) === has_filter( 'widget_text', 'do_shortcode' ), 'Restore the theme callback at its original priority.' );
				foreach ( array( '', 'Further' ) as $caption ) {
					$steps    = array();
					$body     = 'North<!--more' . ( $caption ? ' ' . $caption : '' ) . '-->South';
					$result   = $template(
						array(
							'text'  => $body,
							'autop' => $paragraphs,
						)
					);
					$expected = 'MARK ' . $body;
					if ( 'sowb_test_list' === $action ) {
						$expected = ( $paragraphs ? '<p>MARK North</p>' : 'MARK North' ) .
							'<p><a href="#trail">Read ' . ( $caption ?: __( 'Read More', 'so-widgets-bundle' ) ) . '</a></p>';
					} elseif ( $paragraphs ) {
						$expected = wpautop( $expected );
					}
					$expect( $expected === $result, 'Keep more markers on normal content and use the archive link for action-driven excerpts.' );
				}
			}
		}
		$_POST = array();
		$steps = array();
		$expect( false !== strpos( $widget->html( $article ), $autop ) && array( 'text', 'shortcode' ) === $steps, 'The built-in widget consumes the formatted template text exactly once.' );
		$steps   = array();
		$preview = Context::preview(
			static function () use ( $widget, $article ) {
				return $widget->html( $article );
			}
		);
		$expect( ! $steps && false !== strpos( $preview, '[sowb_test_coast]' ), 'The editor preview leaves the saved shortcode intact.' );
		$copy = $widget->html( $article, array(), true );
		$expect( false !== strpos( html_entity_decode( $copy, ENT_QUOTES, 'UTF-8' ), '[sowb_test_coast]' ) && ! $steps, 'Static copies never process live content filters.' );
		add_shortcode(
			'sowb_test_copy',
			static function () use ( $copy ) {
				return $copy;
			}
		);
		try {
			$expect( do_shortcode( do_shortcode( '[sowb_test_copy]' ) ) === $copy && ! $steps, 'A second content pass preserves the inert copy.' );
			foreach ( array( '[sowb_test_coast]', '&#91;sowb_test_coast&#93;', '&#091;sowb_test_coast&#093;', '&#x5B;sowb_test_coast&#x5D;' ) as $text ) {
				$protected = $widget->html( array( 'text' => $text ), array(), true );
				add_shortcode(
					'sowb_test_copy',
					static function () use ( $protected ) {
						return wp_kses_post( $protected );
					}
				);
				$result = do_shortcode( '[sowb_test_copy]' );
				for ( $pass = 0; $pass < 3; $pass++ ) {
					$result = do_shortcode( wp_kses_post( $result ) );
					$expect( ! $steps && '[sowb_test_coast]' === trim( html_entity_decode( strip_tags( $result ), ENT_QUOTES, 'UTF-8' ) ), 'A shortcode can return a cleaned widget copy with literal brackets on pass ' . $pass );
				}
			}
		} finally {
			remove_shortcode( 'sowb_test_copy' );
		}
		foreach ( array( 'SITEORIGIN_PANELS_PREVIEW_RENDER', 'SITEORIGIN_PANELS_CACHE_RENDER', 'SITEORIGIN_PANELS_POST_CONTENT_RENDER' ) as $key ) {
			$prior = $GLOBALS[ $key ] ?? null;
			try {
				$GLOBALS[ $key ] = true;
				$expect( false !== strpos( $widget->html( $article ), '[sowb_test_coast]' ) && ! $steps, 'Page Builder retains the original shortcode during ' . $key );
			} finally {
				if ( null === $prior ) {
					unset( $GLOBALS[ $key ] );
				} else {
					$GLOBALS[ $key ] = $prior;
				}
			}
		}
	} finally {
		$_POST = $original;
		remove_shortcode( 'sowb_test_coast' );
		remove_filter( 'widget_text', $filter, 10 );
		remove_filter( 'the_content_more_link', $label, 11 );
		if ( false === $priority ) {
			remove_filter( 'widget_text', 'do_shortcode', 13 );
		}
	}

	$input    = array(
		'text'  => implode(
			"\n\n",
			array(
				'[embed width="480" height="270"]https://youtu.be/01234AbCdEf?t=1m07s[/embed]',
				'<p>https://www.youtube-nocookie.com/embed/98765AbCdEf?start=40&amp;end=95&amp;rel=0</p>',
				'https://vimeo.com/987654/unlisted?dnt=1#t=2m',
				'[embed]https://example.test/unknown[/embed]',
				'https://example.test/other',
			)
		),
		'autop' => true,
	);
	$requests = 0;
	$stop     = static function () use ( &$requests ) {
		++$requests;
		return new WP_Error( 'test', 'No network during the Editor fixture.' );
	};
	$handlers = $GLOBALS['shortcode_tags'];
	add_filter( 'pre_http_request', $stop );
	try {
		$markup = $widget->html( $input );
		$tags   = new WP_HTML_Tag_Processor( $markup );
		$expect( $tags->next_tag( 'iframe' ) && 'https://www.youtube.com/embed/01234AbCdEf?start=67' === $tags->get_attribute( 'src' ), 'An embed shortcode keeps its start offset.' );
		$expect( '480' === $tags->get_attribute( 'width' ) && '270' === $tags->get_attribute( 'height' ), 'An embed shortcode retains its dimensions.' );
		$expect( $tags->next_tag( 'iframe' ) && 'https://www.youtube-nocookie.com/embed/98765AbCdEf?start=40&end=95&rel=0' === $tags->get_attribute( 'src' ), 'A video paragraph preserves the privacy host and time range.' );
		$expect( $tags->next_tag( 'iframe' ) && 'https://player.vimeo.com/video/987654?h=unlisted&dnt=1#t=120s' === $tags->get_attribute( 'src' ), 'A standalone Vimeo player preserves the share ID, privacy and fragment.' );
		$expect( ! $tags->next_tag( 'iframe' ) && false !== strpos( $markup, 'https://example.test/unknown' ) && false !== strpos( $markup, 'https://example.test/other' ), 'An unsupported service remains readable without a player.' );
		$expect( false === strpos( $widget->html( $input, array(), true ), '<iframe' ), 'Static copies do not load providers.' );
		$preview = Context::preview(
			static function () use ( $widget, $input ) {
				return $widget->html( $input );
			}
		);
		$expect( false === strpos( $preview, '<iframe' ) && false !== strpos( $preview, 'https://youtu.be/' ), 'A preview displays the saved text and never contacts a provider.' );
		$registered = _wp_oembed_get_object();
		$providers  = $registered->providers;
		try {
			$registered->providers = array();
			$disabled              = $widget->html( $input );
			$expect( false === strpos( $disabled, '<iframe' ) && false !== strpos( $disabled, 'https://youtu.be/' ), 'Removing providers leaves the original links and media URLs readable.' );
		} finally {
			$registered->providers = $providers;
		}
		$expect( ! $requests && $handlers === $GLOBALS['shortcode_tags'], 'Embedding needs no network, and restores the normal WordPress shortcode handlers.' );
	} finally {
		remove_filter( 'pre_http_request', $stop );
	}
	if ( ! current_user_can( 'upload_files' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
		return;
	}
	// WordPress resolves both attachment paths from the database. No media
	// file needs to be downloaded or requested for this markup assertion.
	$uploads = wp_get_upload_dir();
	foreach ( array(
		'audio/mpeg' => 'mp3',
		'video/mp4'  => 'mp4',
	) as $mime => $extension ) {
		$file       = 'sowb-editor-fixture/' . wp_generate_uuid4() . '.' . $extension;
		$url        = trailingslashit( $uploads['baseurl'] ) . $file;
		$type       = explode( '/', $mime )[0];
		$attachment = wp_insert_attachment(
			array(
				'guid'           => $url,
				'post_title'     => 'Local media test',
				'post_mime_type' => $mime,
				'post_status'    => 'inherit',
			),
			trailingslashit( $uploads['basedir'] ) . $file,
			0,
			true
		);
		$expect( is_int( $attachment ) && $attachment > 0, 'Create a temporary local ' . $type . ' attachment.' );
		try {
			$value = array(
				'text'  => $url,
				'autop' => false,
			);
			$tags  = new WP_HTML_Tag_Processor( $widget->html( $value ) );
			$expect( $tags->next_tag( $type ) && 'none' === $tags->get_attribute( 'preload' ), 'WordPress renders a local ' . $type . ' without preloading it.' );
			$expect( $tags->next_tag( 'source' ) && 0 === strpos( $tags->get_attribute( 'src' ), $url ), 'The local player uses the selected attachment.' );
			$unknown = str_replace( '/sowb-editor-fixture/', '/sowb-absent/', $url );
			$expect( false === stripos( $widget->html( array( 'text' => $unknown ) ), '<' . $type ), 'Never auto-play a URL simply because it has a media extension.' );
		} finally {
			wp_delete_attachment( $attachment, true );
		}
	}
};
