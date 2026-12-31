<?php
/**
 * Reproduce behavior that prompted earlier fixes, using public interfaces.
 * Run against a disposable WordPress site with wp eval-file.
 */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\BlogTerms;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Map;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

$count       = 0;
$expect      = static function ( $actual, $description ) use ( &$count ) {
	if ( ! $actual ) {
		throw new RuntimeException( $description );
	}
	++$count;
};
$contains    = static function ( $source, $part, $description ) use ( $expect ) {
	$expect( strpos( $source, $part ) !== false, $description );
};
$widget      = static function ( $slug ) {
	return Catalog::widget( $slug );
};
$examples    = require __DIR__ . '/examples.php';
$old_request = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$old_post    = $_POST;
$previous    = $GLOBALS['post'] ?? null;
$messages    = array();
$local       = static function ( $result, $values ) use ( &$messages ) {
	$messages[] = $values;
	return true;
};
add_filter( 'pre_wp_mail', $local, PHP_INT_MAX, 2 );
$counter = 0;
add_shortcode(
	'sowb_history_visit',
	static function () use ( &$counter ) {
		++$counter;
		return 'Available times';
	}
);

try {
	// Premium e52a121f changed the direction keys and left a named default.
	$animation          = $widget( 'lottie-player' );
	$original_direction = static function ( $fields ) {
		$fields['direction'] = array(
			'type'    => 'select',
			'default' => 'forward',
			'options' => array(
				'1'  => 'Forwards',
				'-1' => 'Backwards',
			),
		);
		return $fields;
	};
	add_filter( 'siteorigin_widgets_form_options_sow-lottie-player', $original_direction, PHP_INT_MAX );
	try {
		$playback = $animation->form_options();
		$expected = array( 'direction' => 'backward' );
		$expect( '-1' === Assets::publicFields( $playback )['direction']['value_aliases']['backward'], 'The inspector can select a saved direction by its current key.' );
		$expect( '-1' === $animation->add_defaults( $playback, $expected )['direction'], 'Historical reversed animations still play backwards.' );
		$expect( '1' === $animation->add_defaults( $playback, array() )['direction'], 'The named default resolves to the numeric direction.' );
		$expect( '-1' === $animation->update( $expected, array() )['direction'], 'A new import accepts the old backward value.' );
		$expect( 'backward' === $animation->update( $expected, $expected )['direction'], 'An unrelated change need not rewrite the original value.' );
		$playback['direction']['options']['backward'] = 'Separate option';
		$expect( 'backward' === Values::clean( $playback, $expected )['direction'], 'The exact choice takes priority over an alias.' );
		unset( $playback['direction']['options']['backward'], $playback['direction']['options']['-1'] );
		$expect( '1' === Values::clean( $playback, $expected )['direction'], 'An alias cannot introduce a value missing from the field options.' );
	} finally {
		remove_filter( 'siteorigin_widgets_form_options_sow-lottie-player', $original_direction, PHP_INT_MAX );
	}

	// 96506bf4 and theme-specific selectors for CTA typography.
	$cta = $widget( 'cta' )->html(
		array(
			'title'     => 'Visit the river',
			'sub_title' => 'Walk on the riverside',
			'design'    => array( 'colors' => array( 'title_color' => '#c81e1e' ) ),
		)
	);
	$contains( $cta, 'class="sow-cta-title"', 'CTA titles retain theme selectors.' );
	$contains( $cta, 'class="sow-cta-subtitle"', 'CTA subtitles retain theme selectors.' );
	$contains( $cta, 'color:#c81e1e', 'CTA title color overrides inherited heading styles.' );
	// 3639df00. The editor's shortcode belongs to the displayed post.
	$text = array(
		'text'  => '[sowb_history_visit]',
		'autop' => false,
	);
	foreach ( array( 'SITEORIGIN_PANELS_CACHE_RENDER', 'SITEORIGIN_PANELS_POST_CONTENT_RENDER', 'SITEORIGIN_PANELS_PREVIEW_RENDER' ) as $flag ) {
		$GLOBALS[ $flag ] = true;
		$widget( 'editor' )->html( $text );
		unset( $GLOBALS[ $flag ] );
	}
	$widget( 'editor' )->html( $text, array(), true );
	$expect( $counter === 0, 'Mirroring a page does not execute shortcodes.' );
	$widget( 'editor' )->html( $text );
	$expect( $counter === 1, 'A visible text widget expands the shortcode once.' );

	// 5b6e4dab, 291607c3, 06d5f089, 42b623dc. Preserve valid neighbors
	// while leaving unsupported block records available for later repair.
	$button    = $widget( 'button' );
	$attrs     = array(
		'widgetClass' => get_class( $button ),
		'widgetData'  => $examples['sow-button'],
		'anchor'      => 'booking',
		'className'   => 'special trip',
	);
	$name      = Catalog::block( get_class( $button ) );
	$valid     = str_replace( '<!-- wp:', "<!--\t  wp:", get_comment_delimited_block_content( $name, $attrs, '' ) );
	$unknown   = get_comment_delimited_block_content(
		'sowb/widget-block',
		array(
			'widgetClass' => null,
			'widgetData'  => array(),
		),
		''
	);
	$malformed = get_comment_delimited_block_content( $name, array( 'widgetData' => 'unavailable' ), '' );
	$saved     = Blocks::rewrite( $unknown . "\n" . $malformed . "\n" . $valid );
	$contains( $saved, $unknown . "\n" . $malformed, 'Incomplete records are not discarded.' );
	$contains( $saved, '</a>', 'Tabs or spaces before the block comment are accepted.' );
	$render = do_blocks( $saved );
	$contains( $render, 'id="booking"', 'The selected HTML anchor is present.' );
	$contains( $render, 'special trip', 'Theme classes are retained.' );
	$expect( substr_count( $render, 'id="booking"' ) === 1, 'Only the block that owns the anchor prints it.' );

	// 7ff77f16, 444afbd5. Migrate flat and encoded containers first.
	$moved = $button->update_without_saving(
		array(
			'align'        => 'right',
			'button_color' => '#16686a',
		)
	);
	$expect( $moved['design']['align'] === 'right' && $moved['design']['mobile_align'] === 'right', 'Flat button alignment becomes responsive.' );
	$expect( $moved['design']['button_color'] === '#16686a', 'A legacy button color survives filtering.' );
	// f87a19b8. A parent widget used to clean its nested measurements separately.
	foreach ( array(
		array( '1em', 'px', '1em' ),
		array( 16, 'px', '16px' ),
		array( '1.25', 'rem', '1.25rem' ),
		array( '0.75', '', '0.75em' ),
	) as list( $number, $selector, $length ) ) {
		$source = array(
			'text'   => 'Read more',
			'design' => array(
				'font_size'      => $number,
				'font_size_unit' => $selector,
				'padding'        => $number,
				'padding_unit'   => $selector,
			),
		);
		$nested = array(
			'frames' => array(
				array(
					'content' => '[buttons]',
					'buttons' => array( array( 'button' => $source ) ),
				),
			),
		);
		$given  = $button->update_without_saving( $source );
		$saved  = $widget( 'hero' )->update_without_saving( $nested );
		$inside = $saved['frames'][0]['buttons'][0]['button']['design'];
		$expect( $given['design']['font_size'] === $length && $given['design']['padding'] === $length, 'Standalone Button saves ' . $length );
		$expect( $inside['font_size'] === $length && $inside['padding'] === $length, 'Hero Button saves ' . $length );
		$markup = $widget( 'hero' )->html( $saved, array( 'sow_block' => true ) );
		$contains( $markup, 'font-size:' . $length, 'Reopened Hero retains the button text size.' );
		$contains( $markup, '--sow-padding:' . $length, 'Reopened Hero retains the button padding.' );
	}
	$encoded = $button->update_without_saving( array( 'design' => '{"align":"left"}' ) );
	$expect( $encoded['design']['align'] === 'left', 'A JSON group can be edited.' );
	$empty = $widget( 'hero' )->update_without_saving( array( 'design' => '' ) );
	$expect( is_array( $empty['design'] ), 'Empty hero settings become a group.' );
	$recent = $widget( 'recent-posts' )->update_without_saving( array( 'recent_settings' => array( 'date_format' => 'custom' ) ) );
	$expect( isset( $recent['recent_settings']['date_output_format'] ), 'The former date format setting is migrated.' );

	// 8ba69f50 and c1c37c39. A downgrade must honor a newly picked site date.
	$date_field = static function ( $fields ) {
		$fields['settings']['fields']['date_output_format'] = array(
			'type'    => 'select',
			'options' => array(
				''      => 'Default',
				'Y-m-d' => 'Year first',
				'd/m/Y' => 'Day first',
			),
			'default' => 'default',
		);
		return $fields;
	};
	add_filter( 'siteorigin_widgets_form_options_sow-blog', $date_field, 999 );
	try {
		foreach ( array(
			'blog'         => 'settings',
			'recent-posts' => 'recent_settings',
		) as $slug => $key ) {
			$source    = array(
				$key => array(
					'date_format'   => 'd/m/Y',
					'extension_key' => 'preserved',
				),
			);
			$related   = $widget( $slug );
			$unrelated = $related->update( array( 'title' => 'Another heading' ) + $source, $source );
			$expect( 'd/m/Y' === ( $unrelated[ $key ]['date_format'] ?? null ), $slug . ' keeps the alias when only the heading changes.' );
			foreach ( array( 'Y-m-d', '' ) as $selection ) {
				$change                               = $source;
				$change[ $key ]['date_output_format'] = $selection;
				$saved_format                         = $related->update( $change, $source );
				$expect( $selection === $saved_format[ $key ]['date_output_format'] && ! array_key_exists( 'date_format', $saved_format[ $key ] ), $slug . ' accepts an intentional date change without retaining a conflicting alias.' );
				$expect( 'preserved' === $saved_format[ $key ]['extension_key'], $slug . ' keeps unrelated extension data on a date edit.' );
				$other_edit = $related->update( array( 'title' => 'Other heading' ) + $change, $change );
				$expect( 'd/m/Y' === ( $other_edit[ $key ]['date_format'] ?? null ), $slug . ' leaves an existing conflict alone on unrelated edits.' );
			}
		}
	} finally {
		remove_filter( 'siteorigin_widgets_form_options_sow-blog', $date_field, 999 );
	}

	// 0d1e5d7f and fe5701a1. A blank comparison and a numeric zero are real values.
	$clauses = Queries::relations(
		array(
			'relation' => 'or',
			array(
				'key'   => 'location',
				'value' => '',
			),
			array(
				'relation' => 'and',
				array(
					'key'   => 'capacity',
					'value' => 0,
				),
			),
		),
		'meta_query'
	);
	$expect( $clauses['relation'] === 'OR' && $clauses[1]['relation'] === 'AND', 'Nested query relations normalize independently.' );
	$expect( $clauses[0]['value'] === '' && $clauses[1][0]['value'] === 0, 'Empty and zero comparisons are distinct.' );

	// 03fb4974, 7ec35dc6, 74ac8e81. Match select defaults to their enum
	// and keep negative measurements available to schema clients.
	$describe  = SiteOrigin_Widgets_Widget_Describer::single();
	$selection = $describe->translate_field(
		array(
			'type'    => 'select',
			'options' => array(
				0 => 'None',
				1 => 'One',
			),
			'default' => 0,
		)
	);
	$expect( $selection['default'] === '0' && in_array( '0', $selection['enum'], true ), 'The default belongs to its string enum.' );
	$measure = $describe->translate_field( array( 'type' => 'measurement' ) );
	$expect( preg_match( '~' . $measure['pattern'] . '~', '-1.5em' ) === 1, 'Negative margins are valid measurements.' );
	$expect(
		Values::field(
			4,
			array(
				'type' => 'number',
				'max'  => 0,
			)
		) === 0,
		'Zero is a valid maximum.'
	);
	$expect(
		Values::field(
			-4,
			array(
				'type' => 'number',
				'min'  => 0,
			)
		) === 0,
		'Zero is a valid minimum.'
	);

	// 2fca7f51, 464d3d79, ae8b21dd and c4f42bd5. Blank and zero heights
	// must leave content visible. Omitted mobile values inherit the desktop size.
	foreach ( array(
		'layout-slider' => 'sow-layout-slider',
		'hero'          => 'sow-hero',
	) as $slug => $id ) {
		$slide           = $examples[ $id ];
		$slide['layout'] = array(
			'desktop' => array( 'height' => '310px' ),
			'mobile'  => array( 'height_responsive' => '0px' ),
		);
		$output          = $widget( $slug )->html( $slide );
		$contains( $output, '--sow-height:310px', $slug . ' desktop height' );
		$expect( strpos( $output, '--sow-small-height:' ) === false, $slug . ' mobile zero inherits' );
		$slide['layout']['desktop']['height'] = '0%';
		$expect( strpos( $widget( $slug )->html( $slide ), '--sow-height:' ) === false, $slug . ' zero percent is automatic' );
	}
	$hero                                   = $examples['sow-hero'];
	$hero['frames'][0]['background']['alt'] = 'Coastal overlook';
	$contains( $widget( 'hero' )->html( $hero ), 'alt="Coastal overlook"', 'Hero image alt text is retained.' );
	$carousel                      = $examples['sow-anything-carousel'];
	$carousel['carousel_settings'] = array(
		'animation_speed' => 0,
		'timeout'         => 0,
		'autoplay'        => true,
	);
	$carousel['design']['navigation']['arrows_location'] = 'bottom_right';
	$view = $widget( 'anything-carousel' )->html( $carousel );
	$contains( $view, 'data-speed="0"', 'Instant transitions preserve zero duration.' );
	$contains( $view, 'data-timeout="0"', 'Explicit zero timeout survives defaults.' );
	$contains( $view, 'data-location="bottom_right"', 'The alternate arrow position is exported.' );

	// edd07944, 9d5a3c0e, 676cef3a and 361a1296. Missing dimensions
	// must not invent an axis. Explicit mobile gaps override inheritance.
	$image                        = $examples['sow-image'];
	$image['image_shape']         = array(
		'enable' => true,
		'shape'  => '',
	);
	$image['size_external']       = 'custom_size';
	$image['size_external_width'] = 360;
	$clean                        = $widget( 'image' )->update_without_saving( $image );
	$expect( $clean['image_shape']['shape'] === 'circle', 'The image shape has a visible default.' );
	$picture = $widget( 'image' )->html( $clean );
	$contains( $picture, 'data-shape="circle"', 'The circular mask is rendered.' );
	$contains( $picture, 'width="360"', 'The supplied external width survives a save.' );
	$expect( strpos( $picture, 'height="0"' ) === false, 'No zero height is introduced.' );
	$grid = $widget( 'image-grid' )->html( $examples['sow-image-grid'] );
	$expect( substr_count( $grid, 'alt="Cape coast"' ) === 2, 'Both image-grid alt values remain exact.' );
	$masonry           = $examples['sow-simple-masonry'];
	$masonry['layout'] = array(
		'desktop' => array( 'gutter' => '18px' ),
		'tablet'  => array( 'gutter' => '8px' ),
	);
	$contains( $widget( 'simple-masonry' )->html( $masonry ), '--sow-mobile-gap:8px', 'Mobile inherits the tablet gutter.' );
	$masonry['layout']['mobile']['gutter'] = '0';
	$contains( $widget( 'simple-masonry' )->html( $masonry ), '--sow-mobile-gap:0', 'Zero disables an inherited gap.' );

	$masonry['layout']['desktop']['columns']    = 4;
	$masonry['layout']['desktop']['row_height'] = '112px';
	$masonry['items'][0]['new_window']          = true;
	$gallery                                    = $widget( 'simple-masonry' );
	$view                                       = $gallery->get_template_variables( $masonry, array( 'before_title' => '<h2>' ) );
	$expect( $view['args']['before_title'] === '<h2>' && ! $view['preloader_enabled'] && $view['layout_origin_left'] === 'true', 'A gallery exposes title, loader and origin values to its template.' );
	$expect(
		$view['layouts']['desktop'] === array(
			'numColumns' => 4,
			'rowHeight'  => 112,
			'gutter'     => 18,
		),
		'Historical desktop sizes can include pixel units.'
	);
	$expect( $view['layouts']['tablet']['gutter'] === 8 && $view['layouts']['mobile']['gutter'] === 0, 'The public layout object preserves inherited and explicitly cleared gaps.' );
	$expect(
		$view['items'][0]['link_attributes'] === array(
			'target' => '_blank',
			'rel'    => 'noopener noreferrer',
		),
		'Gallery items offer link attributes to extensions.'
	);
	$swap = static function ( $vars ) {
		$vars['layout_origin_left']                        = 'false';
		$vars['layouts']['tablet']                         = array(
			'breakPoint' => 834,
			'rowHeight'  => 96,
			'gutter'     => 6,
			'numColumns' => 3,
		);
		$vars['preloader_enabled']                         = true;
		$vars['items'][0]['link_attributes']['aria-label'] = 'Coast and sea';
		return $vars;
	};
	add_filter( 'siteorigin_widgets_template_variables_sow-simple-masonry', $swap );
	try {
		$output = $gallery->html( $masonry );
		foreach ( array( 'data-tablet="834"', 'direction:rtl', '--sow-tablet-cols:3', '--sow-tablet-row:96px', '--sow-tablet-gap:6px', 'aria-label="Coast and sea"', 'sow-masonry-grid-preloader' )as$detail ) {
			$contains( $output, $detail, 'Filtered masonry template output preserves ' . $detail );
		}
	} finally {
		remove_filter( 'siteorigin_widgets_template_variables_sow-simple-masonry', $swap );
	}
	$expect( strpos( $gallery->html( $masonry ), 'sow-masonry-grid-preloader' ) === false, 'A disabled preloader adds no markup.' );

	// 4e42d5a1 and 73481c50. Map text is decoded separately from map JSON.
	$expect( Map::plain( 'Sea &amp; Shore' ) === 'Sea & Shore', 'An address can contain an ampersand.' );
	$expect( Map::plain( 'Bay &#092;n Dock' ) === "Bay \n Dock", 'An encoded line break remains a line break.' );
	$expect( Map::plain( 'The &quot;Beach&quot;' ) === 'The "Beach"', 'Quotation marks do not split an address.' );
	$expect(
		Map::location(
			array(
				'lat' => 0,
				'lng' => 2,
			)
		) === '0,2',
		'Coordinates may be on the equator.'
	);

	// 0241402d. Title decorations come from rendering filters alone.
	foreach ( array(
		'accordion' => 'panels',
		'tabs'      => 'tabs',
	) as $slug => $key ) {
		$entry                            = $examples[ 'sow-' . $slug ];
		$entry[ $key ][0]['before_title'] = 'Saved decoration';
		$hook                             = 'siteorigin_widgets_template_variables_sow-' . $slug;
		$filter                           = static function ( $context ) use ( $key ) {
			$context[ $key ][0]['after_title'] = '<span class="guide-marker">Trip</span>';
			return $context;
		};
		add_filter( $hook, $filter );
		$view = $widget( $slug )->html( $entry );
		remove_filter( $hook, $filter );
		$expect( strpos( $view, 'Saved decoration' ) === false, $slug . ' ignores obsolete stored title slots' );
		$contains( $view, 'guide-marker', $slug . ' allows a registered icon filter' );
	}
	// 7fe3b226 and 6845b186. Keep pricing markup through both save stages.
	$price_widget = $widget( 'price-table' );
	// 1d3b02c9 and d9e27810. A portrait controlled the original name link.
	$reviews     = $widget( 'testimonial' );
	$invocations = $counter;
	$person      = array(
		'name'       => '<em>Lake</em>',
		'location'   => '<b>Estuary</b>',
		'url'        => '/estuary/',
		'new_window' => true,
		'link_image' => false,
		'link_name'  => false,
		'text'       => '<strong>Day hike</strong> [sowb_history_visit]',
	);
	$portrait    = array( 'image_fallback' => '/hills.png' ) + $person;
	$old_profile = array(
		'testimonials' => array( $portrait, $person ),
		'design'       => array(
			'layout'        => 'text_above',
			'user_position' => 'middle',
			'image'         => array( 'image_shape' => 'round' ),
			'colors'        => array(
				'name_color'     => '#083153',
				'location_color' => '#325108',
			),
		),
	);
	$edits       = $reviews->update_without_saving( $old_profile );
	foreach ( array( $edits, $reviews->update( $edits, $edits ) ) as $saved_review ) {
		foreach ( array( 'name', 'location', 'text', 'image_fallback' ) as $key ) {
			$expect( $saved_review['testimonials'][0][ $key ] === $portrait[ $key ], "Retain the author $key value in the testimonial inspector." );
		}
	}
	foreach ( array( 'legacy', 'modern' ) as $display ) {
		$choose = static function () use ( $display ) {
			return $display;
		};
		add_filter( 'siteorigin_css_mode', $choose, 99 );
		try {
			$classic_card = 'legacy' === $display;
			$view         = $reviews->html( $old_profile );
			$links        = $classic_card ? 4 : 2;
			$expect( substr_count( $view, 'target="_blank"' ) === $links && substr_count( $view, 'noopener noreferrer' ) === $links, "Testimonial profile links honor $display semantics." );
			foreach ( array( '/hills.png', 'sow-user-middle sow-layout-text-above', '&lt;em&gt;Lake&lt;/em&gt;', '&lt;b&gt;Estuary&lt;/b&gt;', '<strong>Day hike</strong> [sowb_history_visit]', 'color:#083153', 'color:#325108' ) as $fragment ) {
				$contains( $view, $fragment, "Testimonial markup includes $fragment." );
			}
			$expect( strpos( $view, 'sow-testimonial-text' ) < strpos( $view, 'sow-testimonial-user' ), 'A text-above layout keeps its reading order.' );
			$expect( substr_count( $view, '<img' ) === 1, 'A missing portrait does not emit an image.' );
			$empty = array(
				'name'      => '',
				'location'  => '',
				'link_name' => true,
			) + $person;
			$expect( false === strpos( $reviews->html( array( 'testimonials' => array( $empty ) ) ), 'href=' ), 'An empty attribution cannot create an empty link.' );
			$linked = array(
				'link_name'  => true,
				'link_image' => true,
			) + $portrait;
			$expect( 3 === substr_count( $reviews->html( array( 'testimonials' => array( $linked ) ) ), 'href=' ), 'A linked author with a location and portrait has three useful destinations.' );
			if ( $classic_card ) {
				$contains( $view, 'sow-round-image-frame', 'Classic portrait retains the circular frame.' );
				$contains( $view, 'sow-image-wrapper-shape-round', 'The shape class is retained.' );
			}
		} finally {
			remove_filter( 'siteorigin_css_mode', $choose, 99 );
		}
	}
	$expect( $counter === $invocations, 'A quotation reproduces shortcode text without executing it.' );
	require __DIR__ . '/fixtures/testimonial-style.php';
	require __DIR__ . '/fixtures/price-shadow.php';
	// 9e9cca0f. Only the old theme selection identifies top-level colors.
	$early_plan = array(
		'header_color'       => '#412345',
		'feature_text_color' => '#123123',
		'button_color'       => '#aac333',
		'columns'            => array(
			array(
				'title'    => 'Plan',
				'features' => array( array( 'icon' => 'fa-star' ) ),
			),
		),
		'design'             => array(
			'header' => array( 'background_color' => '#123456' ),
			'button' => array( 'extension' => 7 ),
		),
	);
	$unmarked   = $price_widget->modify_instance( $early_plan );
	$expect( $unmarked['design'] === $early_plan['design'], 'A table without an original theme keeps the saved nested design.' );
	$expect( $unmarked['columns'][0]['features'][0]['icon_new'] === 'fontawesome-fa-star', 'The first generation of feature icons is still accepted.' );
	foreach ( array( 'atom', '' ) as $choice ) {
		$converted = $price_widget->modify_instance( array( 'theme' => $choice ) + $early_plan );
		$expect( $converted['design']['theme'] === $choice && ! isset( $converted['theme'] ), 'The original theme is moved once.' );
		$expect( $converted['design']['header']['background_color'] === '#412345' && $converted['design']['feature']['color'] === '#123123', 'Original colors override older nested values.' );
		$expect( $converted['design']['button']['background_color'] === '#aac333' && $converted['design']['button']['extension'] === 7, 'The early button color coexists with extension data.' );
		$expect( $price_widget->modify_instance( $converted ) === $converted, 'Repeated migration does not change colors.' );
	}
	$plan         = array(
		'title'      => '<em>Reef</em>',
		'subtitle'   => '<b>Day pass</b>',
		'price'      => '<i>39</i>',
		'per'        => '<small>week</small>',
		'sale_price' => '<strong>29</strong>',
		'button'     => '<b>Book</b>',
		'url'        => '/tour/',
		'features'   => array(
			array(
				'text'  => '<strong>Plan</strong> [sowb_history_visit]',
				'hover' => 'See the plan.',
			),
		),
	);
	$sample       = array(
		'title'             => 'Tours',
		'button_new_window' => true,
		'columns'           => array( $plan ),
	);
	$draft        = $price_widget->update_without_saving( $sample );
	$saved_prices = $price_widget->update( $draft, $draft );
	foreach ( array( $draft, $saved_prices ) as $snapshot ) {
		foreach ( array( 'title', 'subtitle', 'price', 'per', 'sale_price', 'button' ) as $part ) {
			$expect( $snapshot['columns'][0][ $part ] === $plan[ $part ], "Retain the original $part value in the edit form." );
		}
		$expect( $snapshot['columns'][0]['features'][0]['text'] === $plan['features'][0]['text'], 'Retain the feature shortcode and markup.' );
	}
	$variables = $price_widget->get_template_variables( $sample, array() );
	$expect(
		$variables['button_attrs'] === array(
			'class'  => 'ow-pt-link',
			'target' => '_blank',
			'rel'    => 'noopener noreferrer',
		),
		'Template filters receive the base price link attributes.'
	);
	$expect( ! $variables['title_has_font'] && ! $variables['any_column_has_image'], 'Missing title font and images are not configured.' );
	$with_font                        = $sample + array( 'design' => array( 'fonts' => array( 'title' => array( 'font' => 'Georgia' ) ) ) );
	$with_font['columns'][0]['image'] = 9;
	$variables                        = $price_widget->get_template_variables( $with_font, array() );
	$expect( $variables['title_has_font'] && $variables['any_column_has_image'], 'A font and an image activate the original template flags.' );
	$times = $counter;
	$price_widget->html( $saved_prices, array(), true );
	$expect( $times === $counter, 'Saved price copies do not run feature shortcodes.' );
	$table_filter = static function ( $variables ) {
		$variables['before_title']              = '<h4 class="plan-heading">';
		$variables['after_title']               = '</h4>';
		$variables['button_attrs']['data-tier'] = 'discount';
		return $variables;
	};
	add_filter( 'siteorigin_widgets_template_variables_sow-price-table', $table_filter );
	try {
		$rate_html = $price_widget->html( $saved_prices );
	} finally {
		remove_filter( 'siteorigin_widgets_template_variables_sow-price-table', $table_filter );
	}
	$expect( $times + 1 === $counter, 'Live feature shortcode runs exactly once.' );
	foreach ( array( 'title', 'subtitle', 'price', 'per', 'sale_price' ) as $part ) {
		$contains( $rate_html, $plan[ $part ], "Render the saved $part formatting." );
	}
	foreach ( array( 'ow-pt-on-sale', '<strong>Plan</strong> Available times', 'title="See the plan."', '&lt;b&gt;Book&lt;/b&gt;', '<h4 class="plan-heading">Tours</h4>', 'data-tier="discount"' ) as $item ) {
		$contains( $rate_html, $item, 'Pricing plan presentation includes ' . $item );
	}
	$free_plan = array(
		'columns'              => array(
			array(
				'title'      => 'Free pass',
				'price'      => '0',
				'sale_price' => '0',
				'button'     => 'Plan',
			),
			array(
				'title'          => 'Hike',
				'price'          => '19',
				'image_fallback' => 'https://example.test/plans.png',
			),
		),
		'equalize_row_heights' => true,
		'design'               => array( 'fonts' => array( 'title' => array( 'size' => '1.3em' ) ) ),
	);
	$classic   = static function () {
		return 'legacy';
	};
	add_filter( 'siteorigin_css_mode', $classic, 99 );
	try {
		$plan_class    = get_class( $price_widget );
		$pricing_block = get_comment_delimited_block_content(
			Catalog::block( $plan_class ),
			array(
				'widgetClass' => $plan_class,
				'widgetData'  => $free_plan,
			),
			''
		);
		$plans         = array(
			$price_widget->html( $free_plan ),
			do_blocks( $pricing_block ),
		);
		foreach ( $plans as $html ) {
			$contains( $html, 'class="ow-pt-price">0</div>', 'An explicit zero price stays visible.' );
			$expect( strpos( $html, 'ow-pt-on-sale' ) === false, 'A disabled sale does not hide a free plan.' );
			$contains( $html, 'font-size:calc(1.3em / 1.1)', 'Relative title sizes remain relative to the column.' );
			$expect( substr_count( $html, 'class="ow-pt-image"' ) === 2, 'Only equalized image plans reserve missing image rows.' );
			$contains( $html, '<span class="ow-pt-link"', 'A destination-free label does not navigate away from the page.' );
		}
		$free_plan['equalize_row_heights'] = false;
		$expect( substr_count( $price_widget->html( $free_plan ), 'class="ow-pt-image"' ) === 1, 'Unequal plans omit empty image rows.' );
	} finally {
		remove_filter( 'siteorigin_css_mode', $classic, 99 );
	}
	$prices                             = $examples['sow-price-table'];
	$prices['columns'][0]['sale_price'] = '$29';
	$prices['design']['fonts']          = array(
		'price'          => array( 'size' => '2em' ),
		'original_price' => array( 'size' => '0.9em' ),
		'sale_price'     => array( 'size' => '1.25em' ),
		'features'       => array( 'size' => '0.925em' ),
	);
	$view                               = $widget( 'price-table' )->html( $prices );
	$contains( $view, 'font-size:0.9em', 'The original price has a dedicated font.' );
	$contains( $view, 'font-size:1.25em', 'The sale price has a dedicated font.' );
	$contains( $view, 'font-size:0.925em', 'Features use their own relative size.' );
	$expect( strpos( $view, 'font-size:2em' ) === false, 'Normal prices do not scale sale prices.' );
	$rates                               = $widget( 'price-table' );
	$prices['columns'][1]                = array( 'featured' => true ) + $prices['columns'][0];
	$prices['button_new_window']         = true;
	$prices['design']['button']          = array(
		'background_color'          => '#bbbbbb',
		'featured_background_color' => '#123456',
	);
	$prices['design']['fonts']['button'] = array(
		'size' => '24px',
		'font' => 'Lato:700italic',
	);
	$attributes                          = static function ( $attributes, $column ) {
		$attributes['data-plan'] = ! empty( $column['featured'] ) ? 'featured' : 'standard';
		return $attributes;
	};
	add_filter( 'siteorigin_widgets_price_table_button_attributes', $attributes, 10, 2 );
	try {
		$view = $rates->html( $prices );
	} finally {
		remove_filter( 'siteorigin_widgets_price_table_button_attributes', $attributes );
	}
	foreach ( array( 'data-plan="standard"', 'data-plan="featured"', 'rel="noopener noreferrer"', 'font-family:Lato', 'font-weight:700', 'font-style:italic', 'font-size:24px', 'background-color:#bbbbbb;color:#3D3D3D', 'background-color:#123456;color:#EAFFFF' ) as $expected ) {
		$contains( $view, $expected, 'Pricing buttons retain ' . $expected );
	}
	foreach ( array(
		'#b8b8b8' => '#FFFFFF',
		'#b9b9b9' => '#3C3C3C',
		'#ff6600' => '#FFFFEB',
		'#ffffff' => '#777777',
		'#000000' => '#C6C6C6',
	) as $shade => $result ) {
		$settings = $rates->get_less_variables( array( 'design' => array( 'button' => array( 'background_color' => $shade ) ) ) );
		$expect( $settings['button_text_color'] === $result, 'The pricing text follows its background near the lightness threshold.' );
	}
	$expect( count( $rates->get_less_variables( array() ) ) === 8, 'Unconfigured theme colors can be inspected safely.' );
	add_filter( 'sow_video_show_cover_on_end', '__return_true' );
	$contains( $widget( 'video' )->html( $examples['sow-video'] ), 'data-show-cover="1"', 'A theme can restore the video poster after playback.' );
	remove_filter( 'sow_video_show_cover_on_end', '__return_true' );

	// 09f5c9e7, 3f403050 and 740c1855. Exercise the normal same-page
	// POST route. The test mail filter intercepts every delivery.
	$submit                                 = static function ( $entry, $answers ) use ( $widget ) {
		$_SERVER['REQUEST_METHOD'] = 'GET';
		$_POST                     = array();
		$markup                    = $widget( 'contact' )->html( $entry );
		$parser                    = new WP_HTML_Tag_Processor( $markup );
		while ( $parser->next_tag( 'input' ) ) {
			$name = $parser->get_attribute( 'name' );
			if ( in_array( $name, array( 'sowb_contact', 'sowb_check' ), true ) ) {
				$answers[ $name ] = $parser->get_attribute( 'value' );
			}
		}
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$_POST                     = wp_slash( $answers + array( 'sowb_browser' => '1' ) );
		return $widget( 'contact' )->html( $entry );
	};
	$form                                   = $examples['sow-contact-form'];
	$form['spam']['akismet']['use_akismet'] = false;
	$form['fields']                         = array(
		array(
			'type'  => 'textarea',
			'label' => 'Question',
		),
	);
	foreach ( array( 'radio', 'checkboxes', 'select' ) as $choice ) {
		$form['fields'][] = array(
			'type'            => $choice,
			'label'           => ucfirst( $choice ),
			'multiple_select' => true,
			'required'        => array(
				'required'        => true,
				'missing_message' => 'Missing ' . $choice,
			),
			'options'         => array( array( 'value' => 'One' ) ),
		);
	}
	// 727e1b29 and 83575a5f. A false result means no attempt was made.
	$feedback      = array();
	$around_button = static function ( $instance, $result ) use ( &$feedback, $expect ) {
		$expect( isset( $instance['fields'][0]['label'], $instance['settings'] ), 'Submit actions receive the full form instance before its result.' );
		$feedback[ current_filter() ][] = $result;
	};
	$around_fields = static function ( $html, $fields, $result, $instance ) use ( &$feedback, $expect ) {
		$expect( 'Question' === $fields[0]['label'] && isset( $instance['settings'] ), 'The field hook receives the field list and form instance.' );
		$feedback[ current_filter() ][] = $result;
		return $html;
	};
	add_action( 'siteorigin_widgets_contact_before_submit', $around_button, 5, 2 );
	add_action( 'siteorigin_widgets_contact_after_submit', $around_button, 5, 2 );
	add_filter( 'siteorigin_widgets_contact_form_field_output', $around_fields, 5, 4 );
	try {
		$issue = $submit(
			$form,
			array(
				'question-1'    => 'Arrive [early]  today?',
				'sowb_position' => '1',
			)
		);
		$widget( 'contact' )->html( $form );
	} finally {
		remove_action( 'siteorigin_widgets_contact_before_submit', $around_button, 5 );
		remove_action( 'siteorigin_widgets_contact_after_submit', $around_button, 5 );
		remove_filter( 'siteorigin_widgets_contact_form_field_output', $around_fields, 5 );
	}
	$expect( 3 === count( $feedback ), 'Field and submit observers all ran.' );
	foreach ( $feedback as $observations ) {
		$expect( count( $observations ) === 3 && false === $observations[0] && false === $observations[2], 'Untouched forms and adjacent copies do not inherit a submission.' );
		$expect( array( 'status', 'errors' ) === array_keys( $observations[1] ) && 'fail' === $observations[1]['status'] && isset( $observations[1]['errors']['radio-1'] ), 'Failed submission hooks expose errors without disclosing a copy of the answers.' );
	}
	foreach ( array( 'radio', 'checkboxes', 'select' ) as $choice ) {
		$contains( $issue, 'Missing ' . $choice, 'An absent ' . $choice . ' field gets its own message.' );
	}
	$contains( $issue, 'Arrive &#x5B;early&#x5D;  today?', 'Validation preserves brackets across later shortcode passes and retains whitespace.' );
	$expect( ! $messages, 'Required fields prevent mail.' );
	$form['fields']                      = array(
		array(
			'type'  => 'number',
			'label' => 'Guests',
		),
	);
	$form['settings']['default_subject'] = wp_unique_id( 'SOWB test ' ) . wp_rand();
	$results                             = array();
	$record_result                       = static function ( $vars ) use ( &$results ) {
		$results[] = $vars['result'];
		return $vars;
	};
	add_filter( 'siteorigin_widgets_template_variables_sow-contact-form', $record_result );
	try {
		$submit( $form, array( 'guests-1' => '0' ) );
	} finally {
		remove_filter( 'siteorigin_widgets_template_variables_sow-contact-form', $record_result );
	}
	$expect(
		$results === array(
			false,
			array(
				'status' => 'success',
				'errors' => array(),
			),
		),
		'Successful submissions provide the original result to the template.'
	);
	$expect( count( $messages ) === 1, 'A zero value is a valid response.' );
	$contains( $messages[0]['message'], 'Guests', 'Number fields are included in mail.' );
	$contains( $messages[0]['message'], '0', 'The numeric value appears in the message.' );
	$contains( $messages[0]['message'], '<!DOCTYPE html>', 'HTML mail is sent as a complete document.' );
	$contains( $messages[0]['message'], '<meta charset="UTF-8">', 'The message declares its charset.' );

	// f0691ff7, 204a49a0 and 93bccc78. Retain prefilled labels, email
	// headers and hooks on both sides of a real same-page submission.
	$prefill        = static function ( $rows ) {
		$rows[0]['value'] = 'Earlier choice';
		return $rows;
	};
	$headers        = static function ( $supplied ) {
		$supplied[] = 'X-Example: Coastal';
		return $supplied;
	};
	$after_submit   = static function () {
		echo '<small>Local office</small>';
	};
	$observed       = array();
	$first_listener = static function () {
		// The merge tag listener is an action, and older versions return nothing.
	};
	$observe        = static function ( $answer ) use ( &$observed ) {
		$observed[] = $answer;
	};
	add_filter( 'siteorigin_widgets_contact_fields', $prefill );
	add_filter( 'siteorigin_widgets_contact_email_headers', $headers );
	add_action( 'siteorigin_widgets_contact_after_submit', $after_submit );
	add_action( 'siteorigin_widgets_contact_post_var_field', $first_listener, 5 );
	add_action( 'siteorigin_widgets_contact_post_var_field', $observe, 20 );
	try {
		$field                               = array(
			'label'    => 'متى',
			'type'     => 'text',
			'required' => array( 'required' => true ),
		);
		$form['fields']                      = array( $field, $field );
		$form['settings']['default_subject'] = 'Tide & swell ' . wp_rand();
		$view                                = $widget( 'contact' )->html( $form );
		$slug                                = sanitize_title( 'متى' );
		$contains( $view, 'name="' . $slug . '-2"', 'Duplicate non-Latin labels retain distinct HTTP names.' );
		$contains( $view, 'value="Earlier choice"', 'Contact prefill filters appear in the generated control.' );
		$contains( $view, '<small>Local office</small>', 'The after-submit hook runs in the form.' );
		$reply = $submit(
			$form,
			array(
				$slug . '-1' => 'السبت',
				$slug . '-2' => 'الأحد',
			)
		);
		$contains( $reply, 'sow-contact-form-success', 'Both non-Latin fields pass required validation.' );
		$expect( $observed === array( 'السبت', 'الأحد' ), 'An observer can read submitted values without replacing them.' );
		$expect( count( $messages ) === 2, 'A second distinct form delivers exactly once.' );
		$contains( $messages[1]['message'], 'السبت', 'The first value appears in the email.' );
		$contains( $messages[1]['message'], 'الأحد', 'The second value also appears in the email.' );
		$contains( $messages[1]['message'], '<title>Tide &amp; swell', 'The subject is encoded in the document title.' );
		$expect( in_array( 'X-Example: Coastal', $messages[1]['headers'], true ), 'The email header filter applies before delivery.' );
	} finally {
		remove_filter( 'siteorigin_widgets_contact_fields', $prefill );
		remove_filter( 'siteorigin_widgets_contact_email_headers', $headers );
		remove_action( 'siteorigin_widgets_contact_after_submit', $after_submit );
		remove_action( 'siteorigin_widgets_contact_post_var_field', $first_listener, 5 );
		remove_action( 'siteorigin_widgets_contact_post_var_field', $observe, 20 );
	}
	add_filter( 'siteorigin_widgets_contact_really_simple_captcha', '__return_null' );
	try {
		$form['spam']['simple']['enabled']   = true;
		$form['settings']['default_subject'] = 'Local office ' . wp_rand();
		$reply                               = $submit(
			$form,
			array(
				$slug . '-1' => 'الفجر',
				$slug . '-2' => 'الظهر',
			)
		);
		$contains( $reply, 'image verification service is unavailable', 'An unavailable provider offers a clear explanation.' );
		$expect( count( $messages ) === 2, 'A missing configured verification service does not send mail.' );
	} finally {
		remove_filter( 'siteorigin_widgets_contact_really_simple_captcha', '__return_null' );
	}
} finally {
	remove_shortcode( 'sowb_history_visit' );
	remove_filter( 'pre_wp_mail', $local, PHP_INT_MAX );
	$_SERVER['REQUEST_METHOD'] = $old_request;
	$_POST                     = $old_post;
	$GLOBALS['post']           = $previous;
}

