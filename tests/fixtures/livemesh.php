<?php
/**
 * Real public Livemesh forms. Keep data usable on either Widgets Bundle release.
 * Usage in the browser matrix requires its auto-activate setting.
 */
defined( 'ABSPATH' ) || exit;
return array(
	array(
		'LSOW_Heading_Widget',
		array(
			'heading'      => 'Under the canopy',
			'style'        => 'style1',
			'settings'     => array( 'animation' => 'none' ),
			'heading_font' => 'Georgia',
			'align'        => 'left',
			'subtitle'     => 'Gardening by the sea',
			'short_text'   => 'A planting guide.',
		),
	),
	array(
		'LSOW_Hero_Image_Widget',
		array(
			'header_type'     => 'standard',
			'standard_header' => array(
				'heading'      => 'Coastal paths',
				'heading_font' => 'Arial',
				'subheading'   => 'The sheltered woodland route.',
				'button_text'  => 'Open trail guide',
				'button_url'   => home_url( '/trails/' ),
			),
			'background'      => array(
				'bg_type' => 'cover',
				'overlay' => array(
					'overlay_color'   => '#815336',
					'overlay_opacity' => 42,
				),
			),
			'settings'        => array(
				'top_padding'    => 94,
				'bottom_padding' => 106,
				'responsive'     => array(
					'tablet' => array(
						'width'          => 850,
						'top_padding'    => 58,
						'bottom_padding' => 67,
					),
					'mobile' => array(
						'width'          => 450,
						'top_padding'    => 33,
						'bottom_padding' => 39,
					),
				),
			),
		),
	),
	array(
		'LSOW_Icon_List_Widget',
		array(
			'icon_type' => 'icon',
			'icon_list' => array(
				array(
					'title' => 'Volunteer',
					'icon'  => 'fontawesome-sow-fas-seedling',
					'href'  => home_url( '/volunteer/' ),
				),
				array(
					'title' => 'Calendar',
					'icon'  => 'ionicons-calendar',
					'href'  => home_url( '/calendar/' ),
				),
			),
			'settings'  => array(
				'icon_size'   => 29,
				'icon_color'  => '#724319',
				'hover_color' => '#365324',
				'target'      => false,
				'align'       => 'center',
			),
		),
	),
	array(
		'LSOW_Services_Widget',
		array(
			'style'     => 'style1',
			'icon_type' => 'icon',
			'services'  => array(
				array(
					'title'   => 'Trees',
					'icon'    => 'fontawesome-sow-fas-tree',
					'excerpt' => 'Spruce and pine.',
				),
				array(
					'title'   => 'Hiking',
					'icon'    => 'ionicons-compass',
					'excerpt' => 'Finding the way.',
				),
			),
			'settings'  => array(
				'icon_size'   => 39,
				'icon_color'  => '#632549',
				'hover_color' => '#293946',
				'per_line'    => 2,
			),
		),
	),
	array(
		'LSOW_Tabs_Widget',
		array(
			'style'        => 'style1',
			'color'        => '#864725',
			'mobile_width' => 680,
			'tabs'         => array(
				array(
					'title'       => 'Spring',
					'tab_id'      => 'coastal-spring',
					'tab_content' => '<p>Perennials return.</p>',
				),
				array(
					'title'       => 'Summer',
					'tab_id'      => 'coastal-summer',
					'tab_content' => '<p>Fields in bloom.</p>',
				),
			),
		),
	),
);
