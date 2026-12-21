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
$check( SiteOrigin_Widgets_Bundle_Actions::remoteImage( 'https://example.org/images/river.webp' ) === 'https://example.org/images/river.webp', 'HTTPS stock photo results are recognized.' );
foreach ( array( 'so_widgets_preview', 'so_widgets_search_posts', 'so_widgets_search_terms', 'so_widgets_links_get_title', 'siteorigin_widgets_get_icons', 'sow_get_posts_count', 'so_widgets_bundle_manage', 'so_widgets_setting_form', 'so_widgets_setting_save', 'sow_get_javascript_variables' ) as $action ) {
	$check( has_action( 'wp_ajax_' . $action ), $action . ' is registered.' );
	$check( ! has_action( 'wp_ajax_nopriv_' . $action ), $action . ' is limited to signed-in users.' );
}
WP_CLI::success( sprintf( '%d extension checks passed.', $count ) );