// 8c1c1e18 and cbcb5c04. Capture extension markup and guard date formats.
$stops       = array( 'before', 'avatar_above', 'avatar_below', 'description_above', 'description_inline', 'description_bio_before', 'description_bio_after', 'description_below', 'after' );
$fired       = array();
$author_hook = static function ( $instance ) use ( &$fired ) {
	$fired[] = substr( current_filter(), strlen( 'siteorigin_widgets_author_box_' ) );
	echo '<span>Contributor note</span>';
};
$before      = static function ( $settings ) {
	echo '<p>Index start</p>';
};
$after       = static function ( $settings ) {
	echo '<p>Index end</p>';
};
$ending      = static function () {
	return ' (more)';
};
$sample      = 0;
foreach ( $stops as $part ) {
	add_action( 'siteorigin_widgets_author_box_' . $part, $author_hook );
}
add_action( 'siteorigin_widgets_blog_output_before', $before );
add_action( 'siteorigin_widgets_blog_output_after', $after );
add_filter( 'siteorigin_widgets_blog_excerpt_trim', $ending );
try {
	$author = $widget( 'author-box' )->html(
		array(
			'settings' => array(
				'avatar'     => true,
				'author_bio' => true,
			),
		),
		array( 'sow_author' => get_current_user_id() )
	);
	$expect( $fired === $stops, 'Author extension positions execute in order.' );
	$expect( strpos( $author, 'class="sow-author-box-inline-title"><span>Contributor note</span>' ) !== false, 'An inline action stays in the title wrapper, beside the author name.' );
	$expect( substr_count( $author, 'Contributor note' ) === count( $stops ), 'Echoed author content stays inside the widget.' );
	$sample     = wp_insert_post(
		array(
			'post_title'   => 'A walk through the wetlands',
			'post_content' => 'Kingfishers visit every spring.',
			'post_excerpt' => 'Our bird guide',
			'post_status'  => 'publish',
			'post_type'    => 'post',
		)
	);
	$strip_mode = static function () {
		return 'legacy';
	};
	add_filter( 'siteorigin_css_mode', $strip_mode, 999 );
	try {
		$strip        = $widget( 'post-carousel' );
		$card         = array(
			'title'                      => 'Wetland walks',
			'posts'                      => array( 'post__in' => array( $sample ) ),
			'default_thumbnail'          => 0,
			'default_thumbnail_fallback' => '',
		);
		$native_strip = array( 'sow_block' => true );
		$direct_strip = $strip->html( $card );
		$contains( $direct_strip, 'sow-carousel-previous', 'A direct Post Carousel inherits enabled navigation.' );
		$contains( $direct_strip, 'sow-post-carousel-wrapper sow-post-carousel-theme-base', 'The original base theme wrapper remains available.' );
		$article_id = 'sow-carousel-id-' . $sample;
		$contains( $direct_strip, 'class="sow-carousel-default-thumbnail"', 'A Classic post without a picture retains the linked placeholder.' );
		$contains( $direct_strip, 'class="overlay"', 'The thumbnail retains the theme overlay hook.' );
		$contains( $direct_strip, 'id="' . $article_id . '"', 'The first title retains its historical post ID.' );
		$contains( $direct_strip, 'aria-labelledby="' . $article_id . '"', 'The thumbnail is labelled by the post title.' );
		$contains( $direct_strip, 'tabindex="-1"', 'An empty picture is not an extra keyboard stop.' );
		$expect( 2 === substr_count( $direct_strip, 'href="' . esc_url( get_permalink( $sample ) ) . '"' ), 'Both destinations open the article.' );
		$again = $strip->html( $card );
		$expect( false === strpos( $again, 'id="' . $article_id . '"' ), 'A repeated article does not duplicate the title ID.' );
		$expect( preg_match( '/aria-labelledby="(sow-carousel-id-[0-9-]+)"/', $again, $target ) && false !== strpos( $again, 'id="' . $target[1] . '"' ), 'A second carousel references its own title.' );
		$source                               = $card;
		$source['default_thumbnail_fallback'] = 'https://example.org/birds.jpg';
		$with_image                           = $strip->html( $source );
		$contains( $with_image, 'birds.jpg', 'A configured fallback takes priority over the empty picture.' );
		$expect( false === strpos( $with_image, 'sow-carousel-default-thumbnail' ), 'A configured picture does not use the placeholder background.' );
		foreach ( array( null, array(), array( 'arrows' => false ), array( 'arrows' => true ) ) as $controls ) {
			$entry = $card;
			if ( null !== $controls ) {
				$entry['carousel_settings'] = $controls;
			}
			$markup  = $strip->html( $entry, $native_strip );
			$enabled = ! empty( $controls['arrows'] );
			$expect( $enabled === ( false !== strpos( $markup, 'sow-carousel-previous' ) ), 'Native Post Carousel arrows require an enabled saved setting.' );
			$expect( $enabled === ( false === strpos( $markup, 'sow-carousel-navigation-hidden' ) ), 'The base title bar still identifies hidden navigation.' );
			$contains( $markup, 'A walk through the wetlands', 'The post title is independent of the navigation choice.' );
		}
	} finally {
		remove_filter( 'siteorigin_css_mode', $strip_mode, 999 );
	}
	$recent_data = array(
		'title'           => 'Birdwatching',
		'recent_settings' => array(
			'featured_image'     => true,
			'post_title'         => true,
			'tag'                => 'h4',
			'new_window'         => true,
			'date'               => true,
			'date_output_format' => 'Y-m-d',
			'post_content'       => 'excerpt',
			'excerpt_length'     => 1,
			'read_more'          => true,
			'read_more_text'     => 'Continue to the guide',
		),
		'recent_design'   => array(
			'list_style'     => array(
				'icon'   => 'circle',
				'indent' => '11px',
			),
			'featured_image' => array(
				'placement' => 'below',
				'gutter'    => '17px',
			),
			'read_more'      => array( 'top_margin' => '9px' ),
		),
		'recent_query'    => array( 'post__in' => array( $sample ) ),
	);
	$callbacks   = array( 'title_before', 'loop_before', 'item_start', 'item_end', 'loop_after' );
	$events      = array();
	$recent_hook = static function ( $data ) use ( &$events, $expect, $sample ) {
		$name     = substr( current_filter(), strlen( 'siteorigin_widgets_recent_posts_' ) );
		$events[] = $name;
		$expect( $data['title'] === 'Birdwatching', 'Each Recent Posts action receives the widget instance.' );
		if ( strpos( $name, 'item_' ) === 0 ) {
			$expect( get_the_ID() === $sample, 'Each Recent Posts item action receives the current post context.' );
		}
		echo '<span>Observed ' . esc_html( $name ) . '</span>';
	};
	foreach ( $callbacks as $name ) {
		add_action( 'siteorigin_widgets_recent_posts_' . $name, $recent_hook );
	}
	try {
		$listing = $widget( 'recent-posts' )->html( $recent_data );
		$expect( $events === $callbacks && substr_count( $listing, 'Observed ' ) === count( $events ), 'All five Recent Posts actions run in template order.' );
		$contains( $listing, '<h4 class="sow-recent-posts-title"', 'The chosen recent post heading tag is used.' );
		$contains( $listing, 'Our bird guide', 'A manual Recent Posts excerpt is retained in full.' );
		$contains( $listing, '>' . get_the_date( 'Y-m-d', $sample ) . '</time>', 'Recent Posts uses the requested date format.' );
		$contains( $listing, 'sow-recent-posts-read-more', 'The template retains the theme read-more class.' );
		$contains( $listing, 'margin-top:9px', 'Read-more spacing is applied to its own link.' );
		$contains( $listing, 'data-icon="circle"', 'List indicator type is rendered.' );
		$contains( $listing, 'margin-inline-end:11px', 'List indicator indentation follows the text direction.' );
		$contains( $listing, 'gap:17px', 'Image spacing is available above and below the text.' );
		$expect( substr_count( $listing, 'target="_blank"' ) === 2 && substr_count( $listing, 'noopener noreferrer' ) === 2, 'Post title and read-more links use new-window settings.' );
		$expect( strpos( $listing, 'sow-recent-posts-thumbnail' ) === false, 'No empty thumbnail container is printed.' );
		$static = $widget( 'recent-posts' )->html( $recent_data, array(), true );
		$expect( strpos( $static, 'Observed ' ) === false && $events === $callbacks, 'Portable lists do not call live presentation hooks.' );
	} finally {
		foreach ( $callbacks as $name ) {
			remove_action( 'siteorigin_widgets_recent_posts_' . $name, $recent_hook );
		}
	}
	$recent_vars = $widget( 'recent-posts' )->get_template_variables( $recent_data, array() );
	$expect( $recent_vars['query'] instanceof WP_Query && $recent_vars['settings'] === $recent_data['recent_settings'], 'Recent Posts exposes the live query and settings to template filters.' );
	$legacy_parts = SiteOrigin\Widgets\Posts::withPost(
		$recent_vars['query'],
		get_post( $sample ),
		static function () use ( $recent_vars ) {
			ob_start();
			try {
				foreach ( array( 'featured_image', 'post_title', 'post_date', 'content', 'read_more' ) as $method ) {
					call_user_func( array( SiteOrigin_Widget_Recent_Posts_Widget::class, $method ), $recent_vars['settings'] );
				}
				return ob_get_contents();
			} finally {
				ob_end_clean();
			}
		}
	);
	$contains( $legacy_parts, 'Our bird guide', 'A theme loop can render the current manual excerpt.' );
	$contains( $legacy_parts, 'Continue to the guide', 'A custom loop retains its own link label.' );
	$contains( $legacy_parts, 'sow-recent-posts-date', 'Custom loops retain the date markup.' );
	$settings = array(
		'date'                => true,
		'date_output_format'  => 'Y',
		'content'             => 'excerpt',
		'read_more'           => true,
		'read_more_text'      => 'Read the guide',
		'excerpt_length'      => 1,
		'trim_manual_excerpt' => true,
	);
	$instance = array(
		'template' => 'standard',
		'settings' => $settings,
		'posts'    => array( 'post__in' => array( $sample ) ),
	);
	$blog     = $widget( 'blog' )->html( $instance );
	$contains( $blog, 'Index start', 'Blog output-before hook is rendered.' );
	$contains( $blog, 'Index end', 'Blog output-after hook is rendered.' );
	$contains( $blog, 'Read the guide', 'Custom read-more text is retained.' );
	$contains( $blog, '>' . get_the_date( 'Y', $sample ) . '</time>', 'Custom date formatting is honored.' );
	$contains( $blog, 'Our (more)', 'Blog suffix filter applies to trimmed excerpts.' );
	$defaults                            = $instance;
	$defaults['settings']['date_format'] = 'Y';
	foreach ( array( 'default', '' ) as $site_date ) {
		$defaults['settings']['date_output_format'] = $site_date;
		$entry                                      = $widget( 'blog' )->html( $defaults );
		$contains( $entry, '>' . get_the_date( '', $sample ) . '</time>', 'An explicit site date wins over an earlier Blog format.' );
		$restored = SiteOrigin\Widgets\Legacy::upgrade( 'recent-posts', array( 'recent_settings' => $defaults['settings'] ) );
		$expect( $restored['recent_settings']['date_output_format'] === $site_date, 'Recent Posts retains the intentional site date selection.' );
	}
	// An older Blog provider checks the retired key before the active one.
	// Repeat that ordering regardless of which optional plugin is installed.
	$prefer_alias = static function ( $values ) {
		if ( isset( $values['settings']['date_format'] ) ) {
			$values['settings']['date_output_format'] = $values['settings']['date_format'];
		}
		return $values;
	};
	add_filter( 'siteorigin_widgets_instance_sow-blog', $prefer_alias, -99 );
	try {
		$defaults['settings']['date_output_format'] = 'd/m/Y';
		$entry                                      = $widget( 'blog' )->html( $defaults );
		$contains( $entry, '>' . get_the_date( 'd/m/Y', $sample ) . '</time>', 'A custom date also wins over the retired field before legacy add-ons run.' );
		$expect( 'Y' === $defaults['settings']['date_format'], 'Resolving a display conflict keeps the caller’s data intact.' );
		unset( $defaults['settings']['date_output_format'] );
		$entry = $widget( 'blog' )->html( $defaults );
		$contains( $entry, '>' . get_the_date( 'Y', $sample ) . '</time>', 'A date saved with only the former name still reaches the earlier provider.' );
		$defaults['settings']['date_output_format'] = 'default';
		$extension                                  = array( 'settings' => array( 'fields' => array( 'date_format' => array( 'type' => 'text' ) ) ) );
		$expect( $defaults === SiteOrigin\Widgets\Legacy::displayDate( 'blog', $defaults, $extension ), 'A separately declared extension control is retained.' );
	} finally {
		remove_filter( 'siteorigin_widgets_instance_sow-blog', $prefer_alias, -99 );
	}
	$instance['settings']['trim_manual_excerpt'] = false;
	$instance['settings']['date_output_format']  = array();
	$blog                                        = $widget( 'blog' )->html( $instance );
	$contains( $blog, 'Our bird guide', 'The full manual excerpt is used when trimming is off.' );
	$contains( $blog, '>' . get_the_date( '', $sample ) . '</time>', 'Invalid format types use the site date format.' );
	$append = static function ( $article, $post, $fields ) use ( $sample, $expect ) {
		$expect( $post->ID === $sample && $fields['content'] === 'full', 'Full article additions receive the rendered post and display settings.' );
		return $article . '<aside>More from the author</aside>';
	};
	add_filter( 'siteorigin_widgets_blog_full_post_content', $append, 10, 3 );
	try {
		$complete                        = $instance;
		$complete['settings']['content'] = 'full';
		$combined                        = $widget( 'blog' )->html( $complete );
		$contains( $combined, 'More from the author', 'Full posts allow appended items before visibility checks.' );
		$expect( false === strpos( $combined, 'Read the guide' ), 'Adding a related section alone does not trigger an excerpt link.' );
		$expect( false === strpos( $widget( 'blog' )->html( $instance ), 'More from the author' ), 'Excerpts omit full-post additions.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_full_post_content', $append );
	}
	$received   = array();
	$visibility = static function ( $body, $item, $options ) use ( &$received ) {
		$received[] = array( $item->ID, $options['content'], trim( wp_strip_all_tags( $body ) ) );
		return '<p>Members can continue reading.</p>';
	};
	add_filter( 'siteorigin_widgets_blog_post_content', $visibility, 10, 3 );
	try {
		$widget( 'blog' )->html( $instance );
		$instance['settings']['content'] = 'full';
		$replacement                     = $widget( 'blog' )->html( $instance );
		$expect( $received === array( array( $sample, 'excerpt', 'Our bird guide' ), array( $sample, 'full', 'Kingfishers visit every spring.' ) ), 'Visibility providers see the requested body and per-post settings before the link.' );
		$contains( $replacement, 'Members can continue reading.', 'Blog uses the replacement body.' );
		$contains( $replacement, 'Read the guide', 'Blog keeps the separate Read More action.' );
		$expect( strpos( $replacement, 'Kingfishers' ) === false, 'The replacement consumes the original post text.' );
		wp_update_post(
			array(
				'ID'            => $sample,
				'post_password' => wp_generate_password( 18, false ),
			)
		);
		$expect( strpos( $widget( 'recent-posts' )->html( $recent_data ), 'Our bird guide' ) === false, 'Recent Posts excludes password protected content.' );
		$expect( strpos( $widget( 'recent-posts' )->html( $recent_data, array(), true ), 'wetlands' ) === false, 'Portable Recent Posts lists omit protected posts.' );
		$protected = $widget( 'blog' )->html( $instance );
		$expect( count( $received ) === 2 && strpos( $protected, 'Kingfishers' ) === false, 'Protected bodies never reach visibility providers without the post password.' );
		$portable = $widget( 'blog' )->html( $instance, array(), true );
		$expect( strpos( $portable, 'wetlands' ) === false, 'Portable archives exclude password protected posts.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_post_content', $visibility );
	}
} finally {
	foreach ( $stops as $part ) {
		remove_action( 'siteorigin_widgets_author_box_' . $part, $author_hook );
	}
	remove_action( 'siteorigin_widgets_blog_output_before', $before );
	remove_action( 'siteorigin_widgets_blog_output_after', $after );
	remove_filter( 'siteorigin_widgets_blog_excerpt_trim', $ending );
	if ( $sample ) {
		wp_delete_post( $sample, true );
	}
}

