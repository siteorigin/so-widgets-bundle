<?php
/** Public interfaces used by themes and extensions. Run with wp eval-file --user=administrator. */

use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

$count    = 0;
$check    = static function ( $ok, $message ) use ( &$count ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$count;
};
$contains = static function ( $source, $part, $message ) use ( $check ) {
	$check( is_string( $source ) && strpos( $source, $part ) !== false, $message );
};
$user     = get_current_user_id();
$check( current_user_can( 'manage_options' ), 'An administrator is required for this test.' );
$call    = static function ( $endpoint, $data = array() ) {
	$request = new WP_REST_Request( 'POST', '/sowb/v1/widgets/' . $endpoint );
	$request->set_body_params( $data );
	return rest_do_request( $request );
};
$button  = Catalog::widget( 'button' );
$class   = get_class( $button );
$sample  = array(
	'widgetClass' => $class,
	'widgetData'  => array( 'text' => 'Plan your journey' ),
	'anchor'      => 'itinerary',
	'className'   => 'trip action',
);
$active  = get_option( 'siteorigin_widgets_active' );
$blocks  = SiteOrigin_Widgets_Bundle_Widget_Block::single();
$compat  = SiteOrigin_Widgets_Bundle_Compatibility::single();
$version = 'test';
$check( apply_filters( 'siteorigin_panels_sanitize_version', $version ) !== $version, 'The bundle contributes its cleaning version.' );
$check( $blocks === SiteOrigin_Widgets_Bundle_Widget_Block::single(), 'Widget block API is shared.' );
$form = $call( 'forms', $sample );
$check( $form->get_status() === 200, 'Widget forms load without saving.' );
$contains( $form->get_data(), 'sowb-mount', 'Widget forms use reusable React fields.' );
$contains( $form->get_data(), 'Plan your journey', 'The form includes the current values.' );
$preview = $call( 'previews', $sample );
$check( $preview->get_status() === 200, 'The v1 preview route responds.' );
$markup = $preview->get_data();
$contains( $markup['html'], 'Plan your journey', 'Preview renders widget text.' );
$contains( $markup['html'], 'id="itinerary"', 'Preview renders anchors.' );
$contains( $markup['html'], 'trip action', 'Preview renders custom classes.' );
$check( is_array( $markup['widgetIcons'] ), 'Preview includes icon styles.' );
$check( $call( 'permission' )->get_data() === true, 'Administrators can migrate widgets.' );
$check( ! is_wp_error( $blocks->get_widget_preview( $sample, false ) ), 'Full previews remain available.' );
$unavailable = array( 'widgetClass' => 'Unavailable_Widget' ) + $sample;
$check( $call( 'previews', $unavailable )->get_status() === 400, 'Unavailable widget requests report unavailable data.' );
$check( $call( 'forms', $unavailable )->get_status() === 404, 'Unavailable form requests report a missing widget.' );
$check( $call( 'previews', array( 'widgetData' => 5 ) + $sample )->get_status() === 400, 'Malformed previews are rejected.' );
$check( $active === get_option( 'siteorigin_widgets_active' ), 'Standalone editor requests leave preferences untouched.' );
try {
	wp_set_current_user( 0 );
	foreach ( array( 'forms', 'previews', 'permission' ) as $action ) {
		$check( in_array( $call( $action, $sample )->get_status(), array( 401, 403 ), true ), 'Widget actions are private.' );
	}
} finally {
	wp_set_current_user( $user );
}
$wrapper = array(
	'blockName'   => 'core/group',
	'innerBlocks' => array(
		array(
			'blockName' => Catalog::block( $class ),
			'attrs'     => $sample,
		),
	),
);
$check( $compat->find_sowb_block( $wrapper ), 'Nested widgets in WooCommerce shop pages are detected.' );
$check( ! $compat->find_sowb_block( array( 'blockName' => 'core/buttons' ) ), 'Core blocks are unrelated.' );
$nested = $blocks->sanitize_blocks( $wrapper );
$check( $nested['innerBlocks'][0]['attrs']['anchor'] === 'itinerary', 'Nested preview preserves wrapper anchor.' );
$unknown = array(
	'blockName' => 'sowb/widget-block',
	'attrs'     => $unavailable + array( 'widgetMarkup' => 'Historical preview' ),
);
$check( is_wp_error( $blocks->sanitize_block( $unknown ) ), 'Strict validation reports missing types.' );
$lenient = $blocks->sanitize_blocks( $unknown, true );
$check( $lenient['attrs']['widgetMarkup'] === '', 'Lenient validation removes obsolete cached previews.' );
$check( $lenient['attrs']['widgetData'] === $sample['widgetData'], 'Lenient validation retains stored data.' );
$changed = $blocks->sanitize_widget_block_untrusted( $sample, array( 'text' => 'View the route' ) );
$check( $changed['widgetData']['text'] === 'View the route', 'A scoped change modifies an active widget.' );
$check( $changed['anchor'] === 'itinerary', 'Scoped changes preserve anchor attributes.' );
$families = array( 'river' => array( 'style_uri' => '/river.css' ) );
$check( $blocks::icon_font_style_uri( 'siteorigin-widget-icon-font-river', $families ) === '/river.css', 'Icons resolve to registered styles.' );
$check( $blocks::icon_font_style_uri( 'screen', $families ) === null, 'Unrelated handles are ignored.' );
$had     = $GLOBALS['post'] ?? null;
$first   = null;
$second  = null;
$capture = static function ( $value, $widget ) use ( &$first, &$second ) {
	$first  = Context::active();
	$second = $widget;
	return $value;
};
add_filter( 'siteorigin_widgets_is_preview', $capture, 10, 2 );
try {
	Catalog::widget( 'editor' )->html( array( 'text' => 'Standing by the river' ) );
	$check( $first === $second && $first instanceof SiteOrigin_Widget, 'Preview callbacks receive the rendering widget.' );
	Context::preview(
		static function () use ( $blocks, $sample, $check, $button ) {
			$blocks->get_editor_preview( $sample );
			$check( $button->is_preview(), 'Nested previews preserve the outer preview flag.' );
			throw new RuntimeException( 'Recover preview state' );
		}
	);
} catch ( RuntimeException $error ) {
	$check( $error->getMessage() === 'Recover preview state', 'Test failure propagated correctly.' );
} finally {
	remove_filter( 'siteorigin_widgets_is_preview', $capture );
}
$check( Context::active() === null && ! Context::isPreview(), 'Preview state unwinds on exceptions.' );
$check( ( $GLOBALS['post'] ?? null ) === $had, 'The original post context is restored.' );

$bundle = SiteOrigin_Widgets_Bundle::single();
$old_id = dirname( plugin_basename( SOW_BUNDLE_BASE_FILE ) ) . '/widgets/hero/hero.php';
$check( $bundle->widget_for_settings( $old_id ) instanceof SiteOrigin_Widget_Hero_Widget, 'Historical settings URLs resolve to registered widgets.' );
$check( $bundle->widget_for_settings( 'hero' ) instanceof SiteOrigin_Widget_Hero_Widget, 'Settings accept stable widget IDs.' );
$group = siteorigin_widget_add_bundle_groups( array( $class => array( 'groups' => array( 'featured' ) ) ) );
$check( in_array( 'so-widgets-bundle', $group[ $class ]['groups'], true ), 'Page Builder can identify the bundle group.' );
$check( in_array( 'featured', $group[ $class ]['groups'], true ), 'Other groups stay registered.' );
$check( siteorigin_widget_user_can_edit_post_type( 'page' ), 'Capability helper accepts a post type.' );
$check( siteorigin_widget_user_can_edit_post_type( get_post_type_object( 'post' ) ), 'Capability helper accepts a post type object.' );
$check( siteorigin_widget_get_taxonomy_capability( 'category' ) === get_taxonomy( 'category' )->cap->assign_terms, 'Terms use their taxonomy assignment capability.' );
$check( siteorigin_widget_get_taxonomy_capability( 'missing_taxonomy' ) === false, 'Missing taxonomies have no capability.' );
$clean = siteorigin_sanitize_json( '{"label":"<b>River</b>","numbers":[5,0,true]}' );
$check(
	json_decode( $clean, true ) === array(
		'label'   => 'River',
		'numbers' => array( 5, 0, true ),
	),
	'JSON values retain scalar types.'
);
$check( siteorigin_sanitize_json( 'Not JSON' ) === '[]', 'Invalid JSON is not stored.' );
$ids    = array();
$tag    = 'sowb_test_' . wp_generate_password( 9, false );
$notice = static function ( $items ) use ( &$ids ) {
	$ids[] = count( $items );
	return $items;
};
add_filter( 'siteorigin_widgets_search_posts_results', $notice );
add_filter( 'siteorigin_widgets_search_terms_results', $notice );
try {
	$results = SiteOrigin_Widgets_Bundle_Actions::postResults( $tag );
	$terms   = SiteOrigin_Widgets_Bundle_Actions::termResults( $tag );
	$check( $ids === array( 0, 0 ), 'Both search result filters run for empty results.' );
	$check( ! $results && ! $terms, 'No-result searches return lists.' );
} finally {
	remove_filter( 'siteorigin_widgets_search_posts_results', $notice );
	remove_filter( 'siteorigin_widgets_search_terms_results', $notice );
}
$stock_photo = 'https://cdn.pixabay.com/photo/river.webp';
$check( SiteOrigin_Widgets_Bundle_Actions::remoteImage( $stock_photo ) === $stock_photo, 'Recognize an HTTPS image from the configured stock provider.' );
$check( SiteOrigin_Widgets_Bundle_Actions::remoteImage( 'https://example.org/images/river.webp' ) === '', 'HTTPS alone does not authorize an unrelated image host.' );
foreach ( array( 'so_widgets_preview', 'so_widgets_search_posts', 'so_widgets_search_terms', 'so_widgets_links_get_title', 'siteorigin_widgets_get_icons', 'sow_get_posts_count', 'so_widgets_bundle_manage', 'so_widgets_setting_form', 'so_widgets_setting_save', 'sow_get_javascript_variables' ) as $action ) {
	$check( has_action( 'wp_ajax_' . $action ), $action . ' is registered.' );
	$check( ! has_action( 'wp_ajax_nopriv_' . $action ), $action . ' is limited to signed-in users.' );
}

$loader = SiteOrigin_Widget_Field_Class_Loader::single();
$loader->add_class_prefixes( array( 'SOWB_Test_Field_' ), 'test' );
$loader->add_class_paths( array( __DIR__ . '/fixtures/fields' ), 'test' );
$prefix = static function ( $items ) {
	$items[] = 'SOWB_Test_Field_';
	return $items;
};
add_filter( 'siteorigin_widgets_field_class_prefixes', $prefix );
$old_post = $_POST;
$draft    = 0;
try {
	require_once __DIR__ . '/fixtures/route/route.php';
	$custom = Catalog::widget( 'SOWB_Test_Route' );
	$check( $custom instanceof SiteOrigin_Widget, 'Registered third-party widgets are supported.' );
	$check( $custom->id_base === 'sow-test-route', 'The custom widget id is stable.' );
	$factory = SiteOrigin_Widget_Field_Factory::single();
	$names   = $custom->get_widget_form();
	$control = $factory->create_field( 'route', $names['route'], $custom );
	$check( $control instanceof SOWB_Test_Field_Route_Id, 'A custom field loads from an extension directory.' );
	$publisher = new SiteOrigin\Widgets\FieldVariables();
	$variables = $publisher->collect(
		$custom,
		$names + array(
			'stops' => array(
				'type'   => 'repeater',
				'fields' => array(
					'walk'    => $names['route'],
					'caption' => array(
						'type'                 => 'text',
						'default'              => 'untouched',
						'javascript_variables' => array( 'units' => 'm' ),
					),
				),
			),
		)
	);
	$check( 0 === $variables['route']['multiplier'] && false === $variables['route']['enabled'], 'Editor field variables retain explicit zero and false.' );
	$check( 'Waves & winds' === $variables['route']['symbols'] && 'walk' === $variables['stops']['walk']['route'], 'The editor reads a field provider for each nested control.' );
	$check( false !== strpos( $variables['stops']['walk']['field'], '[stops][#stops#][walk]' ), 'Repeated control variables receive the full field name.' );
	$check( array( 'units' => 'm' ) === $variables['stops']['caption'], 'A standard field exposes only its declared public variables.' );
	$check( ! isset( $variables['station'], $variables['code'] ), 'Fields with ordinary settings alone are omitted from the variable table.' );
	$check( $control->sanitize( 'River', array(), 'A' ) === 'a-river', 'Custom field sanitizers see the old value.' );
	$check( $control->sanitize( 'Cliff' ) === '-cliff', 'Old field values do not escape their invocation.' );
	$check( $control->get_related_instance_keys() === array( 'route_zone' ), 'A field declares a related setting.' );
	$submitted = array(
		'route'      => 'Cliff',
		'route_zone' => '6',
		'station'    => 'Harbour',
		'code'       => '12',
		'count'      => '0',
	);
	$stored    = array(
		'route' => 'ROCK',
		'code'  => 'A',
		'count' => '7',
	);
	$result    = $custom->update( $submitted, $stored );
	$check( $result['route'] === 'rock-cliff', 'Updates use extension field objects.' );
	$check( $result['route_zone'] === 6, 'Related values use their declared sanitizer.' );
	$check( $result['station'] === 'HARBOUR', 'Internal one-argument sanitizers receive one argument.' );
	$check( $result['code'] === 'A:12', 'Callable field sanitizers receive the stored value.' );
	$check( $result['count'] === 0, 'Zero is a valid numeric value.' );
	$contains( $custom->html( $result ), 'HARBOUR', 'Extension template variables reach the resolved template.' );
	$photo = $factory->create_field(
		'image',
		array( 'type' => 'media' ),
		$custom,
		array(
			array(
				'name' => 'photo',
				'type' => 'section',
			),
		)
	);
	$contains( $photo->element_name, '[photo][image]', 'Field names retain their bracket nesting.' );
	$check( $photo->get_fallback_field_name( 'item][photo][image' ) === 'image_fallback', 'Nested media fallback keys use the local field name.' );
	$check( $photo->get_related_instance_keys() === array( 'image_fallback' ), 'Media fallback keys are declared.' );
	$editor = $factory->create_field( 'body', array( 'type' => 'tinymce' ), $custom );
	$check( $editor->get_related_instance_keys() === array( 'body_selected_editor' ), 'Rich text mode survives nested updates.' );
	$color = $factory->create_field( 'sky', array( 'type' => 'color' ), $custom );
	$check( $color->sanitize( '#09c' ) === '#09c', 'PHP inputs use the editor color contract.' );
	$manager = SiteOrigin_Widget_Meta_Box_Manager::single();
	$manager->append_to_form( 'route', array( 'distance' => array( 'type' => 'number' ) ), array( 'page' ) );
	$manager->append_to_form( 'route', array( 'city' => array( 'type' => 'text' ) ), array( 'post' ) );
	$draft = wp_insert_post(
		array(
			'post_title'  => 'Test route',
			'post_status' => 'draft',
			'post_type'   => 'page',
		)
	);
	$check( $draft > 0, 'A temporary test draft was created.' );
	$_POST['_widget_post_meta_nonce'] = wp_create_nonce( 'widget_post_meta_save' );
	$_POST['widget_post_meta']        = wp_slash(
		wp_json_encode(
			array(
				'route_distance' => '45',
				'route_city'     => 'Port',
			)
		)
	);
	$manager->save_widget_post_meta( $draft );
	$check( $manager->get_widget_post_meta( $draft, 'route', 'distance' ) === 45, 'Meta box values save with drafts.' );
	$check( $manager->get_widget_post_meta( $draft, 'route', 'city' ) === '', 'Meta box fields cannot cross post types.' );
	ob_start();
	$manager->render_widgets_meta_box( get_post( $draft ) );
	$panel = ob_get_clean();
	$contains( $panel, 'data-sow-schema', 'Meta boxes expose the shared control schema.' );
	$contains( $panel, 'route_distance', 'Applicable fields appear in the panel.' );
	$check( strpos( $panel, 'route_city' ) === false, 'Other post types are omitted from the panel.' );
} finally {
	$_POST = $old_post;
	remove_filter( 'siteorigin_widgets_field_class_prefixes', $prefix );
	if ( $draft ) {
		wp_delete_post( $draft, true );
	}
}
$embedded = array(
	'card' => array(
		'type'        => 'widget',
		'class'       => $class,
		'fields'      => array(
			'position' => array( 'type' => 'number' ),
		),
		'form_filter' => static function ( $schema ) {
			$schema['inset'] = array( 'type' => 'measurement' );
			unset( $schema['download'] );
			return $schema;
		},
	),
);
$config   = SiteOrigin\Widgets\Assets::publicFields( $embedded, $button );
$check( isset( $config['card']['fields']['position'], $config['card']['fields']['text'], $config['card']['fields']['inset'] ), 'Nested field options reach the editor.' );
$check( ! isset( $config['card']['fields']['download'], $config['card']['form_filter'] ), 'Filtered children and server callbacks stay out of the editor.' );
$updated = SiteOrigin\Widgets\Values::clean(
	$embedded,
	array(
		'card' => array(
			'text'     => 'Test',
			'position' => '4',
			'inset'    => '1.2em',
			'download' => true,
		),
	),
	array(),
	0,
	$button
);
$check( $updated['card']['text'] === 'Test', 'Embedded widgets inherit their form fields.' );
$check( $updated['card']['position'] === 4 && $updated['card']['inset'] === '1.2em', 'Embedded settings are validated with their resolved schema.' );
$check( ! isset( $updated['card']['download'] ), 'Removed settings cannot be saved.' );

