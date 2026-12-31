<?php
/** Check an in-place Widgets Bundle upgrade while the previous Premium is active. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a local disposable site with an administrator.' );
}

$count  = 0;
$expect = static function ( $value, $message ) use ( &$count ) {
	if ( ! $value ) {
		WP_CLI::error( $message );
	}
	++$count;
};
$addons = array_filter( (array) get_option( 'siteorigin_premium_active', array() ) );
$expect( count( $addons ) >= 43 && isset( $addons['plugin/image-shape'] ), 'Activate the complete legacy Premium module set on the test site.' );
$expect( class_exists( 'SiteOrigin_Premium_Plugin_Image_Shape' ), 'The previous generation of Premium supplies the image shape module.' );
$shapes = SiteOrigin_Widget_Image_Shapes::single();
$plugin = SiteOrigin_Premium_Plugin_Image_Shape::single();
$expect( has_action( 'init', array( $plugin, 'load_shapes' ) ) === 9, 'This profile exercises the priority 9 shape provider.' );
$expect( has_action( 'init', array( $shapes, 'setup_shapes' ) ) === 10, 'Widgets Bundle reads the complete provider registry.' );
$expect( count( $shapes->get_shapes() ) >= 53, 'The complete built-in and Premium shape catalog loads.' );
$expect( $shapes->is_valid_shape( 'custom' ) && $shapes->get_image_shape( 'custom' ) === false, 'The extension owns the custom file selector.' );
foreach ( array( 'circle', 'trapezium', 'blob-01' ) as $name ) {
	$url = $shapes->get_image_shape( $name );
	$expect( is_string( $url ) && strpos( $url, '/shapes/' . $name . '.svg' ) !== false, 'Registered SVG for ' . $name );
	$expect( strpos( $url, $name === 'circle' ? '/so-widgets-bundle/' : '/siteorigin-premium/' ) !== false, 'The matching plugin resolves ' . $name );
}
$image   = Catalog::widget( 'image' );
$section = $image->form_options()['image_shape']['fields'];
$expect( isset( $section['shape_custom'], $section['shadow'], $section['shadow_hover'] ), 'The old extension can add custom shape and shadow controls.' );
$expect( isset( $section['shape']['options']['blob-01'] ), 'The editor includes a Premium shape.' );
$fixture = array(
	'image_fallback' => home_url( '/example.png' ),
	'image_shape'    => array(
		'enable' => true,
		'shape'  => 'blob-01',
	),
);
$clean   = $image->update( $fixture, array() );
$expect( $clean['image_shape']['shape'] === 'blob-01', 'A Premium shape can be saved.' );
$expect( strpos( $image->html( $clean ), 'data-shape="blob-01"' ) !== false, 'Premium shape output uses the selected SVG.' );
$examples = require __DIR__ . '/examples.php';
foreach ( Catalog::all() as $slug => $descriptor ) {
	$widget = Catalog::widget( $slug );
	$fields = Assets::publicFields( $widget->form_options(), $widget );
	$expect( $fields && is_string( wp_json_encode( $fields ) ), 'Editor schema with all extensions for ' . $slug );
	$sample = $examples[ $widget->id_base ];
	$expect( $widget->html( $sample ) !== '' && is_string( $widget->html( $sample, array(), true ) ), 'Front-end and portable output for ' . $slug );
}
// The 1.x module uses its own location checkbox instead of the newer map wrapper.
$map_option = 'pre_option_so_widget_settings[SiteOrigin_Widget_GoogleMap_Widget]';
$local_map  = static function () {
	return array( 'api_key' => 'offline-test' );
};
add_filter( $map_option, $local_map );
try {
	$map    = Catalog::widget( 'google-map' );
	$sample = array(
		'map_center'           => '1, 2',
		'center_user_location' => true,
		'settings'             => array( 'map_type' => 'interactive' ),
	);
	$expect( 1 === substr_count( $map->html( $sample ), 'locationControl' ), 'A map with legacy centering offers a location action.' );
	$expect( false === strpos( $map->html( $sample, array(), true ), 'locationControl' ), 'A saved map copy has no location controls.' );
	$sample['settings']['map_type'] = 'static';
	$expect( false === strpos( $map->html( $sample ), 'locationControl' ), 'Static maps never request a visitor position.' );
	$sample['settings']['map_type'] = 'interactive';
	$sample['center_user_location'] = false;
	$expect( false === strpos( $map->html( $sample ), 'locationControl' ), 'Disabling the 1.x option removes the action.' );

	$contact                               = Catalog::widget( 'contact' );
	$place                                 = array(
		'type'             => 'location',
		'label'            => 'Meeting point',
		'location_options' => array(
			'default_location'     => 'Bay walk',
			'show_map'             => true,
			'center_user_location' => true,
		),
	);
	$plain                                 = $place;
	$plain['location_options']['show_map'] = false;
	$form                                  = array( 'fields' => array( $place, $plain ) );
	$markup                                = $contact->html( $form );
	$inputs                                = new WP_HTML_Tag_Processor( $markup );
	$names                                 = array();
	while ( $inputs->next_tag( array( 'class_name' => 'sow-google-map-autocomplete' ) ) ) {
		$names[] = $inputs->get_attribute( 'name' );
		$expect( 'Bay walk' === $inputs->get_attribute( 'value' ), 'Default addresses remain editable.' );
	}
	$expect( array( 'meeting-point-1', 'meeting-point-2' ) === $names, 'Legacy map fields submit exactly the keys assigned by the form.' );
	$expect( 1 === substr_count( $markup, 'locationControl' ) && 1 === substr_count( $markup, 'sow-google-map-canvas' ), 'Only the enabled contact map has a location action.' );
	$preview = new WP_HTML_Tag_Processor( $markup );
	$expect( $preview->next_tag( array( 'class_name' => 'sow-map-load' ) ) && 'button' === $preview->get_attribute( 'type' ), 'Approving a contact map cannot submit the form.' );
	$copy = $contact->html( $form, array(), true );
	$expect( false === strpos( $copy, 'offline-test' ) && false === strpos( $copy, 'Bay walk' ), 'Contact map details stay out of a saved copy.' );
} finally {
	remove_filter( $map_option, $local_map );
}
$legacy_author = require __DIR__ . '/fixtures/legacy-author.php';
$legacy_author( $expect );
$legacy_publishing = require __DIR__ . '/fixtures/legacy-publishing.php';
$legacy_publishing( $expect );

// Verify replacement through the installed 1.x template filter on a custom-only button.
$custom_logo = static function ( $src, $attachment_id ) {
	if ( $attachment_id === 910043 ) {
		return array( home_url( '/riverside-mark.png' ), 18, 18, true );
	}
	return $src;
};
add_filter( 'wp_get_attachment_image_src', $custom_logo, 10, 2 );
try {
	$social = Catalog::widget( 'social-media-buttons' )->html(
		array(
			'custom_networks' => array(
				array(
					'name'       => 'Riverside Group',
					'icon_image' => 910043,
					'url'        => '/riverside/',
				),
			),
		)
	);
	$expect( strpos( $social, 'data-sow-custom-network="riverside_group"' ) !== false, 'The Premium custom button remains addressable.' );
	$expect( strpos( $social, 'riverside-mark.png' ) !== false && strpos( $social, 'endpremium' ) === false, 'Premium can replace the icon with its own attachment.' );
} finally {
	remove_filter( 'wp_get_attachment_image_src', $custom_logo, 10 );
}

$related  = SiteOrigin_Premium::single()->load_addon( 'plugin/related-posts' );
$settings = SiteOrigin_Premium_Options::single();
foreach ( array_keys( $addons ) as $module ) {
	$expect( is_array( $settings->get_settings( $module ) ), 'Read the previous Premium settings for ' . $module );
}
$defaults = $settings->get_settings( 'plugin/related-posts' );
$expect( $defaults['widget']['template'] === 'grid' && (int) $defaults['widget']['settings']['columns'] === 3, 'Related Posts overrides its own Blog settings.' );
$meta    = $related->get_settings_form();
$editor  = Assets::publicFields( $meta->form_options(), $meta );
$options = $editor['widget']['fields']['template']['options'];
foreach ( array( 'grid', 'masonry' ) as $layout ) {
	$expect( isset( $options[ $layout ]['values']['widget']['settings'] ), 'A nested preset applies its values to the Related Posts child.' );
}

$blocker = SiteOrigin_Premium::single()->load_addon( 'plugin/embed-blocker' );
ob_start();
try {
	$blocker->add_blocker_less();
	$css = ob_get_contents();
} finally {
	ob_end_clean();
}
$expect( strpos( $css, '.siteorigin-premium-embed-blocker-message{' ) !== false, 'The embed blocker compiles its own local rules.' );
$expect( strpos( $css, '.siteorigin-premium-embed-blocker-message-content{' ) !== false && strpos( $css, 'position:relative' ) !== false, 'Nested blocker styles are flattened.' );
$post_carousel   = Catalog::widget( 'post-carousel' );
$carousel_fields = Assets::publicFields( $post_carousel->form_options(), $post_carousel );
$desktop         = $carousel_fields['responsive']['fields']['desktop']['fields'];
$mobile          = $carousel_fields['responsive']['fields']['mobile']['fields'];
$expect( $desktop['slides_to_show']['type'] === 'number' && $desktop['slides_to_show']['placeholder'] === 3, 'Premium can restore the desktop item count.' );
$expect( $mobile['navigation_dots']['type'] === 'checkbox' && false === $mobile['navigation_dots']['default'], 'Mobile dots remain opt-in.' );
$expect( ! empty( $carousel_fields['carousel_settings']['fields']['dots']['default'] ), 'The complete dot selector is available to legacy Premium.' );
$expect( $post_carousel->get_settings_form()['responsive']['fields']['tablet']['fields']['portrait']['fields']['slides_to_show']['default'] === 2, 'Portrait inherits the original two-post setting.' );
if ( (int) wp_count_posts( 'page' )->publish >= 2 && ! is_admin() ) {
	$examples = array( 'posts' => 'post_type=page&posts_per_page=2' );
	$base     = $post_carousel->html( $examples );
	$expect( strpos( $base, 'sow-carousel-dots' ) === false, 'The base theme stays free of dots even when an extension enables them for other views.' );
	$examples['design'] = array( 'theme' => 'overlay' );
	$overlay            = $post_carousel->html( $examples );
	$expect( strpos( $overlay, 'sow-carousel-overlay' ) !== false && strpos( $overlay, 'sow-carousel-item-title' ) !== false, 'Overlay supplies its own template for each post.' );
	$expect( strpos( $overlay, 'sow-carousel-dots' ) !== false, 'Overlay exposes navigation dots by default.' );
	$examples['carousel_settings'] = array( 'dots' => false );
	$expect( strpos( $post_carousel->html( $examples ), 'sow-carousel-dots' ) === false, 'A saved false value disables dots.' );
}

$cards  = $GLOBALS['wp_widget_factory']->widgets['SiteOrigin_Premium_Post_Carousel_Cards'];
$fields = $cards->form_options();
$expect( isset( $fields['carousel_settings']['fields']['featured_image'], $fields['responsive']['fields']['desktop'] ), 'A Post Carousel subclass inherits the complete public field tree.' );
$card_data = array(
	'title' => 'A selection',
	'posts' => 'post_type=page&posts_per_page=2',
);
$card_html = $cards->html( $card_data );
$expect( strpos( $card_html, 'sow-post-carousel-cards' ) !== false, 'The prior Cards widget loads its theme and settings.' );
if ( (int) wp_count_posts( 'page' )->publish >= 4 && ! is_admin() ) {
	$expect( substr_count( $card_html, 'sow-carousel-item-inner' ) === 2, 'The registered Cards item template runs for the requested batch.' );
	preg_match( '/data-sow-more="([^"]+)"/', $card_html, $parts );
	$url = html_entity_decode( $parts[1] ?? '', ENT_QUOTES );
	parse_str( wp_parse_url( $url, PHP_URL_QUERY ) ?: '', $query );
	$next = SiteOrigin\Widgets\CarouselPages::page( $query['instance_hash'] ?? '', 2 );
	$expect( substr_count( $next['html'] ?? '', 'sow-carousel-item-inner' ) === 2, 'The second page preserves the extension template and page size.' );
}

$profile_networks = static function () {
	return array(
		'widget' => array(
			'settings' => array(
				'social_media_buttons'        => true,
				'social_media_buttons_widget' => array(
					'networks'        => array(
						array( 'name' => 'bluesky' ),
						array( 'name' => 'gitlab' ),
					),
					'custom_networks' => array(),
				),
			),
		),
	);
};
$settings_hook    = 'pre_option_so_premium_addon_settings[plugin/author-box]';
add_filter( $settings_hook, $profile_networks );
ob_start();
try {
	$author = SiteOrigin_Premium::single()->load_addon( 'plugin/author-box' );
	$author->add_social_media_to_profile( wp_get_current_user() );
	$profile = ob_get_contents();
} finally {
	ob_end_clean();
	remove_filter( $settings_hook, $profile_networks );
}
$expect( strpos( $profile, 'Bluesky' ) !== false && strpos( $profile, 'GitLab' ) !== false, 'Premium profile labels use the current Social Media Buttons registry.' );

if ( (int) wp_count_posts( 'page' )->publish >= 4 && ! is_admin() ) {
	$blog   = Catalog::widget( 'blog' );
	$sample = array(
		'posts'    => 'post_type=page&posts_per_page=2',
		'template' => 'grid',
		'settings' => array(
			'pagination_reload'       => 'ajax',
			'pagination'              => 'standard',
			'content'                 => 'excerpt',
			'private_extension_value' => 'kept-off-the-page',
		),
	);
	foreach ( array( 'standard', 'links', 'load', 'infinite', 'disabled' ) as $mode ) {
		$sample['settings']['pagination'] = $mode;
		$view                             = $blog->html( $sample );
		if ( $mode === 'disabled' ) {
			$expect( strpos( $view, 'data-hash=' ) === false && strpos( $view, 'sow-post-navigation' ) === false, 'Disabled Blog pagination has no controls or stored handle.' );
			continue;
		}
		$expect( strpos( $view, 'sow-post-pagination-' . $mode ) !== false, 'Premium locates ' . $mode . ' controls.' );
		preg_match( '/data-settings="([^"]+)"/', $view, $result );
		$options = json_decode( html_entity_decode( $result[1] ?? '', ENT_QUOTES ), true );
		$expect( isset( $options['pagination_reload'] ) && $options['pagination_reload'] === 'ajax' && $options['pagination'] === $mode, 'The frontend can request a second batch for ' . $mode );
		$expect( strpos( $view, 'kept-off-the-page' ) === false, 'Client settings omit unrelated extension fields.' );
		preg_match( '/data-hash="([^"]+)"/', $view, $result );
		$key    = $result[1] ?? '';
		$stored = $blog->get_stored_instance( $key );
		$expect( is_array( $stored ) && $stored['template'] === 'grid' && $stored['posts'] === $sample['posts'], 'Saved Blog query for ' . $mode );
		$stored['paged'] = 2;
		$context         = $blog->get_template_variables( $stored, array() );
		$expect( count( $context['posts']->posts ) === 2 && $context['posts']->query['paged'] === 2, 'A second page retains the batch size.' );
		if ( $mode === 'standard' ) {
			$expect( substr_count( $view, 'class="page-numbers"' ) === $blog->total_pages( $context['posts'] ), 'The earlier script selects by numeric link index.' );
		}
		$expect( strpos( $blog->html( $sample, array(), true ), 'data-hash=' ) === false, 'Portable Blog markup never carries a paging handle.' );
		delete_transient( 'sow_inst[sow-blog][' . $key . ']' );
	}
	foreach ( SiteOrigin\Widgets\Blog::LAYOUTS as $layout ) {
		$path = $blog->get_template( array( 'template' => $layout ) );
		$expect( $path === siteorigin_widget_get_plugin_dir_path( 'sow-blog' ) . 'tpl/' . $layout . '.php' && is_readable( $path ), 'Available Blog item template ' . $layout );
	}
}

$theme_check = Catalog::widget( 'blog' );
$layout      = array(
	'template' => 'masonry',
	'posts'    => 'post_type=page&posts_per_page=2',
	'settings' => array(
		'pagination'        => 'links',
		'pagination_reload' => 'page',
		'filter_categories' => true,
		'content'           => 'excerpt',
	),
);
$themed      = $theme_check->html( $layout );
$expect( strpos( $themed, 'sow-masonry-filtering' ) !== false, 'The Premium masonry view can replace the full widget template.' );
$styled = $theme_check->get_instance_css( $theme_check->add_defaults( $theme_check->form_options(), $layout ) );
$expect( strpos( $styled, '.so-widget-sow-blog-masonry-' ) !== false && strpos( $styled, '.sow-post-navigation' ) !== false, 'The Premium navigation stylesheet remains scoped to this Blog instance.' );
$map_form                                   = Catalog::widget( 'contact' );
$fields                                     = $map_form->add_defaults( $map_form->form_options(), $examples['sow-contact-form'] );
$fields['design']['fields']['multi_margin'] = '8px 10px 14px 6px';
$contact_styles                             = $map_form->get_instance_css( $fields );
$expect( strpos( $contact_styles, '.sow-google-map-canvas{margin:8px 10px 14px 6px' ) !== false, 'A Premium field extension retains its four margin settings.' );

ob_start();
try {
	$meta->form( $defaults );
	$markup = ob_get_contents();
} finally {
	ob_end_clean();
}
preg_match( '/data-sow-schema="([^"]+)"/', $markup, $tokens );
$modal = json_decode( html_entity_decode( $tokens[1] ?? '', ENT_QUOTES ), true );
$expect( isset( $modal['widget']['fields']['template']['options']['grid']['values']['widget']['settings'] ), 'A standalone Premium settings form carries its own nested field tree.' );
$expect( strpos( $markup, 'name="so-addon-related-posts-settings[c00][_sow_data]"' ) !== false, 'The original form prefix is preserved through the hidden data field.' );
WP_CLI::success( sprintf( '%d upgrade checks passed with %d legacy Premium modules.', $count, count( $addons ) ) );