require __DIR__ . '/fixtures/listing-visibility.php';
require __DIR__ . '/fixtures/listing-copies.php';

// 538383b4. A total cap and a page size are independent.
$ids        = array();
$observed   = array();
$prior_post = $GLOBALS['post'] ?? null;
$observe    = static function ( $html, $settings, $id ) use ( &$observed ) {
	$observed[] = array( $id, get_the_ID() );
	return $html;
};
try {
	for ( $n = 0; $n < 5; $n++ ) {
		$ids[] = wp_insert_post(
			array(
				'post_title'   => 'Carousel history ' . $n,
				'post_content' => 'Original article ' . $n,
				'post_status'  => 'publish',
			)
		);
	}
	// 9e13b65e, 44ed381b and f64e5cd8. A taxonomy can disappear when
	// switching themes. Preserve its selector without borrowing categories.
	$term_widget = $widget( 'taxonomy' );
	$expect( ! $term_widget->show_preview_button() && ! $widget( 'author-box' )->show_preview_button(), 'Widgets depending on a post omit the context-free preview button.' );
	$term_type       = 'wb_h_' . substr( wp_generate_uuid4(), 0, 8 );
	$term_ids        = array();
	$names           = array( 'Coast', 'Estuary & hills' );
	$stored          = array(
		'title'          => 'Explore',
		'taxonomy'       => $term_type,
		'label'          => '<b>Route</b>',
		'display_format' => 'button',
		'new_window'     => true,
	);
	$register        = static function ( $public ) use ( $term_type ) {
		register_taxonomy(
			$term_type,
			'post',
			array(
				'label'   => 'Routes',
				'public'  => $public,
				'rewrite' => false,
			)
		);
	};
	$expose          = static function ( $available ) use ( $term_type ) {
		$available[] = $term_type;
		$available[] = 'nav_menu';
		return $available;
	};
	$replace         = static function ( $vars ) use ( $term_type ) {
		$vars['taxonomy_name']  = $term_type;
		$vars['display_format'] = 'text';
		return $vars;
	};
	$override        = static function () {
		return 'legacy';
	};
	$before_terms    = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = get_post( $ids[0] );
	add_filter( 'siteorigin_css_mode', $override, 99 );
	try {
		$register( true );
		foreach ( $names as $caption ) {
			$term = wp_insert_term( $caption, $term_type );
			$expect( ! is_wp_error( $term ), 'Add a disposable route term.' );
			$term_ids[] = (int) $term['term_id'];
		}
		wp_set_object_terms( $ids[0], $term_ids, $term_type );
		$choice = $term_widget->form_options()['taxonomy']['options'];
		$expect( isset( $choice[ $term_type ] ) && ! isset( $choice['nav_menu'] ), 'The taxonomy selector observes live public registrations.' );
		$vars = $term_widget->get_template_variables( $stored, array() );
		$expect( $vars['taxonomy_name'] === $term_type && ! isset( $vars['taxonomy'] ), 'Template extensions use the public taxonomy_name variable.' );
		$saved_labels = $term_widget->update_without_saving( $stored );
		$expect( $saved_labels['label'] === '<b>Route</b>', 'Keep the text of a formatted label through editing.' );
		$titled = $term_widget->update_without_saving( array( 'title' => 'Climb <em>nearby</em>' ) + $stored );
		$contains( $term_widget->html( $titled ), 'Climb <em>nearby</em>', 'The taxonomy heading accepts post-safe text independently of the literal label.' );
		$view = $term_widget->html( $stored );
		foreach ( array( 'so-taxonomy-button', 'Estuary &amp; hills', '&lt;b&gt;Route&lt;/b&gt;', 'rel="tag noopener noreferrer"', 'target="_blank"' ) as $fragment ) {
			$contains( $view, $fragment, 'A taxonomy button honors ' . $fragment );
		}
		$expect( 2 === substr_count( $view, 'href=' ) && 2 === substr_count( $view, 'rel=' ), 'Each taxonomy anchor has a single relationship attribute.' );
		$expect( false === strpos( $view, '</a>,' ), 'Classic term buttons use their original spacing.' );
		$expect( false === strpos( $term_widget->html( array() ), 'href=' ), 'An unset taxonomy does not borrow the default category.' );
		add_filter( 'siteorigin_widgets_template_variables_sow-taxonomy', $replace );
		$view = $term_widget->html( array( 'taxonomy' => 'post_tag' ) );
		remove_filter( 'siteorigin_widgets_template_variables_sow-taxonomy', $replace );
		$contains( $view, '<p><span class="so-taxonomy-text">Coast</span>', 'A filtered text list retains its paragraph and terms.' );
		$expect( false === strpos( $view, 'href=' ), 'The text format does not create links.' );
		unregister_taxonomy( $term_type );
		$view = $term_widget->html( $stored );
		$expect( false === strpos( $view, 'href=' ) && false !== strpos( $view, 'Explore' ) && false !== strpos( $view, 'Route' ), 'An unavailable taxonomy keeps its title and label.' );
		$edited = $term_widget->update_without_saving( $stored );
		$expect( $edited['taxonomy'] === $term_type, 'Preserve the unavailable selector when rendering an edit form.' );
		$edited['label'] = 'Walking routes';
		$reopen          = $term_widget->update( $edited, $stored );
		$expect( $reopen['taxonomy'] === $term_type && 'Walking routes' === $reopen['label'], 'An unrelated label edit retains the taxonomy name.' );
		$register( true );
		$contains( $term_widget->html( $reopen ), 'Estuary &amp; hills', 'Restoring a missing taxonomy restores its original terms.' );
		unregister_taxonomy( $term_type );
		$register( false );
		$expect( false === strpos( $term_widget->html( $reopen ), 'Estuary' ), 'A registration no longer marked public is omitted.' );
		$restricted_form = $term_widget->update_without_saving( $reopen );
		$expect( $restricted_form['taxonomy'] === $term_type, 'Temporarily private selections survive a preview round trip.' );
		add_filter( 'siteorigin_widgets_taxonomy_names', $expose );
		$choice = $term_widget->form_options()['taxonomy']['options'];
		$expect( isset( $choice[ $term_type ] ) && ! isset( $choice['nav_menu'] ), 'A site can approve a specific custom taxonomy.' );
		$contains( $term_widget->html( $reopen ), 'Estuary &amp; hills', 'The approved custom registration is available to the same renderer.' );
	} finally {
		$GLOBALS['post'] = $before_terms;
		remove_filter( 'siteorigin_widgets_taxonomy_names', $expose );
		remove_filter( 'siteorigin_widgets_template_variables_sow-taxonomy', $replace );
		remove_filter( 'siteorigin_css_mode', $override, 99 );
		if ( ! taxonomy_exists( $term_type ) ) {
			$register( false );
		}
		foreach ( $term_ids as $term_id ) {
			wp_delete_term( $term_id, $term_type );
		}
		unregister_taxonomy( $term_type );
	}
	$settings = array(
		'post__in'       => $ids,
		'posts_per_page' => 2,
		'posts_limit'    => 3,
		'orderby'        => 'post__in',
	);
	// Intent from 80009a69 and cb3933b6. Intersect "only" with every explicit selection.
	$pinned     = array( $ids[0], $ids[1], $ids[3] );
	$pin_option = static function () use ( &$pinned ) {
		return $pinned;
	};
	$lookup     = static function ( $selector ) {
		return ( new WP_Query( Queries::args( $selector, false ) + array( 'fields' => 'ids' ) ) )->posts;
	};
	$singular   = $GLOBALS['wp_query']->is_singular;
	add_filter( 'pre_option_sticky_posts', $pin_option );
	try {
		$chosen    = array( $ids[3], $ids[2], $ids[1], $ids[4] );
		$selection = array(
			'post__in'       => $chosen,
			'orderby'        => 'post__in',
			'post__not_in'   => array( $ids[2] ),
			'posts_per_page' => -1,
		);
		$expect( $lookup( $selection ) === array( $ids[3], $ids[1], $ids[4] ), 'Exclusions survive explicit inclusion in a normal post query.' );
		$expect( $lookup( array( 'sticky' => 'only' ) + $selection ) === array( $ids[3], $ids[1] ), 'Only chosen sticky posts appear in the requested order.' );
		$expect( $lookup( array( 'sticky' => 'exclude' ) + $selection ) === array( $ids[4] ), 'Sticky exclusion retains manual exclusions.' );
		$expect( $lookup( wp_json_encode( array( 'sticky' => 'only' ) + $selection ) ) === array( $ids[3], $ids[1] ), 'JSON string queries select the same records as structured arrays.' );
		$expect( $lookup( http_build_query( array( 'sticky' => 'exclude' ) + $selection ) ) === array( $ids[4] ), 'Bracketed URL forms preserve ordered selections.' );
		$expect( $lookup( array( 'additional' => 'post__not_in=' . $ids[1] . ',' . $ids[3] ) + $selection ) === array( $ids[4] ), 'Additional parameters extend exclusions.' );
		$expect( $lookup( array( 'additional' => wp_json_encode( array( 'post__not_in' => $chosen ) ) ) + $selection ) === array(), 'An empty intersection must not return the whole site.' );
		$expect( $lookup( array( 'post__in' => array( 0 ) ) ) === array(), 'A no-results sentinel survives a second normalization.' );
		$pinned = array();
		$expect( $lookup( array( 'sticky' => 'only' ) + $selection ) === array(), 'No pinned posts means no results.' );
		$expect( $lookup( array( 'sticky' => 'only' ) ) === array(), 'No pinned posts without a selection still returns no results.' );
		$GLOBALS['post']                  = get_post( $ids[1] );
		$GLOBALS['wp_query']->is_singular = true;
		$expect( Queries::args( $selection )['post__in'] === array( $ids[3], $ids[4] ), 'Singular views can exclude their current post.' );
		$GLOBALS['wp_query']->is_singular = false;
		$expect( Queries::args( $selection )['post__in'] === array( $ids[3], $ids[1], $ids[4] ), 'Archive views retain the current loop item.' );
	} finally {
		remove_filter( 'pre_option_sticky_posts', $pin_option );
		$GLOBALS['post']                  = $prior_post;
		$GLOBALS['wp_query']->is_singular = $singular;
	}
	$filters  = 'post_type=post&post__in%5B%5D=' . $ids[3] . '&post__in[]=' . $ids[1] . '&order=ASC&orderby=post__in&posts_per_page=2' .
		'&meta_query%5B0%5D%5Bkey%5D=walk&meta_query[0][value]=R%26amp%3BD&meta_query[0][compare]=%3D' .
		'&date_query[after][year]=2020&tax_query[0][taxonomy]=category&tax_query[0][terms][]=' . $ids[2];
	$expected = Queries::args( $filters, false );
	$expect( $expected['meta_query'][0]['value'] === 'R&amp;D' && $expected['post__in'] === array( $ids[3], $ids[1] ), 'The query fixture includes an encoded value and repeated post IDs.' );
	foreach ( array(
		wp_kses_post( $filters ),
		array( 'additional' => wp_kses_post( $filters ) ),
		'additional=' . rawurlencode( wp_kses_post( $filters ) ),
	) as $filtered ) {
		$expect( Queries::args( $filtered, false ) === $expected, 'Filtered parameter separators preserve nested clauses, repeated selections and encoded values.' );
	}
	$expect( 'DESC' === Queries::args( 'meta_value=encoded%26amp%3Border%3DASC', false )['order'], 'Escaped query text inside a value cannot override an argument.' );
	$meta = Queries::args( 'author=1,2&meta_key=views&meta_value=0', false );
	$expect( $meta['meta_value'] === '0' && $meta['author'] === '1,2', 'Zero comparisons and multiple author selections survive parsing.' );
	$range = Queries::args(
		array(
			'date_type'           => 'relative',
			'date_query_relative' => wp_json_encode(
				array(
					'from' => array(
						'value' => 2,
						'unit'  => 'weeks',
					),
					'to'   => array(
						'value' => 0,
						'unit'  => 'days',
					),
				)
			),
			'date_query'          => array( 'before' => '1999-10-10' ),
		),
		false
	);
	$expect( $range['date_query']['after'] === current_datetime()->modify( '-2 weeks' )->format( 'Y-m-d' ) && $range['date_query']['before'] === current_datetime()->format( 'Y-m-d' ) && $range['date_query']['inclusive'], 'The site calendar sets both inclusive boundaries, including today.' );
	// 15ff43e5. Editor searches follow the current post type and counts omit the page being edited.
	$lookup_request   = static function ( $kind, $types, $search, $selected = '' ) use ( $ids ) {
		$request = new WP_REST_Request( 'GET', '/sowb/v2/query-options' );
		$request->set_query_params(
			array(
				'postId'    => $ids[0],
				'kind'      => $kind,
				'postTypes' => $types,
				'query'     => $search,
				'selected'  => $selected,
			)
		);
		return rest_do_request( $request );
	};
	$imported_queries = require __DIR__ . '/fixtures/imported-query-ids.php';
	$imported_queries( $ids, $lookup, $lookup_request, $expect );
	$found = $lookup_request( 'posts', 'post', 'Carousel history' );
	$expect( $found->get_status() === 200 && in_array( (string) $ids[1], wp_list_pluck( $found->get_data(), 'value' ), true ), 'A title can be found within the selected post type.' );
	$pages = $lookup_request( 'posts', 'page', 'Carousel history' );
	$expect( $pages->get_status() === 200 && ! in_array( (string) $ids[1], wp_list_pluck( $pages->get_data(), 'value' ), true ), 'The same title search respects the page-only selector.' );
	$categories = get_the_category( $ids[1] );
	$term       = $lookup_request( 'terms', 'post', $categories[0]->name );
	$expect( $term->get_status() === 200 && in_array( 'category:' . $categories[0]->slug, wp_list_pluck( $term->get_data(), 'value' ), true ), 'Category choices carry the taxonomy and slug.' );
	$authors = $lookup_request( 'authors', 'post', wp_get_current_user()->display_name );
	$expect( $authors->get_status() === 200 && in_array( (string) get_current_user_id(), wp_list_pluck( $authors->get_data(), 'value' ), true ), 'The picker can find authors with published posts.' );
	$expect( array_keys( $authors->get_data()[0] ) === array( 'value', 'label', 'type' ), 'Only public author choices are included.' );
	$resolved = $lookup_request( 'posts', 'post', '', (string) $ids[1] );
	$expect( wp_list_pluck( $resolved->get_data(), 'value' ) === array( (string) $ids[1] ), 'Reopening a picker restores only the selected label.' );
	$expect( $lookup_request( 'posts', 'page', '', (string) $ids[1] )->get_data() === array(), 'Resolved post labels obey the selected type.' );
	$chosen_term = 'category:' . $categories[0]->slug;
	$expect( wp_list_pluck( $lookup_request( 'terms', 'post', '', $chosen_term )->get_data(), 'value' ) === array( $chosen_term ), 'Selected terms use the exact taxonomy and slug.' );
	$chosen_author = (string) get_current_user_id();
	$expect( wp_list_pluck( $lookup_request( 'authors', 'post', '', $chosen_author )->get_data(), 'value' ) === array( $chosen_author ), 'Selected authors recover public display names.' );
	$count_request = new WP_REST_Request( 'POST', '/sowb/v2/query-count' );
	$count_request->set_body_params(
		array(
			'postId' => $ids[0],
			'query'  => wp_json_encode(
				array(
					'post__in'     => $ids,
					'post__not_in' => array( $ids[2] ),
					'offset'       => 1,
				)
			),
		)
	);
	$count_response = rest_do_request( $count_request );
	$expect( $count_response->get_status() === 200 && $count_response->get_data()['count'] === 2, 'The count excludes the edited post and applies the selection, exclusions and offset.' );
	$account = get_current_user_id();
	try {
		wp_set_current_user( 0 );
		$expect( $lookup_request( 'posts', 'post', '' )->get_status() === 401, 'Post suggestions require an editing account.' );
		$expect( rest_do_request( $count_request )->get_status() === 401, 'Query counts require an editing account.' );
	} finally {
		wp_set_current_user( $account );
	}
	$expect( siteorigin_widget_post_selector_count_posts( $settings ) === 3, 'Counts respect the total cap.' );
	$args  = Queries::args( $settings, false );
	$one   = SiteOrigin\Widgets\CarouselPages::query( $args );
	$two   = SiteOrigin\Widgets\CarouselPages::query( $args, 2 );
	$three = SiteOrigin\Widgets\CarouselPages::query( $args, 3 );
	$expect( $one->post_count === 2 && $one->found_posts === 3 && $one->max_num_pages === 2, 'First carousel page retains its requested size.' );
	$expect( $two->post_count === 1 && $two->posts[0]->ID === $ids[2], 'A partial final page is sliced once.' );
	$expect( $three->post_count === 0, 'A completed carousel does not load further posts.' );
	$offset = SiteOrigin\Widgets\CarouselPages::query( $args + array( 'offset' => 1 ), 2 );
	$expect( $offset->post_count === 1 && $offset->posts[0]->ID === $ids[3], 'Explicit offsets advance with the requested page.' );
	$expect( siteorigin_widgets_get_image_size( 'sow-carousel-default' )['width'] === 272, 'The historical carousel image size remains registered.' );
	add_filter( 'siteorigin_widgets_blog_featured_image_fallback', $observe, 10, 3 );
	$blog = $widget( 'blog' )->html(
		array(
			'posts'    => $settings,
			'settings' => array(
				'featured_image' => true,
				'content'        => 'full',
			),
		)
	);
	$expect( $observed === array( array( $ids[0], $ids[0] ), array( $ids[1], $ids[1] ) ), 'Blog add-ons see the post being rendered.' );
	$contains( $blog, 'Original article 0', 'Blog full content is rendered.' );
	$expect( ( $GLOBALS['post'] ?? null ) === $prior_post, 'The outer post returns after the Blog finishes.' );
	$automatic = get_post( $ids[0] );
	$summary   = array(
		'read_more'      => true,
		'excerpt_length' => 55,
	);
	add_filter( 'siteorigin_widgets_blog_always_add_read_more', '__return_false' );
	try {
		$expect( strpos( SiteOrigin\Widgets\BlogParts::excerpt( $summary, $automatic ), 'sow-more-link' ) === false, 'A short automatic excerpt can skip the link.' );
		$contains( SiteOrigin\Widgets\BlogParts::excerpt( array( 'excerpt_length' => 1 ) + $summary, $automatic ), 'sow-more-link', 'Truncated automatic excerpts include a link.' );
		$contains( SiteOrigin\Widgets\BlogParts::excerpt( array( 'excerpt_length' => 0 ) + $summary, $automatic ), 'sow-more-link', 'A zero-length excerpt may still use its own link.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_always_add_read_more', '__return_false' );
	}
	add_filter( 'siteorigin_widgets_blog_always_add_read_more', '__return_true' );
	try {
		$contains( SiteOrigin\Widgets\BlogParts::excerpt( $summary, $automatic ), 'sow-more-link', 'A theme can force a link on an untrimmed excerpt.' );
		$expect( strpos( SiteOrigin\Widgets\BlogParts::excerpt( array( 'read_more' => false ) + $summary, $automatic ), 'sow-more-link' ) === false, 'An explicit disabled button still wins.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_always_add_read_more', '__return_true' );
	}
	$comments    = array( 'comment_count' => true );
	$replies     = 0;
	$open        = true;
	$open_status = static function () use ( &$open ) {
		return $open;
	};
	$reply_count = static function () use ( &$replies ) {
		return $replies;
	};
	add_filter( 'comments_open', $open_status );
	add_filter( 'get_comments_number', $reply_count );
	try {
		foreach ( array(
			0 => 'Leave a comment',
			1 => 'One Comment',
			3 => '3 Comments',
		) as $replies => $label ) {
			$open  = true;
			$links = SiteOrigin\Widgets\BlogParts::meta( $comments, $automatic );
			$contains( $links, $label, 'Open discussions include a localized comment count or invitation.' );
			$contains( $links, $replies ? '#comments' : '#respond', 'Discussion links target the form only for the first comment.' );
			$open = false;
			$expect( strpos( SiteOrigin\Widgets\BlogParts::meta( $comments, $automatic ), 'sow-entry-comments' ) === false, 'Closed discussions omit the comment action.' );
		}
	} finally {
		remove_filter( 'get_comments_number', $reply_count );
		remove_filter( 'comments_open', $open_status );
	}
	// Related posts and post carousels can use a second, distinct query.
	$outer_index = array(
		'template' => 'standard',
		'posts'    => 'posts_per_page=1&post__in=' . $ids[0],
		'settings' => array( 'content' => 'full' ),
	);
	$inner_index = array(
		'template' => 'grid',
		'posts'    => 'posts_per_page=1&post__in=' . $ids[1],
		'settings' => array( 'content' => 'full' ),
	);
	$seen_posts  = array();
	$nested_grid = static function ( $body, $item ) use ( &$seen_posts, $outer_index, $inner_index, $widget, $ids, $expect ) {
		$seen_posts[] = $item->ID;
		$expect( count( $seen_posts ) <= 2, 'A duplicate nested selector must stop before rendering the post body.' );
		$nested = $widget( 'blog' )->html( $item->ID === $ids[0] ? $inner_index : $outer_index );
		$expect( get_the_ID() === $item->ID, 'Nested post loops restore the parent post.' );
		return $body . $nested;
	};
	add_filter( 'siteorigin_widgets_blog_post_content', $nested_grid, 10, 2 );
	try {
		$nested_html = $widget( 'blog' )->html( $outer_index );
		$expect( $seen_posts === array( $ids[0], $ids[1] ), 'A distinct Grid can appear inside a full article.' );
		$expect( substr_count( $nested_html, 'sow-blog-layout-standard' ) === 1 && substr_count( $nested_html, 'sow-blog-layout-grid' ) === 1, 'A circular pair of blog queries returns each listing once.' );
		$contains( $nested_html, 'Original article 1', 'The related article appears.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_post_content', $nested_grid );
	}
	$expect( ( $GLOBALS['post'] ?? null ) === $prior_post, 'The original document is restored after nested grids.' );
	$contains( $widget( 'blog' )->html( $outer_index ), 'Original article 0', 'A sibling listing with the same settings renders independently.' );
	// 1fc62736, 06807af0, b264e609. Offset and page keys belong to this widget.
	$archive       = $widget( 'blog' );
	$archive_input = array(
		'posts'    => 'posts_per_page=2&offset=1&orderby=post__in&post__in=' . implode( ',', $ids ),
		'template' => 'standard',
	);
	// Theme style filters may change presentation but cannot switch the
	// selector, post visibility, excerpt settings or the template type.
	$grid_input    = array(
		'template' => 'grid',
		'settings' => array(
			'content'    => 'excerpt',
			'author'     => false,
			'columns'    => 2,
			'pagination' => 'standard',
		),
	) + $archive_input;
	$grid_original = $archive->html( $grid_input );
	$theme_blog    = static function ( $vars ) {
		return array(
			'responsive_breakpoint'         => '41em',
			'columns'                       => 4,
			'column_spacing'                => '13px',
			'post_border_color'             => '#412b32',
			'post_background'               => '#f6f0ef',
			'title_font'                    => 'Georgia',
			'title_font_size'               => '28px',
			'title_color'                   => '#254324',
			'content_link'                  => '#143650',
			'content_link_hover'            => '#731529',
			'pagination_width'              => '47px',
			'pagination_link_margin_offset' => '-13px',
			'author'                        => true,
			'posts'                         => 'posts_per_page=0',
			'template'                      => 'portfolio',
			'content'                       => 'none',
		) + $vars;
	};
	add_filter( 'siteorigin_widgets_less_variables_sow-blog', $theme_blog, 99 );
	try {
		$styled = $archive->html( $grid_input );
		foreach ( array( 'sow-blog-size-41em', '--sow-cols:4', '--sow-grid-space:13px', 'border-color:#412b32', 'background-color:#f6f0ef', 'font-family:Georgia', 'font-size:28px', '#254324', '--sow-entry-link:#143650', '--sow-entry-hover:#731529', 'Original article 1', 'sow-blog-layout-grid' ) as $mark ) {
			$contains( $styled, $mark, 'A Blog style filter changes only the intended view values. Missing ' . $mark );
		}
		if ( false !== strpos( $styled, 'sow-post-navigation' ) ) {
			$contains( $styled, '--sow-page-width:47px', 'Pagination honors filtered width.' );
			$contains( $styled, '--sow-page-link-margin-offset:-13px', 'The gap around a filtered ellipsis can be set independently.' );
		}
		$expect( substr_count( $styled, 'sow-blog-entry' ) === substr_count( $grid_original, 'sow-blog-entry' ) && substr_count( $styled, 'sow-entry-author' ) === substr_count( $grid_original, 'sow-entry-author' ), 'A style filter cannot change the post query or reveal author metadata.' );
	} finally {
		remove_filter( 'siteorigin_widgets_less_variables_sow-blog', $theme_blog, 99 );
	}
	$expect( false === strpos( $archive->html( $grid_input ), 'sow-blog-size-41em' ), 'Removing the filter restores the saved breakpoint.' );
	$saved_get    = $_GET;
	$old_hash     = $archive->get_style_hash( $archive->add_defaults( $archive->form_options(), $archive_input ) );
	$vars_seen    = array();
	$inspect_vars = static function ( $vars, $data ) use ( &$vars_seen ) {
		$vars_seen[] = array( $data['paged_id'], $vars['offset'], $vars['paged'] );
		return $vars;
	};
	$custom       = static function ( $html, $design, $query, $data ) use ( $expect, $archive ) {
		$expect( $query instanceof WP_Query && $query->found_posts === 5 && $query->get( 'offset' ) === 3, 'The filtered query keeps native found_posts and arguments.' );
		$expect( $archive->total_pages( $query ) === 2, 'The first skipped post is omitted from the page count.' );
		$expect( $data['paged_id'] === 'selected-archive' && is_string( $data['posts'] ), 'The original selector and the extension page key survive the loop.' );
		return '<span>Older entries</span>';
	};
	$change_key   = static function ( $data ) {
		$data['paged_id'] = 'selected-archive';
		$data['paged']    = 2;
		return $data;
	};
	add_filter( 'siteorigin_widgets_blog_query', $inspect_vars, 10, 2 );
	try {
		$_GET[ 'sow-' . $old_hash ] = '2';
		$html                       = $archive->html( $archive_input );
		$contains( $html, 'Original article 3', 'Published URLs with the short style key still reach the correct page.' );
		$contains( $html, 'aria-current="page" class="page-numbers current">2', 'Native pagination indicates the current page.' );
		$expect( count( $vars_seen ) === 1 && array_slice( $vars_seen[0], 1 ) === array( 3, 2 ), 'The Blog query filter sees the combined offset only once.' );
		$contains( $html, 'sow-' . $vars_seen[0][0] . '=1', 'New links include the independent instance suffix.' );
		$_GET = $saved_get;
		add_filter( 'siteorigin_widgets_instance_sow-blog', $change_key );
		add_filter( 'siteorigin_widgets_blog_pagination_markup', $custom, 10, 4 );
		$custom_html = $archive->html( $archive_input );
		$contains( $custom_html, 'Older entries', 'Custom pagination replaces numbered links.' );
		$expect( $vars_seen[1] === array( 'selected-archive', 3, 2 ), 'Explicit page parameters from an instance filter survive query preparation.' );
		add_filter( 'siteorigin_widgets_blog_pagination_enabled', '__return_false' );
		$expect( strpos( $archive->html( $archive_input ), 'sow-post-navigation' ) === false, 'A disabled pager leaves no empty navigation wrapper.' );
	} finally {
		$_GET = $saved_get;
		remove_filter( 'siteorigin_widgets_blog_query', $inspect_vars );
		remove_filter( 'siteorigin_widgets_instance_sow-blog', $change_key );
		remove_filter( 'siteorigin_widgets_blog_pagination_markup', $custom );
		remove_filter( 'siteorigin_widgets_blog_pagination_enabled', '__return_false' );
	}
	$disabled                           = $archive_input;
	$disabled['settings']['pagination'] = 'disabled';
	$expect( strpos( $archive->html( $disabled ), 'sow-post-navigation' ) === false, 'A saved disabled pagination choice survives without an add-on.' );
	// 4304466e, 6ae2e8ca and 27aa6d03. Resolve each post's terms and the
	// current page menu separately, including queries filtering another taxonomy.
	$made              = array();
	$previous_taxonomy = get_query_var( 'siteorigin_widgets_portfolio_taxonomy' );
	$extend_layout     = static function ( $choices ) {
		// The theme and an extension may both opt in to the same layout.
		$choices[] = 'masonry';
		$choices[] = 'masonry';
		return $choices;
	};
	try {
		$slugs = array();
		foreach ( array( 'harbour', 'bay', 'mountains' ) as $i => $name ) {
			$slug = $name . '-' . wp_generate_uuid4();
			$term = wp_insert_term( $slug, 'post_tag' );
			$expect( ! is_wp_error( $term ), 'Synthetic portfolio term created.' );
			$made[]  = (int) $term['term_id'];
			$slugs[] = $slug;
			wp_set_post_terms( $ids[ $i ], array( $slug ), 'post_tag' );
		}
		$selector  = array(
			'post__in'       => $ids,
			'orderby'        => 'post__in',
			'posts_per_page' => 2,
			'tax_query'      => array(
				array(
					'taxonomy' => 'post_tag',
					'field'    => 'slug',
					'terms'    => $slugs,
				),
			),
		);
		$facets    = array(
			'template' => 'portfolio',
			'posts'    => $selector,
			'settings' => array(
				'filter_categories'    => true,
				'featured_image_empty' => false,
			),
		);
		$variables = $archive->get_template_variables( $facets, array() );
		$links     = $variables['template_settings']['terms'];
		$expect( $links === array_slice( $slugs, 0, 2 ), 'A page contains only matching terms for its displayed entries.' );
		$expect( $archive->portfolio_get_terms( $facets ) === $slugs, 'A query helper returns the full selected term list.' );
		$attached = $archive->get_query_terms( $facets, $variables['query'], $ids[1] );
		$expect( wp_list_pluck( $attached, 'slug' ) === array( $slugs[1] ), 'The post helper returns its own WP_Term objects.' );
		$expect( get_query_var( 'siteorigin_widgets_portfolio_taxonomy' ) === 'post_tag', 'The public helper publishes the selected taxonomy for theme code.' );
		$expect( $archive->get_terms_for_taxonomy( 'sowb_no_such_taxonomy' ) === false && is_wp_error( $archive->get_terms_for_taxonomy( 'sowb_no_such_taxonomy', 0, false ) ), 'Term errors can be handled by the caller.' );
		$facets['template'] = 'masonry';
		if ( ! in_array( 'masonry', BlogTerms::layouts(), true ) ) {
			$expect( strpos( $archive->html( $facets ), 'sow-portfolio-filter-terms' ) === false, 'Switching the layout ignores a stale unsupported filter choice.' );
		}
		add_filter( 'siteorigin_widgets_blog_filter_categories_templates', $extend_layout );
		$masonry = $archive->html( $facets );
		$expect( (bool) preg_match( '/sow-(?:portfolio|masonry)-filter-terms/', $masonry ), 'A companion extension enables filters in the native or Premium masonry template.' );
		$expect( $archive->get_template_variables( $facets, array() )['template_settings']['terms'] === $links, 'Masonry publishes the same two visible term slugs as the portfolio.' );
		$expect( strpos( $masonry, $slugs[0] ) !== false && strpos( $masonry, $slugs[1] ) !== false && strpos( $masonry, $slugs[2] ) === false, 'The masonry filter reflects only posts on this page.' );
		$fields = $archive->get_widget_form();
		$expect( ! empty( $fields['settings']['fields']['filter_categories']['state_handler']['active_template[portfolio,masonry]'] ), 'Enabled layouts become the editor visibility rules.' );
		$selector['tax_query'][0]['field'] = 'term_id';
		$selector['tax_query'][0]['terms'] = $made;
		$facets['posts']                   = $selector;
		$expect( $archive->portfolio_get_terms( $facets ) === $slugs, 'Numeric taxonomy selectors map to the corresponding slugs.' );
		$facets['settings']['featured_image_empty'] = true;
		$facets['template']                         = 'portfolio';
		$original                                   = array(
			array(
				'key'     => 'sowb_history',
				'compare' => 'EXISTS',
			),
		);
		$filtered_query                             = $archive->portfolio_filter_posts( array( 'meta_query' => $original ), $facets );
		$expect( $filtered_query['meta_query'][0] === $original && $filtered_query['meta_query'][1]['key'] === '_thumbnail_id', 'Only requiring a thumbnail preserves existing metadata conditions.' );
		$facets['settings']['featured_image_fallback'] = true;
		$provide_image                                 = static function ( $photo, $settings, $post_id ) use ( $ids ) {
			return ! empty( $settings['featured_image_fallback'] ) && in_array( $post_id, $ids, true )
				? '<img alt="Portfolio alternative ' . absint( $post_id ) . '">'
				: $photo;
		};
		add_filter( 'siteorigin_widgets_blog_featured_image_fallback', $provide_image, 20, 3 );
		try {
			$filtered_query = $archive->portfolio_filter_posts( array( 'meta_query' => $original ), $facets );
			$expect( $filtered_query === array( 'meta_query' => $original ), 'Configured fallback media preserves queries for posts without a thumbnail.' );
			$preview = $archive->html( $facets );
			$contains( $preview, 'Portfolio alternative ' . $ids[0], 'A thumbnail-less post can render its alternative in the first portfolio slot.' );
			$expect( substr_count( $preview, 'Portfolio alternative ' ) === 2, 'Fallback media preserves the requested page size.' );
		} finally {
			remove_filter( 'siteorigin_widgets_blog_featured_image_fallback', $provide_image, 20 );
		}
	} finally {
		remove_filter( 'siteorigin_widgets_blog_filter_categories_templates', $extend_layout );
		set_query_var( 'siteorigin_widgets_portfolio_taxonomy', $previous_taxonomy );
		foreach ( $made as $term_id ) {
			wp_delete_term( $term_id, 'post_tag' );
		}
	}
	require __DIR__ . '/fixtures/blog-behavior.php';
	require __DIR__ . '/fixtures/listing-hooks.php';
} finally {
	remove_filter( 'siteorigin_widgets_blog_featured_image_fallback', $observe );
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}