$registry = SiteOrigin_Widget_Image_Shapes::single();
$check( has_action( 'init', array( $registry, 'setup_shapes' ) ) === 10, 'Image shapes initialize after the legacy Premium provider at priority 9.' );
foreach ( array( 'circle', 'oval', 'triangle', 'square', 'diamond', 'rhombus', 'parallelogram', 'pentagon', 'hexagon' ) as $shape ) {
	$check( $registry->is_valid_shape( $shape ), 'Image shape registration for ' . $shape );
	$contains( $registry->get_image_shape( $shape ), '/shapes/' . $shape . '.svg', 'The shape file is available.' );
}
$check( $registry->get_image_shape( 'custom' ) === false, 'Custom shapes are handled by their extension.' );
$image          = Catalog::widget( 'image' );
$photo_settings = array(
	'image_fallback' => '/travel.jpg',
	'url'            => '/visit/',
	'image_shape'    => array(
		'enable'    => 1,
		'shape'     => 'pentagon',
		'repeat'    => 'space',
		'size'      => '35px',
		'alignment' => 'left',
	),
);
$filtered       = static function ( $vars ) {
	$vars['classes'][]                = 'travel-illustration';
	$vars['attributes']['alt']        = 'Harbour at dawn';
	$vars['link_attributes']['title'] = 'Trip details';
	return $vars;
};
$style_vars     = static function ( $vars ) {
	$vars['extension_color'] = '#ff0099';
	return $vars;
};
$hash           = $image->get_style_hash( $photo_settings );
add_filter( 'siteorigin_widgets_image_args', $filtered );
add_filter( 'siteorigin_widgets_less_variables_sow-image', $style_vars );
try {
	$html = $image->html( $photo_settings );
	$check( $hash !== $image->get_style_hash( $photo_settings ), 'Style identifiers include filtered presentation data.' );
	foreach ( array( 'travel-illustration', 'alt="Harbour at dawn"', 'title="Trip details"', 'data-shape="pentagon"', '--sow-mask-size:35px', '--sow-mask-position:left', '--sow-mask-repeat:space' ) as $part ) {
		$contains( $html, $part, 'Image options retain ' . $part );
	}
} finally {
	remove_filter( 'siteorigin_widgets_image_args', $filtered );
	remove_filter( 'siteorigin_widgets_less_variables_sow-image', $style_vars );
}

$fixture_slider = new class() extends SiteOrigin_Widget_Base_Slider {
	public function __construct() {
		parent::__construct( 'sowb-check-gallery', 'Check gallery' );
	}

	public function render_frame_contents( $i, $frame ) {
		echo '<span>' . esc_html( $frame['caption'] ) . '</span>';
	}
};
$check( $fixture_slider->id_base === 'sowb-check-gallery', 'Custom sliders keep their own widget ID.' );
$check( isset( $fixture_slider->control_form_fields()['unmute_position'], $fixture_slider->video_form_fields()['format'] ), 'Reusable slider controls are available to extensions.' );
$settings = $fixture_slider->slider_settings(
	array(
		'autoplay' => false,
		'timeout'  => 0,
		'swipe'    => false,
	)
);
$check( $settings['paused'] && $settings['timeout'] === 0 && ! $settings['swipe'], 'Legacy slider settings keep false and zero values.' );
$frame_attrs = static function ( $attrs, $frame, $background ) {
	$attrs['data-caption'] = $frame['caption'];
	$attrs['class'][]      = 'trail-frame';
	return $attrs;
};
$label       = static function ( $frame ) {
	echo esc_html( $frame['number'] );
};
add_filter( 'siteorigin_widgets_slider_wrapper_attributes', $frame_attrs, 10, 3 );
add_action( 'siteorigin_widgets_slider_before_contents', $label );
try {
	ob_start();
	$fixture_slider->render_template(
		array( 'speed' => 0 ),
		array(
			array(
				'caption' => 'North',
				'number'  => 'First',
			),
			array(
				'caption' => 'South',
				'number'  => 'Last',
			),
		)
	);
	$custom = ob_get_clean();
	$contains( $custom, 'data-caption="North"', 'The slider filter can set a custom attribute.' );
	$contains( $custom, 'Last<span>South</span>', 'The custom renderer runs between slide actions.' );
	$contains( $custom, 'class="sow-sld-icon-thin-left"', 'Navigation retains familiar theme selectors.' );
	$contains( $custom, 'data-speed="0"', 'A custom slider can request zero transition duration.' );
} finally {
	remove_filter( 'siteorigin_widgets_slider_wrapper_attributes', $frame_attrs );
	remove_action( 'siteorigin_widgets_slider_before_contents', $label );
}
ob_start();
$fixture_slider->video_code(
	array(
		array(
			'url'    => '/gallery.webm',
			'format' => 'video/webm',
		),
	),
	array( 'gallery-motion' )
);
$clip = ob_get_clean();
$contains( $clip, 'src="/gallery.webm"', 'The video extension method emits a local source.' );
$contains( $clip, 'gallery-motion', 'Caller-supplied video classes survive rendering.' );
$hero          = Catalog::widget( 'hero' );
$nested_button = SiteOrigin\Widgets\Values::children( $hero->get_widget_form()['frames']['fields']['buttons']['fields']['button'], $hero );
$check( isset( $nested_button['design']['fields']['theme'] ) && ! isset( $nested_button['design']['fields']['align'] ), 'Hero button layout owns child alignment.' );
$previous = $GLOBALS['shortcode_tags']['slide_control'] ?? false;
$layout   = Catalog::widget( 'layout-slider' );
$contains(
	$layout->add_shortcode(
		array(
			'slide' => '3',
			'label' => 'Walk north',
		)
	),
	'href="#3"',
	'Shortcode navigation uses the requested slide number.'
);
$layout->process_content( array(), array() );
$check( ( $GLOBALS['shortcode_tags']['slide_control'] ?? false ) === $previous, 'Layout Slider leaves the global shortcode table alone.' );

$pair_schema = array(
	'title_icon_size' => array(
		'type'        => 'image-size',
		'custom_size' => true,
	),
);
foreach ( array( array( 31, '' ), array( '', 47 ), array( 0, 12 ), array( 56, 72 ) ) as $size ) {
	$raw = array( 'title_icon_size' => $size );
	$check( SiteOrigin\Widgets\Values::defaults( $pair_schema, $raw ) === $raw, 'Image dimension pairs keep both axes in previews.' );
	$check( SiteOrigin\Widgets\Values::clean( $pair_schema, $raw ) === $raw, 'Saved extension image sizes retain intentional blanks.' );
}
$partial_image = SiteOrigin\Widgets\Html::image( '', '/coast.jpg', array( 31, '' ) );
$contains( $partial_image, 'width="31"', 'A single custom image dimension is applied.' );
$check( strpos( $partial_image, 'height=' ) === false, 'An empty image height is omitted.' );
$check( siteorigin_widgets_get_image_size( array( 31, '' ) )['height'] === 0, 'Optional dimensions can be looked up.' );

