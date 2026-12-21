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
		$html = $widget->html( $basics );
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
WP_CLI::success( $checks . ' public style values and filter checks.' );