$frame                            = $examples['sow-hero'];
$frame['frames'][0]['background'] = array(
	'image_fallback' => '/overlook.jpg',
	'alt'            => 'High cliffs',
	'opacity'        => 25,
);
$frame['frames'][]                = array( 'content' => 'Second slide' );
$output                           = $widget( 'hero' )->html( $frame );
$contains( $output, 'alt="High cliffs"', 'A Hero can set alt text on an external image.' );
$contains( $output, 'opacity:0.25', 'The overlay respects fractional opacity.' );
$expect( substr_count( $output, 'sow-slider-image-overlay' ) === 1, 'A frame without an image has no empty overlay.' );
$contains( $output, 'so-widget-fittext-wrapper', 'Legacy fit text selector is present.' );
$contains( $output, 'data-fit-text-compressor="0.85"', 'Fit text settings survive in the wrapper.' );

foreach ( array( false, true ) as $carousel ) {
	$controls = SiteOrigin\Widgets\Slides::nav( 2, true, true, true, $carousel );
	$expect( wp_strip_all_tags( $controls, true ) === '', 'Decorative slideshow controls do not become feed or search text.' );
	$expect( substr_count( $controls, 'aria-label=' ) === 5, 'Two arrows, two slide buttons and the pause control have accessible names.' );
}