$gallery    = Catalog::widget( 'anything-carousel' );
$post_strip = Catalog::widget( 'post-carousel' );
$check( $gallery instanceof SiteOrigin_Widget_Base_Carousel && $post_strip instanceof SiteOrigin_Widget_Base_Carousel, 'Both carousel classes can be extended using the shared API.' );
$check( isset( $gallery->responsive_form_fields( 'settings' )['fields']['desktop']['fields']['slides_to_show']['default'] ), 'The global carousel form provides a default number of items.' );
$check( $gallery->global_settings['breakpoints']['mobile'] === 480 && $gallery->global_settings['slides_to_show']['desktop'] === 3, 'A carousel publishes its resolved defaults after the form is requested.' );
$restrictions  = array(
	'navigation_label'      => 'Travel arrows',
	'slides_to_show'        => array(),
	'navigation_dots_label' => '',
);
$option_filter = static function ( $options ) use ( &$restrictions ) {
	unset( $options['slides_to_show'], $options['navigation_dots_label'] );
	return $restrictions + $options;
};
add_filter( 'siteorigin_widgets_post_carousel_settings_form', $option_filter, 99 );
try {
	$limited = $post_strip->get_widget_form();
	$check( $post_strip->global_settings['navigation_label'] === 'Travel arrows' && $limited['responsive']['fields']['mobile']['fields']['navigation']['label'] === 'Travel arrows', 'An extension can change the shared navigation label.' );
	$check( ! isset( $limited['carousel_settings']['fields']['dots'] ) && ! isset( $limited['responsive']['fields']['desktop']['fields']['slides_to_show'] ), 'Empty overrides intentionally hide controls on the base theme.' );
	$restrictions = array();
	$restored     = $post_strip->get_widget_form();
	$published    = SiteOrigin\Widgets\Assets::publicFields( $restored, $post_strip );
	$check( array_slice( array_keys( $published['carousel_settings']['fields'] ), 0, 3 ) === array( 'loop', 'dots', 'arrows' ), 'The dots selector is exposed in its original position with the navigation controls.' );
	$check( $published['carousel_settings']['fields']['dots']['type'] === 'checkbox' && $published['carousel_settings']['fields']['dots']['default'] === true, 'An extension can restore the global navigation dots switch.' );
	$check( isset( $published['carousel_settings']['fields']['dots']['state_emitter'] ), 'Changing the global selection controls responsive choices.' );
	$device_fields = static function ( $source ) {
		$group = $source['responsive']['fields'];
		return array(
			$group['desktop']['fields'],
			$group['tablet']['fields']['landscape']['fields'],
			$group['tablet']['fields']['portrait']['fields'],
			$group['mobile']['fields'],
		);
	};
	$global        = $device_fields( $post_strip->get_settings_form() );
	$local         = $device_fields( $published );
	foreach ( array( 3, 3, 2, 1 ) as $index => $count_visible ) {
		$check( $local[ $index ]['slides_to_show']['type'] === 'number' && $local[ $index ]['slides_to_show']['placeholder'] === $count_visible, 'Each responsive item control can inherit the site default.' );
		$check( ! isset( $local[ $index ]['slides_to_show']['default'] ) && $global[ $index ]['slides_to_show']['default'] === $count_visible, 'Only the global form sets a default slide count.' );
		$check( $local[ $index ]['navigation_dots']['default'] === ( 3 !== $index ) && isset( $local[ $index ]['navigation_dots']['state_handler'] ), 'The original per-screen navigation choices are retained.' );
	}
	$submitted = $post_strip->update(
		array(
			'responsive' => array(
				'desktop' => array(
					'slides_to_show'   => -2.5,
					'slides_to_scroll' => -2,
				),
				'mobile'  => array(
					'slides_to_show'   => '',
					'slides_to_scroll' => 0,
				),
			),
		),
		array()
	)['responsive'];
	$check( 2.5 === $submitted['desktop']['slides_to_show'] && 2 === $submitted['desktop']['slides_to_scroll'], 'The absolute number option applies before rendering without truncating fractional data.' );
	$check( '' === $submitted['mobile']['slides_to_show'] && 0 === $submitted['mobile']['slides_to_scroll'], 'Zero and blank fields remain distinct for inheritance.' );
	$restrictions = array(
		'slides_to_show'        => array(
			'desktop' => 5,
			'mobile'  => 3,
		),
		'navigation_dots_label' => 'Trail markers',
	);
	$configured   = $device_fields( $post_strip->get_widget_form() );
	$check( $configured[0]['slides_to_show']['placeholder'] === 5 && $configured[3]['slides_to_show']['placeholder'] === 3, 'Filtered choices are used in the editor.' );
	$check( $configured[2]['navigation_dots']['label'] === 'Trail markers', 'A replacement label applies at each breakpoint.' );
	$restrictions = array( 'slides_to_show' => false );
	$independent  = $device_fields( $post_strip->get_widget_form() );
	$check( ! isset( $independent[0]['slides_to_show'] ) && isset( $independent[0]['navigation_dots'] ), 'The dots switch and the number of visible items can be restored independently.' );
} finally {
	remove_filter( 'siteorigin_widgets_post_carousel_settings_form', $option_filter, 99 );
}
$flat = $gallery->responsive_template_variables( array( 'desktop' => array( 'slides_to_show' => 5 ) ), false );
$check( $flat['desktop_slides_to_show'] === 5 && $flat['mobile_slides_to_show'] === 1, 'An instance may override just one breakpoint.' );
$carousel_controls = $gallery->carousel_settings_template_variables(
	array(
		'timeout'         => 0,
		'animation_speed' => 0,
	),
	false
);
$check( $carousel_controls['autoplaySpeed'] === 0 && $carousel_controls['animation_speed'] === 0, 'Both zero duration settings reach carousel add-ons.' );
$responsive_callback = static function ( $breakpoints ) {
	$breakpoints['mobile'] = 554;
	return $breakpoints;
};
add_filter( 'siteorigin_widgets_post_carousel_breakpoints', $responsive_callback );
try {
	$flat = $post_strip->responsive_template_variables( array(), false );
	$check( $flat['mobile_breakpoint'] === 554, 'Post Carousel uses the filtered breakpoint.' );
} finally {
	remove_filter( 'siteorigin_widgets_post_carousel_breakpoints', $responsive_callback );
}
$gallery_filter = static function ( $vars ) {
	$vars['settings']['container_classes'][] = 'trail-highlights';
	$vars['settings']['item_title_tag']      = 'h5';
	return $vars;
};
add_filter( 'siteorigin_widgets_template_variables_sow-anything-carousel', $gallery_filter );
try {
	$gallery_markup = $gallery->html(
		array(
			'items' => array(
				array(
					'title'        => 'Ocean',
					'content_text' => 'Walking along the bay.',
				),
			),
		)
	);
	$contains( $gallery_markup, 'sow-carousel-container trail-highlights', 'Carousel template classes are preserved.' );
	$contains( $gallery_markup, '<h5 class="sow-carousel-item-title"', 'An add-on can change the item title level.' );
} finally {
	remove_filter( 'siteorigin_widgets_template_variables_sow-anything-carousel', $gallery_filter );
}
$thumbnail = static function ( $image, $post, $instance ) {
	return $image . '<span>' . esc_html( $instance['design']['theme'] . ' ' . get_the_title( $post ) ) . '</span>';
};
$detail    = static function ( $markup, $post ) {
	return $markup . '<small>' . esc_html( get_the_title( $post ) . ' details' ) . '</small>';
};
$controls  = static function ( $settings ) {
	$settings['dots']            = true;
	$settings['animation_speed'] = 677;
	return $settings;
};
// Some theme providers intentionally replace the entire item template.
// Select the built-in view here to exercise its per-item filters.
$native_items = static function ( $vars ) {
	$vars['settings']['item_template'] = '';
	return $vars;
};
$article_ids  = array();
add_filter( 'siteorigin_widgets_template_variables_sow-post-carousel', $native_items, 99 );
add_filter( 'siteorigin_widgets_post_carousel_thumbnail', $thumbnail, 10, 3 );
add_filter( 'siteorigin_widgets_post_carousel_item_content', $detail, 10, 2 );
add_filter( 'siteorigin_widgets_post_carousel_settings_frontend', $controls );
try {
	foreach ( array( 'Trail map', 'Shore bird' ) as $title ) {
		$article_ids[] = wp_insert_post(
			array(
				'post_title'  => $title,
				'post_type'   => 'post',
				'post_status' => 'publish',
			)
		);
	}
	$instance = array(
		'design'     => array( 'theme' => 'overlay' ),
		'image_size' => 'full',
		'posts'      => 'posts_per_page=2&post__in=' . implode( ',', $article_ids ),
	);
	$template = $post_strip->get_template_variables( $instance, array() );
	$check( $template['settings']['posts'] instanceof WP_Query, 'Post Carousel exposes a WordPress query to add-ons.' );
	$check( $template['settings']['height'] === 'min-height: 182px', 'The full-size option reserves default thumbnail space.' );
	$html = $post_strip->html( $instance );
	$contains( $html, 'overlay Trail map', 'The thumbnail hook receives post and design settings.' );
	$contains( $html, 'Shore bird details', 'The post carousel item callback receives the corresponding post.' );
	$contains( $html, 'sow-carousel-dots', 'The carousel settings filter can add dots.' );
	$contains( $html, 'data-speed="677"', 'Changes to animation timing reach the browser.' );
	remove_filter( 'siteorigin_widgets_post_carousel_settings_frontend', $controls );
	$instance['carousel_settings'] = array(
		'autoplay'        => 'continuous',
		'animation_speed' => 0,
	);
	$html                          = $post_strip->html( $instance );
	$contains( $html, 'data-animation="linear"', 'Continuous scrolling has linear timing.' );
	$contains( $html, 'data-speed="8000"', 'Continuous scrolling receives a nonzero duration.' );
	$check( strpos( $html, 'sow-carousel-navigation-next' ) === false, 'Continuous mode does not show navigation arrows.' );
} finally {
	remove_filter( 'siteorigin_widgets_template_variables_sow-post-carousel', $native_items, 99 );
	remove_filter( 'siteorigin_widgets_post_carousel_thumbnail', $thumbnail );
	remove_filter( 'siteorigin_widgets_post_carousel_item_content', $detail );
	remove_filter( 'siteorigin_widgets_post_carousel_settings_frontend', $controls );
	foreach ( $article_ids as $article_id ) {
		wp_delete_post( $article_id, true );
	}
}

$map_settings = static function ( $fields ) {
	$fields['sample_consent'] = array(
		'type'    => 'text',
		'default' => 'Visitor consent',
	);
	return $fields;
};
$map_filter   = static function ( $styles, $instance ) use ( $check ) {
	$check( $styles['map_name'] === 'Trail' && $styles['styles'][0]['featureType'] === 'water', 'The map filter receives its raw rules together with the map name.' );
	$styles['map_name'] = 'Garden footpaths';
	$styles['styles'][] = array(
		'featureType' => 'road',
		'stylers'     => array( array( 'color' => '#346789' ) ),
	);
	return $styles;
};
add_filter( 'siteorigin_widgets_google_maps_widget_styles', $map_filter, 10, 2 );
add_filter( 'siteorigin_widgets_settings_form_sow-google-map', $map_settings );
try {
	$map_widget = Catalog::widget( 'google-map' );
	$check( $map_widget->get_global_settings( 'sample_consent' ) === 'Visitor consent', 'Map consent options can be supplied at the widget settings level.' );
	$map_html = $map_widget->html(
		array(
			'map_center' => '1, 2',
			'styles'     => array(
				'style_method'        => 'raw_json',
				'styled_map_name'     => 'Trail',
				'raw_json_map_styles' => '[{"featureType":"water"}]',
			),
		)
	);
	$contains( $map_html, 'Garden footpaths', 'Filtered map names are passed to the frontend.' );
	$contains( $map_html, '#346789', 'A map style supplied by an add-on is passed to the map canvas.' );
} finally {
	remove_filter( 'siteorigin_widgets_google_maps_widget_styles', $map_filter );
	remove_filter( 'siteorigin_widgets_settings_form_sow-google-map', $map_settings );
}

$search = new WP_REST_Request( 'GET', '/sowb/v2/links' );
$search->set_param( 'query', 'Walking' );
wp_set_current_user( 0 );
$check( rest_do_request( $search )->get_status() === 401, 'Anonymous requests do not get editor link suggestions.' );
wp_set_current_user( $user );
$check( rest_do_request( $search )->get_status() === 200, 'An editor can search for links.' );
$link_control = require __DIR__ . '/fixtures/link-control.php';
$link_control( $check );
$button_destinations = require __DIR__ . '/fixtures/button-destinations.php';
$button_destinations( $check );
if ( ! function_exists( 'pll_get_post_language' ) && ! has_action( 'wpml_switch_language' ) ) {
	$switches = array();
	$lang     = static function ( $code ) use ( &$switches ) {
		$switches[] = $code;
	};
	$current  = static function ( $details, $id ) {
		return $id === 31 ? array( 'language_code' => 'fr' ) : $details;
	};
	add_filter( 'wpml_post_language_details', $current, 10, 2 );
	add_action( 'wpml_switch_language', $lang );
	try {
		$check( SiteOrigin\Widgets\Languages::page( 31 ) === 'fr', 'Page-aware autocomplete uses the document language.' );
		try {
			SiteOrigin\Widgets\Languages::query(
				'fr',
				static function () {
					return SiteOrigin\Widgets\Languages::query(
						'de',
						static function () {
							throw new RuntimeException( 'Test query interruption' );
						}
					);
				}
			);
		} catch ( RuntimeException $interruption ) {
			$check( $interruption->getMessage() === 'Test query interruption', 'The query exception reaches its caller.' );
		}
		$check( $switches === array( 'fr', 'de', null, null ), 'Each nested WPML scope closes independently, even on failure.' );
		$switches = array();
		$locale   = static function () use ( &$switches ) {
			return end( $switches ) ?: 'en';
		};
		add_filter( 'wpml_current_language', $locale );
		try {
			$observed = Context::preview(
				static function () use ( $locale ) {
					return \SiteOrigin\Widgets\Languages::render( 31, $locale );
				},
				31
			);
			$check( $observed === 'fr' && $switches === array( 'fr', null ), 'WPML previews reuse the translated parent language for nested widgets.' );
			$check( $locale() === 'en', 'The preview restores the previous language for the next widget.' );
			$switches = array();
			$view     = \SiteOrigin\Widgets\Blocks::render(
				array( 'widgetData' => array( 'text' => 'Le chemin' ) ),
				'',
				(object) array(
					'name'    => Catalog::block( 'SiteOrigin_Widget_Button_Widget' ),
					'context' => array( 'postId' => 31 ),
				)
			);
			$check( strpos( $view, 'Le chemin' ) !== false && $switches === array( 'fr', null ), 'WPML live blocks respect the post ID supplied by the WordPress block context.' );
		} finally {
			remove_filter( 'wpml_current_language', $locale );
		}
	} finally {
		remove_filter( 'wpml_post_language_details', $current );
		remove_action( 'wpml_switch_language', $lang );
	}
}

$legacy_editor = get_comment_delimited_block_content(
	'sowb/widget-block',
	array(
		'widgetClass'  => 'SiteOrigin_Widget_Editor_Widget',
		'widgetData'   => array( 'text' => '<p>Les dunes paisibles [sowb_provider_example]</p>' ),
		'widgetMarkup' => '<p>Old text</p>',
	),
	''
);
$earlier_post  = $GLOBALS['post'] ?? null;
$invocations   = 0;
add_shortcode(
	'sowb_provider_example',
	static function () use ( &$invocations ) {
		++$invocations;
		return 'Preview';
	}
);
try {
	$prefix = '<!-- wp:siteorigin-panels/layout /--><p>Before</p>';
	$result = SiteOrigin\Widgets\Indexing::content( $prefix . $legacy_editor . '<p>After</p>' );
	$contains( $result, $prefix, 'Other providers retain the original block bytes.' );
	$contains( $result, 'Les dunes paisibles', 'Analysis reads the visible text in a legacy block.' );
	$contains( $result, '<p>After</p>', 'Following content is retained.' );
	$check( strpos( $result, 'Old text' ) === false && $invocations === 0, 'Indexing never uses cached markup or runs shortcodes.' );
	$check( ( $GLOBALS['post'] ?? null ) === $earlier_post && ! SiteOrigin\Widgets\Context::isPreview(), 'The search provider restores the post and preview context.' );
} finally {
	remove_shortcode( 'sowb_provider_example' );
}

$builder_options = array(
	'text'       => 'Roses, herbs & baker’s bread',
	'url'        => home_url( '/trail/' ),
	'new_window' => true,
	'design'     => array( 'button_color' => '#0b6241' ),
);
$builder_json    = wp_json_encode( $builder_options );
foreach ( array( $builder_json, $builder_options, json_decode( $builder_json ) ) as $transport ) {
	$submitted = $button->update( array( '_sow_data' => $transport ), array() );
	$check( $submitted['text'] === $builder_options['text'] && $submitted['new_window'], 'Classic builder submissions retain punctuation, text and checkbox states.' );
	$check( $submitted['design']['button_color'] === '#0b6241', 'The same nested color survives JSON, PHP arrays and builder objects.' );
}
$check( $button->update( array( '_sow_data' => null ), $builder_options ) === $builder_options, 'A missing builder payload leaves the stored widget intact.' );
$nested_rows = json_decode( '{"frames":[{"content":"Welcome","background":{"color":"#123456"}}]}' );
$nested_save = Catalog::widget( 'hero' )->update( array( '_sow_data' => $nested_rows ), array() );
$check( $nested_save['frames'][0]['background']['color'] === '#123456', 'Builder objects support repeater rows and nested sections.' );
$check( $nested_save['frames'][0]['content'] === 'Welcome', 'Builder objects keep text inside a repeater.' );

