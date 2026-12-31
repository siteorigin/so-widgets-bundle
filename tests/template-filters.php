<?php
/**
 * Template data read and changed by themes and add-ons. Run as a local
 * WordPress test user to exercise both author and visitor presentations.
 */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Icons;
use SiteOrigin\Widgets\Responsive;

defined( 'WP_CLI' ) && WP_CLI || exit;

$total     = 0;
$expect    = static function ( $ok, $description ) use ( &$total ) {
	if ( ! $ok ) {
		throw new RuntimeException( $description );
	}
	++$total;
};
$examples  = require __DIR__ . '/examples.php';
$variables = static function ( $widget, $input ) {
	return $widget->get_template_variables( $widget->add_defaults( $widget->form_options(), $input ), array() );
};
$render    = static function ( $widget, $input, array $patch, string $mode = 'legacy', bool $portable = false ) use ( $expect ) {
	$filter    = 'siteorigin_widgets_template_variables_' . $widget->id_base;
	$called    = 0;
	$intercept = static function ( $current, $instance, $args, $source ) use ( $patch, $widget, $expect, &$called ) {
		$expect( $source === $widget && is_array( $instance ) && is_array( $args ), 'Filters receive their widget and input.' );
		++$called;
		return array_replace( $current, $patch );
	};
	$style     = static function () use ( $mode ) {
		return $mode;
	};
	add_filter( 'siteorigin_css_mode', $style, 99 );
	add_filter( $filter, $intercept, 999, 4 );
	try {
		$output = $widget->html( $input, array( 'sow_author' => get_current_user_id() ), $portable );
		$expect( 1 === $called, $widget->id_base . ' calls the public variable hook once.' );
		return $output;
	} finally {
		remove_filter( $filter, $intercept, 999 );
		remove_filter( 'siteorigin_css_mode', $style, 99 );
	}
};

$disclosure = Catalog::widget( 'accordion' );
$input      = $examples['sow-accordion'];
$plain      = $variables( $disclosure, $input );
$expect( 'div' === $plain['title_tag'] && 2 === $plain['title_level'] && ! $plain['title_has_native_heading'], 'Plain panel labels retain level two semantics.' );
// Keep the global option independent of explicit anchors and individual frames.
foreach ( array( 'tabs', 'accordion' ) as $slug ) {
	$widget        = Catalog::widget( $slug );
	$source        = $examples[ 'sow-' . $slug ];
	$settings_hook = 'pre_option_so_widget_settings[' . get_class( $widget ) . ']';
	$offset_hook   = 'siteorigin_widgets_' . $slug . '_scrollto_offset';
	$disable       = static function () {
		return array( 'scrollto_after_change' => false );
	};
	$offset        = static function ( $pixels ) use ( $expect ) {
		$expect( 90 === $pixels, 'Themes receive the historic ninety pixel disclosure offset.' );
		return '0';
	};
	add_filter( $settings_hook, $disable, 999 );
	add_filter( $offset_hook, $offset );
	add_filter( 'siteorigin_widgets_tabs_always_scroll', '__return_true' );
	try {
		$live = $render( $widget, $source, array() );
		$expect( false !== strpos( $live, 'data-scroll="0"' ) && false !== strpos( $live, 'data-scroll-offset="0"' ), 'Settings and an explicit zero offset survive independently for ' . $slug . '.' );
		$expect( ( 'tabs' === $slug ) === ( false !== strpos( $live, 'data-always-scroll="1"' ) ), 'The forced-scroll preference is specific to Tabs.' );
		$copy = $render( $widget, $source, array(), 'modern', true );
		$expect( false === strpos( $copy, 'data-scroll' ), 'Portable sections carry no scrolling state.' );
	} finally {
		remove_filter( $settings_hook, $disable, 999 );
		remove_filter( $offset_hook, $offset );
		remove_filter( 'siteorigin_widgets_tabs_always_scroll', '__return_true' );
	}
}