$frame_fields = Assets::publicFields( $widget( 'layout-slider' )->get_widget_form() );
$expect( 'layout_slider_builder' === $frame_fields['frames']['fields']['content']['builder_type'], 'Nested Layout Slider views can request their own row animation controls.' );
$builder_fields = Assets::publicFields(
	array(
		'basic' => array( 'type' => 'builder' ),
		'other' => array(
			'type'         => 'builder',
			'builder_type' => 'theme-panel-2',
		),
	)
);
$expect( 'sow-builder-field' === $builder_fields['basic']['builder_type'], 'A default Builder field reports its original context name.' );
$expect( 'theme-panel-2' === $builder_fields['other']['builder_type'], 'A custom Builder field keeps its own panel scope.' );
$layout = $examples['sow-layout-slider'];
$contains( $widget( 'layout-slider' )->html( $layout ), '--sow-inset:20px', 'Layout Slider starts with the saved side padding.' );
$layout['layout']['desktop']['padding_sides'] = '';
$contains( $widget( 'layout-slider' )->html( $layout ), '--sow-inset:10px', 'An intentional blank leaves the original gutter.' );
$layout['layout']['desktop']['padding_sides'] = '0';
$contains( $widget( 'layout-slider' )->html( $layout ), '--sow-inset:0', 'A zero gutter remains explicit.' );