$bridge  = SiteOrigin_Widgets_Bundle_Visual_Composer::single();
$vc      = array(
	'widget_class' => $class,
	'widget_data'  => array(
		'text'   => 'Rocks, gardens & "lakes" [today]',
		'url'    => 'https://example.org/?season=summer&year=2026',
		'design' => array( 'button_color' => '#126073' ),
	),
);
$vc_json = wp_json_encode( $vc, JSON_UNESCAPED_SLASHES );
foreach ( array( $vc_json, htmlspecialchars( $vc_json, ENT_QUOTES ), $bridge::encode( $vc ), htmlspecialchars( $bridge::encode( $vc ), ENT_QUOTES ) ) as $transport ) {
	$check( $bridge::decode( $transport ) === $vc, 'A WPBakery shortcode setting can arrive at different escaping levels.' );
}
$nested = array(
	'widget_class' => get_class( Catalog::widget( 'google-map' ) ),
	'widget_data'  => array(
		'map_center' => 'Jardin d’Anne',
		'styles'     => array(
			'style_method'        => 'raw_json',
			'raw_json_map_styles' => '[{"stylers":[{"color":"#456789"}]}]',
		),
		'markers'    => array(
			'marker_positions' => array(
				array(
					'place' => 'A &amp; B [1]',
					'info'  => '<strong>Next</strong>',
				),
			),
		),
	),
);
$check( $bridge::decode( $bridge::encode( $nested ) ) === $nested, 'Escape the shortcode outer value without altering nested map JSON or literal entities.' );
$short  = '[siteorigin_widget_vc so_widget_data="' . $bridge::encode( $vc ) . '"]';
$before = '<p>Introduction 1\\2</p>';
$after  = '<!-- wp:paragraph --><p>After</p><!-- /wp:paragraph -->';
$saved  = $bridge->update_widget_data( wp_slash( $before . $short . $after ) );
$check( strpos( wp_unslash( $saved ), $before ) === 0 && substr( $saved, -strlen( $after ) ) === $after, 'A shortcode update respects adjacent HTML and Gutenberg delimiters.' );
$check( $saved === $bridge->update_widget_data( $saved ), 'Updating an unchanged shortcode twice has a stable result.' );
$public = do_shortcode( wp_unslash( $saved ) );
$contains( $public, 'Rocks, gardens &amp;', 'The independent shortcodes API renders a widget when a page builder is unavailable.' );
$contains( $public, '[today]', 'Square brackets inside a label survive shortcode parsing.' );
$unavailable = '[siteorigin_widget_vc so_widget_data="' . $bridge::encode(
	array(
		'widget_class' => 'Missing_Third_Party',
		'widget_data'  => array( 'text' => 'Saved label' ),
	)
) . '"]';
$check( $bridge->update_widget_data( wp_slash( $unavailable ) ) === wp_slash( $unavailable ), 'An unavailable shortcode widget keeps its original data.' );
$check( do_shortcode( $unavailable ) === '', 'An unavailable widget does not print its saved parameter to visitors.' );
$check( $bridge->update_widget_data( wp_slash( '[' . $short . ']' ) ) === wp_slash( '[' . $short . ']' ), 'An escaped shortcode remains literal.' );
$check( $bridge::decode( '' ) === null && $bridge::decode( '{}' ) === null, 'Missing shortcode settings can be recovered in the editor.' );

$leaf    = array( 'type' => 'text' );
$own     = array( 'state_handler' => array( 'toggle[enabled]' => array( 'show' ) ) );
$defs    = array(
	'heading' => $leaf,
	'design'  => array(
		'type'   => 'section',
		'fields' => array(
			'card' => array(
				'type'   => 'section',
				'fields' => array(
					'padding' => $leaf,
					'radius'  => $leaf,
					'empty'   => $leaf,
					'manual'  => $own + $leaf,
				),
			),
			'gap'  => $leaf,
		),
	),
);
$presets = array(
	'compact' => array(
		'values' => array(
			'design' => array(
				'card' => array(
					'radius'  => 0,
					'padding' => null,
					'manual'  => false,
				),
			),
		),
	),
	'roomy'   => array(
		'values' => array(
			'design' => array(
				'card' => array( 'padding' => '1rem' ),
				'gap'  => '',
			),
		),
	),
);
$derived = $button->dynamic_preset_state_handler( 'layout', $presets, $defs );
$card    = $derived['design']['fields']['card'];
$check( ! isset( $derived['design']['state_handler'] ) && isset( $card['state_handler']['layout[roomy,compact]'] ), 'Nested sections list all presets that adjust their children.' );
$check( isset( $card['fields']['radius']['state_handler']['layout[compact]'] ) && isset( $card['fields']['padding']['state_handler']['layout[roomy,compact]'] ), 'Empty and zero preset choices remain meaningful.' );
$check( $card['fields']['manual']['state_handler'] === $own['state_handler'] && ! isset( $card['fields']['empty']['state_handler'] ), 'Manual dependencies and fields outside a preset remain intact.' );
$check( $derived['design']['fields']['gap']['state_handler']['_else[layout]'] === array( 'hide' ), 'Unrelated presets hide the control.' );
$public = SiteOrigin\Widgets\Assets::publicFields( Catalog::widget( 'google-map' )->form_options() );
$check( $public['styles']['fields']['style_method']['state_emitter']['args'] === array( 'style_method' ), 'Companion plugins can add map styles using the original state name.' );