$frames           = static function () {
	return '<iframe src="/frame"></iframe><iframe src="/explicit" loading="eager"></iframe><iframe data-consent="pending"></iframe>';
};
$filter_frames    = static function ( $default, $row, $owner ) use ( $expect ) {
	$expect( true === $default && isset( $row['content_text'], $owner['panels'] ), 'The lazy-frame hook receives the individual panel and its widget.' );
	return 'Second item' !== $row['title'];
};
$sample           = $input;
$sample['panels'] = array(
	array(
		'title'        => 'First item',
		'content_text' => '[sowb_test_frame]',
	),
	array(
		'title'        => 'Second item',
		'content_text' => '[sowb_test_frame]',
	),
);
add_shortcode( 'sowb_test_frame', $frames );
add_filter( 'siteorigin_widgets_accordion_lazy_iframes', $filter_frames, 999, 3 );
try {
	$live  = $render( $disclosure, $sample, array() );
	$tags  = new WP_HTML_Tag_Processor( $live );
	$loads = array();
	while ( $tags->next_tag( 'iframe' ) ) {
		$loads[] = $tags->get_attribute( 'loading' );
	}
	$expect( array( 'lazy', 'eager', null, null, 'eager', null ) === $loads, 'Only eligible frames defer loading, without replacing consent placeholders or explicit choices.' );
	$copy = $render( $disclosure, $sample, array(), 'modern', true );
	$expect( false === strpos( $copy, '<iframe' ), 'A portable disclosure never runs a live frame provider.' );
} finally {
	remove_shortcode( 'sowb_test_frame' );
	remove_filter( 'siteorigin_widgets_accordion_lazy_iframes', $filter_frames, 999 );
}

$explicit                      = $input;
$explicit['design']['heading'] = array(
	'title_tag'  => 'h5',
	'icon_open'  => 'ionicons-star',
	'icon_close' => 'ionicons-close',
);
$headings                      = $variables( $disclosure, $explicit );
$expect( 5 === $headings['title_level'] && $headings['title_has_native_heading'], 'The selected level is distinct from a plain label.' );
$expect( 'ionicons-star' === $headings['icon_open'] && 'ionicons-close' === $headings['icon_close'], 'Panel add-ons can read selected icon names.' );

foreach ( array(
	'accordion' => 'panels',
	'tabs'      => 'tabs',
) as $slug => $collection ) {
	$widget   = Catalog::widget( $slug );
	$labels   = array( 'First Trail', 'first trail', '', '橋 と 水', '0', ' ', str_repeat( '路', 36 ), str_repeat( '路', 36 ) );
	$sections = array();
	foreach ( $labels as $label ) {
		$sections[] = array(
			'title'        => $label,
			'content_text' => 'Shared story',
		);
	}
	$example  = array( $collection => $sections );
	$prepared = $variables( $widget, $example );
	$again    = $variables( $widget, $example );
	$names    = array_column( $prepared[ $collection ], 'anchor' );
	$expect( $names === array_column( $again[ $collection ], 'anchor' ), 'Choice anchors must remain stable across renders.' );
	$expect( $labels[0] === $names[0] && $labels[3] === $names[3] && '0' === $names[4], 'A template receives actual labels before slug conversion.' );
	$expect( 'sow-' . $slug . '-2' === $names[2] && 'sow-' . $slug . '-5' === $names[5], 'Unlabeled entries preserve their historical index fallback.' );
	$expect( count( $labels ) === count( array_unique( array_map( 'sanitize_title', $names ) ) ), 'Duplicate and length-limited labels are individually addressable.' );
	$prepared[ $collection ][1]['anchor'] = 'Mountain stream';
	foreach ( array( 'legacy', 'modern' ) as $mode ) {
		$markup = $render( $widget, $example, $prepared, $mode );
		$parsed = new WP_HTML_Tag_Processor( $markup );
		$slugs  = array();
		while ( $parsed->next_tag( array( 'class_name' => 'tabs' === $slug ? 'sow-tabs-tab' : 'sow-accordion-panel' ) ) ) {
			$slugs[] = $parsed->get_attribute( 'data-anchor-id' );
		}
		$expect( count( $slugs ) === count( $labels ) && 'first-trail' === $slugs[0] && 'mountain-stream' === $slugs[1], 'The template can supply a different anchor for one entry.' );
		$expect( sanitize_title( $labels[3] ) === $slugs[3] && $names[2] === $slugs[2], 'Unicode and unnamed controls retain the same stored fragment.' );
	}
}