$feature_markup = Catalog::widget( 'features' )->html(
	array(
		'features' => array(
			array(
				'icon_image_fallback' => includes_url( 'images/media/default.png' ),
				'icon_title'          => 'A gardener’s "first" visit',
				'title'               => 'Garden paths',
			),
		),
	)
);
$feature_tags   = new WP_HTML_Tag_Processor( $feature_markup );
$expect( $feature_tags->next_tag( array( 'class_name' => 'sow-icon-container' ) ) && $feature_tags->get_attribute( 'title' ) === 'A gardener’s "first" visit', 'Feature tooltips retain the title of the individual icon.' );

$local_player = static function ( $args, $instance ) use ( $expect ) {
	$expect( $instance['host_type'] === 'self' && $args['controls'] === '' && $args['preload'] === 'auto', 'Legacy local video filter receives the player attributes and widget values.' );
	$args['style']   = 'max-width:96%;height:auto;';
	$args['class']  .= ' custom-player';
	$args['preload'] = 'metadata';
	return $args;
};
add_filter( 'siteorigin_widgets_sow-video_local_video_args', $local_player, 10, 2 );
$custom_player = $widget( 'video' )->html( $examples['sow-video'] );
remove_filter( 'siteorigin_widgets_sow-video_local_video_args', $local_player );
$contains( $custom_player, 'style="max-width:96%;height:auto"', 'A theme can adjust local video dimensions.' );
$contains( $custom_player, 'sow-video-widget custom-player', 'Theme video classes survive.' );
$contains( $custom_player, 'preload="metadata"', 'Themes can select local video preload behavior.' );

