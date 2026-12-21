<?php
/**
 * Example instances of all built-in widgets, independent of themes and the
 * media library. The integration tests substitute a local image and video.
 */

$button = [
	'text' => 'Explore the coast',
	'url' => '/coast/',
	'design' => [ 'button_color' => '#164e63', 'text_color' => '#ffffff' ],
	'button_icon' => [ 'icon_selected' => 'fontawesome-sow-fas-compass' ],
];
$image = [
	'image_fallback' => '/coast.jpg',
	'alt' => 'Cape coast',
	'title' => 'South of the bay',
	'title_position' => 'below',
	'url' => '/coast/',
];
$editor = [ 'title' => 'Homeward', 'text' => '<p>On the trail above the sea.</p>', 'autop' => false ];
$content = [ 'title' => 'Arrival', 'content_text' => '<p>Arrive before sunrise.</p>' ];
$group = [ $content, [ 'title' => 'Footpaths', 'content_text' => '<p>Keep to the path.</p>' ] ];
$hero = [
	'background' => [ 'image_fallback' => '/coast.jpg', 'color' => '#164e63' ],
	'content' => '<h2>The coast is calling</h2>',
	'buttons' => [ [ 'button' => $button ] ],
];
return [
	'sow-accordion' => [ 'title' => 'Travel tips', 'panels' => $group ],
	'sow-anything-carousel' => [ 'title' => 'The guide', 'items' => $group ],
	'sow-author-box' => [ 'settings' => [ 'avatar' => false ] ],
	'sow-blog' => [ 'title' => 'In the journal', 'posts' => 'post_type=post&posts_per_page=3', 'template' => 'grid' ],
	'sow-button' => $button,
	'sow-button-grid' => [ 'buttons' => [ [ 'widget' => $button ], [ 'widget' => [ 'text' => 'Visit the city', 'url' => '/city/' ] ] ] ],
	'sow-contact-form' => [ 'title' => 'Plan a trip', 'display_title' => true, 'settings' => [ 'to' => 'guide@example.test' ] ],
	'sow-cta' => [ 'title' => 'Find your next trip', 'sub_title' => 'Day walks by the ocean', 'button' => $button ],
	'sow-editor' => $editor,
	'sow-features' => [
		'features' => [
			[ 'title' => 'Camp', 'text' => 'Sleep outdoors', 'icon' => 'fontawesome-sow-fas-tent', 'more_text' => 'Practical details', 'more_url' => '/camp/' ],
			[ 'title' => 'Cycle', 'text' => 'Ride along the bay', 'icon' => 'fontawesome-bicycle' ],
		],
		'per_row' => 2,
	],
	'sow-google-map' => [ 'map_center' => 'Cape Town', 'settings' => [ 'fallback_image_fallback' => '/coast.jpg' ] ],
	'sow-headline' => [ 'headline' => [ 'text' => 'Into the wild' ], 'sub_headline' => [ 'text' => 'Routes for the weekend' ] ],
	'sow-hero' => [ 'frames' => [ $hero ] ],
	'sow-icon' => [ 'title' => 'Map', 'icon' => 'fontawesome-sow-fas-map', 'size' => '48px', 'url' => '/map/' ],
	'sow-image' => $image,
	'sow-image-grid' => [ 'images' => [ $image, $image ], 'display' => [ 'title_display' => true ] ],
	'sow-layout-slider' => [
		'frames' => [ [ 'content' => [
			'grids' => [ [ 'cells' => 1 ] ], 'grid_cells' => [ [ 'grid' => 0, 'weight' => 1 ] ],
			'widgets' => [ $editor + [ 'panels_info' => [ 'class' => 'SiteOrigin_Widget_Editor_Widget', 'grid' => 0, 'cell' => 0, 'id' => 0 ] ] ],
		] ] ],
	],
	'sow-lottie-player' => [ 'file_fallback' => '/coast.json' ],
	'sow-post-carousel' => [ 'title' => 'Top stories', 'posts' => 'posts_per_page=3' ],
	'sow-price-table' => [
		'title' => 'Choose a route',
		'columns' => [ [ 'title' => 'Half day', 'price' => '$45', 'per' => 'person', 'button' => 'Book', 'url' => '/book/', 'features' => [ [ 'text' => 'Lunch', 'icon_new' => 'fontawesome-check' ] ] ] ],
	],
	'sow-recent-posts' => [ 'title' => 'Recent stories', 'recent_query' => 'posts_per_page=3' ],
	'sow-simple-masonry' => [ 'items' => [ $image, $image ], 'title' => [ 'display' => true ] ],
	'sow-slider' => [ 'frames' => [ [ 'background_image_fallback' => '/coast.jpg', 'url' => '/trip/' ], [ 'foreground_image_fallback' => '/coast.jpg' ] ] ],
	'sow-social-media-buttons' => [ 'title' => 'Follow us', 'networks' => [ [ 'name' => 'rss', 'url' => '/feed/' ] ] ],
	'sow-tabs' => [ 'tabs' => $group ],
	'sow-taxonomy' => [ 'title' => 'Topics', 'taxonomy' => 'category' ],
	'sow-testimonials' => [ 'title' => 'Trip reports', 'testimonials' => [ [ 'name' => 'Morgan', 'location' => 'Cape Town', 'text' => 'A beautiful day out.' ] ] ],
	'sow-video' => [ 'title' => 'Our film', 'video' => [ 'self_sources' => [ [ 'self_video_fallback' => '/coast.mp4' ] ] ] ],
];