$author              = Catalog::widget( 'author-box' );
$profile             = $examples['sow-author-box'];
$profile['settings'] = array(
	'avatar'         => true,
	'link_avatar'    => true,
	'link_name'      => true,
	'author_bio'     => true,
	'link_all_posts' => true,
);
$profile['design']   = array(
	'avatar' => array( 'size' => 64 ),
	'name'   => array( 'tag' => 'h3' ),
);
$view                = $variables( $author, $profile );
$expect( $view['show_avatar'] && $view['link_avatar'] && $view['link_name'] && $view['author_bio'] && $view['link_all_posts'], 'All author switches reach the template.' );
$expect( '64px' === $view['avatar_image_size'] && 'h3' === $view['title_tag'], 'Author templates include the avatar unit and heading.' );
$expect( $view['responsive_breakpoint'] === Responsive::size( $author->get_global_settings( 'responsive_breakpoint' ) ), 'An author template sees the site breakpoint.' );
$avatar                     = static function ( $unused, $user, $settings ) {
	return '<img class="demo-avatar" width="' . absint( $settings['width'] ) . '" data-request="' . absint( $settings['size'] ) . '" alt="">';
};
$features                   = Catalog::widget( 'features' );
$columns                    = $examples['sow-features'];
$columns['per_row']         = 3;
$columns['feature_spacing'] = '12px 35px';
$view                       = $variables( $features, $columns );
$expect( 'calc(33.333% - 35px)' === $view['feature_width'], 'Feature width includes the horizontal part of a two-axis gap.' );
add_filter( 'pre_get_avatar', $avatar, PHP_INT_MAX, 3 );
try {
	foreach ( array( 'legacy', 'modern' ) as $mode ) {
		$patch = array(
			'title_level' => 4,
			'icon_open'   => 'ionicons-star',
			'icon_close'  => 'ionicons-close',
		);
		$panel = $render( $disclosure, $input, $patch, $mode );
		$expect( false !== strpos( $panel, 'role="heading" aria-level="4"' ), 'A non-native title gets the filtered level.' );
		$expect( false !== strpos( $panel, Icons::render( 'ionicons-star' ) ) && false !== strpos( $panel, Icons::render( 'ionicons-close' ) ), 'Both filtered glyphs reach the live disclosure.' );
		$native = $render( $disclosure, $input, array( 'title_tag' => 'h3' ), $mode );
		$expect( false !== strpos( $native, '<h3 class="sow-accordion-title"' ) && false === strpos( $native, 'aria-level=' ), 'Do not add a second heading role to a native heading.' );
		$static = $render( $disclosure, $input, $patch, $mode, true );
		$expect( false === strpos( $static, 'data-sow-icon' ) && false === strpos( $static, 'sow-accordion-open-close-button' ), 'A portable copy omits decorative controls.' );
		$strip = array(
			'title_tag'             => 'h2',
			'responsive_breakpoint' => '640px',
			'avatar_image_size'     => '47px',
			'link_avatar'           => false,
			'link_name'             => false,
			'link_all_posts'        => false,
			'author_bio'            => false,
		);
		$card  = $render( $author, $profile, $strip, $mode );
		$expect( false !== strpos( $card, 'sow-author-box-breakpoint-640px' ) && false !== strpos( $card, '<h2 class="sow-author-box-title"' ), 'Author display uses the filtered breakpoint and heading.' );
		$expect( false !== strpos( $card, 'width="47"' ) && false === strpos( $card, 'sow-author-box-bio' ) && false === strpos( $card, 'sow-author-box-author' ), 'Size, biography and links can be changed independently.' );
		$expect( false !== strpos( $card, 'data-request="' . ( 'legacy' === $mode ? '94' : '47' ) . '"' ), 'Legacy mode requests a high resolution image for the layout size.' );
		$avatar_request = static function ( $size ) use ( $expect ) {
			$expect( 64 === $size, 'The avatar request hook receives the author design size.' );
			return '81';
		};
		add_filter( 'siteorigin_widgets_avatar_size', $avatar_request );
		try {
			$filtered = $render( $author, $profile, array(), $mode );
			$expect( false !== strpos( $filtered, 'width="64"' ) && false !== strpos( $filtered, 'data-request="' . ( 'legacy' === $mode ? '162' : '81' ) . '"' ), 'The requested source resolution may change independently of avatar layout width.' );
		} finally {
			remove_filter( 'siteorigin_widgets_avatar_size', $avatar_request );
		}
		$without = $render( $author, $profile, array( 'show_avatar' => false ), $mode );
		$expect( false === strpos( $without, 'sow-author-box-avatar' ), 'An extension can suppress the avatar.' );
		$type = $render(
			$features,
			$columns,
			array(
				'tag'           => 'h6',
				'feature_width' => '42%',
			),
			$mode
		);
		$expect( false !== strpos( $type, '<h6 class="sow-features-feature-title"' ) && false !== strpos( $type, '--sow-feature-override:42%' ), 'A theme can choose a feature heading and width.' );
		$default = $render( $features, $columns, array(), $mode );
		$expect( false === strpos( $default, '--sow-feature-override' ), 'Unfiltered feature rows retain their normal responsive layout.' );
	}
} finally {
	remove_filter( 'pre_get_avatar', $avatar, PHP_INT_MAX );
}