// Registered providers, intercepted before requests. Reuse a raw provider
// response across several plugin policies without keeping the fixture.
$movie = new SiteOrigin_Video();
$expect( array_key_exists( 'src', get_object_vars( $movie ) ) && null === $movie->src, 'An unused helper exposes its historical public source.' );
$film_id        = 'WB' . wp_generate_password( 9, false, false );
$short_url      = 'https://youtu.be/' . $film_id . '?feature=shared&t=83';
$watch_url      = 'https://www.youtube.com/watch?v=' . $film_id;
$vimeo_id       = (string) wp_rand( 10000000, 99999999 );
$vimeo_url      = 'https://vimeo.com/' . $vimeo_id;
$provider_calls = array();
$provider       = static function ( $result, $url, $args ) use ( &$provider_calls, $watch_url, $vimeo_url, $film_id, $vimeo_id, $expect ) {
	$provider_calls[] = $url;
	$expect( in_array( $url, array( $watch_url, $vimeo_url ), true ) && $args['discover'] === false, 'oEmbed uses a registered provider and disables discovery.' );
	$src = $url === $watch_url ? 'https://www.youtube.com/embed/' . $film_id . '?feature=oembed' : 'https://player.vimeo.com/video/' . $vimeo_id . '?dnt=1';
	return '<iframe src="' . esc_url( $src ) . '" width="640" height="360" allow="autoplay; fullscreen" title="Sea and clouds"></iframe>';
};
$policy         = array( 'allow-forms', 'allow-presentation', 'allow-forms' );
$filter_calls   = array();
$permissions    = static function ( $defaults, $src, $params ) use ( &$policy, &$filter_calls, $expect ) {
	$expect( $defaults === array( 'allow-scripts', 'allow-same-origin', 'allow-presentation' ), 'Sandbox policy starts from the same defaults on every render.' );
	$filter_calls[] = array( $src, $params );
	return $policy;
};
$read_player    = static function ( $markup ) use ( $expect ) {
	$tags = new WP_HTML_Tag_Processor( $markup );
	$expect( $tags->next_tag( 'iframe' ), 'A provider frame is present.' );
	wp_parse_str( (string) wp_parse_url( $tags->get_attribute( 'src' ), PHP_URL_QUERY ), $params );
	return array( $tags, $params );
};
$sandbox_filter = 'siteorigin_widgets_sow-video_oembed_iframe_sandbox';
add_filter( 'pre_oembed_result', $provider, 20, 3 );
try {
	$expect( $movie->can_oembed( $short_url ) && $movie->can_oembed( $vimeo_url ) && ! $movie->can_oembed( 'https://example.test/film.mp4' ), 'Only registered video providers are resolved by oEmbed.' );
	$external        = array(
		'host_type' => 'external',
		'video'     => array( 'external_video' => $short_url ),
		'playback'  => array(
			'autoplay' => true,
			'loop'     => true,
			'oembed'   => true,
		),
	);
	$portable_player = $widget( 'video' )->html( $external, array(), true );
	$expect( strpos( $portable_player, $film_id ) !== false && strpos( $portable_player, '<iframe' ) === false && ! $provider_calls, 'A portable player links to the video without requesting a frame.' );
	$preview_player = SiteOrigin\Widgets\Context::preview(
		static function () use ( $widget, $external ) {
			return $widget( 'video' )->html( $external );
		}
	);
	$expect( strpos( $preview_player, '<iframe' ) === false && ! $provider_calls, 'An editor preview never requests an external player.' );
	list( $iframe, $params ) = $read_player( $widget( 'video' )->html( $external ) );
	$expect( $provider_calls === array( $watch_url ), 'A short share link becomes a canonical watch URL.' );
	$expect(
		$params === array(
			'feature'  => 'oembed',
			'autoplay' => '1',
			'mute'     => '1',
			'playlist' => $film_id,
			'loop'     => '1',
		),
		'A YouTube player retains provider options, mutes autoplay and loops the active video.'
	);
	$expect( $iframe->get_attribute( 'sandbox' ) === 'allow-scripts allow-same-origin allow-presentation', 'The default iframe sandbox contains the playback permissions.' );
	$expect( $iframe->get_attribute( 'title' ) === 'Sea and clouds' && $iframe->get_attribute( 'allowfullscreen' ) && $iframe->get_attribute( 'mozallowfullscreen' ) && $iframe->get_attribute( 'webkitallowfullscreen' ), 'Embeds retain their title and fullscreen support.' );
	add_filter( $sandbox_filter, $permissions, 10, 3 );
	list( $iframe, $params ) = $read_player( $movie->get_video_oembed( $watch_url, false, false, false, true ) );
	$expect( ! empty( $params['origin'] ) && wp_parse_url( $params['origin'], PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ), 'A controlled YouTube frame declares its local origin.' );
	unset( $params['origin'] );
	$expect(
		$params === array(
			'feature'     => 'oembed',
			'enablejsapi' => '1',
		),
		'A second player can request controls without inheriting autoplay or loop options.'
	);
	$expect( $iframe->get_attribute( 'sandbox' ) === 'allow-forms allow-presentation', 'A changed sandbox policy applies to a cached frame with duplicates removed.' );
	$expect(
		$filter_calls[0] === array(
			$watch_url,
			array(
				'autoplay' => false,
				'loop'     => false,
				'js_api'   => true,
			),
		),
		'The sandbox filter receives the normalized URL and current options.'
	);
	$policy         = 'allow-presentation allow-scripts';
	list( $iframe ) = $read_player( $movie->get_video_oembed( $short_url ) );
	$expect( $movie->src === $watch_url, 'The public Video source exposes the normalized watch URL on cache hits.' );
	$expect( $iframe->get_attribute( 'sandbox' ) === $policy, 'Space-separated permission strings are supported.' );
	$policy         = false;
	list( $iframe ) = $read_player( $movie->get_video_oembed( $short_url ) );
	$expect( $iframe->get_attribute( 'sandbox' ) === null && count( $provider_calls ) === 1 && count( $filter_calls ) === 3, 'A plugin can opt out on the next render, with no new network request.' );
	remove_filter( $sandbox_filter, $permissions );
	list( $iframe, $params ) = $read_player( $movie->get_video_oembed( $vimeo_url, true, false, true, true ) );
	$expect( $movie->src === $vimeo_url, 'The helper replaces the source when reused with another provider.' );
	$expect( $params['dnt'] === '1' && $params['loop'] === '1' && $params['muted'] === '1' && $params['api'] === 'true' && ! isset( $params['playlist'] ), 'Vimeo preserves provider preferences and has independent loop and API controls.' );
	$external['playback']['oembed'] = false;
	list( $iframe )                 = $read_player( $widget( 'video' )->html( $external ) );
	$contains( $iframe->get_attribute( 'src' ), 'youtube.com/embed/' . $film_id, 'The direct mode renders a provider URL without oEmbed.' );
	$expect( count( $provider_calls ) === 2, 'Only one response is needed per provider URL.' );
	$external['video'] = array(
		'external_video'       => 'https://example.test/film.webm?v=3',
		'self_poster_fallback' => 'https://example.test/poster.jpg',
	);
	$direct_player     = $widget( 'video' )->html( $external );
	$contains( $direct_player, 'poster="https://example.test/poster.jpg"', 'A direct external file can have a cover.' );
	$contains( $direct_player, '<source src="https://example.test/film.webm?v=3"', 'An external media file can have a version query.' );
	$expect( count( $provider_calls ) === 2 && strpos( $direct_player, '<iframe' ) === false, 'A file URL uses a native player without provider lookup.' );
	$match = array( '', 'https://www.youtube.com/embed/' . $film_id . '?feature=oembed' );
	$contains( $movie->autoplay_callback( $match ), 'autoplay=1', 'Public autoplay callbacks retain an existing query.' );
	$contains( $movie->loop_callback( $match ), 'playlist=' . $film_id, 'Public loop callbacks use the matched video ID.' );
	$contains( $movie->js_api_callback( $match ), 'enablejsapi=1', 'Public JavaScript API callbacks support YouTube.' );
} finally {
	remove_filter( $sandbox_filter, $permissions );
	remove_filter( 'pre_oembed_result', $provider, 20 );
	foreach ( array( $watch_url, $vimeo_url ) as $source ) {
		$dimensions             = wp_embed_defaults( $source );
		$dimensions['discover'] = false;
		delete_transient( 'sowb_player_' . md5( wp_json_encode( array( $source, $dimensions, get_locale() ) ) ) );
	}
}

