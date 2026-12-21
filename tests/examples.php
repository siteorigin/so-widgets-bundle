<?php
/**
 * Example instances of all built-in widgets, independent of themes and the
 * media library. The integration tests substitute a local image and video.
 */

$button  = array(
	'text'        => 'Explore the coast',
	'url'         => '/coast/',
	'design'      => array(
		'button_color' => '#164e63',
		'text_color'   => '#ffffff',
	),
	'button_icon' => array( 'icon_selected' => 'fontawesome-sow-fas-compass' ),
);
$image   = array(
	'image_fallback' => '/coast.jpg',
	'alt'            => 'Cape coast',
	'title'          => 'South of the bay',
	'title_position' => 'below',
	'url'            => '/coast/',
);
$editor  = array(
	'title' => 'Homeward',
	'text'  => '<p>On the trail above the sea.</p>',
	'autop' => false,
);
$content = array(
	'title'        => 'Arrival',
	'content_text' => '<p>Arrive before sunrise.</p>',
);
$group   = array(
	$content,
	array(
		'title'        => 'Footpaths',
		'content_text' => '<p>Keep to the path.</p>',
	),
);
$hero    = array(
	'background' => array(
		'image_fallback' => '/coast.jpg',
		'color'          => '#164e63',
	),
	'content'    => '<h2>The coast is calling</h2>',
	'buttons'    => array( array( 'button' => $button ) ),
);
return array(
	'sow-accordion'            => array(
		'title'  => 'Travel tips',
		'panels' => $group,
	),
	'sow-anything-carousel'    => array(
		'title' => 'The guide',
		'items' => $group,
	),
	'sow-author-box'           => array( 'settings' => array( 'avatar' => false ) ),
	'sow-blog'                 => array(
		'title'    => 'In the journal',
		'posts'    => 'post_type=post&posts_per_page=3',
		'template' => 'grid',
	),
	'sow-button'               => $button,
	'sow-button-grid'          => array(
		'buttons' => array(
			array( 'widget' => $button ),
			array(
				'widget' => array(
					'text' => 'Visit the city',
					'url'  => '/city/',
				),
			),
		),
	),
	'sow-contact-form'         => array(
		'title'         => 'Plan a trip',
		'display_title' => true,
		'settings'      => array( 'to' => 'guide@example.test' ),
	),
	'sow-cta'                  => array(
		'title'     => 'Find your next trip',
		'sub_title' => 'Day walks by the ocean',
		'button'    => $button,
	),
	'sow-editor'               => $editor,
	'sow-features'             => array(
		'features' => array(
			array(
				'title'     => 'Camp',
				'text'      => 'Sleep outdoors',
				'icon'      => 'fontawesome-sow-fas-tent',
				'more_text' => 'Practical details',
				'more_url'  => '/camp/',
			),
			array(
				'title' => 'Cycle',
				'text'  => 'Ride along the bay',
				'icon'  => 'fontawesome-bicycle',
			),
		),
		'per_row'  => 2,
	),
	'sow-google-map'           => array(
		'map_center' => 'Cape Town',
		'settings'   => array( 'fallback_image_fallback' => '/coast.jpg' ),
	),
	'sow-headline'             => array(
		'headline'     => array( 'text' => 'Into the wild' ),
		'sub_headline' => array( 'text' => 'Routes for the weekend' ),
	),
	'sow-hero'                 => array( 'frames' => array( $hero ) ),
	'sow-icon'                 => array(
		'title' => 'Map',
		'icon'  => 'fontawesome-sow-fas-map',
		'size'  => '48px',
		'url'   => '/map/',
	),
	'sow-image'                => $image,
	'sow-image-grid'           => array(
		'images'  => array( $image, $image ),
		'display' => array( 'title_display' => true ),
	),
	'sow-layout-slider'        => array(
		'frames' => array(
			array(
				'content' => array(
					'grids'      => array( array( 'cells' => 1 ) ),
					'grid_cells' => array(
						array(
							'grid'   => 0,
							'weight' => 1,
						),
					),
					'widgets'    => array(
						$editor + array(
							'panels_info' => array(
								'class' => 'SiteOrigin_Widget_Editor_Widget',
								'grid'  => 0,
								'cell'  => 0,
								'id'    => 0,
							),
						),
					),
				),
			),
		),
	),
	'sow-lottie-player'        => array( 'file_fallback' => '/coast.json' ),
	'sow-post-carousel'        => array(
		'title' => 'Top stories',
		'posts' => 'posts_per_page=3',
	),
	'sow-price-table'          => array(
		'title'   => 'Choose a route',
		'columns' => array(
			array(
				'title'    => 'Half day',
				'price'    => '$45',
				'per'      => 'person',
				'button'   => 'Book',
				'url'      => '/book/',
				'features' => array(
					array(
						'text'     => 'Lunch',
						'icon_new' => 'fontawesome-check',
					),
				),
			),
		),
	),
	'sow-recent-posts'         => array(
		'title'        => 'Recent stories',
		'recent_query' => 'posts_per_page=3',
	),
	'sow-simple-masonry'       => array(
		'items' => array( $image, $image ),
		'title' => array( 'display' => true ),
	),
	'sow-slider'               => array(
		'frames' => array(
			array(
				'background_image_fallback' => '/coast.jpg',
				'url'                       => '/trip/',
			),
			array( 'foreground_image_fallback' => '/coast.jpg' ),
		),
	),
	'sow-social-media-buttons' => array(
		'title'    => 'Follow us',
		'networks' => array(
			array(
				'name' => 'rss',
				'url'  => '/feed/',
			),
		),
	),
	'sow-tabs'                 => array( 'tabs' => $group ),
	'sow-taxonomy'             => array(
		'title'    => 'Topics',
		'taxonomy' => 'category',
	),
	'sow-testimonials'         => array(
		'title'        => 'Trip reports',
		'testimonials' => array(
			array(
				'name'     => 'Morgan',
				'location' => 'Cape Town',
				'text'     => 'A beautiful day out.',
			),
		),
	),
	'sow-video'                => array(
		'title' => 'Our film',
		'video' => array( 'self_sources' => array( array( 'self_video_fallback' => '/coast.mp4' ) ) ),
	),
);