$button      = Catalog::widget( 'button' );
$destination = $examples['sow-button'];
$unlinked    = array(
	'url'        => '',
	'new_window' => true,
	'download'   => true,
) + $destination;
$classic     = $render( $button, $unlinked, array() );
$expect( false !== strpos( $classic, '<a ' ) && false === strpos( $classic, ' href=' ) && false === strpos( $classic, ' target=' ) && false === strpos( $classic, ' download' ), 'Classic themes can style the empty anchor without giving it a destination.' );
$expect( false === strpos( $render( $button, $unlinked, array(), 'modern' ), '<a ' ), 'An unlinked Modern button is text by default.' );
add_filter( 'siteorigin_widgets_button_always_add_anchor', '__return_false' );
try {
	$expect( false === strpos( $render( $button, $unlinked, array() ), '<a ' ), 'An extension can suppress an unnecessary anchor.' );
	$expect( false !== strpos( $render( $button, $destination, array() ), ' href=' ), 'A real button link stays intact.' );
} finally {
	remove_filter( 'siteorigin_widgets_button_always_add_anchor', '__return_false' );
}
add_filter( 'siteorigin_widgets_button_always_add_anchor', '__return_true' );
try {
	$expect( false !== strpos( $render( $button, $unlinked, array(), 'modern' ), '<a ' ), 'An extension can opt in to an empty anchor in either mode.' );
	$expect( false === strpos( $render( $button, $unlinked, array(), 'legacy', true ), '<a ' ), 'Portable buttons carry no placeholder links.' );
} finally {
	remove_filter( 'siteorigin_widgets_button_always_add_anchor', '__return_true' );
}

