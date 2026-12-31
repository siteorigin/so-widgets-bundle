<?php
/** Run on an isolated WordPress site, optionally after network conversion. */
use SiteOrigin\Widgets\CarouselStyle;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\CssMode;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a local disposable site with an administrator.' );
}
$checks = 0;
$expect = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$stored = array();
foreach ( array( CssMode::OPTION, CssMode::MARKER ) as $option ) {
	$stored[ $option ] = get_option( $option, null );
}
$installed = '2.0.0';
$report    = static function () use ( &$installed ) {
	return $installed;
};
$version   = 'pre_option_siteorigin_widget_bundle_version';
$choice    = static function () {
	return 'modern';
};
$widget    = Catalog::widget( 'button' );
$instance  = array(
	'text' => 'Read the notes',
	'url'  => '/notes/',
);
$native    = array( 'sow_block' => true );
$render    = static function ( $portable = false ) use ( $widget, $instance, $native ) {
	return $widget->html( $instance, $native, $portable );
};
$legacy    = static function ( $html ) {
	return strpos( $html, 'sowb-legacy' ) !== false;
};
$owner     = get_current_user_id();
$clears    = 0;
$record    = static function () use ( &$clears ) {
	++$clears;
};
add_action( 'siteorigin_widgets_stylesheet_cleared', $record );
add_filter( $version, $report );
try {
	delete_option( CssMode::OPTION );
	delete_option( CssMode::MARKER );
	$activation = 'activate_' . plugin_basename( SOW_BUNDLE_BASE_FILE );
	$expect( false !== has_action( $activation, array( CssMode::class, 'discover' ) ), 'Activation checks for an older release.' );
	CssMode::discover();
	$expect( get_option( CssMode::MARKER, null ) === null && get_option( CssMode::OPTION, null ) === null, 'Fresh installs leave both settings absent.' );
	$expect( siteorigin_widgets_css_mode() === 'modern' && ! $legacy( $render() ), 'A fresh site starts with modern styles.' );
	$static    = $render( true );
	$installed = '1.77.1';
	CssMode::discover();
	$expect( get_option( CssMode::MARKER ) && get_option( CssMode::OPTION, null ) === null, 'Replacing the files preserves a release site without choosing a mode for its owner.' );
	$expect( siteorigin_widgets_css_mode() === 'legacy' && $legacy( $render() ), 'Previously installed sites preserve their original presentation.' );
	// A Classic page can hold an older, unsaved Hero value and unit pair.
	// The old editor converted it to one percentage when the form was saved.
	$hero  = Catalog::widget( 'hero' );
	$inset = array(
		'frames' => array( array( 'content' => '<h2>Harbour</h2>' ) ),
		'layout' => array(
			'desktop' => array(
				'padding_sides'      => '5',
				'padding_sides_unit' => '%',
			),
		),
	);
	$expect( false !== strpos( $hero->html( $inset ), '--sow-inset:5px' ), 'An unchanged direct Hero keeps the pixel inset used by the old frontend.' );
	$expect( false !== strpos( $hero->html( $inset, $native ), '--sow-inset:5%' ), 'A native Hero block still interprets the saved percentage.' );
	foreach ( array( array(), $inset ) as $prior ) {
		$saved = $hero->update( $inset, $prior );
		$expect( '5%' === $saved['layout']['desktop']['padding_sides'] && false !== strpos( $hero->html( $saved ), '--sow-inset:5%' ), 'A form save or import uses the combined measurement.' );
	}
	$wider = static function ( $data ) {
		$data['layout']['desktop']['padding_sides'] = '12%';
		return $data;
	};
	add_filter( 'siteorigin_widgets_instance_sow-hero', $wider );
	try {
		$expect( false !== strpos( $hero->html( $inset ), '--sow-inset:12%' ), 'An explicit Hero filter still overrides a legacy inset.' );
	} finally {
		remove_filter( 'siteorigin_widgets_instance_sow-hero', $wider );
	}
	$image = Catalog::widget( 'image' );
	$photo = array( 'image_fallback' => home_url( '/harbour.jpg' ) );
	$expect( strpos( $image->html( $photo ), 'sow-image-bound' ) !== false, 'A sparse direct image uses the checked form default.' );
	$expect( strpos( $image->html( $photo, $native ), 'sow-unbound' ) !== false, 'A sparse legacy block leaves the maximum width to the theme.' );
	foreach ( array( '', false, 0 ) as $unchecked ) {
		$unbound = $photo + array( 'bound' => $unchecked );
		$expect( strpos( $image->html( $unbound, $native ), 'sow-unbound' ) !== false, 'Explicitly unchecked native blocks retain their original width behavior.' );
		$expect( strpos( $image->html( $unbound ), 'sow-unbound' ) !== false, 'Unchecked direct images also keep the original behavior.' );
	}
	$expect( strpos( $image->html( $photo + array( 'bound' => true ), $native ), 'sow-image-bound' ) !== false, 'An explicit checked block constrains linked or unlinked images.' );
	$rows          = array(
		array(
			'title'        => 'First',
			'content_text' => 'Start here.',
		),
		array(
			'title'         => 'Next',
			'initial_state' => 'closed',
			'content_text'  => 'Continue.',
		),
	);
	$questions     = Catalog::widget( 'accordion' );
	$panes         = array( 'panels' => $rows );
	$classic_panes = $questions->html( $panes );
	$block_panes   = do_blocks(
		get_comment_delimited_block_content(
			Catalog::block( get_class( $questions ) ),
			array(
				'widgetClass' => get_class( $questions ),
				'widgetData'  => $panes,
			),
			''
		)
	);
	$expect( strpos( $classic_panes, '--sow-head:#757575' ) !== false && ! preg_match( '/<details[^>]* open/', $classic_panes ), 'Sparse sidebar and Page Builder accordions use the original picker and closed state.' );
	$expect( strpos( $block_panes, '--sow-head:' ) === false && preg_match_all( '/<details[^>]* open/', $block_panes ) === 1, 'Old native blocks displayed incomplete rows open and explicitly closed rows closed.' );
	$expect( false !== strpos( $block_panes, 'sow-icon-ionicons' ) && false !== strpos( $block_panes, 'sow-accordion-open-button' ), 'The older disclosure icon pair is available to themes and extensions.' );
	foreach ( array( '', 'unavailable-icon' ) as $pick ) {
		$controls   = $panes + array(
			'design' => array(
				'heading' => array(
					'icon_open'  => $pick,
					'icon_close' => $pick,
				),
			),
		);
		$published  = $questions->html( $controls );
		$block_view = $questions->html( $controls, $native );
		foreach ( array( $published, $block_view, $questions->html( $controls, array(), true ) ) as $copy ) {
			$text = wp_strip_all_tags( $copy );
			$expect( trim( preg_replace( '/\s+/u', ' ', $text ) ) === 'First Start here. Next Continue.', 'No decorative control text in feed, copy or portable representations.' );
		}
		if ( '' === $pick ) {
			$expect( substr_count( $published, 'sow-icon-ionicons' ) === 4, 'Each empty pair uses the two historical Ionicons.' );
		}
	}
	$expect( wp_style_is( 'sowb-front-classic-panels' ) && wp_style_is( 'sowb-front-panels' ), 'Classic disclosures load the original spacing and accessible behavior together.' );
	$carousel     = Catalog::widget( 'anything-carousel' );
	$slides       = array(
		'items'      => array(
			array(
				'title'        => 'Beach',
				'content_text' => 'Follow the river.',
			),
			array(
				'title'        => 'Jetty',
				'content_text' => 'Look for birds.',
			),
		),
		'design'     => array( 'item' => array( 'margin' => '0 0 0 0' ) ),
		'responsive' => array(
			'tablet' => array(
				'portrait' => array(
					'breakpoint' => 780,
					'navigation' => false,
				),
			),
		),
	);
	$direct_cards = $carousel->html( $slides );
	$block_cards  = $carousel->html( $slides, $native );
	$expect( strpos( $direct_cards, '--sow-item-margin:0 0 0 0' ) !== false && strpos( $direct_cards, '--sow-item-left:0px' ) !== false, 'Direct carousels keep four explicit zero margins.' );
	$expect( strpos( $block_cards, '--sow-item-margin:0 12px 64px 12px' ) !== false && strpos( $block_cards, 'sow-carousel-inherit' ) !== false, 'Early native carousels inherit title presentation and default spacing.' );
	$expect( strpos( $direct_cards, 'sow-carousel-previous' ) !== false && strpos( $block_cards, 'sow-carousel-previous' ) === false, 'Incomplete native and direct rows distinguish saved navigation defaults.' );
	$expect( strpos( $direct_cards, 'data-sow-navigation="480,1025,1366"' ) !== false && strpos( $direct_cards, '&quot;breakpoint&quot;:780' ) !== false, 'Classic keeps control visibility separate from the saved movement threshold.' );
	$expect( wp_style_is( 'sowb-front-classic-anything' ) && ! wp_style_is( 'sowb-front-classic-carousel' ), 'Anything Carousel loads only its own Classic stylesheet.' );
	$blank_title = array( 'design' => array( 'item_title' => array( 'tag' => '' ) ) );
	$legacy_post = CarouselStyle::classic( 'post-carousel', $blank_title, false );
	$expect( ! empty( $legacy_post['_sow_inherit_title'] ) && '' === $legacy_post['design']['item_title']['tag'], 'A blank Post Carousel title in Page Builder inherits theme typography without changing the stored selection.' );
	$expect( empty( CarouselStyle::classic( 'post-carousel', array(), false )['_sow_inherit_title'] ), 'A missing Post Carousel title setting keeps the original widget defaults.' );
	$expect( ! empty( CarouselStyle::classic( 'post-carousel', array(), true )['_sow_inherit_title'] ), 'A sparse native carousel retains theme typography.' );
	$custom = static function ( $vars ) {
		$vars['breakpoint_mobile'] = '355px';
		return $vars;
	};
	add_filter( 'siteorigin_widgets_less_variables_sow-anything-carousel', $custom );
	try {
		$expect( false !== strpos( $carousel->html( $slides ), 'data-sow-navigation="355,1025,1366"' ), 'An extension can still change the mobile control threshold.' );
	} finally {
		remove_filter( 'siteorigin_widgets_less_variables_sow-anything-carousel', $custom );
	}
	$card_copy = $carousel->html( $slides, $native, true );
	$expect( false === strpos( $card_copy, 'sow-slide-controls' ) && false !== strpos( $card_copy, 'Follow the river.' ) && false !== strpos( $card_copy, 'Look for birds.' ), 'Deactivated carousels show both stops without navigation controls.' );
	$direct = $widget->html( $instance );
	$expect( strpos( $direct, 'data-theme="flat"' ) !== false && strpos( $direct, '--sow-align:center' ) !== false && strpos( $direct, 'ow-button-hover' ) !== false, 'The original widget API expanded missing Button settings before rendering.' );
	$headline = Catalog::widget( 'headline' );
	$title    = array(
		'headline' => array(
			'text'        => 'Guide to the area',
			'line_height' => 1.25,
		),
	);
	$banner   = $headline->html( $title );
	$expect( strpos( $banner, 'line-height:1.25em' ) !== false && strpos( $banner, 'border-top-width:1px' ) !== false && strpos( $banner, '--sow-align:center' ) !== false, 'A direct Headline preserved its original rule, line-height unit and centering.' );
	$figure = array(
		'headline' => array(
			'text'      => '2,785',
			'tag'       => 'h3',
			'font_size' => '4em',
		),
	);
	$expect( false !== strpos( $headline->html( $figure ), '--sow-number-width:4.5' ), 'Classic can fit a large grouped number to the available heading width.' );
	$expect( false === strpos( $headline->html( $figure, $native, true ), 'sow-headline-number' ), 'The portable heading stays ordinary text.' );
	$figure['headline']['text'] = '٢٬٧٨٥';
	$expect( false !== strpos( $headline->html( $figure, $native ), '--sow-number-width:4.5' ), 'Localized digits count once each in the original numeric heading.' );
	$figure['headline']['destination_url'] = '/route/';
	$expect( false === strpos( $headline->html( $figure ), 'sow-headline-number' ), 'Linked numeric labels remain ordinary anchors.' );
	unset( $figure['headline']['destination_url'] );
	foreach ( array( '2,785 kilometres', '1,000,000', '<em>2,785</em>', '1234567890', 'AWordWithoutSpaces' ) as $label ) {
		$figure['headline']['text'] = $label;
		$expect( false === strpos( $headline->html( $figure ), 'sow-headline-number' ), 'Headings with words, longer labels and inline formatting retain normal wrapping.' );
	}
	// Theme layouts can store an unanswered measurement as JSON false, even with a unit.
	$empty_height = array(
		'line_height'      => false,
		'line_height_unit' => 'px',
	);
	$imported     = array(
		'headline'     => array(
			'text' => 'Rock pools',
			'tag'  => 'h2',
		) + $empty_height,
		'sub_headline' => array(
			'text' => 'Visit at low tide',
			'tag'  => 'p',
		) + $empty_height,
		'divider'      => array( 'style' => 'none' ),
	);
	foreach ( array( array(), $native ) as $args ) {
		$expect( 2 === substr_count( $headline->html( $imported, $args ), 'line-height:1.4em' ), 'Both lines of a prebuilt Headline retain the original line spacing for an unset measurement.' );
		$custom_height                                = $imported;
		$custom_height['headline']['line_height']     = '32px';
		$custom_height['sub_headline']['line_height'] = '1.7em';
		$sized                                        = $headline->html( $custom_height, $args );
		$expect( false !== strpos( $sized, 'line-height:32px' ) && false !== strpos( $sized, 'line-height:1.7em' ), 'Explicit measurements still take precedence over the theme layout defaults.' );
	}
	$button = $render();
	$expect( strpos( $button, 'data-theme="atom"' ) !== false && strpos( $button, '--sow-align:inherit' ) !== false, 'An instance saved before the Flat default still inherits alignment and uses Atom.' );
	$expect( strpos( $button, '--sow-bg:#41a9d5' ) !== false && strpos( $button, '--sow-shade:#298fba' ) !== false && strpos( $button, 'ow-button-hover' ) === false, 'A sparse button keeps its original gradient without automatic hover.' );
	$classic = $instance + array(
		'design' => array(
			'hover'                  => true,
			'theme'                  => 'atom',
			'button_color'           => '#801009',
			'hover_background_color' => '#9a164b',
			'rounding'               => 0.2,
		),
	);
	$hovered = $widget->html( $classic );
	$expect( strpos( $hovered, '--sow-active-bg:#a3174f' ) !== false && strpos( $hovered, '--sow-active-shade:#76113a' ) !== false, 'Atom computes both stops from the saved hover color.' );
	$expect( strpos( $hovered, '--sow-active-border:#ac1954 #a3174f #961549' ) !== false && strpos( $hovered, 'border-radius:0.2em' ) !== false, 'Each edge retains its own highlight and old numeric radii use the original unit.' );
	$cta = Catalog::widget( 'cta' )->html(
		array(
			'title'  => 'A short walk',
			'button' => $instance,
		),
		$native
	);
	$expect( strpos( $cta, 'data-theme="atom"' ) !== false, 'Nested CTAs do not lose the original sparse button data during default expansion.' );
	$expect( strpos( $cta, 'sow-cta-classic' ) !== false && strpos( $cta, 'sow-cta-bordered' ) === false && strpos( $cta, '#f8f8f8' ) === false, 'A sparse CTA keeps an unpainted background and no border.' );
	$colors = array(
		'background_color' => '#fcfcfa',
		'border_color'     => '#887755',
		'title_color'      => '#002211',
	);
	$call   = array(
		'title'  => 'Find a route',
		'button' => $instance,
	);
	$paired = Catalog::widget( 'cta' )->html(
		$call + array(
			'sub_title' => 'Choose your starting point',
			'design'    => array(
				'fonts' => array(
					'title_tag'     => 'h4',
					'sub_title_tag' => 'h5',
				),
			),
		)
	);
	$expect( strpos( $paired, 'background-color:#f8f8f8' ) !== false && strpos( $paired, 'border-color:#e3e3e3' ) !== false && strpos( $paired, '<h4 class="sow-cta-subtitle"' ) !== false, 'The 1.x CTA picker pair displayed two H4s and direct widgets received the standard frame.' );
	$older  = Catalog::widget( 'cta' )->html( $call + array( 'design' => $colors ), $native );
	$nested = Catalog::widget( 'cta' )->html( $call + array( 'design' => array( 'colors' => $colors ) ) );
	$expect( false !== strpos( $older, 'background-color:#fcfcfa' ) && false !== strpos( $older, 'color:#002211' ) && false === strpos( $older, '#887755' ), 'Pre-section CTA fill and title colors do not add a border.' );
	$expect( false !== strpos( $nested, 'border-color:#887755' ) && false !== strpos( $nested, 'sow-cta-bordered' ), 'A nested CTA border remains visible.' );
	$expect( wp_script_is( 'sowb-classic-cta' ) && wp_style_is( 'sowb-front-classic-cta' ), 'The button offset observer and Classic styles are loaded for live CTAs.' );
	$flat = $widget->html(
		$instance + array(
			'design' => array(
				'theme' => 'flat',
				'hover' => true,
			),
		)
	);
	$expect( strpos( $flat, 'data-theme="flat"' ) !== false && strpos( $flat, '--sow-active-bg:#52b1d9' ) !== false, 'An explicitly saved Flat theme keeps its hover highlight.' );
	$expect( $widget->form_options()['design']['fields']['theme']['default'] === 'flat' && ! isset( $instance['design'] ), 'Rendering sparse data does not alter the stored source or the new widget defaults.' );
	$editor  = Catalog::widget( 'editor' );
	$autop   = static function () {
		return array( 'autop_default' => false );
	};
	$setting = 'pre_option_so_widget_settings[' . get_class( $editor ) . ']';
	add_filter( $setting, $autop );
	try {
		$expect( $editor->form_options()['autop']['default'] === false, 'The Editor uses the site choice for new controls.' );
		$explicit = $editor->html(
			array(
				'text'  => "Walk south.\n\nLook left.",
				'autop' => true,
			)
		);
		$expect( substr_count( $explicit, '<p>' ) === 2, 'The global paragraph setting cannot override a saved choice.' );
	} finally {
		remove_filter( $setting, $autop );
	}
	$before = $clears;
	CssMode::discover();
	$expect( $before === $clears, 'Repeated discovery cannot invalidate page caches.' );
	$installed = '2.0.0';
	$expect( siteorigin_widgets_css_mode() === 'legacy', 'An upgraded site remains on classic styles after the version check.' );
	$expect( $render( true ) === $static, 'Portable content is independent of the style preference.' );
	$hits = 0;
	$only = static function ( $mode ) use ( &$hits ) {
		++$hits;
		return $mode;
	};
	add_filter( 'siteorigin_css_mode', $only );
	try {
		$expect( siteorigin_widgets_css_mode() === 'legacy' && $hits === 1, 'The shared filter runs exactly once per lookup, even with Page Builder.' );
	} finally {
		remove_filter( 'siteorigin_css_mode', $only );
	}
	add_filter( 'siteorigin_css_mode', $choice, 999 );
	try {
		$expect( ! $legacy( Context::preview( $render ) ), 'An isolated preview can show modern styles.' );
		$expect( false !== strpos( $hero->html( $inset ), '--sow-inset:5%' ), 'Modern interprets both parts of the measurement without an edit.' );
		$modern_cards = $carousel->html( $slides, $native );
		$expect( strpos( $modern_cards, 'data-sow-navigation' ) === false && strpos( $modern_cards, 'sow-carousel-previous' ) !== false, 'Modern uses the widget thresholds for both movement and controls.' );
		$expect( $card_copy === $carousel->html( $slides, $native, true ), 'Switching modes leaves a saved carousel copy unchanged.' );
	} finally {
		remove_filter( 'siteorigin_css_mode', $choice, 999 );
	}
	$expect( $legacy( $render() ) && ! get_option( CssMode::OPTION ) && $clears === $before, 'The preview left the next render and shared preferences unchanged.' );
	$expect( CssMode::editable() === ! function_exists( 'siteorigin_panels_css_mode' ), 'One active plugin supplies the style selector.' );
	wp_set_current_user( 0 );
	CssMode::save( 'modern' );
	wp_set_current_user( $owner );
	$expect( ! get_option( CssMode::OPTION ) && ! CssMode::preference(), 'Widget access does not authorize a site-wide style change.' );
	if ( CssMode::editable() ) {
		CssMode::save( 'modern' );
	} else {
		update_option( CssMode::OPTION, 'modern' );
		CssMode::save( 'legacy' );
	}
	$expect( 'modern' === siteorigin_widgets_css_mode() && ! $legacy( $render() ) && $clears > $before, 'An explicit choice takes effect immediately and invalidates page caches.' );
	$installed = '1.77.1';
	CssMode::discover();
	$expect( 'modern' === siteorigin_widgets_css_mode(), 'Reinstalling the release and upgrading again preserves an explicit choice.' );
	$before = $clears;
	update_option( CssMode::OPTION, 'legacy' );
	$expect( $legacy( $render() ) && $clears > $before, 'Changing the option restores classic styles immediately.' );
	CssMode::save( array( 'modern' ) );
	CssMode::save( null );
	$expect( 'legacy' === CssMode::preference(), 'Missing or malformed settings do not clear the site preference.' );
	$before = $clears;
	delete_option( CssMode::OPTION );
	$expect( $legacy( $render() ) && $clears > $before, 'Clearing the choice uses the existing upgrade marker.' );
	if ( is_multisite() && in_array( 'network', $args ?? array(), true ) ) {
		remove_filter( $version, $report );
		$network = get_network();
		$id      = wpmu_create_blog( $network->domain, trailingslashit( $network->path ) . 'sowb-css-' . strtolower( wp_generate_password( 8, false ) ) . '/', 'Styles', $owner, array(), (int) $network->id );
		if ( is_wp_error( $id ) ) {
			throw new RuntimeException( $id->get_error_message() );
		}
		try {
			switch_to_blog( $id );
			try {
				$expect( siteorigin_widgets_css_mode() === 'modern' && ! $legacy( $render() ), 'A fresh subsite has an independent default.' );
				update_option( 'siteorigin_widget_bundle_version', '1.77.1' );
			} finally {
				restore_current_blog();
			}
			switch_to_blog( $id );
			try {
				$expect( get_option( CssMode::MARKER ) && $legacy( $render() ), 'Switching to an older subsite recognizes its own installation.' );
				update_option( CssMode::OPTION, 'modern' );
				$expect( ! $legacy( $render() ), 'The new subsite may make its own choice.' );
			} finally {
				restore_current_blog();
			}
			$expect( $legacy( $render() ) && ! CssMode::preference(), 'Restoring the original blog restores the original mode.' );
		} finally {
			wp_delete_site( $id );
		}
	}
} finally {
	wp_set_current_user( $owner );
	remove_filter( $version, $report );
	remove_action( 'siteorigin_widgets_stylesheet_cleared', $record );
	foreach ( $stored as $option => $value ) {
		if ( $value === null ) {
			delete_option( $option );
		} else {
			update_option( $option, $value );
		}
	}
}
WP_CLI::success( $checks . ' CSS preference, upgrade and preview checks.' );