$style  = '@color: #416a5f; @spacing: 12px; @kind: quiet;
	.tile, .item {
		color: @color;
		& when (@kind = quiet) { margin: -@spacing }
		& when not (@kind = quiet) { padding: unit(@spacing, px); }
		&:hover { color: #0f403c; }
		@media screen and (max-width: 720px) { .title { font-size: 16px } }
	}';
$scoped = SiteOrigin\Widgets\ExtensionStyles::scope(
	$style,
	'garden',
	array(
		'color'   => '#206452',
		'spacing' => 18,
		'kind'    => 'compact',
	)
);
$contains( $scoped, '.garden .tile,.garden .item{color:#206452}', 'Each selector stays in the widget wrapper.' );
$contains( $scoped, '.garden .tile:hover,.garden .item:hover{color:#0f403c}', 'Hover rules preserve both selectors.' );
$contains( $scoped, 'padding:18px', 'Explicit units use numeric values from the widget.' );
$check( strpos( $scoped, 'margin:' ) === false, 'The inactive guard leaves no declarations.' );
$contains( $scoped, '@media screen and (max-width: 720px){.garden .tile .title,.garden .item .title{font-size:16px}}', 'Responsive descendants retain their scoped targets.' );
$defaults = SiteOrigin\Widgets\ExtensionStyles::scope(
	$style,
	'garden',
	array(
		'color'   => array(),
		'spacing' => null,
	)
);
$contains( $defaults, 'color:#416a5f', 'A non-scalar widget setting leaves its local stylesheet default intact.' );
$contains( $defaults, 'margin:-12px', 'Negative gutters use the matching defaults.' );
$contains(
	SiteOrigin\Widgets\ExtensionStyles::scope(
		'.heading{.font(@font, @weight);}',
		'garden',
		array(
			'font'   => 'Arial, Helvetica, sans-serif',
			'weight' => 'bold',
		)
	),
	'font-family:Arial, Helvetica, sans-serif;font-weight:bold',
	'Vendor font controls may pass a complete stack.'
);

$no_titles = array();
foreach ( Catalog::all() as $slug => $definition ) {
	$options = Catalog::widget( $slug )->widget_options;
	if ( isset( $options['panels_title'] ) && false === $options['panels_title'] ) {
		$no_titles[] = $slug;
	}
}
sort( $no_titles );
$check( $no_titles === array( 'author-box', 'blog', 'button-grid', 'features', 'hero', 'layout-slider', 'recent-posts', 'slider' ), 'Page Builder skips summary captions only on the eight matching 1.77.1 widget classes.' );

// The PHP renderer and React schema expose the same extension classes.
// A search should never change the selected identifiers.
foreach ( array( true, false ) as $search ) {
	foreach ( array( true, false ) as $multiple ) {
		$option_field = array(
			'type'              => 'select',
			'options'           => array(
				'0'     => 'No choice',
				'tree'  => 'Forest',
				'river' => 'River & stream',
			),
			'multiple'          => $multiple,
			'input_css_classes' => array( 'season compact', 'season', 'change-hook' ),
			'select2'           => $search,
		);
		$selected     = $multiple ? array( '0', 'river' ) : 'river';
		$control      = new SiteOrigin_Widget_Field_Select( 'destination', 'destination-input', 'route[terrain]', $option_field );
		$actual       = $control->sanitize( $selected );
		$check( $selected === $actual, 'Select fields preserve zero and scalar or multiple storage.' );
		$schema   = \SiteOrigin\Widgets\Assets::publicFields( array( 'destination' => $option_field ) )['destination'];
		$expected = array( 'season', 'compact', 'change-hook' );
		if ( $search ) {
			$expected[] = 'sow-select2';
		}
		$check( ! empty( $schema['select2'] ) === $search && $expected === $schema['input_css_classes'], 'Only explicitly searchable selects use the enhancement.' );
		ob_start();
		$control->render( $actual );
		$html = ob_get_clean();
		$tags = new WP_HTML_Tag_Processor( $html );
		$check( $tags->next_tag( 'select' ) && $tags->get_attribute( 'id' ) === 'destination-input' && $tags->get_attribute( 'name' ) === 'route[terrain]' . ( $multiple ? '[]' : '' ), 'Classic select names reflect their multiplicity.' );
		$check( explode( ' ', $tags->get_attribute( 'class' ) ) === array_merge( array( 'siteorigin-widget-input', 'siteorigin-widget-input-select' ), $expected ), 'Retain identifiers on a native PHP select.' );
		$chosen = array();
		while ( $tags->next_tag( 'option' ) ) {
			if ( null !== $tags->get_attribute( 'selected' ) ) {
				$chosen[] = $tags->get_attribute( 'value' );
			}
		}
		$check( (array) $selected === $chosen && false !== strpos( $html, 'River &amp; stream' ), 'Selected choices and escaped labels survive the native fallback.' );
	}
}

$schema = \SiteOrigin\Widgets\Assets::publicFields(
	array(
		'query' => array(
			'type'        => 'posts',
			'show_count'  => false,
			'posts_limit' => true,
			'fields'      => array(
				'posts_per_page'     => array(
					'default'  => 5,
					'label'    => 'Stories per page',
					'sanitize' => 'absint',
				),
				'post__in'           => array( 'remove' => true ),
				'tax_query_relation' => array(
					'label'   => 'Related terms',
					'options' => array(
						'OR'       => 'ANY',
						'AND'      => 'ALL',
						'callback' => static function () {},
					),
				),
			),
		),
	)
)['query'];
$check( ! $schema['show_count'] && $schema['posts_limit'], 'Posts fields can opt out of automatic counts or show their total cap.' );
$check( $schema['query_fields']['post__in']['remove'] && 5 === $schema['query_fields']['posts_per_page']['default'] && ! isset( $schema['query_fields']['posts_per_page']['sanitize'] ), 'Query control metadata excludes server-only callbacks.' );

$check(
	$schema['query_fields']['tax_query_relation']['options'] === array(
		'OR'  => 'ANY',
		'AND' => 'ALL',
	),
	'The public editor receives named posts options, with server-only callbacks excluded.'
);
$defined = \SiteOrigin\Widgets\Assets::publicFields(
	array(
		'posts' => array(
			'type'         => 'posts',
			'query_fields' => array(
				'orderby' => array(
					'options' => array(
						'ID'    => 'Post number',
						'title' => 'Page name',
					),
				),
			),
		),
	)
);
$check( $defined['posts']['query_fields']['orderby']['options']['ID'] === 'Post number', 'Externally configured query fields use the same option shape.' );

$visual_filter = static function ( $settings, $id ) {
	if ( $id === 'widget-sow-editor-1-text' ) {
		$settings['toolbar1']             = 'bold,italic';
		$settings['toolbar3']             = 'charmap';
		$settings['style_formats']        = '[{"title":"Caption","block":"p"}]';
		$settings['wordpress_adv_hidden'] = false;
		$settings['wpautop']              = false;
		$settings['empty_choice']         = '';
	}
	return $settings;
};
add_filter( 'user_can_richedit', '__return_true' );
add_filter( 'tiny_mce_before_init', $visual_filter, 10, 2 );
try {
	$visual = \SiteOrigin\Widgets\RichEditor::settings( 'widget-sow-editor-1-text', array() );
	$check( $visual['toolbar3'] === 'charmap' && $visual['toolbar1'] === 'bold,italic', 'Toolbar rows added by another plugin are retained.' );
	$check( $visual['wordpress_adv_hidden'] === false && $visual['wpautop'] === true && ! isset( $visual['empty_choice'] ), 'Only the explicit advanced-row visibility flag treats false as a configured value.' );
	$check( $visual['style_formats'][0]['block'] === 'p', 'A JSON formatting list reaches the visual editor as structured data.' );
	$check( ! \SiteOrigin\Widgets\RichEditor::settings( 'other', array( 'wpautop' => false ) )['wpautop'], 'Explicit field paragraph preferences are preserved.' );
	$control = new SiteOrigin_Widget_Field_TinyMCE( 'text', 'widget-sow-editor-1-text', 'widget-sow-editor[1][text]', array( 'label' => 'Article' ) );
	ob_start();
	$control->render( '<p>Walk & wait.</p>', array( 'text_selected_editor' => 'html' ) );
	$control_html = ob_get_clean();
	$contains( $control_html, '&lt;p&gt;Walk &amp; wait.&lt;/p&gt;', 'The PHP editor field renders the exact source in a textarea.' );
	$contains( $control_html, 'name="widget-sow-editor[1][text_selected_editor]"', 'The selected editor mode stays next to its field in the same widget.' );
	$tags = new WP_HTML_Tag_Processor( $control_html );
	$tags->next_tag( array( 'class_name' => 'sowb-mount' ) );
	$options = json_decode( $tags->get_attribute( 'data-editor-settings' ), true );
	$check( $options['selectedEditor'] === 'html' && $options['tinymce']['wordpress_adv_hidden'] === false, 'The dynamic and PHP forms share the filtered settings.' );
	$check( $options['tinymce']['toolbar3'] === 'charmap' && $options['tinymce']['wp_skip_init'] === false, 'Legacy editor hosts see the filtered toolbar and activation mode.' );
} finally {
	remove_filter( 'tiny_mce_before_init', $visual_filter );
	remove_filter( 'user_can_richedit', '__return_true' );
}
add_filter( 'user_can_richedit', '__return_false' );
try {
	$check( \SiteOrigin\Widgets\RichEditor::settings( 'widget-sow-editor-1-text', array() ) === array(), 'HTML-only users do not need visual editor settings.' );
} finally {
	remove_filter( 'user_can_richedit', '__return_false' );
}

$cta   = Catalog::widget( 'cta' );
$offer = $button->premium_teaser( 'Open %1$sPremium%2$s', 'plugin/tooltip' );
$contains( $offer, 'featured_plugin=so-widgets-bundle', 'Widget add-on links identify the bundle.' );
$contains( $offer, 'featured_addon=plugin%2Ftooltip', 'An add-on path retains its slash when URL encoded.' );
$contains( $offer, '>Premium</a>', 'Translatable positional placeholders wrap the label.' );
$contains( $cta->premium_teaser( 'Try %sPremium%s' ), '>Premium</a>', 'Unnumbered link slots work too.' );
$check( count( $button->get_form_teaser() ) === 2 && is_string( $cta->get_form_teaser() ), 'Extension hosts retain per-widget message shapes.' );
add_filter( 'siteorigin_premium_upgrade_teaser', '__return_false' );
ob_start();
$button->display_teaser_message();
$hidden = ob_get_clean();
remove_filter( 'siteorigin_premium_upgrade_teaser', '__return_false' );
$check( $hidden === '', 'Sites can turn off widget recommendations.' );
$custom_field = new class() {
	public $called = false;
	public function enqueue_scripts() {
		$this->called = true;
	}
};
$button->enqueue_field_scripts( array( $custom_field ) );
$check( $custom_field->called, 'Third-party fields can load their own scripts.' );
$manager = new SiteOrigin_Widgets_Widget_Manager();
$check( has_action( 'widgets_init', array( $manager, 'widgets_init' ) ) === 10, 'A separately instantiated widget manager hooks into WordPress.' );
remove_action( 'widgets_init', array( $manager, 'widgets_init' ) );

foreach ( array( 'accordion', 'tabs' ) as $group ) {
	$panel    = Catalog::widget( $group );
	$decorate = static function ( $text, $row, $instance ) {
		return $text . '<em>' . esc_html( $instance['caption'] . ' ' . $row['title'] ) . '</em>';
	};
	add_filter( 'siteorigin_widgets_' . $group . '_render_panel_content', $decorate, 10, 3 );
	ob_start();
	$panel->render_panel_content(
		array(
			'content_text' => '<strong>Be there</strong>',
			'title'        => 'Dawn',
		),
		array( 'caption' => 'Before' )
	);
	$output = ob_get_clean();
	remove_filter( 'siteorigin_widgets_' . $group . '_render_panel_content', $decorate );
	$check( $output === '<strong>Be there</strong><em>Before Dawn</em>', 'Direct panel output keeps extension context for ' . $group );
}
$feature_widget = Catalog::widget( 'features' );
$check(
	$feature_widget->calculate_feature_width(
		array(
			'feature_spacing' => '20px 8px',
			'per_row'         => 3,
		)
	) === 'calc(33.333% - 8px)',
	'Legacy width helper uses horizontal spacing and rounds to three decimals.'
);
$check( $feature_widget->get_feature_flex_direction( 'left' ) === 'row-reverse' && $feature_widget->get_feature_flex_direction( 'right' ) === 'row', 'Feature content directions retain the old item ordering.' );
$check( $feature_widget->get_feature_flex_direction( 'bottom' ) === 'column-reverse' && $feature_widget->get_feature_flex_direction( 'bottom', true ) === 'column', 'Bottom-aligned More text keeps a forward column.' );
$head = Catalog::widget( 'headline' )->html(
	array(
		'fittext'            => true,
		'fittext_compressor' => 1.25,
		'headline'           => array( 'text' => 'One' ),
	)
);
$contains( $head, 'so-widget-fittext-wrapper', 'Restore the responsive headline wrapper.' );
$check( substr_count( $head, 'data-fit-text-compressor="1.25"' ) === 1, 'Only one resize observer belongs to each responsive heading.' );
require_once SOW_BUNDLE_DIR . 'base/inc/color.php';
$expect_rgb = array( 20, 103, 172 );
$color      = new SiteOrigin_Widgets_Color_Object( '#1467ac' );
$check( $color->rgb === $expect_rgb && $color->hex === '#1467AC' && $color->red === 20, 'The theme color helper exposes the original channels and normalized hexadecimal form.' );
$check( SiteOrigin_Widgets_Color::hex2rgb( '#09A' ) === array( 0, 153, 170 ), 'Short colors expand by channel.' );
$check( SiteOrigin_Widgets_Color::float2hex( 0.5 ) === '#808080', 'Normalized gray uses rounded color channels.' );
$check( abs( $color->lum - 0.4250259221188436 ) < 0.000001 && abs( $color->hue - 0.5756578947 ) < 0.000001, 'Saved color offsets use fractional channels.' );
foreach ( array( $expect_rgb, array( 255, 0, 0 ), array( 0, 0, 0 ), array( 1, 2, 3 ), array( 170, 187, 204 ) ) as $rgb ) {
	$check( SiteOrigin_Widgets_Color::lab2rgb( SiteOrigin_Widgets_Color::rgb2lab( $rgb ) ) === $rgb, 'Lab preserves RGB endpoints and low values.' );
	$check( SiteOrigin_Widgets_Color::hsv2rgb( SiteOrigin_Widgets_Color::rgb2hsv( $rgb ) ) === $rgb, 'HSV preserves RGB endpoints and low values.' );
}
$other = new SiteOrigin_Widgets_Color_Object( '#ff9900' );
$check( abs( SiteOrigin_Widgets_Color_Object::distance( $color, $other ) - 1.2722492817 ) < 0.000001, 'Themes can compare normalized Lab distances.' );
$color->lum += 0.3;
$color->sat  = 0.7;
$color->hue  = 0.3;
$color->val  = 0.2;
$check( $color->rgb === array( 22, 51, 15 ) && $color->get_changed() === array( 'lum', 'sat', 'hue', 'val' ), 'Cross-space changes preserve the edit sequence.' );

$price = Catalog::widget( 'price-table' );
$check( $price->get_column_classes( array( 'featured' => true ), 0, array( array() ) ) === 'ow-pt-first ow-pt-last ow-pt-featured ow-pt-even', 'A one-column table is both first and last.' );
$check( $price->get_column_classes( array(), 1, array( array(), array() ) ) === 'ow-pt-last ow-pt-odd', 'Price column alternation is zero based.' );
ob_start();
$price->column_image(
	array(
		'image_fallback' => '/price.jpg',
		'image_alt'      => 'Compare',
	)
);
$contains( ob_get_clean(), 'alt="Compare"', 'Price Table output honors gallery alternative text.' );
$person = Catalog::widget( 'testimonial' );
$check(
	$person->testimonial_wrapper_class(
		array(
			'user_position' => 'right',
			'layout'        => 'side',
		)
	) === 'sow-user-right sow-layout-side',
	'Testimonial template classes retain both component names.'
);
$contains( $person->testimonial_user_image( 0, array( 'image' => array( 'image_shape' => 'square' ) ), '/guest.png' ), 'sow-image-shape-square', 'A local testimonial fallback can request a square frame.' );
foreach ( array( 'text_above', 'text_below', 'side' ) as $layout ) {
	$classes = $person->testimonial_wrapper_class(
		array(
			'user_position' => 'middle',
			'layout'        => $layout,
		)
	);
	$check( $classes === 'sow-user-middle sow-layout-' . str_replace( '_', '-', $layout ), 'The public testimonial wrapper maps underscores to hyphens.' );
}
	$check( 'sow-user- sow-layout-' === $person->testimonial_wrapper_class( array() ), 'Empty position and layout values do not imply a sidebar.' );
	$check( null === $person->testimonial_user_image( 0, array() ), 'Missing profile images do not create a frame.' );
	$portrait = $person->testimonial_user_image( 0, array( 'image' => array( 'image_shape' => 'round' ) ), '/guest.png' );
foreach ( array( 'sow-round-image-frame', 'background-image:', '/guest.png' ) as $fragment ) {
	$contains( $portrait, $fragment, 'An external testimonial template receives its circular image frame.' );
}
$map_widget = Catalog::widget( 'google-map' );
$check( $map_widget->get_map_type( array() ) === 'interactive' && $map_widget->get_map_type( array( 'settings' => array( 'map_type' => 'static' ) ) ) === 'static', 'The map type comes from the nested setting.' );
$plain_location = 'Cape &amp; Coast';
$map_values     = $map_widget::script_map_data(
	array(
		'address'         => $plain_location,
		'markerPositions' => array(
			array(
				'place' => $plain_location,
				'info'  => $plain_location,
			),
		),
		'directions'      => array(
			'origin'    => $plain_location,
			'waypoints' => array( array( 'location' => $plain_location ) ),
		),
	)
);
$check( $map_values['address'] === 'Cape & Coast' && $map_values['directions']['waypoints'][0]['location'] === 'Cape & Coast', 'Plain text arrives in the directions and address script slots.' );
$check( $map_values['markerPositions'][0]['place'] === 'Cape & Coast' && $map_values['markerPositions'][0]['info'] === $plain_location, 'Marker popup HTML remains separate from address decoding.' );
$location = SiteOrigin_Widget_Field_Factory::single()->create_field( 'center', array( 'type' => 'location' ), $map_widget );
$check( $location instanceof SiteOrigin_Widget_Field_Location, 'The PHP field factory recognizes map locations.' );

// 7443269d and 89725297 preserve scalar design settings including false.
$contact = Catalog::widget( 'contact' );
$check( SiteOrigin_Widgets_ContactForm_Widget::single() === $contact, 'The contact widget shares the active registry instance.' );
foreach ( array( '', '0', false, 0, 22, array( 'discard' ) ) as $setting ) {
	$data = array( 'design' => array( 'labels' => array( 'size' => $setting ) ) );
	$check( $contact->design_setting( $data, 'labels', 'size', 'none' ) === ( is_scalar( $setting ) ? $setting : 'none' ), 'The template design reader preserves scalar data and has a fallback.' );
}
$check( $contact->name_from_label( 'Héllö Café!' ) === 'hello-cafe-1', 'Contact labels use WordPress slugs.' );
$check( $contact->name_from_label( 'Héllö Café!' ) === 'hello-cafe-2', 'Repeated labels are numbered.' );
$check( $contact->name_from_label( 'Héllö Café!', array( 'hello-cafe-7' => 'Mornings' ) ) === 'hello-cafe-7', 'Older templates can resolve posted keys.' );
$check( $contact->name_from_label( '東京' ) === sanitize_title( '東京' ) . '-1', 'WordPress non-Latin field keys are preserved.' );
$check( $contact->sanitize_multiple_emails( 'a@example.test, b@example.test; c@example.test' ) === 'a@example.test,b@example.test,c@example.test', 'Separate destinations are never joined into one.' );
$check( $contact::sanitize_header( "  A   message \r\n today " ) === 'A message today', 'Headers use one line of text.' );
$check( $contact->encode_brackets( 'Ask [when]' ) === 'Ask &#x5B;when&#x5D;', 'Templates can protect literal brackets from shortcode passes.' );
$check(
	count( $contact->validate_mail( array() ) ) === 2 && empty(
		$contact->validate_mail(
			array(
				'email'   => 'visitor@example.test',
				'subject' => '',
			)
		)
	),
	'Mail validation distinguishes a missing subject from an empty one.'
);
$check( SiteOrigin_Widgets_ContactForm_Widget::DESIGN_SECTIONS === array( 'container', 'labels', 'fields', 'descriptions', 'errors', 'submit', 'focus', 'success' ), 'Theme code can enumerate the original contact design sections.' );
$check( $contact->contact_form_action( array() ) === false, 'The template action returns false outside a matching submission.' );
$verification = array(
	'site_key'    => 'public',
	'secret_key'  => 'fixture',
	'use_captcha' => 'v2',
);
$check( $contact::is_recaptcha_enabled( $verification ) && ! $contact::is_recaptcha_enabled( $verification, true ), 'Version 2 does not require version 3.' );
$verification = array(
	'site_key_v3'   => 'public',
	'secret_key_v3' => 'fixture',
	'use_captcha'   => 'v3',
);
$check( $contact::is_recaptcha_enabled( $verification ) && $contact::is_recaptcha_enabled( $verification, true ), 'Version 3 uses its matching pair.' );
$field = array(
	'label'       => 'City',
	'type'        => 'text',
	'name'        => 'city-7',
	'value'       => 'Salt River',
	'description' => 'Near the sea',
	'required'    => array( 'required' => true ),
);
ob_start();
$contact->render_form_field( $field, array( 'city-7' => 'Choose one' ), 'left', array(), true );
$public_field = ob_get_clean();
$contains( $public_field, 'for="sow-contact-form-field-city-7"', 'Template labels target an explicit field name.' );
$contains( $public_field, 'aria-describedby="sow-contact-form-field-city-7-description sow-contact-form-field-city-7-error"', 'Descriptions and validation messages remain connected.' );
$contains( $public_field, 'value="Salt River"', 'Template fields can be prefilled.' );
$contains( $public_field, 'sow-form-field-label-left', 'Template styles can address individual label positions.' );
$contains( $public_field, 'sow-form-field-required', 'Required fields support the optional indicator.' );
$form_results  = array();
$render_fields = static function ( $output, $fields, $result ) use ( &$form_results ) {
	$form_results[] = $result;
	return '<p>' . esc_html( $fields[0]['label'] ) . ' replaced</p>';
};
add_filter( 'siteorigin_widgets_contact_form_field_output', $render_fields, 10, 3 );
try {
	ob_start();
	$contact->render_form_fields( array( $field ), array(), array() );
	$check( ob_get_clean() === '<p>City replaced</p>', 'A template can replace the generated fields.' );
	ob_start();
	$contact->render_form_fields( array( $field ), false, array() );
	ob_end_clean();
	$contains( $contact->html( array( 'fields' => array( $field ) ) ), '<p>City replaced</p>', 'The same field override fires on the live form.' );
	$check( array( array(), false, false ) === $form_results, 'Template callers can pass an empty result record or the initial false value without changing its type.' );
} finally {
	remove_filter( 'siteorigin_widgets_contact_form_field_output', $render_fields );
}

// 9164f8b2, fa749205 and dc830ed1. Site-wide preferences also govern
// templates embedded in pages that never opened the global settings screen.
$option               = 'pre_option_so_widget_settings[' . get_class( $contact ) . ']';
$preferences          = static function () {
	return array(
		'responsive_breakpoint' => '46em',
		'scrollto'              => false,
	);
};
$submit_customization = static function ( $variables ) {
	$variables['submit_attributes']['aria-label'] = 'Send this question';
	return $variables;
};
add_filter( $option, $preferences );
add_filter( 'siteorigin_widgets_template_variables_sow-contact-form', $submit_customization );
try {
	$input = array(
		'settings' => array( 'submit_id' => 'send-by-sea' ),
		'design'   => array( 'labels' => array( 'position' => 'right' ) ),
		'spam'     => array(
			'recaptcha' => array(
				'use_captcha' => 'v2',
				'site_key'    => 'example-site',
				'secret_key'  => 'fixture-only',
			),
		),
	);
	$vars  = $contact->get_template_variables( $input, array() );
	$check( $vars['recaptcha'] && $vars['recaptcha_v2']['sitekey'] === 'example-site' && $vars['result'] === false, 'Public contact template settings distinguish the site key and submission result.' );
	$check( strpos( wp_json_encode( $vars ), 'fixture-only' ) === false, 'The verification key remains internal.' );
	$markup = $contact->html( $input );
	$contains( $markup, 'data-scroll="0"', 'Global scroll suppression reaches the widget.' );
	$contains( $markup, 'id="send-by-sea"', 'The configured button ID is rendered.' );
	$contains( $markup, 'aria-label="Send this question"', 'Templates can customize submit attributes.' );
	ob_start();
	SiteOrigin\Widgets\Css::flush();
	$styles = ob_get_clean();
	$contains( $styles, '@media(min-width:46em)', 'The form breakpoint respects a site-specific relative length.' );
	$contains( $styles, 'flex-direction:row-reverse', 'The selected label position determines the wide layout.' );
	$contains( $styles, 'max-width:var(--sow-field-max,100%)', 'The relative breakpoint also determines when a field uses its configured width.' );
	$input['fields']         = array(
		array(
			'label' => 'Departure',
			'type'  => 'text',
		),
	);
	$input['design']         = array( 'fields' => array( 'max_width' => '170px' ) );
	list( $preview, $media ) = SiteOrigin\Widgets\Responsive::preview(
		static function () use ( $contact, $input ) {
			return $contact->html( $input );
		}
	);
	$contains( $preview, '--sow-field-max:170px', 'The field keeps its desktop width even with the default label position.' );
	$contains( $media, '@media(min-width:46em)', 'The custom form width reaches a normal block preview.' );
	$contains( $media, '@container sowb-preview (width < 46em)', 'The phone preview clears wide declarations on narrower canvases.' );
} finally {
	remove_filter( $option, $preferences );
	remove_filter( 'siteorigin_widgets_template_variables_sow-contact-form', $submit_customization );
}

// a0866025, f931cbd3 and 61c363c3. A custom public control has a
// dedicated loading group and can reuse the field attribute filter.
$prefixes         = static function ( $list ) {
	$list[] = 'Coastal_Contact_Field_';
	return $list;
};
$directories      = static function ( $paths ) {
	$paths[] = __DIR__ . '/fixtures/contact';
	return $paths;
};
$field_attributes = static function ( $attributes, $type, $options ) {
	$attributes['data-visit'] = $type . '-' . $options['field_name'];
	return $attributes;
};
add_filter( 'siteorigin_widgets_contact_form_field_class_prefixes', $prefixes );
add_filter( 'siteorigin_widgets_contact_form_field_class_paths', $directories );
add_filter( 'siteorigin_widgets_contact_field_attr', $field_attributes, 10, 3 );
try {
	$row  = array(
		'label'       => 'Arrival',
		'description' => 'Local time',
		'type'        => 'arrival-time',
	);
	$view = $contact->html( array( 'fields' => array( $row ) ) );
	$contains( $view, '<input type="time" name="arrival-1"', 'An extension class can render its own field type.' );
	$contains( $view, 'data-visit="arrival-time-arrival-1"', 'Custom controls use the contact attribute filter.' );
	$contains( $view, '-arrival-1-description"', 'The custom control receives the description ID.' );
	$check( class_exists( 'Coastal_Contact_Field_Arrival_Time', false ), 'The extension class was loaded through its path.' );
	foreach ( array( 'text', 'number', 'email', 'tel', 'textarea', 'subject', 'name', 'select', 'radio', 'checkboxes' ) as $type ) {
		$options       = array(
			'field'            => array(
				'type'     => $type,
				'readonly' => true,
				'label'    => 'Place',
				'options'  => array( array( 'value' => 'Bay' ) ),
			),
			'field_name'       => 'place',
			'field_id'         => 'coastal-choice',
			'label'            => 'Place',
			'show_placeholder' => true,
			'value'            => 'Bay',
		);
		$control_class = 'SiteOrigin_Widget_ContactForm_Field_' . ucfirst( $type );
		$control       = new $control_class( $options );
		ob_start();
		$control->render();
		$markup = ob_get_clean();
		$contains( $markup, 'id="coastal-choice"', 'The ' . $type . ' control has an addressable ID.' );
		$contains( $markup, 'data-visit=', 'Extensions can decorate the ' . $type . ' input.' );
		if ( $type === 'text' ) {
			$contains( $markup, ' readonly', 'An extension can mark a prefilled answer as read-only.' );
		}
		if ( $type === 'select' ) {
			$contains( $markup, '<option value="">Place</option>', 'The inside label supplies an optional dropdown placeholder.' );
			$options['field']['multiple_select'] = true;
			ob_start();
			$control->render_field( $options );
			$multiple = ob_get_clean();
			$check( strpos( $multiple, '<option value=""' ) === false && strpos( $multiple, 'name="place[]"' ) !== false, 'Multiple selections keep a list without an empty option.' );
		}
	}
} finally {
	remove_filter( 'siteorigin_widgets_contact_form_field_class_prefixes', $prefixes );
	remove_filter( 'siteorigin_widgets_contact_form_field_class_paths', $directories );
	remove_filter( 'siteorigin_widgets_contact_field_attr', $field_attributes );
}

// f192ae07 and 7b8ad023. Allow JSON animation attachments for the enabled
// player without changing another plugin's JSON policy.
$player = Catalog::widget( 'lottie-player' );
$check( $player->add_json_mime( array() )['json'] === 'text/plain', 'The public helper can interpret the original attachment metadata.' );
$toggle       = true;
$state        = static function ( $widgets ) use ( &$toggle ) {
	$widgets['lottie-player'] = $toggle;
	return $widgets;
};
$foreign      = static function ( $formats ) {
	$formats['json'] = 'application/json';
	return $formats;
};
$motion       = __DIR__ . '/fixtures/motion.json';
$upload       = array(
	'name'     => 'motion.json',
	'tmp_name' => $motion,
	'error'    => 0,
);
$other_format = array( 'tmp_name' => __DIR__ . '/../schema/button.json' ) + $upload;
add_filter( 'siteorigin_widgets_active_widgets', $state, 900 );
try {
	$check( wp_check_filetype( 'motion.json' )['type'] === 'application/json', 'The active widget registers the detected MIME type.' );
	$check( wp_check_filetype_and_ext( $motion, 'motion.json' )['ext'] === 'json', 'Core accepts the local Lottie animation.' );
	foreach ( array( 'wp_handle_upload_prefilter', 'wp_handle_sideload_prefilter' ) as $hook ) {
		$check( apply_filters( $hook, $upload ) === $upload, 'Normal Lottie data reaches WordPress file handling.' );
		$check( ! empty( apply_filters( $hook, $other_format )['error'] ), 'A non-animation JSON schema is outside the player upload scope.' );
	}
	$toggle = false;
	$check( ! wp_check_filetype( 'motion.json' )['ext'], 'A disabled player does not enable new uploads.' );
	$toggle = true;
	wp_set_current_user( 0 );
	$check( ! wp_check_filetype( 'motion.json' )['ext'], 'The upload policy requires WordPress upload permissions.' );
	wp_set_current_user( $user );
	add_filter( 'upload_mimes', $foreign, 20 );
	$check( apply_filters( 'wp_handle_upload_prefilter', $other_format ) === $other_format, 'An independent JSON provider retains its own handling.' );
} finally {
	remove_filter( 'upload_mimes', $foreign, 20 );
	remove_filter( 'siteorigin_widgets_active_widgets', $state, 900 );
	wp_set_current_user( $user );
}
$playback = static function ( $variables ) {
	$variables['attributes']['autoplay'] = true;
	$variables['attributes']['loop']     = false;
	return $variables;
};
add_filter( 'siteorigin_widgets_template_variables_sow-lottie-player', $playback );
try {
	$markup = $player->html( array( 'file_fallback' => home_url( '/motion.json' ) ) );
	$contains( $markup, 'data-loop="0"', 'The template attribute filter can disable repeat.' );
	$contains( $markup, 'data-autoplay="1"', 'The template attribute filter can enable playback.' );
} finally {
	remove_filter( 'siteorigin_widgets_template_variables_sow-lottie-player', $playback );
}

// 4708fd4d, 729d5e7e, 52085e69. Keep palette order and explicit opt-outs.
$theme_palette = null;
$add_color     = static function ( $colors ) use ( &$theme_palette ) {
	$theme_palette = $colors;
	$colors[]      = '#113355';
	return $colors;
};
add_filter( 'siteorigin_widget_color_palette', $add_color, 20 );
try {
	$field  = array(
		'type'     => 'color',
		'alpha'    => true,
		'palettes' => array( '#113355', '#755049' ),
		'default'  => '#3fa',
	);
	$colors = SiteOrigin\Widgets\Assets::palette( $field['palettes'] );
	$check( is_array( $theme_palette ) && array_slice( $colors, 0, count( $theme_palette ) ) === $theme_palette, 'Theme colors keep their order before extension swatches.' );
	$check( count( array_keys( $colors, '#113355', true ) ) === 1 && in_array( '#755049', $colors, true ), 'Field and extension colors combine without duplicate entries.' );
	$enabled = SiteOrigin_Widget_Field_Factory::single()->create_field( 'sea', $field, $button );
	ob_start();
	$enabled->render( '#0088ff00' );
	$input = new WP_HTML_Tag_Processor( ob_get_clean() );
	$check( $input->next_tag( 'input' ) && json_decode( $input->get_attribute( 'data-palettes' ), true ) === $colors, 'The PHP color input exposes the same palette.' );
	$check( $input->get_attribute( 'data-alpha-enabled' ) === 'true' && $input->get_attribute( 'data-default-color' ) === '#3fa', 'Alpha-capable color fields retain their reset value.' );
	$check( $enabled->sanitize( '#0088ff00' ) === '#0088ff00' && $enabled->sanitize( 'rgba(0, 0, 0, 0)' ) === 'rgba(0, 0, 0, 0)', 'Transparent channels survive sanitization.' );
	$field['palettes'] = false;
	$hidden            = SiteOrigin_Widget_Field_Factory::single()->create_field( 'dawn', $field, $button );
	ob_start();
	$hidden->render( '' );
	$contains( ob_get_clean(), 'data-palettes="false"', 'A field can opt out of palette rendering.' );
	$schema = SiteOrigin\Widgets\Assets::publicFields( array( 'dawn' => $field ) );
	$check( $schema['dawn']['palettes'] === false && $schema['dawn']['alpha'] === true, 'Editor schemas retain both palette and opacity preferences.' );
} finally {
	remove_filter( 'siteorigin_widget_color_palette', $add_color, 20 );
}

// c8d81240, a15dc0df and 1bc7dd4c. Load real gettext metadata after the
// widgets have already been used. Preserve keys and user-entered text.
$original_label = Catalog::schema( 'editor' )['text']['label'];
$source         = __DIR__ . '/fixtures/locale/so-widgets-bundle-fr_FR.mo';
$check( load_textdomain( 'so-widgets-bundle', $source, determine_locale() ), 'WordPress loads the local test catalog.' );
try {
	$check( Catalog::schema( 'editor' )['text']['label'] === 'Texte', 'The previously cached schema honors the loaded domain.' );
	$check( Catalog::all()['editor'][2] === 'Éditeur SiteOrigin', 'The registry also refreshes its widget name.' );
	$schema = $button->form_options();
	$check( $schema['design']['label'] === 'Apparence et mise en page', 'Nested groups keep their translated label.' );
	$align = $schema['design']['fields']['align'];
	$check( $align['options']['center'] === 'Centrer' && $align['default'] === 'center', 'A translated choice still stores its original key.' );
	$input       = array(
		'text'   => 'Text',
		'design' => array( 'align' => 'center' ),
	);
	$saved_value = $button->update_without_saving( $input );
	$check( $saved_value['design']['align'] === 'center' && $saved_value['text'] === 'Text', 'User text is independent of a matching translatable label.' );
	$check( Catalog::schema( 'contact' )['settings']['fields']['submit_text']['default'] === 'Nous contacter', 'Localized defaults are available to newly created fields.' );
	$contains( $contact->html( array( 'settings' => array( 'submit_text' => 'Contact Us' ) ) ), '>Contact Us</button>', 'Existing custom submit text survives a matching translated default.' );
} finally {
	unload_textdomain( 'so-widgets-bundle', true );
}
$check( Catalog::schema( 'editor' )['text']['label'] === $original_label, 'Changing languages clears previously translated field labels.' );
$dates = Catalog::schema( 'recent-posts' )['recent_settings']['fields']['date_output_format']['options'];
$check( strpos( $dates[''], wp_date( get_option( 'date_format' ) ) ) !== false && strpos( $dates['Y-m-d'], wp_date( 'Y-m-d' ) ) !== false, 'Date examples use today in the site timezone.' );

// 6da5ec2e, 8da8589c, 7083d304 and a02fb743. Preserve historical aliases
// while keeping the current names that were intentionally never remapped.
$fonts      = SiteOrigin_Widget_Field_Icon::get_icon_families();
$style_sets = SiteOrigin_Widget_Field_Icon::get_icon_families_styles( $fonts );
$check( isset( $style_sets['fontawesome']['sow-fab'], $style_sets['materialicons']['sowm-round'] ), 'Icon families publish their supported variants.' );
$check( ! isset( $style_sets['typicons'] ), 'An unstyled icon family has no style selector.' );
$parts = SiteOrigin_Widget_Field_Icon::get_value_parts( 'fontawesome-sow-far-address-book', $style_sets );
$check(
	$parts === array(
		'family' => 'fontawesome',
		'style'  => 'sow-far',
		'icon'   => 'address-book',
	),
	'Both the icon and style can contain hyphens.'
);
$parts = SiteOrigin_Widget_Field_Icon::get_value_parts( 'fontawesome-circle-o' );
$check( $parts['icon'] === 'circle' && $parts['style'] === 'sow-far', 'An older outline suffix selects the regular font.' );
foreach ( array( 'gear', 'gears', 'shield' ) as $name ) {
	$parts = SiteOrigin_Widget_Field_Icon::get_value_parts( 'fontawesome-' . $name );
	$check( $parts['icon'] === $name, 'Keep the unmigrated icon named ' . $name );
}
$aliases = json_decode( file_get_contents( SOW_BUNDLE_DIR . 'assets/fonts/fontawesome-aliases.json' ), true );
$missing = array();
foreach ( array_keys( $aliases ) as $name ) {
	if ( ! siteorigin_widget_get_icon( 'fontawesome-' . $name ) ) {
		$missing[] = $name;
	}
}
$check( count( $aliases ) >= 680 && ! $missing, 'Every listed historic icon resolves to a current glyph.' );
$check( siteorigin_widget_get_icon( 'fontawesome-arrow-circle-o-down' ) === siteorigin_widget_get_icon( 'fontawesome-sow-far-circle-down' ), 'An outline arrow survives two successive icon renames.' );
$check( siteorigin_widget_get_icon( 'fontawesome-facebook' ) === siteorigin_widget_get_icon( 'fontawesome-sow-fab-facebook-f' ), 'A brand icon uses the installed brand font.' );
$check( siteorigin_widget_get_icon( 'fontawesome-globe-europe' ) === siteorigin_widget_get_icon( 'fontawesome-earth-europe' ), 'Old intermediate names resolve to the shipped font even when the spelling changed.' );
add_filter( 'siteorigin_widgets_icon_families', '__return_empty_array', 100 );
try {
	$check( SiteOrigin_Widget_Field_Icon::get_icon_families() === array() && ! SiteOrigin\Widgets\Icons::editor()['families'], 'An extension can remove all picker families without breaking the editor.' );
} finally {
	remove_filter( 'siteorigin_widgets_icon_families', '__return_empty_array', 100 );
}

$editor_id      = 'widget-sow-editor-1-text';
$editor_options = array(
	'button_filters' => array(
		'mce_buttons'        => static function ( $buttons, $id ) use ( $editor_id ) {
			return $id === $editor_id ? array( 'bold', 'fullscreen' ) : $buttons;
		},
		'mce_buttons_2'      => static function () {
			return array( 'undo', 'redo' );
		},
		'quicktags_settings' => static function ( $settings, $id ) use ( $editor_id ) {
			return $id === $editor_id ? array( 'buttons' => 'strong,code,dfw' ) : $settings;
		},
	),
);
$editor_field   = new SiteOrigin_Widget_Field_TinyMCE( 'text', $editor_id, $editor_id, $editor_options );
$check( $editor_field->mce_buttons( array( 'italic' ), $editor_id ) === array( 'bold', 'fullscreen' ), 'A widget can provide local toolbar callbacks.' );
$check( $editor_field->mce_buttons_3( array( 'italic' ), $editor_id ) === null, 'Absent toolbar callbacks leave global defaults intact.' );
$check(
	$editor_field->mce_buttons_filter( array( 'italic', 'fullscreen', 'dfw' ), $editor_id ) === array(
		'italic',
		2 => 'dfw',
	),
	'Classic visual toolbar preserves custom controls and key order.'
);
$check( $editor_field->quicktags_settings( array( 'buttons' => 'strong,dfw,code,fullscreen' ), $editor_id ) === array( 'buttons' => 'strong,code' ), 'Popup editors omit full-screen controls in source mode.' );
$wc_buttons  = array( 'old', '|', 'woocommerce_shortcodes' );
$wpc_buttons = array( 'old', 'wpc_shortcodes_button', 'wpcfontAwesomeGlyphSelect' );
$check( $editor_field->register_wc_shortcodes_button( array( 'old' ) ) === $wc_buttons && $editor_field->register_wc_shortcodes_button( $wc_buttons ) === $wc_buttons, 'WooCommerce Shortcodes buttons register once.' );
$check( $editor_field->register_wpc_shortcodes_button( array( 'old' ) ) === $wpc_buttons && $editor_field->register_wpc_shortcodes_button( $wpc_buttons ) === $wpc_buttons, 'WP Canvas buttons register once.' );
$local_plugins = array(
	'woocommerce_shortcodes' => plugins_url( 'local/wc.js' ),
	'wpc_shortcodes'         => plugins_url( 'local/canvas.js' ),
	'wpc_font_awesome'       => plugins_url( 'local/icon.js' ),
);
$check( $editor_field->add_wc_shortcodes_plugin( $local_plugins ) === $local_plugins && $editor_field->add_wpc_shortcodes_plugin( $local_plugins ) === $local_plugins, 'The button adapters preserve user-specified plugin resources.' );
add_filter( 'user_can_richedit', '__return_true' );
$toolbar = \SiteOrigin\Widgets\RichEditor::settings( $editor_id, $editor_options );
$check( $toolbar['toolbar1'] === 'bold' && $toolbar['toolbar2'] === 'undo,redo', 'The editor supports callbacks on individual rows.' );
$check( \SiteOrigin\Widgets\RichEditor::quicktags( $editor_id, $editor_options ) === array( 'strong', 'code' ), 'The source toolbar supports local callbacks.' );
$adjacent = \SiteOrigin\Widgets\RichEditor::settings( $editor_id . '-other', array() );
$check( strpos( $adjacent['toolbar1'], 'italic' ) !== false && $adjacent['toolbar2'] !== 'undo,redo', 'A field callback affects its own editor only.' );
remove_filter( 'user_can_richedit', '__return_true' );
$check( contactform_fields_class_paths( array( 'local-contact-fields' ) ) === array( 'local-contact-fields' ), 'Contact field setup preserves extension paths.' );

$encoded_text  = '<p><span data-font-info="{&quot;font&quot;:&quot;Work Sans&quot;}">Rock &amp; Tide &#8212; &#x2605;</span></p>';
$editor_widget = Catalog::widget( 'editor' );
ob_start();
$editor_widget->form( array( 'text' => $encoded_text ) );
$editor_markup = ob_get_clean();
$check( preg_match( '/class="sowb-value"[^>]* value="([^"]+)"/', $editor_markup, $matches ), 'Classic widget markup includes the saved value.' );
$editor_json = html_entity_decode( $matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8' );
$check( json_decode( $editor_json, true )['text'] === $encoded_text, 'A browser pass over JSON preserves named, numeric and hexadecimal entities.' );
$check( $editor_widget->update( array( '_sow_data' => $editor_json ), array() )['text'] === $encoded_text, 'The legacy widget update path keeps formatted text exactly.' );

$blog_widget   = Catalog::widget( 'blog' );
$recent_widget = Catalog::widget( 'recent-posts' );
$check( $recent_widget->exclude_from_widgets_block_cache( false, get_class( $recent_widget ) ) && ! $recent_widget->exclude_from_widgets_block_cache( false, $recent_widget->id_base ), 'Recent Posts identifies the cache exception by its PHP class.' );
$check( $recent_widget->exclude_from_widgets_block_cache( true, 'WP_Widget_Text' ), 'Other plugins can still exclude their own classes.' );
$existing_sizes  = wp_get_additional_image_sizes();
$requested_sizes = null;
$custom_sizes    = static function ( $sizes ) use ( &$requested_sizes ) {
	$requested_sizes = $sizes;
	return array(
		'grid'  => array( 440, 271 ),
		'coast' => array( 512, 0 ),
	);
};
add_filter( 'siteorigin_widgets_blog_image_sizes', $custom_sizes );
try {
	$blog_widget->register_image_sizes();
	$check(
		$requested_sizes === array(
			'portfolio' => array( 375, 375 ),
			'grid'      => array( 720, 480 ),
			'alternate' => array( 950, 630 ),
		),
		'A theme can override all named Blog crops.'
	);
	$check(
		siteorigin_widgets_get_image_size( 'sow-blog-grid' ) === array(
			'width'  => 440,
			'height' => 271,
			'crop'   => true,
		),
		'A theme can resize Blog grid images.'
	);
	$check(
		siteorigin_widgets_get_image_size( 'sow-blog-coast' ) === array(
			'width'  => 512,
			'height' => 0,
			'crop'   => true,
		),
		'A theme can provide additional Blog crops.'
	);
} finally {
	remove_filter( 'siteorigin_widgets_blog_image_sizes', $custom_sizes );
	foreach ( array( 'sow-blog-grid', 'sow-blog-coast' ) as $name ) {
		if ( ! isset( $existing_sizes[ $name ] ) ) {
			remove_image_size( $name );
			continue;
		}
		$size = $existing_sizes[ $name ];
		add_image_size( $name, $size['width'], $size['height'], $size['crop'] );
	}
}

// Public style names, variable order and units from the 1.77.1 test site.
// Older pagination links address these exact presentation identifiers.
$theme_breakpoint = static function () {
	return array( 'responsive_breakpoint' => '780px' );
};
$settings_option  = 'pre_option_so_widget_settings[SiteOrigin_Widget_Blog_Widget]';
add_filter( $settings_option, $theme_breakpoint );
try {
	$styles = array(
		'standard'  => '86ec3c690dbd',
		'grid'      => '04644a605259',
		'alternate' => '86ec3c690dbd',
		'offset'    => 'c84c62cf1cf8',
		'masonry'   => 'ea5a2a974d1f',
		'portfolio' => 'b4efbc81f55d',
	);
	foreach ( $styles as $layout => $style_id ) {
		$raw   = array(
			'template' => $layout,
			'settings' => array(
				'columns'           => 3,
				'filter_categories' => true,
			),
		);
		$style = $blog_widget->add_defaults( $blog_widget->get_widget_form(), $raw );
		$check( $blog_widget->get_style_name( $style ) === $layout, 'The style helper identifies the ' . $layout . ' template.' );
		$check( $blog_widget->get_style_hash( $style ) === $style_id, 'Previously generated ' . $layout . ' pagination identifiers must be readable.' );
	}
	require __DIR__ . '/fixtures/blog-bookmarks.php';
	// Numeric style choices are part of the old query string. These were
	// observed on a fresh release installation with three style profiles.
	$variants  = array(
		array(
			'title'      => array( 'font' => 'Georgia' ),
			'pagination' => array( 'border_radius' => 7 ),
		),
		array(
			'title'      => array( 'font' => 'default' ),
			'meta'       => array( 'font' => 'default' ),
			'pagination' => array(
				'link_margin'   => 0,
				'border_radius' => 0,
			),
		),
		array(
			'title'      => array(
				'font'      => 'Lato:700italic',
				'font_size' => 23,
			),
			'pagination' => array(
				'link_margin'   => 12,
				'border_radius' => 12,
			),
		),
	);
	$bookmarks = array(
		'standard'  => array( 'dc2cacae7156', 'd1007da4488c', 'f89657103c76' ),
		'grid'      => array( '9de22ba8fb78', '95551c59a2cd', '19408376cf89' ),
		'alternate' => array( 'dc2cacae7156', 'd1007da4488c', 'f89657103c76' ),
		'offset'    => array( 'e764901aae42', '2291c4aebdf5', '6cbbaeb06f2c' ),
		'masonry'   => array( '2e9f4b4b72f1', '42e80f42e1a2', '06e4ea0ca600' ),
		'portfolio' => array( '09dc8a9fe3cd', '2f4ef1df9e4c', 'c537b376dcec' ),
	);
	foreach ( $bookmarks as $layout => $known ) {
		foreach ( $variants as $index => $design ) {
			$input = array(
				'template' => $layout,
				'settings' => array(
					'columns'           => 3,
					'filter_categories' => true,
				),
				'design'   => $design,
			);
			$data  = $blog_widget->add_defaults( $blog_widget->get_widget_form(), $input );
			$check( $blog_widget->get_style_hash( $data ) === $known[ $index ], 'Old pagination bookmark for ' . $layout . ' numeric profile ' . $index );
		}
	}
	$style['template']                = 'grid';
	$style['design']['title']['font'] = 'Lato:700italic';
	$variables                        = $blog_widget->get_less_variables( $style );
	$check( $variables['title_font'] === 'Lato' && $variables['title_font_weight'] === '700' && $variables['title_font_style'] === 'italic', 'The old Blog style filter receives the family, weight and style.' );
	$check( $variables['column_spacing'] === '1.5%' && $variables['pagination_link_margin_offset'] === '-8px', 'Blog measurements use the units expected in custom CSS.' );
} finally {
	remove_filter( $settings_option, $theme_breakpoint );
}

foreach ( array( 'lessc.inc', 'less-functions', 'less-value-guard' ) as $path ) {
	require_once SOW_BUNDLE_DIR . 'base/inc/' . $path . '.php';
}
$guard = SiteOrigin_Widgets_Less_Value_Guard::class;
foreach ( array( '1px 2px', '1em', '#1e4567', 'rgba(10, 20, 30, 0.3)', 'bold', 'Open Sans', 'Georgia, serif', true, false, 0, '', 'var(--blue)', 'calc(1em + 3px)' ) as $value ) {
	$check( $guard::check_variable( $value ) === true, 'A supported style setting is a single scalar value.' );
}
$check( $guard::check_variable( null ) === 'not scalar', 'A missing value retains its historical diagnostic.' );
$check( $guard::check_mixin_argument( 'font_size', '14px' ) === true, 'A named extension argument accepts a measurement.' );
$check( $guard::check_mixin_call( '(@name:blue,@color:rgb(5, 6, 7));', array( 'name', 'color' ) ) === true, 'Commas in the color belong to the named value.' );
$check( is_string( $guard::check_mixin_call( '(@color:blue, @name:guide);', array( 'name', 'color' ) ) ), 'A call with a different signature reports a reason.' );
$check( $guard::check_stylesheet( '.guide { color:#216a7b; &:hover {color:#123;} }' ) === true, 'Nested local styles fit the declaration reader.' );
$check( is_string( $guard::check_stylesheet( '.guide { color:#216a7b;' ) ), 'An incomplete stylesheet is outside the declaration language.' );
$guard::refused( $button, 'padding', 'empty' );
$compiler = new SiteOrigin_LessC();
$compiler->setVariables( array( 'primary' => '#216a7b' ) );
$style = $compiler->compile( '@primary: #333; .guide { color:@primary; .detail { top:0; } & when not (@primary = default) { &::after { content:""; background:@primary; } } }' );
$contains( $style, '.guide{color:#216a7b}', 'Old compiler callers can supply their palette without a wrapper.' );
$contains( $style, '.guide .detail{top:0}', 'Legacy extension stylesheet nesting is preserved.' );
$contains( $style, '.guide::after{content:"";background:#216a7b}', 'Optional decorative pseudo-elements appear when configured.' );
$compiler->unsetVariable( 'primary' );
$check( $compiler->parse( '@primary: #333; .guide { color:@primary; }' ) === '.guide{color:#333}', 'Unsetting a palette override restores stylesheet defaults.' );
$helper = new SiteOrigin_Widgets_Less_Functions( $button, array() );
$helper->registerFunctions( $compiler );
$check( $helper->length( array( 'list', ',', array( '1px', '2px' ) ) ) === 2, 'Old styles can query a list length.' );
$flags = static function () {
	return array(
		'enabled'  => true,
		'disabled' => false,
	);
};
add_filter( 'siteorigin_widgets_wrapper_data_sow-button', $flags );
try {
	$wrapped = $button->html( array( 'text' => 'View the river' ) );
	$contains( $wrapped, 'data-enabled="1"', 'A true wrapper flag is available to legacy scripts.' );
	$contains( $wrapped, 'data-disabled="0"', 'A false wrapper flag remains explicit.' );
} finally {
	remove_filter( 'siteorigin_widgets_wrapper_data_sow-button', $flags );
}

// Signatures were observed via public reflection on a fully enabled 1.77.1 WordPress installation.
// PHP 8 consumers can pass named arguments. Do not silently rename, reorder, or require an optional value.
$contracts = json_decode( file_get_contents( __DIR__ . '/fixtures/public-api.json' ), true );
$check( count( $contracts['classes'] ) === 96 && count( $contracts['functions'] ) === 58, 'Complete legacy interface inventory.' );
$verify_signature = static function ( $spec, $class = null ) use ( $check ) {
	if ( ! preg_match( '/^(static )?(\w+)\((.*)\)$/D', $spec, $parts ) ) {
		throw new RuntimeException( 'Unknown contract ' . $spec );
	}
	$name     = $parts[2];
	$expected = $parts[3] !== '' ? explode( ',', $parts[3] ) : array();
	$call     = $class ? new ReflectionMethod( $class, $name ) : new ReflectionFunction( $name );
	$match    = ! $class || ( $call->isPublic() && $call->isStatic() === (bool) $parts[1] );
	$params   = $call->getParameters();
	foreach ( $expected as $position => $parameter ) {
		$current = $params[ $position ] ?? null;
		if ( ! $current || $current->getName() !== ltrim( $parameter, '?&' ) ||
			$current->isPassedByReference() !== ( strpos( $parameter, '&' ) !== false ) ||
			( $parameter[0] === '?' && ! $current->isOptional() ) ) {
			$match = false;
		}
	}
	$check( $match && $call->getNumberOfRequiredParameters() <= count( $expected ), 'Public signature ' . ( $class ? $class . '::' : '' ) . $spec );
};
foreach ( $contracts['classes'] as $legacy_class => $signatures ) {
	$check( class_exists( $legacy_class ), 'Public class ' . $legacy_class );
	foreach ( $signatures as $signature ) {
		$verify_signature( $signature, $legacy_class );
	}
}
foreach ( $contracts['functions'] as $signature ) {
	$verify_signature( $signature );
}

foreach ( $contracts['properties'] as $legacy_class => $members ) {
	foreach ( $members as $member => $kind ) {
		$property = new ReflectionProperty( $legacy_class, $member );
		$check( $property->isPublic() && $property->isStatic() === ( $kind === 'static' ), 'Public property ' . $legacy_class . '::$' . $member );
	}
}
foreach ( $contracts['constants'] as $legacy_class => $names ) {
	foreach ( $names as $name ) {
		$check( defined( $legacy_class . '::' . $name ), 'Public constant ' . $legacy_class . '::' . $name );
	}
}
$check( SiteOrigin_Widget_Field_Multiple_Media::$default_thumbnail_dimensions === array( 64, 64 ), 'The historical preview width and height remain available.' );
$dimensions = SiteOrigin_Widget_Field_Multiple_Media::$default_thumbnail_dimensions;
try {
	SiteOrigin_Widget_Field_Multiple_Media::$default_thumbnail_dimensions = array( 60, 45 );
	foreach ( array( array(), array( 34 ), array( 24, 34 ) ) as $custom_size ) {
		$picker = new SiteOrigin_Widget_Field_Multiple_Media( 'album', 'album', 'album', array( 'thumbnail_dimensions' => $custom_size ) );
		$check( $picker->thumbnail_dimensions === ( count( $custom_size ) === 2 ? $custom_size : array( 60, 45 ) ), 'A complete override or the configured fallback supplies preview dimensions.' );
	}
} finally {
	SiteOrigin_Widget_Field_Multiple_Media::$default_thumbnail_dimensions = $dimensions;
}
$blocks = SiteOrigin_Widgets_Bundle_Widget_Block::single();
$check( is_array( $blocks->widgetBlocks ) && $blocks->hasMigrationConsent === (bool) get_option( 'sowb_block_migration', false ), 'The old block API reflects the current site.' );
$opposite = $blocks->hasMigrationConsent ? '__return_zero' : '__return_true';
add_filter( 'pre_option_sowb_block_migration', $opposite );
try {
	$before_switch = $blocks->hasMigrationConsent;
	$blocks->refresh_consent();
	$check( $blocks->hasMigrationConsent !== $before_switch, 'Refreshing the current site updates migration consent without changing saved content.' );
} finally {
	remove_filter( 'pre_option_sowb_block_migration', $opposite );
	$blocks->refresh_consent();
}
$describe = SiteOrigin_Widgets_Widget_Describer::single();
$child    = array(
	'type'  => 'widget',
	'class' => get_class( $button ),
);
$wrapper  = array(
	'type'   => 'section',
	'fields' => array( 'button' => $child ),
);
$check( SiteOrigin_Widgets_Widget_Describer::MAX_WIDGET_DEPTH === 3, 'Widget recursion retains the established three-level limit.' );
$check( isset( $describe->translate_field( $wrapper, 2 )['properties']['button']['properties']['text'] ), 'Ordinary sections preserve the remaining widget depth.' );
$check( empty( $describe->translate_field( $child, 3 )['properties'] ), 'An embedded widget at the limit remains a shallow object.' );
foreach ( array( '[text]', '&lsqb;text&rsqb;', '&lbrack;text&rbrack;', '&amp;#91;text&amp;#93;', '&#38;#x5b;text&#x26;#x5d;', '&#91text&#93' ) as $sample ) {
	$check( SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::neutralize_shortcodes( $sample ) === '［text］', 'A textual bracket pair is preserved without invoking shortcodes.' );
}
$check( SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::neutralize_shortcodes( '&#910; &#x5ba; &amp;' ) === '&#910; &#x5ba; &amp;', 'Longer entities and unrelated ampersands are retained.' );
$form = $contact->html( array( 'settings' => array( 'submit_text' => 'Request details' ) ) );
$check( $contact->instance_hash && strpos( $form, 'name="sowb_contact" value="' . $contact->instance_hash . '"' ) !== false, 'A contact extension can read the actual identifier printed on the form.' );

$social         = Catalog::widget( 'social-media-buttons' );
$networks       = $social->get_javascript_variables()['networks'];
$network_fields = \SiteOrigin\Widgets\Assets::publicFields( $social->form_options(), $social );
$network_name   = $network_fields['networks']['fields']['name'];
$check( count( $networks ) === 60 && array_keys( $networks ) === array_keys( $network_name['options'] ), 'The public network registry follows localized option order.' );
$check( $networks['rss']['base_url'] === get_feed_link( 'rss' ) && $networks['phone']['base_url'] === 'tel:' && $networks['envelope']['base_url'] === 'mailto:', 'Feed and contact destinations use the matching scheme.' );
$check( $network_name['preserve_custom'] && $network_name['presets']['bluesky']['button_color'] === '#0886fe', 'Editing a social network offers its colors without losing custom values.' );
foreach ( $networks as $key => $settings ) {
	$check(
		$settings['label'] === $network_name['options'][ $key ] &&
		$network_name['presets'][ $key ]['url'] === $settings['base_url'] &&
		$network_name['presets'][ $key ]['icon_color'] === $settings['icon_color'] &&
		$network_name['presets'][ $key ]['button_color'] === $settings['button_color'],
		'Built-in network form and profile metadata agree for ' . $key
	);
}

require_once __DIR__ . '/fixtures/route/methods.php';
$timetable = new SOWB_Test_Timetable();
$stop      = array(
	'station'     => 'Quay',
	'color'       => '#205688',
	'panels_info' => array( 'id' => 22 ),
);
$css       = $timetable->get_instance_css( $stop );
$selector  = 'sow-test-timetable-default-' . $timetable->get_style_hash( $stop );
$contains( $css, '.so-widget-' . $selector . ' .sowb-stop{color:#205688', 'A widget providing declarations via a method receives the scoped style.' );
require __DIR__ . '/fixtures/builder-field.php';
$markup = $timetable->html( $stop );
$contains( $markup, 'data-selector="' . $selector . '"', 'A widget-provided HTML method receives the matching selector.' );
$contains( $markup, 'Quay', 'A method-only widget renders without a template directory.' );
if ( ! is_admin() && ! Context::isPreview() ) {
	preg_match( '/data-handle="([^"]+)"/', $markup, $matches );
	$handle = $matches[1] ?? '';
	$check( $handle !== '', 'Opted-in third-party widgets receive an opaque storage handle.' );
	try {
		$saved = $timetable->get_stored_instance( $handle );
		$check( $saved && $saved['prepared'] && $saved['station'] === 'Quay' && ! isset( $saved['panels_info'] ) && ! isset( $saved['color'] ), 'Store only the settings retained by the widget, without layout placement.' );
		$preview_markup = Context::preview(
			static function () use ( $timetable, $stop ) {
				return $timetable->html( $stop );
			}
		);
		$contains( $preview_markup, 'data-handle=""', 'A preview does not expose a storage handle.' );
		$check( strpos( $timetable->html( $stop, array(), true ), $handle ) === false, 'No handle is written to a portable document.' );
	} finally {
		delete_transient( 'sow_inst[sow-test-timetable][' . $handle . ']' );
	}
}
$theme_button          = Catalog::widget( 'button' );
$theme_button_template = static function ( $path, $data, $widget ) use ( $check, $theme_button ) {
	$check( $widget === $theme_button && basename( $path ) === 'default.php' && $data['text'] === 'Field notes', 'Theme template selector receives the conventional path, prepared data and widget.' );
	return __DIR__ . '/fixtures/route/button.php';
};
$theme_button_style    = static function () {
	return __DIR__ . '/fixtures/route/theme.css';
};
$theme_button_vars     = static function ( $vars ) {
	$vars['ink'] = '#184263';
	return $vars;
};
$theme_button_more     = static function ( $text, $variables ) {
	return $text . '.test-theme-button:hover{background-color:' . $variables['ink'] . ';}';
};
add_filter( 'siteorigin_widgets_template_file_sow-button', $theme_button_template, 10, 3 );
add_filter( 'siteorigin_widgets_less_file_sow-button', $theme_button_style );
add_filter( 'siteorigin_widgets_less_variables_sow-button', $theme_button_vars );
add_filter( 'siteorigin_widgets_less_vars_sow-button', $theme_button_more, 10, 2 );
try {
	$theme_item = array( 'text' => 'Field notes' );
	$theme_html = $theme_button->html( $theme_item );
	$contains( $theme_html, 'class="test-theme-button" data-widget="sow-button">Field notes</strong>', 'The theme can present a built-in widget using its own PHP file.' );
	$check( strpos( $theme_button->html( $theme_item, array(), true ), 'test-theme-button' ) === false, 'A public portable copy remains independent of an active theme template.' );
	$theme_css = $theme_button->get_instance_css( $theme_item );
	$contains( $theme_css, ' .test-theme-button{color:#184263', 'A theme stylesheet can override a built-in presentation.' );
	$contains( $theme_css, ' .test-theme-button:hover{background-color:#184263', 'Extension declarations receive the filtered presentation variables.' );
} finally {
	remove_filter( 'siteorigin_widgets_template_file_sow-button', $theme_button_template );
	remove_filter( 'siteorigin_widgets_less_file_sow-button', $theme_button_style );
	remove_filter( 'siteorigin_widgets_less_variables_sow-button', $theme_button_vars );
	remove_filter( 'siteorigin_widgets_less_vars_sow-button', $theme_button_more );
}

$help         = array(
	'type'   => 'html',
	'markup' => '<p><strong>Directions</strong></p><ul><li>Use <code>{route}</code></li></ul><a href="https://example.org/map">Map</a>',
);
$instructions = $factory->create_field( 'details', $help, $theme_button );
ob_start();
try {
	$instructions->render( '' );
	$display = ob_get_contents();
} finally {
	ob_end_clean();
}
$contains( $display, '<strong>Directions</strong>', 'The HTML field displays instructional markup.' );
$check( strpos( $display, '<input' ) === false && strpos( $display, '<textarea' ) === false, 'Instructions do not submit form controls.' );
$help_schema = \SiteOrigin\Widgets\Assets::publicFields( array( 'details' => $help ), $theme_button );
$contains( $help_schema['details']['markup'], '<a href="https://example.org/map">Map</a>', 'Extension help links survive the field schema transport.' );
$check( \SiteOrigin\Widgets\Values::clean( array( 'details' => $help ), array( 'details' => 'ignore this note' ) ) === array(), 'A static note never changes settings.' );

if ( function_exists( 'simplexml_load_file' ) ) {
	require __DIR__ . '/fixtures/wpml-checks.php';
}
require __DIR__ . '/fixtures/measurement.php';
require __DIR__ . '/fixtures/repeater-rows.php';
require __DIR__ . '/fixtures/indexing.php';
require __DIR__ . '/fixtures/video-index.php';
$block_languages = require __DIR__ . '/fixtures/block-language.php';
$block_languages( $check );
require __DIR__ . '/fixtures/imported-media.php';
require __DIR__ . '/fixtures/imported-links.php';
require __DIR__ . '/fixtures/imported-queries.php';
require __DIR__ . '/fixtures/pattern-index.php';

// Legacy extension styles follow the release's cascade. Each request may
// include the same widget twice and a late-rendered instance in a sidebar.
$vendor_style = 'sowb-verify-style';
$vendor_css   = '.sowb-sample-one{color:#135790}';
$late_css     = '.sowb-sample-two{color:#246801}';
wp_enqueue_style( $vendor_style, home_url( '/test-only-vendor.css' ), array(), null );
SiteOrigin\Widgets\Css::queue( $vendor_css, array( $vendor_style ) );
SiteOrigin\Widgets\Css::queue( $vendor_css, array( $vendor_style ) );
ob_start();
wp_styles()->do_items( array( $vendor_style ) );
$vendor_output = ob_get_clean();
$check( substr_count( $vendor_output, $vendor_css ) === 1, 'Two identical instances share an inline style dependency.' );
$contains( $vendor_output, 'test-only-vendor.css', 'The extension stylesheet remains enqueued.' );
$check( strpos( $vendor_output, $vendor_css ) < strpos( $vendor_output, 'test-only-vendor.css' ), 'The extension stylesheet follows instance rules when both are in the WordPress queue.' );
SiteOrigin\Widgets\Css::queue( $late_css, array( $vendor_style ) );
SiteOrigin\Widgets\Css::queue( $vendor_css, array( $vendor_style ) );
ob_start();
SiteOrigin\Widgets\Css::flush();
$late_output = ob_get_clean();
$contains( $late_output, $late_css, 'A sidebar rendered after the vendor sheet receives new CSS in the footer.' );
$check( strpos( $late_output, $vendor_css ) === false, 'Printing a late sidebar does not reorder rules that were already printed.' );
wp_dequeue_style( $vendor_style );
wp_deregister_style( $vendor_style );
require __DIR__ . '/fixtures/click-actions.php';
require __DIR__ . '/fixtures/classic-drafts.php';
require __DIR__ . '/fixtures/block-extension/widget.php';
require __DIR__ . '/fixtures/public-hooks.php';
require __DIR__ . '/fixtures/autocomplete.php';
require __DIR__ . '/fixtures/ordered-fields.php';
require __DIR__ . '/fixtures/posts-field.php';
require __DIR__ . '/fixtures/field-callbacks.php';
require __DIR__ . '/fixtures/multiple-media.php';
require __DIR__ . '/fixtures/disabled-effects.php';
require __DIR__ . '/fixtures/numbers-and-shapes.php';
WP_CLI::success( sprintf( '%d extension checks passed.', $count ) );