$portable_film = $widget( 'video' )->html( $examples['sow-video'], array(), true );
$portable_tags = new WP_HTML_Tag_Processor( $portable_film );
$expect( $portable_tags->next_tag( 'video' ) && $portable_tags->get_attribute( 'src' ) === '/coast.mp4' && $portable_tags->get_attribute( 'controls' ), 'A native player survives the post HTML allowlist without its child source elements.' );
$hero                                      = $examples['sow-hero'];
$hero['frames'][0]['background']['videos'] = array(
	array(
		'url'           => 'https://www.youtube-nocookie.com/embed/ACoastalWay',
		'file_fallback' => '',
		'autoplay'      => true,
	),
);
$hero['frames'][0]['background']['loop_background_videos']   = true;
$hero['frames'][0]['background']['background_video_opacity'] = 30;
list( $iframe, $params )                                     = $read_player( $widget( 'hero' )->html( $hero ) );
$expect( $params['autoplay'] === '0' && $params['enablejsapi'] === '1' && $params['playlist'] === 'ACoastalWay', 'A slideshow controls background autoplay and scopes the loop to the current film.' );
$expect( $iframe->get_attribute( 'data-autoplay' ) === '1' && $iframe->get_attribute( 'style' ) === 'opacity:0.3', 'A background frame retains autoplay intent and opacity.' );
$portable_hero = $widget( 'hero' )->html( $hero, array(), true );
$expect( strpos( $portable_hero, '<iframe' ) === false && strpos( $portable_hero, 'youtube-nocookie.com/embed/ACoastalWay' ) !== false, 'A portable slideshow keeps the original video link.' );

$cta        = $widget( 'cta' );
$cta_sample = array(
	'title'     => 'Reserve a place',
	'sub_title' => 'Walk with a local guide',
);
foreach ( array(
	array( array(), 'h4', 'h4' ),
	array( array( 'title_tag' => 'h2' ), 'h2', 'h2' ),
	array(
		array(
			'title_tag'     => 'h2',
			'sub_title_tag' => 'p',
		),
		'h2',
		'p',
	),
	array( array( 'sub_title_tag' => 'h6' ), 'h4', 'h6' ),
	array(
		array(
			'title_tag'     => '',
			'sub_title_tag' => '',
		),
		'h4',
		'h4',
	),
) as $example ) {
	list( $tags, $title, $subtitle ) = $example;
	$html                            = $cta->html( $cta_sample + array( 'design' => array( 'fonts' => $tags ) ) );
	$contains( $html, '<' . $title . ' class="sow-cta-title"', 'CTA heading keeps its saved level.' );
	$contains( $html, '<' . $subtitle . ' class="sow-cta-subtitle"', 'CTA subtitle inherits a missing tag while preserving an explicit choice.' );
}
$fonts         = array(
	'title_font_family'    => 'Lato:700',
	'subtitle_font_family' => 'Open Sans:italic',
);
$font_settings = array( 'design' => array( 'fonts' => $fonts ) );
$expect( $cta->add_google_font_fields( array( 'Existing' ), $font_settings, $cta ) === array( 'Existing', 'Lato:700', 'Open Sans:italic' ), 'Heading and subtitle fonts extend the existing public list.' );
$expect( $cta->get_less_variables( $font_settings )['subtitle_font_weight'] === 'italic', 'A custom CTA style receives the original font specification.' );

$button = $widget( 'button' );
$grid   = $widget( 'button-grid' );
$nested = Values::children( $grid->get_widget_form()['buttons']['fields']['widget'], $grid );
$expect( $nested['design']['fields']['align']['default'] === 'default' && $button->form_options()['design']['fields']['align']['default'] === 'center', 'Grid children can inherit alignments without changing unrelated buttons.' );
$attrs = static function ( $props, $instance ) {
	$props['title']      = $instance['text'] . ' details';
	$props['data-route'] = 'coast';
	return $props;
};
add_filter( 'siteorigin_widgets_button_attributes', $attrs, 10, 2 );
try {
	$html = $button->html(
		array(
			'text'       => 'Reserve',
			'url'        => '/join/',
			'new_window' => true,
			'download'   => true,
			'attributes' => array( 'rel' => 'sponsored' ),
		)
	);
	$contains( $html, 'title="Reserve details"', 'Button attributes receive the current instance.' );
	$contains( $html, 'data-route="coast"', 'Button links expose filtered data values.' );
	$contains( $html, 'rel="noopener noreferrer sponsored"', 'Custom rel values coexist with safe new-window behavior.' );
	$contains( $html, ' download', 'The download attribute is preserved.' );
} finally {
	remove_filter( 'siteorigin_widgets_button_attributes', $attrs );
}

$web_safe = array(
	'Arial'           => 'Arial, Helvetica Neue, Helvetica, sans-serif',
	'Courier New'     => 'Courier New, Courier, Lucida Sans Typewriter, Lucida Typewriter, monospace',
	'Georgia'         => 'Georgia, Times, Times New Roman, serif',
	'Helvetica Neue'  => 'Helvetica Neue, Helvetica, Arial, sans-serif',
	'Lucida Grande'   => 'Lucida Grande, Lucida Sans Unicode, Lucida Sans, Geneva, Verdana, sans-serif',
	'Times New Roman' => 'Times New Roman, Times, Baskerville, Georgia, serif',
);
foreach ( $web_safe as $name => $stack ) {
	$expect( siteorigin_widget_get_font( $name ) === array( 'family' => $stack ), 'Theme stack for ' . $name );
	$expect( siteorigin_widget_get_font( $stack ) === array( 'family' => $stack ), 'An already expanded family survives another lookup for ' . $name );
	$with_font = $widget( 'button' )->html(
		array(
			'text'   => 'Map',
			'url'    => '/walk',
			'design' => array( 'font' => $name ),
		)
	);
	$contains( $with_font, 'font-family:' . $stack, 'Button styles retain the full family for ' . $name );
}

$social   = $widget( 'social-media-buttons' );
$networks = $social->get_widget_form()['networks']['fields']['name']['options'];
foreach ( array_keys( $networks ) as $network ) {
	$glyph = SiteOrigin\Widgets\Icons::render( $social::network_icon( $network ) );
	$contains( $glyph, 'sow-icon-fontawesome', 'The social icon resolves for ' . $network );
}
$rows            = array(
	'networks' => array(
		array( 'name' => 'rss' ),
		array(
			'name'         => 'phone',
			'button_color' => '#123456',
		),
		array( 'name' => 'rss' ),
	),
);
$network_options = $social->get_template_variables( $rows, array() );
$expect( wp_list_pluck( $network_options['networks'], 'css_class_name' ) === array( 'rss-0', 'phone-0', 'rss-1' ), 'Each network has its own class counter.' );
$calls = $social->less_generate_calls_to( $rows, array( '.paint' ) );
$contains( $calls, '.paint( @name:phone-0, @button_color:#123456, @button_color_hover:#123456);', 'Themes can use the old style token callback and hover fallback.' );
$contains( $calls, '.paint( @name:rss-1);', 'Each repeated network can carry a distinct theme style.' );

$append_custom = static function ( $networks ) {
	$networks[] = array(
		'name'       => 'Riverside_Group',
		'url'        => '/group/',
		'icon_title' => 'Riverside group',
		'is_custom'  => true,
	);
	return $networks;
};
add_filter( 'sow_social_media_buttons_networks', $append_custom );
try {
	$custom = $social->html( $rows );
	$contains( $custom, 'data-sow-custom-network="riverside_group"', 'Custom networks use the normalized provider slug.' );
	$contains( $custom, '<!-- premium-riverside_group -->', 'Older Premium can find a custom icon.' );
	$expect( substr_count( $custom, '<!-- endpremium -->' ) === 1, 'Only the newly added icon carries a replacement boundary.' );
	$expect( strpos( $social->html( $rows, array(), true ), '<!-- premium-' ) === false, 'Portable output does not retain template comments.' );
} finally {
	remove_filter( 'sow_social_media_buttons_networks', $append_custom );
}

$toggle_fields = array(
	'shadow' => array(
		'type'   => 'toggle',
		'fields' => array(
			'color' => array(
				'type'    => 'color',
				'default' => '#163459',
			),
		),
	),
);
foreach ( array(
	array( array( 'so_field_container_state' => 'open' ), true ),
	array(
		array(
			'state'                    => 'on',
			'so_field_container_state' => 'closed',
		),
		true,
	),
	array(
		array(
			'enabled'                  => false,
			'state'                    => true,
			'so_field_container_state' => 'open',
		),
		false,
	),
	array( true, true ),
	array( false, false ),
) as $example ) {
	$toggle_data = array( 'shadow' => $example[0] );
	$initial     = \SiteOrigin\Widgets\Values::defaults( $toggle_fields, $toggle_data );
	$edited      = \SiteOrigin\Widgets\Values::clean( $toggle_fields, $initial );
	$expect( $initial['shadow']['enabled'] === $example[1] && $edited['shadow']['enabled'] === $example[1], 'Toggle precedence respects explicit booleans and older container state.' );
	$expect( $edited['shadow']['color'] === '#163459' && $edited['shadow']['so_field_container_state'] === ( $example[1] ? 'open' : 'closed' ), 'Both toggle representations and children survive the round trip.' );
}
require __DIR__ . '/fixtures/hero-buttons.php';
require __DIR__ . '/fixtures/heading-links.php';
require __DIR__ . '/fixtures/widget-dialog.php';
WP_CLI::success( sprintf( '%d history regressions passed.', $count ) );