$movie              = Catalog::widget( 'video' );
$source             = $examples['sow-video'];
$source['playback'] = array(
	'autoplay'      => true,
	'hide_controls' => true,
);
$regular            = $render( $movie, $source, array() );
$expect( false !== strpos( $regular, ' muted' ) && false !== strpos( $regular, ' data-toggle-playback=' ), 'The accessible toggle enhances a muted autoplay request.' );
$player_choice = static function ( $value ) use ( $expect ) {
	$expect( true === $value, 'Legacy self-hosted playback hooks receive the requested hide and mute states.' );
	return false;
};
add_filter( 'sow_video_add_controls', $player_choice );
add_filter( 'sow_video_autoplay_mute_self_hosted', $player_choice );
try {
	$video = $render( $movie, $source, array() );
	$expect( false === strpos( $video, ' muted' ) && false === strpos( $video, 'data-toggle-playback' ) && false !== strpos( $video, ' controls' ), 'A playback policy can explicitly request sound with native controls.' );
	$copy = $render( $movie, $source, array(), 'legacy', true );
	$expect( false === strpos( $copy, ' autoplay' ) && false !== strpos( $copy, ' controls' ), 'A portable player always keeps native controls and waits for input.' );
} finally {
	remove_filter( 'sow_video_add_controls', $player_choice );
	remove_filter( 'sow_video_autoplay_mute_self_hosted', $player_choice );
}

$headline = Catalog::widget( 'headline' );
$paired   = $examples['sow-headline'];
$none     = $paired + array( 'divider' => array( 'style' => 'none' ) );
$spacer   = $paired + array( 'divider' => array( 'style' => '' ) );
$expect( ! $variables( $headline, $none )['has_divider'], 'An explicit none hides the separator.' );
$expect( $variables( $headline, $spacer )['has_divider'], 'A saved empty style still occupies the space between two headings.' );
$video = Catalog::widget( 'video' );
$clip  = $examples['sow-video'];
foreach ( array( 'legacy', 'modern' ) as $mode ) {
	$hidden = $render( $headline, $paired, array( 'has_divider' => false ), $mode );
	$expect( false === strpos( $hidden, 'class="decoration' ), 'A template filter removes a configured divider and its space.' );
	$shown = $render(
		$headline,
		$none,
		array(
			'has_divider' => true,
			'order'       => array( 'sub_headline', 'divider', 'headline' ),
		),
		$mode
	);
	$expect( strpos( $shown, 'Routes for the weekend' ) < strpos( $shown, 'class="decoration"' ) && strpos( $shown, 'class="decoration"' ) < strpos( $shown, 'Into the wild' ), 'A restored divider preserves the filtered order.' );
	$blank = $render( $headline, $spacer, array(), $mode );
	$expect( false !== strpos( $blank, 'legacy' === $mode ? 'border-top-style:solid' : 'sow-headline-spacer' ), 'A direct blank style follows the selected stylesheet mode.' );
	$old_movie     = $render( $video, $clip, array(), $mode );
	$expected_flag = 'legacy' === $mode ? '0' : '1';
	$expect( false !== strpos( $old_movie, 'data-fitvids="' . $expected_flag . '"' ), 'Sparse Video embeds retain the default for the selected stylesheet mode.' );
	foreach ( array( true, false ) as $enabled ) {
		$input = $clip + array( 'playback' => array( 'fitvids' => $enabled ) );
		$movie = $render( $video, $input, array(), $mode );
		$expect( false !== strpos( $movie, 'data-fitvids="' . (int) $enabled . '"' ), 'Both modes honor an explicit FitVids setting.' );
		$switched = $render( $video, $input, array( 'fitvids' => ! $enabled ), $mode );
		$expect( false !== strpos( $switched, 'data-fitvids="' . (int) ( ! $enabled ) . '"' ), 'The final template filter can change the responsive flag.' );
	}
}

