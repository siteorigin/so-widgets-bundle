<?php
/** Public PHP style variables and their effect on newly rendered markup. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
$checks        = 0;
$expect        = static function ( $condition, $reason ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $reason );
	}
	++$checks;
};
$values        = static function ( string $slug, array $options = array() ): array {
	$widget = Catalog::widget( $slug );
	return $widget->get_less_variables( $widget->add_defaults( $widget->get_widget_form(), $options ) );
};
$examples      = require __DIR__ . '/examples.php';
$assert_values = static function ( string $slug, array $input, array $expected ) use ( $expect, $values ) {
	$actual = $values( $slug, $input );
	foreach ( $expected as $key => $value ) {
		$expect( array_key_exists( $key, $actual ) && $actual[ $key ] === $value, 'Unexpected public style value for ' . $slug . ' ' . $key );
	}
};
$override      = static function ( string $slug, array $changes, array $parts, array $options = array() ) use ( $examples, $expect ) {
	$widget = Catalog::widget( $slug );
	$basics = $options + $examples[ $widget->id_base ];
	$before = $widget->get_style_hash( $basics );
	$hook   = 'siteorigin_widgets_less_variables_' . $widget->id_base;
	$seen   = false;
	$filter = static function ( $variables, $instance, $owner ) use ( $widget, $changes, &$seen ) {
		$seen = $owner === $widget && is_array( $instance );
		return $changes + $variables;
	};
	add_filter( $hook, $filter, 99, 3 );
	try {
		$after = $widget->get_style_hash( $basics );
		$expect( $before !== $after && $seen, 'Filtered style identity and context for ' . $slug );
		$html = $widget->html( $basics, array( 'sow_author' => get_current_user_id() ) );
		foreach ( $parts as $fragment ) {
			$expect( strpos( $html, $fragment ) !== false, 'Missing presentation override for ' . $slug . ' ' . $fragment );
		}
	} finally {
		remove_filter( $hook, $filter, 99 );
	}
	$expect( $before === $widget->get_style_hash( $basics ), 'The extension leaves the original values unchanged for ' . $slug );
};

$assert_values(
	'accordion',
	array(
		'design' => array(
			'heading' => array(
				'border_color' => '#246024',
				'border_width' => '0px',
			),
			'panels'  => array(
				'border_width'  => '1px 4px 3px 2px',
				'margin_bottom' => '0px',
			),
		),
	),
	array(
		'heading_background_color'       => '#757575',
		'heading_background_hover_color' => '#616161',
		'title_color'                    => '#fff',
		'title_hover_color'              => '',
		'heading_border_color'           => '#246024',
		'heading_border_hover_color'     => '',
		'heading_border_width'           => '0px',
		'has_heading_border_width'       => 'true',
		'panels_background_color'        => '#f9f9f9',
		'panels_font_color'              => '',
		'panels_border_color'            => '',
		'panels_border_width'            => '1px 4px 3px 2px',
		'has_panels_border_width'        => 'true',
		'panels_margin_bottom'           => '0px',
	)
);
$assert_values(
	'tabs',
	array(
		'design' => array(
			'tabs_container' => array( 'border_width' => '0' ),
			'tabs'           => array(
				'border_width'       => '0px',
				'border_hover_width' => '1px',
			),
			'panels'         => array( 'border_width' => '2px' ),
		),
	),
	array(
		'tabs_container_background_color' => '#757575',
		'tabs_container_border_color'     => '',
		'tabs_container_border_width'     => '0',
		'has_tabs_container_border_width' => 'false',
		'tabs_background_color'           => '',
		'tabs_background_hover_color'     => '#f9f9f9',
		'tabs_title_color'                => '#fff',
		'tabs_title_hover_color'          => '#2d2d2d',
		'tabs_border_color'               => '#828282',
		'tabs_border_hover_color'         => '#f9f9f9',
		'tabs_border_width'               => '0px',
		'has_tabs_border_width'           => 'true',
		'tabs_border_hover_width'         => '1px',
		'has_tabs_border_hover_width'     => 'true',
		'panels_background_color'         => '#f9f9f9',
		'panels_font_color'               => '',
		'panels_border_color'             => '',
		'panels_border_width'             => '2px',
		'has_panels_border_width'         => 'true',
	)
);
$override(
	'accordion',
	array(
		'title_color'          => '#123abc',
		'heading_border_width' => '2px 0 3px 1px',
		'panels_margin_bottom' => '24px',
	),
	array( '--sow-title:#123abc', '--sow-weight:2px 0 3px 1px', '--sow-gap:24px' )
);
$override(
	'tabs',
	array(
		'tabs_border_hover_color' => '#521811',
		'tabs_border_hover_width' => '2px 0 3px 1px',
		'panels_font_color'       => '#213243',
	),
	array( '--sow-edge-hover:#521811', '--sow-weight-hover:2px 0 3px 1px', '--sow-pane-text:#213243' )
);
$assert_values(
	'image',
	array(),
	array(
		'title_alignment'       => 'default',
		'image_alignment'       => 'default',
		'image_max_width'       => '100%',
		'image_height'          => 'auto',
		'image_width'           => '',
		'size_enforce'          => false,
		'responsive_breakpoint' => '780px',
	)
);
$mask = $values(
	'image',
	array(
		'image_shape'  => array(
			'enable'    => true,
			'shape'     => 'hexagon',
			'alignment' => 'left',
			'repeat'    => 'no-repeat',
			'size'      => '64px',
		),
		'size'         => 'custom_size',
		'size_width'   => 275,
		'size_enforce' => true,
	)
);
$expect( $mask['size_enforce'] && strpos( $mask['image_shape'], '/shapes/hexagon.svg' ) !== false, 'Publish image enforcement and the resolved mask URL.' );
$expect( $mask['image_shape_size'] === '64px' && $mask['image_shape_repeat'] === 'no-repeat' && $mask['image_shape_position'] === 'left', 'Publish each mask control independently.' );
$override(
	'image',
	array(
		'image_alignment' => 'right',
		'image_width'     => '50%',
		'image_max_width' => '80%',
	),
	array( 'text-align:right', 'width:50%', 'max-width:80%' )
);
$assert_values(
	'image-grid',
	array(),
	array(
		'padding'              => '5px 5px 5px 5px',
		'alignment_horizontal' => 'center',
		'alignment_vertical'   => 'end',
	)
);
$override(
	'image-grid',
	array(
		'padding'              => '13px',
		'alignment_horizontal' => 'start',
	),
	array( 'justify-content:start', '--sow-padding:13px' )
);
$assert_values(
	'simple-masonry',
	array(
		'preloader' => array( 'enabled' => true ),
		'title'     => array(
			'display' => true,
			'font'    => 'Roboto:700italic',
		),
	),
	array(
		'preloader_enabled' => 'true',
		'preloader_color'   => '#232323',
		'preloader_height'  => '250px',
		'title_font'        => 'Roboto',
		'title_font_weight' => '700',
		'title_font_style'  => 'italic',
		'title_font_size'   => '0.9rem',
		'title_padding'     => '5px 0px 10px 0px',
	)
);
$override(
	'simple-masonry',
	array(
		'preloader_enabled' => 'true',
		'preloader_height'  => '136px',
		'preloader_color'   => '#583151',
		'title_font'        => 'Georgia',
		'title_color'       => '#052b32',
		'title_alignment'   => 'right',
	),
	array( 'sow-masonry-grid-preloader', 'height:136px', 'color:#583151', 'font-family:Georgia', 'color:#052b32', 'text-align:right' ),
	array(
		'title' => array(
			'display'  => true,
			'position' => 'above',
		),
	)
);
$assert_values(
	'image-grid',
	array(
		'display' => array(
			'title_display' => true,
			'title_font'    => 'Roboto:700italic',
		),
	),
	array(
		'title_alignment'   => 'center',
		'title_font'        => 'Roboto',
		'title_font_weight' => '700',
		'title_font_style'  => 'italic',
		'title_font_size'   => '0.9rem',
	)
);
$override(
	'image-grid',
	array(
		'title_font'    => 'Georgia',
		'title_color'   => '#731265',
		'title_padding' => '12px',
	),
	array( 'font-family:Georgia', 'color:#731265', 'padding:12px' ),
	array(
		'display' => array(
			'title_display'  => true,
			'title_position' => 'below',
		),
	)
);

$assert_values(
	'icon',
	array(),
	array(
		'color'     => '',
		'size'      => '',
		'alignment' => 'center',
	)
);
$override(
	'icon',
	array(
		'size'      => '31px',
		'alignment' => 'left',
	),
	array( 'font-size:31px', 'text-align:left' )
);
$assert_values(
	'google-map',
	array( 'settings' => array( 'height' => 420 ) ),
	array(
		'height'                => '420px',
		'responsive_breakpoint' => '780',
	)
);
$assert_values( 'google-map', array( 'settings' => array( 'height' => '45vh' ) ), array( 'height' => '45vh' ) );
$override( 'google-map', array( 'height' => '249px' ), array( 'height:249px' ) );
$assert_values(
	'taxonomy',
	array( 'color' => '#251784' ),
	array(
		'has_color'       => 'true',
		'color'           => '#251784',
		'has_hover_color' => 'false',
		'hover_color'     => '',
	)
);
$assert_values( 'video', array( 'playback' => array( 'hide_controls' => true ) ), array( 'hide_controls' => true ) );
foreach ( array(
	'accordion' => 'heading',
	'tabs'      => 'tabs',
) as $slug => $group ) {
	$widget = Catalog::widget( $slug );
	$widths = array( 'border_width' => '2px 1px 0 4px' );
	$design = array(
		$group   => $widths,
		'panels' => $widths,
	);
	if ( $slug === 'tabs' ) {
		$design['tabs']['border_hover_width'] = '4px 5px 6px 7px';
		$design['tabs_container']             = $widths;
	}
	$clean = $widget->update_without_saving( array( 'design' => $design ) );
	foreach ( $design as $section => $fields ) {
		foreach ( $fields as $name => $width ) {
			$expect( $clean['design'][ $section ][ $name ] === $width, 'Recover the saved widths for ' . $slug . ' ' . $section . ' ' . $name );
		}
	}
}
$assert_values(
	'headline',
	array(
		'headline'     => array(
			'font'        => 'Lato:700italic',
			'font_size'   => '33px',
			'line_height' => '1.2em',
		),
		'sub_headline' => array( 'font' => 'Work Sans:300' ),
		'divider'      => array( 'thickness' => 3 ),
	),
	array(
		'headline_tag'             => 'h2',
		'headline_font'            => 'Lato',
		'headline_font_weight'     => '700',
		'headline_font_style'      => 'italic',
		'headline_font_size'       => '33px',
		'headline_line_height'     => '1.2em',
		'sub_headline_font'        => 'Work Sans',
		'sub_headline_font_weight' => '300',
		'sub_headline_font_style'  => '',
		'divider_width'            => '80%',
		'divider_thickness'        => '3px',
	)
);
$override(
	'headline',
	array(
		'headline_font'         => 'Georgia',
		'headline_font_weight'  => '700',
		'headline_font_style'   => 'italic',
		'headline_color'        => '#375171',
		'divider_thickness'     => '4px',
		'responsive_breakpoint' => '52em',
	),
	array( 'font-family:Georgia, Times, Times New Roman, serif', 'font-weight:700', 'font-style:italic', 'color:#375171', 'border-top-width:4px', 'sow-headline-breakpoint-52em' )
);
$assert_values(
	'features',
	array(
		'fonts'                  => array(
			'title_options' => array(
				'font'          => 'Lato:700italic',
				'margin_bottom' => '14px',
			),
		),
		'icon_size_custom'       => true,
		'icon_spacing'           => '7px',
		'more_text_bottom_align' => true,
	),
	array(
		'title_font'             => 'Lato',
		'title_font_weight'      => '700',
		'title_font_style'       => 'italic',
		'title_margin_bottom'    => '14px',
		'text_font'              => 'default',
		'more_text_font'         => 'default',
		'container_size'         => '84px',
		'use_icon_size'          => 'true',
		'icon_spacing'           => '7px',
		'icon_spacing_custom'    => 'true',
		'spacing_rules'          => '2',
		'more_text_bottom_align' => 'true',
		'feature_spacing_mobile' => '25px',
	)
);
list( $classes, $media ) = SiteOrigin\Widgets\Responsive::preview(
	static function () {
		// Built-in mobile spacing needs child selectors. Caller declarations still
		// use the narrower vocabulary accepted by the general media helper.
		SiteOrigin\Widgets\Responsive::media( '510px', '.external>a{margin:0}' );
		SiteOrigin\Widgets\Responsive::media( '511px', '.external{background:url(test.svg)}' );
		return SiteOrigin\Widgets\Responsive::classes( 'features', array( '_sow_breakpoint' => '635px' ) );
	}
);
$expect( false !== strpos( $classes, 'sow-features-breakpoint-635px' ), 'Custom Features columns use the saved breakpoint class.' );
$expect( ( false !== strpos( $media, '@media(min-width:635px)' ) ) === SiteOrigin\Widgets\Context::legacy(), 'Only Classic preserves the theme padding outside desktop row edges.' );
$expect( ( false !== strpos( $media, '@container sowb-preview (min-width:635px)' ) ) === SiteOrigin\Widgets\Context::legacy(), 'The editor preview uses the same custom minimum width as the public page.' );
$expect( false !== strpos( $media, '@media(max-width:635px)' ) && false !== strpos( $media, '@container sowb-preview (max-width:635px)' ), 'The stylesheet and the narrow preview both receive the custom Features breakpoint.' );
$expect( 2 === substr_count( $media, '.sow-features-responsive{--sow-count:1;' ) && 2 === substr_count( $media, ':first-child>li:first-child' ), 'Custom Features CSS retains both column count and first-item spacing.' );
$expect( false === strpos( $media, '.external' ), 'The public media filter still excludes external child selectors and URLs.' );

$override(
	'features',
	array(
		'title_color'         => '#321456',
		'title_margin_bottom' => '13px',
		'feature_spacing'     => '17px 28px',
		'per_row'             => 2,
	),
	array( 'color:#321456', 'margin-bottom:13px', '--gap-y:17px', '--gap-x:28px', '--cols:2' )
);
$assert_values(
	'author-box',
	array(
		'design' => array(
			'avatar' => array(
				'position'      => 'right',
				'border_radius' => 25,
			),
			'all'    => array( 'spacing' => '9px 13px' ),
			'bio'    => array( 'font' => 'Lato:italic' ),
		),
	),
	array(
		'name_link'                  => true,
		'avatar_border_radius'       => '25px',
		'avatar_border_position'     => 'right',
		'container_border_thickness' => '1px 0 0 0',
		'container_padding'          => '40px 0 0 0',
		'bio_font'                   => 'Lato',
		'bio_font_weight'            => '',
		'bio_font_style'             => 'italic',
		'all_spacing'                => '9px 0 13px',
	)
);
$override(
	'author-box',
	array(
		'name_color'         => '#167345',
		'name_margin_bottom' => '9px',
		'bio_link'           => '#008844',
		'all_spacing'        => '7px 0 14px',
	),
	array( 'color:#167345', 'margin-bottom:9px', '--sow-author-link:#008844', 'margin:7px 0 14px' )
);
$assert_values(
	'recent-posts',
	array(
		'recent_design' => array(
			'list_style' => array(
				'icon'           => 'image',
				'image_fallback' => '/marker.png',
			),
			'title'      => array( 'font' => 'Lato:700' ),
			'date'       => array( 'font' => 'Georgia' ),
		),
	),
	array(
		'date'                            => '',
		'list_style_icon'                 => 'image',
		'list_style_indent'               => '10px',
		'list_style_image'                => 'url( "/marker.png")',
		'title_font'                      => 'Lato',
		'title_font_style'                => '',
		'title_font_weight'               => '700',
		'date_font'                       => 'Georgia, Times, Times New Roman, serif',
		'featured_image'                  => true,
		'featured_image_gutter'           => '12px',
		'featured_image_border_thickness' => '1px',
	)
);
$no_image = $values( 'recent-posts', array( 'recent_settings' => array( 'featured_image' => false ) ) );
$expect( ! isset( $no_image['featured_image'] ) && ! isset( $no_image['featured_image_gutter'] ), 'Disabled thumbnails omit their dimensions.' );
$assert_values(
	'testimonial',
	array(
		'settings' => array(
			'per_line'   => 6,
			'responsive' => array(
				'tablet' => array( 'per_line' => 3 ),
				'mobile' => array(
					'per_line' => 2,
					'width'    => 420,
				),
			),
		),
		'design'   => array(
			'equalize_testimonial_height' => true,
			'colors'                      => array(
				'name_color'     => '#112233',
				'location_color' => '#334455',
			),
		),
	),
	array(
		'image_size'                  => '50px',
		'testimonial_size'            => '16.6667%',
		'testimonial_padding'         => '10px',
		'equalize_testimonial_height' => 'true',
		'text_border_radius'          => '4px',
		'tablet_testimonial_size'     => '33.3333%',
		'tablet_width'                => '800px',
		'mobile_testimonial_size'     => '50%',
		'mobile_width'                => '420px',
		'name_color'                  => '#112233',
		'location_color'              => '#334455',
	)
);
$override(
	'testimonial',
	array(
		'image_size'                  => '65px',
		'name_color'                  => '#551177',
		'testimonial_size'            => '25%',
		'equalize_testimonial_height' => 'true',
	),
	array( '--sow-avatar:65px', 'color:#551177', '--sow-cols:4', 'sow-equal-height' )
);

$reviews                = Catalog::widget( 'testimonial' );
$page                   = array(
	'settings' => array(
		'responsive' => array(
			'tablet' => array( 'width' => 812 ),
			'mobile' => array( 'width' => 462 ),
		),
	),
) + $examples['sow-testimonials'];
list( $output, $media ) = SiteOrigin\Widgets\Responsive::preview(
	static function () use ( $reviews, $page ) {
		return $reviews->html( $page ) . $reviews->html( $page );
	}
);
$expect( strpos( $output, 'sow-reviews-812px-462px' ) !== false, 'The generated class represents both breakpoints.' );
$expect( substr_count( $media, '@media(max-width:812px)' ) === 1 && substr_count( $media, '@container sowb-preview (max-width:462px)' ) === 1, 'The editor receives each native media rule only once.' );
list( $fallback, $empty ) = SiteOrigin\Widgets\Responsive::preview(
	static function () use ( $reviews, $page ) {
		return $reviews->html( $page, array(), true );
	}
);
$expect( $empty === '' && strpos( $fallback, 'sow-reviews-812px' ) === false, 'Portable copies leave the preview media queue empty.' );

$assert_values(
	'contact',
	array(),
	array(
		'container_background'       => '#f2f2f2',
		'label_font_family'          => 'default',
		'label_position'             => 'default',
		'field_margin'               => '0px 0px 15px 0px',
		'field_border'               => '1px #c0c0c0 solid',
		'field_border_radius'        => '0px',
		'description_font_style'     => 'italic',
		'error_text'                 => '#ec666a',
		'submit_border_radius'       => '3px',
		'submit_background_gradient' => '10%',
		'submit_inset_highlight'     => '50%',
		'outline_color'              => 'default',
		'success_font_family'        => '',
		'success_font_style'         => '',
		'success_font_weight'        => '',
	)
);
$contact_design = array(
	'container' => array( 'text_color' => '#124367' ),
	'labels'    => array(
		'position' => 'left',
		'font'     => 'Lato:700italic',
	),
	'fields'    => array(
		'font'            => 'Work Sans:300',
		'height'          => 24,
		'height_textarea' => 123,
		'border_radius'   => 6,
		'border_width'    => '2px',
		'border_color'    => 'rgba(32, 43, 99, 0.4)',
		'border_style'    => 'dashed',
	),
	'submit'    => array(
		'background_gradient' => 0,
		'inset_highlight'     => 0,
		'border_width'        => 0,
	),
	'success'   => array( 'font' => 'Lato:italic' ),
);
$assert_values(
	'contact',
	array( 'design' => $contact_design ),
	array(
		'container_text_color'       => '#124367',
		'label_position'             => 'left',
		'label_font_family'          => 'Lato',
		'label_font_weight'          => '700',
		'label_font_style'           => 'italic',
		'field_font_family'          => 'Work Sans',
		'field_font_weight'          => '300',
		'field_font_style'           => '',
		'field_height'               => 24,
		'field_height_textarea'      => 123,
		'field_border_radius'        => '6px',
		'field_border'               => '2px rgba(32, 43, 99, 0.4) dashed',
		'submit_background_gradient' => '0%',
		'submit_inset_highlight'     => '0%',
		'submit_border_width'        => 0,
		'success_font_family'        => 'Lato',
		'success_font_style'         => 'italic',
	)
);
$contact = Catalog::widget( 'contact' );
foreach ( array( 'border_width', 'border_color', 'border_style' ) as $part ) {
	$design                    = $contact_design;
	$design['fields'][ $part ] = '';
	$variables                 = $values( 'contact', array( 'design' => $design ) );
	$expect( ! isset( $variables['field_border'] ), 'The field shorthand requires a complete border including ' . $part );
}
$malformed = $contact->get_less_variables(
	array(
		'design' => array(
			'submit' => 'default',
			'labels' => array( 'font' => array() ),
		),
	)
);
$expect( $malformed['label_font_family'] === '' && $malformed['submit_background_gradient'] === '0%', 'Incomplete design sections and font values yield no declarations.' );
$override(
	'contact',
	array(
		'container_text_color'          => '#123456',
		'label_position'                => 'right',
		'label_font_family'             => 'Work Sans',
		'label_font_weight'             => '700',
		'label_font_style'              => 'italic',
		'field_margin'                  => '6px 7px 8px 9px',
		'field_border'                  => '4px rgba(32, 43, 99, 0.4) dotted',
		'field_font_color'              => '#471234',
		'description_font_size'         => '1.2em',
		'submit_background_color'       => '#116699',
		'submit_background_color_hover' => '#28aa7b',
		'submit_inset_highlight'        => '60%',
		'submit_background_gradient'    => '12%',
		'outline_width'                 => '3px',
	),
	array(
		'color:#123456',
		'sow-labels-right',
		'font-family:Work Sans',
		'font-weight:700',
		'font-style:italic',
		'margin:6px 7px 8px 9px',
		'border-width:4px',
		'border-style:dotted',
		'border-color:rgba(32, 43, 99, 0.4)',
		'color:#471234',
		'font-size:1.2em',
		'--sow-submit-shade:linear-gradient(#178bd0,#0b4162)',
		'--sow-submit-hover-shade:linear-gradient(#3ed29c,#1c7857)',
		'--sow-submit-inset:0.6',
		'--sow-focus-width:3px',
	),
	array(
		'fields' => array(
			array(
				'type'        => 'text',
				'label'       => 'Trip',
				'description' => 'Coastal route.',
			),
		),
	)
);
$expect( SiteOrigin\Widgets\ContactStyle::gradient( '#eee', 10 ) === 'linear-gradient(#ffffff,#d5d5d5)', 'Short hex colors preserve the original grayscale midpoint.' );
$expect( SiteOrigin\Widgets\ContactStyle::gradient( '#11669940', 12 ) === 'linear-gradient(#178bd040,#0b416240)', 'Alpha remains constant while adjusting lightness.' );
$expect( SiteOrigin\Widgets\ContactStyle::gradient( '#123456', 0 ) === '', 'Flat colors do not emit a gradient.' );
$expect( SiteOrigin\Widgets\ContactStyle::gradient( '#fff', 100 ) === 'linear-gradient(#ffffff,#000000)', 'White and black endpoints have no chroma.' );

$assert_values(
	'slider',
	array(),
	array(
		'nav_color_hex'           => '#FFFFFF',
		'nav_size'                => '25',
		'nav_align'               => 'right',
		'slide_height'            => false,
		'slide_height_responsive' => false,
		'responsive_breakpoint'   => '780px',
	)
);
$assert_values(
	'hero',
	array(
		'layout' => array(
			'desktop'          => array(
				'height'            => 420,
				'padding'           => 31,
				'padding_extra_top' => 18,
				'padding_sides'     => 32,
				'width'             => 1024,
			),
			'mobile'           => array(
				'height_responsive' => 260,
				'padding_sides'     => 22,
			),
			'vertically_align' => true,
		),
		'design' => array(
			'heading_font' => 'Lato:700italic',
			'text_font'    => 'Work Sans:300',
			'heading_size' => 44,
		),
	),
	array(
		'slide_height'                   => '420px',
		'slide_padding'                  => '31px',
		'slide_padding_extra_top'        => '18px',
		'slide_padding_sides'            => '32px',
		'slide_width'                    => '1024px',
		'slide_height_responsive'        => '260px',
		'slide_padding_sides_responsive' => '22px',
		'heading_font'                   => 'Lato',
		'heading_font_weight'            => '700',
		'heading_font_style'             => 'italic',
		'heading_size'                   => '44px',
		'text_font'                      => 'Work Sans',
		'text_font_weight'               => '300',
		'text_font_style'                => '',
		'vertically_align'               => 'true',
	)
);
$assert_values(
	'layout-slider',
	array(
		'layout' => array(
			'desktop' => array( 'height' => '0%' ),
			'mobile'  => array(
				'height_responsive' => '0px',
				'padding'           => '0px',
				'padding_extra_top' => '1.5rem',
			),
		),
	),
	array(
		'slide_height'                 => '',
		'slide_height_responsive'      => '',
		'slide_padding_responsive'     => '0px',
		'slide_padding_top_responsive' => '1.5rem',
	)
);
$override(
	'slider',
	array(
		'slide_height'            => '44vh',
		'slide_height_responsive' => '230px',
		'nav_align'               => 'left',
		'nav_size'                => 28,
		'nav_color_hex'           => '#268d78',
	),
	array( '--sow-height:44vh', '--sow-small-height:230px', 'data-nav-align="left"', '--sow-nav-size:28px', '--sow-nav:#268d78' )
);
$override(
	'hero',
	array(
		'heading_font'          => 'Lato',
		'heading_font_weight'   => '700',
		'heading_font_style'    => 'italic',
		'text_font'             => 'Work Sans',
		'text_font_weight'      => '300',
		'text_color'            => '#116899',
		'vertically_align'      => 'true',
		'responsive_breakpoint' => '42em',
	),
	array(
		'--sow-heading-font:Lato',
		'--sow-heading-weight:700',
		'--sow-heading-style:italic',
		'--sow-text-font:Work Sans',
		'--sow-text-weight:300',
		'--sow-text:#116899',
		'data-align-center="1"',
		'data-breakpoint="42em"',
		'sow-slide-breakpoint-42em',
	)
);
$override(
	'layout-slider',
	array(
		'slide_width'                  => '75%',
		'slide_padding'                => '2rem',
		'slide_padding_extra_top'      => '0.25em',
		'slide_padding_sides'          => '3vw',
		'slide_padding_responsive'     => '0px',
		'slide_padding_top_responsive' => '9px',
		'heading_color'                => '#116899',
		'text_size'                    => '16px',
		'vertically_align'             => 'false',
	),
	array(
		'--sow-width:75%',
		'--sow-pad:2rem',
		'--sow-pad-top:0.25em',
		'--sow-inset:3vw',
		'--sow-small-pad:0px',
		'--sow-small-pad-top:9px',
		'--sow-heading:#116899',
		'--sow-text-size:16px',
		'data-align-center="0"',
	),
	array( 'layout' => array( 'vertically_align' => true ) )
);
$layout_widget = Catalog::widget( 'layout-slider' );
$expect( ! empty( $layout_widget->get_widget_form()['design']['hidden'] ), 'Layout Slider keeps legacy type controls hidden by default.' );
add_filter( 'sow_layout_slider_show_heading_fields', '__return_true' );
try {
	$expect( empty( $layout_widget->get_widget_form()['design']['hidden'] ), 'Themes can show the historical Layout Slider design fields.' );
} finally {
	remove_filter( 'sow_layout_slider_show_heading_fields', '__return_true' );
}
foreach ( array( 'hero', 'layout-slider' ) as $slug ) {
	$widget   = Catalog::widget( $slug );
	$legacy   = array(
		'design' => array(
			'height'                 => '344px',
			'height_responsive'      => 210,
			'height_responsive_unit' => 'px',
			'padding'                => '14px',
			'extra_top_padding'      => 2.5,
			'extra_top_padding_unit' => 'rem',
			'padding_sides'          => '0',
			'width'                  => 85,
			'width_unit'             => 'vw',
			'vertically_align'       => true,
		),
	);
	$prepared = $widget->modify_instance( $legacy );
	$expect( $widget->modify_instance( $prepared ) === $prepared, $slug . ' spacing migrates once.' );
	$saved = $widget->update( $legacy, $legacy );
	$expect( $saved['layout']['desktop']['width'] === '85vw' && $saved['layout']['desktop']['height'] === '344px', $slug . ' retains separate desktop units.' );
	$expect( $saved['layout']['desktop']['padding_extra_top'] === '2.5rem' && $saved['layout']['desktop']['padding_sides'] === '0', $slug . ' preserves extra top spacing and no side spacing.' );
	$expect( $saved['layout']['mobile']['height_responsive'] === '210px' && $saved['layout']['vertically_align'], $slug . ' migrates phone height and alignment.' );
	$saved['layout']['desktop']['height']           = '';
	$saved['layout']['mobile']['height_responsive'] = '';
	$reopened                                       = $widget->update( $saved, $saved );
	$expect( $reopened['layout']['desktop']['height'] === '' && $reopened['layout']['mobile']['height_responsive'] === '', $slug . ' never revives a cleared height from old design keys.' );
}

// Post Carousel's public font stem differs from Anything Carousel's.
$carousel_title    = array(
	'font'  => 'Lato:700italic',
	'color' => '#235578',
	'tag'   => 'h6',
	'size'  => 23,
);
$carousel_settings = array(
	'carousel_settings' => array( 'arrows' => false ),
	'responsive'        => array(
		'desktop' => array( 'navigation' => false ),
		'tablet'  => array(
			'portrait' => array(
				'breakpoint'      => 690,
				'navigation_dots' => false,
			),
		),
		'mobile'  => array(
			'breakpoint' => 413,
			'navigation' => true,
		),
	),
);
$carousel_vars     = array(
	'item_title_tag'                  => 'h6',
	'item_title_color'                => '#235578',
	'item_title_font_size'            => 23,
	'navigation_arrows'               => false,
	'navigation_desktop'              => false,
	'navigation_dots_tablet_portrait' => false,
	'breakpoint_tablet_portrait'      => SiteOrigin\Widgets\Context::legacy() ? '1025px' : '690px',
	'breakpoint_mobile'               => SiteOrigin\Widgets\Context::legacy() ? '480px' : '413px',
	'navigation_mobile'               => true,
);
$assert_values(
	'anything-carousel',
	$carousel_settings + array(
		'design' => array(
			'item_title' => $carousel_title + array( 'bottom_margin' => 0 ),
			'item'       => array(
				'font'   => 'Georgia',
				'size'   => '1em',
				'margin' => '8px 0 10px 4px',
			),
		),
	),
	$carousel_vars + array(
		'item_title_font'        => 'Lato',
		'item_title_font_weight' => '700',
		'item_title_font_style'  => 'italic',
		'bottom_margin'          => 0,
		'item_font'              => 'Georgia, Times, Times New Roman, serif',
		'item_size'              => '1em',
		'item_margin'            => '8px 0 10px 4px',
	)
);
$assert_values(
	'post-carousel',
	$carousel_settings + array( 'design' => array( 'item_title' => $carousel_title ) ),
	$carousel_vars + array(
		'title_font'             => 'Lato',
		'title_font_style'       => 'italic',
		'title_font_weight'      => '700',
		'thumbnail_width'        => '244.8px',
		'thumbnail_height'       => '163.8px',
		'thumbnail_hover_width'  => '272px',
		'thumbnail_hover_height' => '182px',
	)
);
$override(
	'anything-carousel',
	array(
		'item_title_tag'               => 'h5',
		'item_title_font'              => 'Georgia',
		'item_title_font_size'         => '29px',
		'item_title_font_weight'       => '600',
		'item_title_font_style'        => 'italic',
		'item_title_color'             => '#13579b',
		'bottom_margin'                => '1.25rem',
		'item_size'                    => '18px',
		'item_color'                   => '#164630',
		'item_margin'                  => '3px 0 6px 10px',
		'navigation_arrow_margin'      => '11px',
		'navigation_arrow_color'       => '#335566',
		'navigation_arrow_color_hover' => '#467812',
		'navigation_dots_color'        => '#aacc11',
		'navigation_dots_color_hover'  => '#8899bb',
		'navigation_mobile'            => 'false',
		'breakpoint_mobile'            => '414px',
	),
	array(
		'<h5 class="sow-carousel-item-title"',
		'font-family:Georgia, Times, Times New Roman, serif',
		'font-size:29px',
		'font-weight:600',
		'font-style:italic',
		'color:#13579b',
		'margin-block-end:1.25rem',
		'font-size:18px',
		'color:#164630',
		'--sow-item-margin:3px 0 6px 10px',
		'--sow-arrow-margin:11px',
		'--sow-nav:#335566',
		'--sow-nav-hover:#467812',
		'--sow-dot:#aacc11',
		'--sow-active-dot:#8899bb',
		'&quot;navigation&quot;:false',
		'&quot;breakpoint&quot;:414',
	)
);
$below = Catalog::widget( 'anything-carousel' )->get_template_variables(
	array( 'design' => array( 'navigation' => array( 'arrows_location' => 'bottom_right' ) ) ),
	array()
)['settings'];
$expect( 'container' === $below['navigation'] && in_array( 'sow-anything-carousel-nav-bottom-right', $below['container_classes'], true ), 'The bottom-right layout exposes an independent navigation container.' );
$expect( true === json_decode( $below['attributes']['carousel_settings'], true )['appendDots'], 'Bottom navigation allows dots and arrows to share their container.' );
$article = wp_insert_post(
	array(
		'post_title'  => 'Carousel title',
		'post_status' => 'publish',
		'post_type'   => 'post',
	)
);
try {
	$override(
		'post-carousel',
		array(
			'item_title_tag'                  => 'h5',
			'item_title_color'                => '#337721',
			'title_font'                      => 'Arial',
			'title_font_style'                => 'italic',
			'thumbnail_width'                 => '216px',
			'thumbnail_height'                => '135px',
			'thumbnail_hover_width'           => '270px',
			'thumbnail_hover_height'          => '162px',
			'thumbnail_overlay_hover_color'   => '#335599',
			'thumbnail_overlay_hover_opacity' => 0.25,
			'navigation_color'                => '#112233',
			'navigation_background'           => '#224466',
			'navigation_color_hover'          => '#567812',
			'navigation_hover_background'     => '#7a12ab',
		),
		array(
			'<h5 class="sow-carousel-item-title"',
			'font-family:Arial, Helvetica Neue, Helvetica, sans-serif',
			'font-style:italic',
			'color:#337721',
			'--sow-thumbnail-width:216px',
			'--sow-thumbnail-ratio:216/135',
			'--sow-thumbnail-zoom-x:1.25',
			'--sow-thumbnail-zoom-y:1.2',
			'--sow-thumbnail-color:#335599',
			'--sow-thumbnail-opacity:0.25',
			'--sow-nav:#112233',
			'--sow-nav-bg:#224466',
			'--sow-nav-hover:#567812',
			'--sow-nav-hover-bg:#7a12ab',
		),
		array( 'posts' => array( 'post__in' => array( $article ) ) )
	);
} finally {
	wp_delete_post( $article, true );
}

WP_CLI::success( $checks . ' public style values and filter checks.' );
