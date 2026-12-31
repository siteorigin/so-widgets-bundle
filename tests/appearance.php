<?php
/** Paired Classic and Modern checks use identical, unsaved widget settings. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return ( static function ( int $media, array $articles ) {
	$page  = '';
	$add   = static function ( string $slug, string $name, array $values ) use ( &$page ) {
		$class = get_class( Catalog::widget( $slug ) );
		$attrs = array(
			'widgetClass' => $class,
			'widgetData'  => $values,
			'anchor'      => 'appearance-' . $name,
		);
		$page .= get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' ) . "\n\n";
	};
	$topic = array(
		'taxonomy'    => 'category',
		'label'       => 'Destinations',
		'color'       => '#346529',
		'hover_color' => '#9e4022',
		'new_window'  => true,
	);
	foreach ( array( 'link', 'button', 'text' ) as $format ) {
		$add( 'taxonomy', 'terms-' . $format, array( 'display_format' => $format ) + $topic );
	}
	$add( 'taxonomy', 'terms-plain', array( 'taxonomy' => 'category' ) );
	$review  = array(
		'name'       => 'Kei Ridge',
		'location'   => 'West Peak',
		'text'       => 'An easy walk.',
		'image'      => $media,
		'url'        => '/guide/',
		'link_image' => true,
		'link_name'  => true,
		'new_window' => true,
	);
	$stories = array(
		'testimonials' => array(
			$review,
			array(
				'name' => 'Estuary Bay',
				'text' => str_repeat( 'More walking time. ', 12 ),
			) + $review,
		),
	);
	$add( 'testimonial', 'reviews-sparse', $stories );
	$stories['settings'] = array(
		'per_line'   => 2,
		'responsive' => array(
			'tablet' => array(
				'width'      => 890,
				'per_line'   => 2,
				'image_size' => 42,
			),
			'mobile' => array(
				'width'      => 510,
				'per_line'   => 1,
				'image_size' => 32,
			),
		),
	);
	$stories['design']   = array(
		'image'                       => array(
			'image_shape' => 'round',
			'image_size'  => 62,
		),
		'layout'                      => 'side',
		'user_position'               => 'left',
		'equalize_testimonial_height' => true,
		'padding'                     => 16,
		'border_radius'               => 7,
		'colors'                      => array(
			'text_background' => '#edf8fd',
			'text_color'      => '#123474',
			'name_color'      => '#317533',
			'location_color'  => '#9a3341',
		),
	);
	$add( 'testimonial', 'reviews', $stories );
	$stories['design']['equalize_testimonial_height'] = false;
	$stories['design']['layout']                      = 'text_above';
	$stories['design']['user_position']               = 'right';
	$stories['design']['image']['image_shape']        = 'square';
	$stories['testimonials'][0]['text']               = '<p>At sunrise</p><p>Go slowly.</p>';
	$add( 'testimonial', 'reviews-above', $stories );
	// A panoramic WordPress image catches stretching and overflow that a
	// square Media Library thumbnail cannot reveal.
	$selected                         = $stories;
	$selected['testimonials']         = array(
		array(
			'name'           => 'Trails',
			'text'           => '<p>Along the beach.</p><ul><li>Flat sand.</li></ul><div style="text-align:center"><p>Inland.</p></div><p class="has-text-align-right">Return.</p>',
			'image'          => 0,
			'image_fallback' => admin_url( 'images/wordpress-logo.png' ),
		) + $review,
	);
	$selected['settings']['per_line'] = 1;
	$selected['settings']['responsive']['tablet']['per_line'] = 1;
	$selected['design']['equalize_testimonial_height']        = true;
	foreach ( array(
		'text_above' => 'left',
		'text_below' => 'center',
		'side'       => 'right',
	) as $flow => $alignment ) {
		$selected['design']['text_alignment'] = $alignment;
		$selected['design']['user_position']  = 'right' === $alignment ? 'left' : 'right';
		$selected['design']['layout']         = $flow;
		$add( 'testimonial', 'align-' . $alignment, $selected );
	}
	$plan     = array(
		'title'    => 'Bronze',
		'subtitle' => 'Hillside access',
		'price'    => '0',
		'per'      => 'a month',
		'features' => array(
			array(
				'text'     => '<strong>Plan</strong>',
				'hover'    => 'Choose a route.',
				'icon_new' => 'ionicons-plus',
			),
			array( 'text' => 'Day walk' ),
		),
		'button'   => 'Choose',
		'url'      => '/details/',
	);
	$featured = array(
		'title'      => 'Gold',
		'price'      => '$30',
		'sale_price' => '$25',
		'featured'   => true,
		'image'      => $media,
		'image_alt'  => 'Walking in the hills',
		'features'   => array(
			array( 'text' => 'Guide' ),
			array( 'text' => 'Lakeside route' ),
			array( 'text' => 'Lunch' ),
		),
	) + $plan;
	$plans    = array(
		'columns'              => array( $plan, $featured ),
		'button_new_window'    => true,
		'equalize_row_heights' => true,
	);
	$add( 'price-table', 'prices', $plans );
	$plans['design'] = array(
		'header'  => array(
			'background_color'          => '#2d3247',
			'featured_color'            => '#fcdda7',
			'featured_background_color' => '#553b14',
		),
		'feature' => array( 'color' => '#1c4d7b' ),
		'button'  => array(
			'background_color'          => '#078253',
			'container_color'           => '#cddbef',
			'featured_background_color' => '#fcda87',
		),
		'fonts'   => array(
			'title'          => array( 'size' => '1.3em' ),
			'features'       => array( 'size' => '1.1em' ),
			'original_price' => array( 'size' => '16px' ),
			'sale_price'     => array( 'size' => '23px' ),
		),
	);
	$add( 'price-table', 'prices-custom', $plans );
	$plans['design']['header'] = array(
		'color'                     => '#203050',
		'background_color'          => '#fff9eb',
		'featured_color'            => '#fff',
		'featured_background_color' => '#173252',
	);
	$plans['design']['button'] = array(
		'background_color'          => '#234745',
		'featured_background_color' => '#fcffef',
	);
	$add( 'price-table', 'prices-mixed', $plans );
	$contact = array(
		'settings' => array( 'to' => 'test@example.test' ),
		'fields'   => array(
			array(
				'type'        => 'text',
				'label'       => 'Route',
				'description' => 'Give a route name.',
			),
			array(
				'type'    => 'checkboxes',
				'label'   => 'Transport',
				'options' => array( array( 'value' => 'Ferry' ) ),
			),
		),
	);
	$add( 'contact', 'contact-sparse', $contact );
	$contact['settings']['submit_text'] = 'Request details';
	$contact['design']                  = array(
		'container'    => array( 'background' => '#f6f2d0' ),
		'labels'       => array(
			'position' => 'left',
			'size'     => '17px',
			'color'    => '#654321',
			'width'    => '24%',
		),
		'fields'       => array(
			'multi_margin'  => '8px 3px 16px 4px',
			'padding'       => '6px 9px',
			'max_width'     => '340px',
			'border_color'  => '#51b229',
			'border_width'  => '2px',
			'border_style'  => 'dashed',
			'border_radius' => 4,
		),
		'descriptions' => array(
			'size'       => '12px',
			'color'      => '#bb3333',
			'top_margin' => '7px',
		),
		'submit'       => array(
			'styled'    => true,
			'padding'   => '8px',
			'align'     => 'right',
			'font_size' => '18px',
		),
	);
	$add( 'contact', 'contact-side', $contact );
	$contact['design']['labels']['position'] = 'below';
	$contact['design']['submit']['styled']   = false;
	$add( 'contact', 'contact-below', $contact );
	$contact['design']['labels']['position'] = 'inside';
	$contact['design']['submit']             = array(
		'styled'              => true,
		'background_gradient' => '',
	);
	$add( 'contact', 'contact-inside', $contact );
	$button = array(
		'text' => 'Walk the trail',
		'url'  => '/walk/',
	);
	$add( 'button', 'sparse', $button );
	foreach ( array(
		'empty' => '',
		'zero'  => '0',
		'space' => ' ',
	) as $kind => $label ) {
		$add(
			'button',
			'button-' . $kind,
			array(
				'text'   => $label,
				'design' => array(
					'theme'   => 'flat',
					'padding' => '13px',
				),
			)
		);
	}
	$add(
		'cta',
		'cta-empty-label',
		array(
			'title'  => 'Meet the guide',
			'button' => array(
				'text' => '',
				'url'  => '',
			),
		)
	);
	$designs = array(
		'flat'  => array(
			'theme'          => 'flat',
			'hover'          => true,
			'align'          => 'center',
			'font_size'      => '1em',
			'font_size_unit' => 'px',
			'padding'        => '1em',
		),
		'light' => array(
			'theme'        => 'atom',
			'align'        => 'right',
			'mobile_align' => 'center',
			'button_color' => '#184962',
			'text_color'   => '#f0f3e6',
			'padding'      => '12px',
			'font_size'    => '19px',
			'rounding'     => '6px 4px 2px 0px',
			'hover'        => true,
		),
		'wire'  => array(
			'theme'                  => 'wire',
			'align'                  => 'justify',
			'mobile_align'           => 'right',
			'button_color'           => '#184962',
			'hover_background_color' => '#e9eef3',
			'hover_text_color'       => '#345677',
			'hover'                  => true,
		),
	);
	foreach ( $designs as $key => $design ) {
		$add( 'button', $key, $button + array( 'design' => $design ) );
	}
	$grid = array();
	foreach ( array(
		array( 'default', 'default' ),
		array( 'left', 'center' ),
		array( 'right', 'justify' ),
		array( 'justify', 'center' ),
	) as list( $wide, $phone ) ) {
		$grid[] = array(
			'widget' => array(
				'text'   => 'Visit',
				'url'    => '/park/',
				'design' => array(
					'align'        => $wide,
					'mobile_align' => $phone,
					'width'        => '118px',
				),
			),
		);
	}
	$add(
		'button-grid',
		'signs',
		array(
			'layout'  => array(
				'desktop' => array(
					'columns'   => 2,
					'alignment' => 'right',
					'gap'       => '0',
				),
				'mobile'  => array(
					'columns'   => 1,
					'alignment' => 'left',
					'gap'       => '0px',
				),
			),
			'buttons' => $grid,
		)
	);
	$add(
		'button',
		'camera',
		array(
			'url'         => '/photographs/',
			'design'      => array(
				'theme'     => 'flat',
				'icon_size' => '2em',
				'font_size' => '18px',
				'padding'   => '1em',
			),
			'button_icon' => array(
				'icon_selected'  => 'fontawesome-sow-fas-camera',
				'icon_placement' => 'left',
			),
		)
	);

	$paragraphs = array( 'text' => "Walk south.\n\nLook left." );
	$add( 'editor', 'words', $paragraphs );
	$add( 'editor', 'paragraphs', array( 'autop' => true ) + $paragraphs );
	$add( 'editor', 'plain', array( 'autop' => false ) + $paragraphs );
	$headline = array(
		'headline'     => array( 'text' => 'Walk by the sea' ),
		'sub_headline' => array( 'text' => 'Look out for dolphins' ),
	);
	$add( 'headline', 'untagged', $headline );
	$add(
		'headline',
		'figures',
		array(
			'headline'     => array(
				'tag'         => 'h3',
				'text'        => '2,785',
				'align'       => 'center',
				'font_size'   => '4em',
				'line_height' => '1.4em',
			),
			'sub_headline' => array(
				'tag'             => 'p',
				'text'            => str_repeat( 'PlacesVisited', 4 ),
				'destination_url' => '/trails/',
			),
			'divider'      => array( 'style' => 'none' ),
		)
	);
	$headline['headline']     += array(
		'tag'       => 'h2',
		'font_size' => '25px',
	);
	$headline['sub_headline'] += array(
		'tag'       => 'p',
		'font_size' => '15px',
	);
	$add(
		'headline',
		'divider',
		array(
			'order'   => array( 'sub_headline', 'headline', 'divider' ),
			'divider' => array(
				'style'        => 'dashed',
				'thickness'    => 3,
				'width'        => '60%',
				'margin'       => '11px',
				'align'        => 'left',
				'mobile_align' => 'right',
			),
		) + $headline
	);
	$add( 'headline', 'hidden', array( 'divider' => array( 'style' => 'none' ) ) + $headline );
	$attachment = array(
		'image' => $media,
		'alt'   => 'The route marker',
		'bound' => true,
	);
	$add( 'image', 'legacy-pair', array( 'size' => array( 640, 420 ) ) + $attachment );
	$add(
		'image',
		'photo',
		array(
			'size'           => 'custom_size',
			'size_width'     => 64,
			'size_height'    => 48,
			'size_enforce'   => true,
			'align'          => 'right',
			'url'            => '/photographs/',
			'title'          => 'The coast at sunset',
			'title_position' => 'below',
			'link_title'     => true,
			'new_window'     => true,
		) + $attachment
	);
	$add(
		'image',
		'width-only',
		array(
			'size'         => 'custom_size',
			'size_width'   => 34,
			'size_height'  => '',
			'size_enforce' => true,
		) + $attachment
	);
	$grid = array(
		'images'  => array(
			array(
				'title' => 'Walk',
				'url'   => '/walk/',
			) + $attachment,
		),
		'display' => array(
			'attachment_size' => 'full',
			'max_width'       => 48,
			'padding'         => '4px 8px 12px 16px',
			'title_display'   => true,
			'title_position'  => 'below',
			'title_font_size' => '16px',
			'title_padding'   => '3px 0 5px 0',
		),
	);
	$add( 'image-grid', 'grid', $grid );
	$grid['display'] = array(
		'attachment_size' => 'full',
		'max_height'      => 36,
		'padding'         => '6px',
	);
	$add( 'image-grid', 'capped', $grid );
	$masonry = array(
		'items'     => array(
			array(
				'image'       => $media,
				'title'       => 'Estuary',
				'url'         => '/estuary/',
				'column_span' => 2,
				'row_span'    => 2,
			),
			array(
				'image' => $media,
				'title' => 'Trees',
			),
			array(
				'image' => $media,
				'title' => 'Dunes',
			),
		),
		'title'     => array(
			'display'   => true,
			'position'  => 'above',
			'font_size' => '16px',
			'padding'   => '4px 2px',
		),
		'preloader' => array(
			'enabled' => true,
			'height'  => '105px',
			'color'   => '#894329',
		),
		'layout'    => array(
			'origin_left' => 'false',
			'desktop'     => array(
				'columns' => 3,
				'gutter'  => 11,
			),
			'tablet'      => array(
				'break_point' => 824,
				'columns'     => 2,
				'row_height'  => 92,
				'gutter'      => 7,
			),
			'mobile'      => array(
				'break_point' => 540,
				'columns'     => 1,
				'row_height'  => 80,
				'gutter'      => 5,
			),
		),
	);
	$add( 'simple-masonry', 'masonry', $masonry );
	$add( 'simple-masonry', 'masonry-sparse', array( 'items' => array_fill( 0, 6, array( 'image' => $media ) ) ) );
	$cta = array(
		'title'     => 'Harbour',
		'sub_title' => 'Choose a route.',
		'button'    => array(
			'text' => 'Plan',
			'url'  => '/trip/',
		),
	);
	$add(
		'cta',
		'call',
		$cta + array(
			'design' => array(
				'layout' => array(
					'desktop' => 'left',
					'mobile'  => 'below',
				),
				'colors' => array(
					'background_color' => '#f3eebb',
					'border_color'     => '#be8212',
				),
				'fonts'  => array(
					'title_font_size'    => '25px',
					'subtitle_font_size' => '15px',
				),
			),
		)
	);
	$add( 'cta', 'plain-call', $cta );
	$add(
		'anything-carousel',
		'pages',
		array(
			'items'             => array_map(
				static function ( $number ) {
					return array( 'content_text' => 'Waypoint ' . $number );
				},
				range( 1, 5 )
			),
			'carousel_settings' => array(
				'autoplay'        => 'off',
				'arrows'          => true,
				'dots'            => true,
				'loop'            => false,
				'animation_speed' => 0,
			),
			'responsive'        => array(
				'desktop' => array(
					'slides_to_show'   => 2,
					'slides_to_scroll' => 2,
				),
				'mobile'  => array(
					'slides_to_show'   => 1,
					'slides_to_scroll' => 1,
				),
			),
		)
	);
	$add(
		'anything-carousel',
		'sequence',
		array(
			'items'             => array_map(
				static function ( $number ) {
					return array(
						'title'        => 'Beach ' . $number,
						'content_text' => '<p>Short trail ' . $number . '</p>' . ( $number === 3 ? '<p>A longer route with an extra turn</p>' : '' ),
					);
				},
				range( 1, 5 )
			),
			'carousel_settings' => array(
				'autoplay'        => 'off',
				'arrows'          => true,
				'dots'            => true,
				'loop'            => true,
				'adaptive_height' => true,
				'animation_speed' => 0,
			),
			'design'            => array(
				'item_title' => array(
					'tag'           => 'h5',
					'size'          => '19px',
					'bottom_margin' => '11px',
				),
				'item'       => array(
					'size'   => '23px',
					'margin' => '12px 7px 22px 15px',
					'color'  => '#753325',
				),
				'navigation' => array(
					'arrow_margin'    => '22px',
					'arrow_color'     => '#434e21',
					'arrows_location' => 'left_right',
				),
			),
			'responsive'        => array(
				'desktop' => array(
					'slides_to_show'   => 2,
					'slides_to_scroll' => 1,
				),
				'tablet'  => array(
					'landscape' => array(
						'breakpoint'       => 1080,
						'slides_to_show'   => 3,
						'slides_to_scroll' => 1,
					),
					'portrait'  => array(
						'breakpoint'       => 780,
						'slides_to_show'   => 1,
						'slides_to_scroll' => 1,
					),
				),
			),
		)
	);
	$strip = array(
		'posts'             => 'posts_per_page=4&orderby=post__in&post__in=' . implode( ',', $articles ),
		'image_size'        => 'sow-carousel-default',
		'carousel_settings' => array(
			'autoplay'        => 'off',
			'arrows'          => true,
			'loop'            => false,
			'animation_speed' => 0,
		),
		'design'            => array(
			'item_title' => array( 'tag' => 'h3' ),
			'navigation' => array( 'navigation_background' => '#173543' ),
		),
		'responsive'        => array(
			'desktop' => array( 'slides_to_scroll' => 1 ),
			'tablet'  => array(
				'landscape' => array( 'breakpoint' => 1080 ),
				'portrait'  => array(
					'breakpoint' => 780,
					'navigation' => false,
				),
			),
			'mobile'  => array(
				'breakpoint' => 480,
				'navigation' => true,
			),
		),
	);
	$add( 'post-carousel', 'route', array( 'title' => 'Around the coast' ) + $strip );
	$add( 'post-carousel', 'untitled-route', $strip );
	// Earlier Layouts could carry an explicit empty checkbox and heading selector.
	$strip['posts']                       = 'posts_per_page=2&orderby=post__in&post__in=' . implode( ',', $articles );
	$strip['carousel_settings']['arrows'] = '';
	$strip['design']['item_title']['tag'] = '';
	$add( 'post-carousel', 'route-paged', $strip );
	$add( 'post-carousel', 'route-scroll', array( 'title' => 'Other routes' ) + $strip );
	$index = array(
		'template' => 'standard',
		'posts'    => 'posts_per_page=1&orderby=post__in&post__in=' . implode( ',', $articles ),
		'settings' => array(
			'pagination' => 'standard',
		),
	);
	$add( 'blog', 'index-plain', $index );
	$add(
		'blog',
		'index',
		$index + array(
			'design' => array(
				'pagination' => array(
					'width'              => '39px',
					'height'             => '36px',
					'top_margin'         => '26px',
					'link_margin'        => '14px',
					'border_radius'      => 7,
					'border_color'       => '#167135',
					'border_color_hover' => '#a80759',
					'link_color'         => '#315282',
					'link_color_hover'   => '#f7f6e9',
					'background'         => '#e9fada',
					'background_hover'   => '#85421a',
					'font_size'          => '19px',
					'font'               => 'Georgia',
				),
			),
		)
	);
	$add(
		'blog',
		'stories',
		array(
			'template' => 'grid',
			'posts'    => 'posts_per_page=3&orderby=post__in&post__in=' . implode( ',', $articles ),
			'settings' => array(
				'columns'             => 3,
				'tag'                 => 'h4',
				'date'                => false,
				'author'              => false,
				'categories'          => false,
				'comment_count'       => false,
				'content'             => 'excerpt',
				'featured_image'      => true,
				'featured_image_size' => 'thumbnail',
			),
			'design'   => array(
				'title' => array( 'font_size' => '16px' ),
			),
		)
	);
	$add(
		'blog',
		'waterfall',
		array(
			'template' => 'masonry',
			'posts'    => 'posts_per_page=4&orderby=post__in&post__in=' . implode( ',', $articles ),
			'settings' => array(
				'columns'             => 2,
				'featured_image'      => true,
				'featured_image_size' => 'thumbnail',
				'categories'          => true,
				'date'                => false,
				'author'              => false,
				'comment_count'       => false,
				'content'             => 'none',
			),
			'design'   => array(
				'post' => array(
					'border'     => '#29493a',
					'background' => '#f3f6f2',
				),
			),
		)
	);
	$add(
		'blog',
		'projects',
		array(
			'template' => 'portfolio',
			'posts'    => 'posts_per_page=4&orderby=post__in&post__in=' . implode( ',', $articles ),
			'settings' => array(
				'columns'              => 3,
				'featured_image_size'  => 'sow-blog-portfolio',
				'featured_image_empty' => false,
				'filter_categories'    => true,
				'categories'           => true,
				'tag'                  => 'h3',
			),
			'design'   => array(
				'filter_categories' => array(
					'selected_border_thickness' => '2px',
					'selected_border_color'     => '#073958',
					'font_size'                 => '11px',
					'text_transform'            => true,
				),
				'featured_image'    => array(
					'post_title_font_size'     => '15px',
					'post_meta_font_size'      => '11px',
					'border_color'             => '#29493a',
					'hover_overlay_color'      => 'rgba(255,255,255,0.9)',
					'divider_border_thickness' => '1px',
					'divider_border_margin'    => '13px',
				),
			),
		)
	);
	foreach ( array( 'offset', 'alternate' ) as $layout ) {
		$add(
			'blog',
			$layout,
			array(
				'template' => $layout,
				'posts'    => 'posts_per_page=2&orderby=post__in&post__in=' . implode( ',', $articles ),
				'settings' => array(
					'featured_image'      => true,
					'featured_image_size' => 'thumbnail',
					'content'             => 'full',
					'author'              => true,
					'date'                => true,
					'categories'          => true,
				),
				'design'   => array(
					'post'             => array( 'border' => '#659376' ),
					'offset_post_meta' => array( 'link_font_size' => '13px' ),
				),
			)
		);
	}
	$items = array(
		array(
			'title'        => 'Directions',
			'content_text' => '<p>Start at the harbour.</p>',
		),
		array(
			'title'         => 'Supplies',
			'content_text'  => '<p>Bring a bottle of water.</p>',
			'initial_state' => 'closed',
		),
	);
	$add(
		'recent-posts',
		'journal',
		array(
			'recent_query'    => 'posts_per_page=2&orderby=post__in&post__in=' . implode( ',', $articles ),
			'recent_settings' => array(
				'featured_image' => true,
				'post_title'     => true,
				'date'           => true,
			),
			'recent_design'   => array(
				'list_style'     => array( 'icon' => 'none' ),
				'featured_image' => array(
					'placement'        => 'right',
					'gutter'           => '12px',
					'max_width'        => '72px',
					'padding'          => '3px',
					'border_style'     => 'solid',
					'border_color'     => '#31606f',
					'border_thickness' => '2px',
				),
				'title'          => array(
					'font_size' => '14px',
					'color'     => '#244566',
				),
				'date'           => array( 'font_size' => '12px' ),
			),
		)
	);
	$profiles = array(
		'networks' => array(
			array(
				'name'               => 'facebook',
				'url'                => '/community/',
				'icon_color'         => '#fedeaa',
				'button_color'       => '#186782',
				'border_color'       => '#668822',
				'button_color_hover' => '#803399',
				'icon_color_hover'   => '#f2e7dd',
				'border_hover_color' => '#98557a',
			),
			array(
				'name' => 'instagram',
				'url'  => '/photos/',
			),
		),
	);
	$add( 'social-media-buttons', 'profiles', $profiles );
	foreach ( array( 'atom', 'flat', 'wire' ) as $theme ) {
		$profiles['design'] = array(
			'theme'        => $theme,
			'align'        => 'left',
			'mobile_align' => 'right',
			'icon_size'    => '1.33',
			'padding'      => '0.5',
			'margin'       => '0.2',
			'hover'        => true,
		);
		$add( 'social-media-buttons', 'profiles-' . $theme, $profiles );
	}
	$add(
		'author-box',
		'byline',
		array(
			'settings' => array(
				'avatar'         => false,
				'link_name'      => true,
				'link_all_posts' => true,
				'author_bio'     => false,
			),
			'design'   => array(
				'name' => array(
					'tag'           => 'h4',
					'font_size'     => '19px',
					'margin_bottom' => '7px',
					'color'         => '#6b422e',
				),
			),
		)
	);
	$add(
		'accordion',
		'questions',
		array(
			'panels' => $items,
			'design' => array(
				'heading' => array(
					'icon_open'  => '',
					'icon_close' => '',
				),
			),
		)
	);
	$add(
		'tabs',
		'routes',
		array(
			'tabs'   => $items,
			'design' => array(
				'tabs'   => array(
					'border_color'       => '#226677',
					'border_hover_color' => '#dd7744',
					'border_width'       => '2px',
				),
				'panels' => array(
					'background_color' => '#ffdd88',
					'border_color'     => '#886622',
					'border_width'     => '3px',
				),
			),
		)
	);
	$portrait = array(
		'title'      => 'Trail access',
		'icon_image' => $media,
		'icon_title' => 'West entrance',
		'more_text'  => 'Read the guide',
		'more_url'   => '/walk/',
	);
	$aligned  = array(
		'responsive'             => true,
		'more_text_bottom_align' => true,
	);
	$add(
		'features',
		'one-stop',
		array(
			'features' => array(
				array(
					'container_position' => 'top',
					'title'              => 'Trail access',
					'icon_image'         => $media,
				),
			),
		)
	);
	$add(
		'features',
		'one-side',
		array( 'features' => array( array( 'container_position' => 'left' ) + $portrait ) ) + $aligned
	);
	$add(
		'features',
		'one-bottom',
		array(
			'icon_spacing' => '13px',
			'features'     => array( array( 'container_position' => 'bottom' ) + $portrait ),
		) + $aligned
	);
	$add(
		'features',
		'one-column',
		array(
			'responsive'       => true,
			'container_size'   => '64px',
			'icon_size_custom' => true,
			'icon_size'        => '75%',
			'icon_spacing'     => '15px',
			'features'         => array(
				array(
					'container_position' => 'right',
					'icon_image'         => $media,
					'text'               => '<p>Visitors should follow the marked route between the two coastal towns and carry drinking water.</p>',
				),
			),
		)
	);
	$add(
		'features',
		'one-unset',
		array(
			'responsive'   => true,
			'icon_spacing' => '17px',
			'features'     => array(
				array(
					'container_position' => '',
					'title'              => 'Walk',
					'icon_image'         => $media,
				),
			),
		)
	);
	$stops = array();
	foreach ( array( 'top', 'left', 'right' ) as $side ) {
		$stops[] = array(
			'container_position' => $side,
			'container_color'    => '#206668',
			'icon'               => 'fontawesome-sow-fas-map',
			'icon_title'         => 'Map of the trail',
			'icon_color'         => '#fff',
			'title'              => ucfirst( $side ),
			'text'               => '<p>Seaside route</p>',
			'more_text'          => 'Show map',
			'more_url'           => '/walk/',
		);
	}
	$add(
		'features',
		'stops',
		array(
			'features'               => $stops,
			'responsive'             => true,
			'per_row'                => 2,
			'center_items'           => true,
			'feature_spacing'        => '17px 23px',
			'feature_spacing_mobile' => '19px',
			'icon_link'              => true,
			'title_link'             => true,
			'container_size'         => '60px',
			'icon_size'              => '23px',
			'icon_spacing'           => '11px',
			'fonts'                  => array(
				'title_options' => array(
					'margin_bottom' => '7px',
				),
			),
		)
	);
	$add(
		'features',
		'linked',
		array(
			'features'               => $stops,
			'link_feature'           => true,
			'new_window'             => true,
			'responsive'             => true,
			'more_text_bottom_align' => true,
		)
	);
	$nested = $button + array(
		'design' => array(
			'font_size'      => '16',
			'font_size_unit' => 'px',
			'padding'        => '8',
			'padding_unit'   => 'px',
		),
	);
	$add(
		'hero',
		'harbour',
		array(
			'frames'   => array(
				array(
					'content' => '<h2>Harbour</h2><p>Choose a route.</p><p>[buttons]</p>',
					'buttons' => array( array( 'button' => $nested ) ),
				),
				array( 'content' => '<h2>Overlook</h2>' ),
			),
			'controls' => array(
				'autoplay'                => false,
				'nav_always_show_desktop' => true,
				'nav_always_show_mobile'  => true,
				'nav_size'                => 31,
				'nav_align'               => 'center',
				'nav_color_hex'           => '#dcefe8',
			),
			'design'   => array(
				'fittext'        => false,
				'heading_size'   => '32px',
				'heading_shadow' => 63,
				'text_color'     => '#e1e9d8',
			),
			'layout'   => array(
				'desktop' => array(
					'height'            => '340px',
					'width'             => '436px',
					'padding'           => '17px',
					'padding_extra_top' => '7px',
				),
				'mobile'  => array(
					'height_responsive' => '318px',
					'padding'           => '8px',
					'padding_sides'     => '7px',
				),
			),
		)
	);
	$add(
		'hero',
		'harbour-type',
		array(
			'frames' => array( array( 'content' => '<h2>High tide</h2>' ) ),
			'design' => array(
				'fittext'      => false,
				'heading_font' => 'Georgia',
			),
		)
	);
	$frames = array(
		array( 'background_image' => $media ),
		array( 'foreground_image' => $media ),
	);
	$add(
		'slider',
		'slides',
		array(
			'frames'   => $frames,
			'design'   => array(
				'height'            => '190px',
				'height_responsive' => '112px',
			),
			'controls' => array( 'autoplay' => false ),
		)
	);
	return $page;
} )( $media, $article_ids );