// An absent date, the Default option and an explicit pattern are
// distinguishable by a Recent Posts template.
$recent    = Catalog::widget( 'recent-posts' );
$site_date = static function () {
	return 'jS F Y';
};
add_filter( 'pre_option_date_format', $site_date );
try {
	$schema = $recent->get_widget_form();
	$expect( 'jS F Y' === $schema['recent_settings']['fields']['date_output_format']['default'], 'The PHP field publishes the actual WordPress date pattern.' );
	$controls = Assets::publicFields( $schema, $recent );
	$expect( '' === $controls['recent_settings']['fields']['date_output_format']['default'], 'New widgets follow the site default without pinning its current format.' );
	foreach ( array( null, '', 'Y-m-d', 'd/m/Y' ) as $choice ) {
		$options = null === $choice ? array() : array( 'date_output_format' => $choice );
		$view    = $variables( $recent, array( 'recent_settings' => $options ) );
		$expect( ( $choice ?? 'jS F Y' ) === $view['settings']['date_output_format'], 'Recent Posts template preserves the difference between a missing and a blank format.' );
	}
} finally {
	remove_filter( 'pre_option_date_format', $site_date );
}

// A theme may receive both static and interactive maps. Use a temporary
// synthetic provider setting. This test never contacts a map endpoint.
$map         = Catalog::widget( 'google-map' );
$map_option  = 'pre_option_so_widget_settings[' . get_class( $map ) . ']';
$breakpoints = array(
	array( null, '780' ),
	array( '', '780' ),
	array( 0, '780' ),
	array( 430, 430 ),
	array( '720', '720' ),
	array( '650px', '650px' ),
	array( '30em', '30em' ),
	array( '561.5', '561.5' ),
	array( 'unavailable', '780' ),
);
foreach ( $breakpoints as $widths ) {
	$map_width = static function () use ( $widths ) {
		return null === $widths[0] ? array() : array( 'responsive_breakpoint' => $widths[0] );
	};
	add_filter( $map_option, $map_width );
	try {
		$interactive = $variables( $map, array() );
		$static      = $variables( $map, array( 'settings' => array( 'map_type' => 'static' ) ) );
		$expect( $widths[1] === $interactive['map_data']['breakpoint'], 'Interactive templates receive the original breakpoint representation.' );
		$expect( $widths[1] === $static['breakpoint'], 'Static templates receive the same breakpoint without an automatic px suffix.' );
	} finally {
		remove_filter( $map_option, $map_width );
	}
}
$settings = static function () {
	return array(
		'api_key'               => 'synthetic-browser',
		'map_consent'           => true,
		'map_consent_notice'    => '<p>Ask before loading.</p>',
		'map_consent_btn_text'  => 'Agree',
		'responsive_breakpoint' => '667px',
	);
};
$options  = static function ( $html ) use ( $expect ) {
	$node = new WP_HTML_Tag_Processor( $html );
	$expect( $node->next_tag( array( 'class_name' => 'sow-google-map-canvas' ) ), 'The active map has a client canvas.' );
	$decoded = json_decode( (string) $node->get_attribute( 'data-options' ), true );
	$expect( is_array( $decoded ), 'Encoded provider settings survive HTML transport.' );
	return $decoded;
};
$coast    = array(
	'map_center' => array( 'location' => 'Sea &amp; Shore' ),
	'settings'   => array(
		'map_id'                  => 'sampleMap',
		'width'                   => '400px',
		'height'                  => '300px',
		'zoom'                    => 0,
		'mobile_zoom'             => 7,
		'destination_url'         => '/bay/',
		'new_window'              => true,
		'fallback_image_fallback' => '/coast.jpg',
	),
	'markers'    => array(
		'marker_icon_fallback' => '/pin.png',
		'marker_positions'     => array(
			array(
				'place'                       => 'Cabin &amp; Pier',
				'info'                        => '<em>Share</em>',
				'info_max_width'              => '340px',
				'custom_marker_icon_fallback' => '/home.png',
				'custom_marker_icon_size'     => 'medium',
			),
		),
		'info_display'         => 'always',
		'markers_draggable'    => true,
	),
	'styles'     => array(
		'style_method'        => 'raw_json',
		'styled_map_name'     => 'Blue &amp; Gold',
		'raw_json_map_styles' => '[{"featureType":"road","stylers":[{"color":"#112233"}]}]',
	),
	'directions' => array(
		'origin'      => 'Hill &amp; Bay',
		'destination' => 'Café',
		'travel_mode' => 'bicycling',
		'avoid_tolls' => true,
		'waypoints'   => array(
			array(
				'location' => 'Pier &amp; Bay',
				'stopover' => true,
			),
		),
	),
);
add_filter( $map_option, $settings );
try {
	$original = $variables( $map, $coast );
	$expected = array( 'map_id', 'map_data', 'fallback_image_data', 'map_consent', 'map_consent_notice', 'map_consent_btn_text', 'consent_background_image' );
	$expect( ! array_diff( $expected, array_keys( $original ) ), 'Interactive map templates expose the historical consent and presentation fields.' );
	$details = $original['map_data'];
	$expect( 'Sea &amp; Shore' === $details['address'] && '667px' === $details['breakpoint'], 'Legacy presentation data retains entities and breakpoint units.' );
	$expect( 0 === $details['zoom'] && 7 === $details['mobileZoom'] && $details['markersDraggable'], 'Explicit zero zoom, responsive zoom and marker drag behavior survive.' );
	$expect( 'medium' === $details['markerPositions'][0]['customMarkerIconSize'] && '340px' === $details['markerPositions'][0]['infoMaxWidth'], 'Per-marker image and bubble settings remain accessible.' );
	$expect( 'bicycling' === $details['directions']['travelMode'] && 'Pier &amp; Bay' === $details['directions']['waypoints'][0]['location'], 'Waypoints keep editor casing until client serialization.' );
	$expect( 'Blue &amp; Gold' === $details['mapName'] && '#112233' === $details['mapStyles'][0]['stylers'][0]['color'], 'Provider template fields preserve the original custom style rule.' );
	$expect( false !== strpos( $original['fallback_image_data']['img'], '/coast.jpg' ), 'The fallback image can come from an explicit URL.' );
	$details['address']                            = 'Bay &amp; &quot;Coast&quot;';
	$details['center_user_location']               = true;
	$details['markerPositions'][0]['place']        = 'Town &amp; Park';
	$details['markerPositions'][0]['infoMaxWidth'] = '216px';
	$details['mapStyles'][0]['stylers'][]          = array( 'visibility' => false );
	$details['mapName']                            = 'Rivers &amp; Parks';
	$details['unrelated_private_metadata']         = 'do-not-include';
	$modified                                      = array(
		'map_id'                   => 'coastal',
		'map_data'                 => $details,
		'map_consent_notice'       => '<p>Confirm the <em>provider</em>.</p>',
		'map_consent_btn_text'     => 'Confirm choice',
		'consent_background_image' => '/cover.png',
	);
	$static                                        = $coast;
	$static['settings']['map_type']                = 'static';
	$static_template                               = $variables( $map, $static );
	$expect( ! array_diff( array( 'src_url', 'destination_url', 'new_window', 'fallback_image_data', 'breakpoint' ), array_keys( $static_template ) ), 'Static themes receive an image URL and link settings.' );
	$expect( ! isset( $static_template['map_data'] ) && $static_template['new_window'] && '/bay/' === $static_template['destination_url'], 'Static maps keep their own template contract.' );
	parse_str( wp_parse_url( $static_template['src_url'], PHP_URL_QUERY ), $parts );
	$expect( '400x300' === $parts['size'] && 'Sea & Shore' === $parts['center'] && '0' === $parts['zoom'], 'Static dimensions use numbers without duplicate pixel units.' );
	foreach ( array( 'legacy', 'modern' ) as $mode ) {
		$filter_calls = 0;
		$count        = static function ( $styles ) use ( &$filter_calls ) {
			++$filter_calls;
			return $styles;
		};
		add_filter( 'siteorigin_widgets_google_maps_widget_styles', $count );
		try {
			$html = $render( $map, $coast, $modified, $mode );
			$expect( 1 === $filter_calls, 'A single map invokes the style provider once.' );
		} finally {
			remove_filter( 'siteorigin_widgets_google_maps_widget_styles', $count );
		}
		$expect( false !== strpos( $html, 'id="map-canvas-coastal"' ) && false !== strpos( $html, '/cover.png' ), 'The filtered canvas ID and custom consent background are applied.' );
		$expect( false !== strpos( $html, '<em>provider</em>' ) && false !== strpos( $html, 'Confirm choice' ), 'Consent markup and action label can be customized.' );
		$client = $options( $html );
		$expect( 'Bay & "Coast"' === $client['address'] && 667 === $client['breakpoint'] && $client['center_user_location'], 'The browser receives decoded values and Premium geolocation support.' );
		$expect( ! isset( $client['locationControl'] ), 'A map template flag by itself does not add a second location control.' );
		$expect( '/pin.png' === $client['markerIcon'] && '/home.png' === $client['markerPositions'][0]['icon'], 'Global and per-marker fallback images remain distinct.' );
		$expect( 'Town & Park' === $client['markerPositions'][0]['place'] && 216 === $client['markerPositions'][0]['infoMaxWidth'], 'Changes to place and width reach the browser.' );
		$expect( 'BICYCLING' === $client['directions']['travelMode'] && 'Pier & Bay' === $client['directions']['waypoints'][0]['location'], 'The provider receives decoded waypoint data and uppercase travel mode.' );
		$expect( 'Rivers & Parks' === $client['styledMapName'] && 'off' === $client['mapStyles'][0]['stylers'][1]['visibility'], 'Boolean visibility becomes a Maps style value.' );
		$expect( false === strpos( $html, 'do-not-include' ), 'Unrelated template data stays outside provider options.' );
		$static_html = $render(
			$map,
			$static,
			array(
				'src_url'         => '/coast-map.png',
				'destination_url' => '/marina/',
				'new_window'      => false,
				'breakpoint'      => '555px',
			),
			$mode
		);
		$client      = $options( $static_html );
		$expect( $client['static'] && 555 === $client['breakpoint'] && '/coast-map.png' === $client['staticSource'] && '' === $client['apiKey'], 'A replacement static image uses its own source and breakpoint without a Google key.' );
		$expect( false !== strpos( $static_html, 'href="/marina/"' ) && false === strpos( $static_html, 'href="/bay/"' ), 'A static link replacement is respected.' );
		$expect( false !== strpos( $static_html, 'sow-map-load' ) && false === strpos( $static_html, 'src="/coast-map.png"' ), 'Static sources wait for consent.' );
		foreach ( array( $coast, $static ) as $sample ) {
			$text = $render( $map, $sample, array(), $mode, true );
			$expect( false !== strpos( $text, '/coast.jpg' ) && false !== strpos( $text, '/bay/' ), 'Public deactivation copies retain the fallback image and destination.' );
			$expect( false === strpos( $text, 'synthetic-browser' ) && false === strpos( $text, 'data-options' ) && false === strpos( $text, 'sow-map-consent' ), 'Deactivated widgets keep the map key, canvas and consent UI out of portable HTML.' );
		}
	}
} finally {
	remove_filter( $map_option, $settings );
}

require __DIR__ . '/fixtures/carousel-templates.php';
$panel_sources = require __DIR__ . '/fixtures/panel-sources.php';
$panel_sources( $expect );

WP_CLI::success( $total . ' template filter checks passed.' );
