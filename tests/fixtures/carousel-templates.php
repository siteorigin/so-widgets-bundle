<?php
use SiteOrigin\Widgets\CarouselPages;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

$theme          = __DIR__ . '/carousel-theme.php';
$original_paths = $GLOBALS['wp_plugin_paths'] ?? array();
// A test fixture is outside the unpacked plugin in package CI. Register
// the path in the same way WordPress records linked extension directories.
$GLOBALS['wp_plugin_paths'][ WP_PLUGIN_DIR . '/sowb-tests' ] = __DIR__;
$anything      = Catalog::widget( 'anything-carousel' );
$posts         = Catalog::widget( 'post-carousel' );
$original_post = $GLOBALS['post'] ?? null;
$ids           = array();
$observed      = array();
$listener      = static function ( $widget, $settings, $args, $instance ) use ( &$observed ) {
	$observed[] = array( $widget, $settings, $args, $instance );
};
$filter        = static function ( $file ) use ( $expect, $theme ) {
	$expect( SOW_BUNDLE_DIR . 'widgets/post-carousel/tpl/item.php' === $file, 'Post carousel themes receive a usable absolute path.' );
	return $theme;
};
$ajax_calls    = 0;
$ajax          = static function ( $file, $instance ) use ( $expect, $theme, &$ajax_calls ) {
	++$ajax_calls;
	$expect( 'tpl/item.php' === $file, 'Paged template filters see the relative default.' );
	$expect( isset( $instance['posts'], $instance['design'] ), 'Later pages expose the stored query and design.' );
	return $theme;
};
$hash          = '';
$plain_hash    = '';
add_action( 'sowb_test_carousel_items', $listener, 10, 4 );
try {
	$input = array(
		'title'             => 'Seasons',
		'items'             => array(
			array(
				'title'        => 'Autumn',
				'content_text' => 'Maples',
			),
			array(
				'title'        => 'Winter',
				'content_text' => 'Pines',
			),
		),
		'carousel_settings' => array( 'loop' => true ),
	);
	$vars  = $anything->get_template_variables( $input, array() );
	$view  = $vars['settings'];
	$expect( SOW_BUNDLE_DIR . 'widgets/anything-carousel/tpl/item.php' === $view['item_template'] && is_readable( $view['item_template'] ), 'Anything Carousel publishes an includable item list.' );
	$expect( false === $view['attributes']['loop'] && true === json_decode( $view['attributes']['carousel_settings'], true )['loop'], 'Looping is controlled by the controls JSON, independently of the historical false flag.' );
	$view['item_template']  = $theme;
	$view['item_title_tag'] = 'h5';
	$output                 = $render( $anything, $input, array( 'settings' => $view ) );
	$expect( 1 === count( $observed ) && $anything === $observed[0][0] && $theme === $observed[0][1]['item_template'], 'A theme runs once per complete list with the widget in scope.' );
	$expect( 'Seasons' === $observed[0][3]['title'] && get_current_user_id() === $observed[0][2]['sow_author'], 'Template scopes retain arguments and widget data.' );
	$expect( 1 === substr_count( $output, 'coast-collection' ) && 2 === substr_count( $output, '<h5 class="sow-carousel-item-title"' ), 'The original template can be wrapped with filtered headings retained.' );
	$expect( false !== strpos( $output, 'Maples' ) && false !== strpos( $output, 'Pines' ), 'Both items render in the included list.' );
	$copy = $render( $anything, $input, array( 'settings' => $view ), 'legacy', true );
	$expect( 1 === count( $observed ) && false === strpos( $copy, 'coast-collection' ) && false !== strpos( $copy, 'Maples' ), 'Portable copies use the plain list without calling the theme.' );
	$input['item_template']             = $theme;
	$input['settings']['item_template'] = $theme;
	$anything->html( $input );
	$expect( 1 === count( $observed ), 'Unrelated saved fields do not select a theme.' );
	foreach ( array( 'Cape', 'Grove', 'Lake' ) as $place ) {
		$ids[] = wp_insert_post(
			array(
				'post_title'  => 'Route through ' . $place,
				'post_status' => 'publish',
			)
		);
	}
	$input = array(
		'title' => 'Walking',
		'posts' => 'posts_per_page=2&orderby=post__in&post__in=' . implode( ',', $ids ),
	);
	$vars  = $posts->get_template_variables( $input, array() );
	$view  = $vars['settings'];
	$expect( 3 === (int) $view['attributes']['item_count'] && 2 === $view['posts']->post_count, 'Item count is the whole result while the query contains its first page.' );
	$expect( is_readable( $view['item_template'] ) && false !== strpos( $view['attributes']['ajax-url'], 'admin-ajax.php?_widgets_nonce=' ), 'Theme controls can still use the original files and WordPress endpoint.' );
	$first     = $posts->html( $input );
	$hash_from = static function ( $output ) use ( $expect, $posts, $theme ) {
		preg_match( '/data-sow-more="([^"]+)"/', $output, $matches );
		parse_str( wp_parse_url( html_entity_decode( $matches[1] ?? '', ENT_QUOTES ), PHP_URL_QUERY ) ?: '', $query );
		$key = $query['instance_hash'] ?? '';
		$expect( '' !== $key && false === strpos( $output, $theme ), 'The public page exposes a query reference without file paths.' );
		$expect( false === strpos( wp_json_encode( $posts->get_stored_instance( $key ), JSON_UNESCAPED_SLASHES ), $theme ), 'Stored paging options exclude the theme path.' );
		return $key;
	};
	if ( ! is_admin() ) {
		$plain_hash = $hash_from( $first );
	}
	add_filter( 'siteorigin_post_carousel_item_template', $filter, 1 );
	$output = $posts->html( $input );
	remove_filter( 'siteorigin_post_carousel_item_template', $filter, 1 );
	$expect( 2 === count( $observed ) && $posts === $observed[1][0] && 2 === $observed[1][1]['posts']->post_count, 'A post theme receives the public query in its widget scope.' );
	$expect( 1 === substr_count( $output, 'coast-collection' ) && 2 === substr_count( $output, 'class="sow-carousel-item"' ), 'The default Post Carousel includes exactly the approved first page.' );
	if ( ! is_admin() ) {
		$hash = $hash_from( $output );
		add_filter( 'siteorigin_post_carousel_ajax_item_template', $ajax, 1, 2 );
		foreach ( array( $hash, $plain_hash ) as $key ) {
			$next = CarouselPages::page( $key, 2 );
			$expect( 1 === substr_count( $next['html'], 'coast-collection' ) && 1 === substr_count( $next['html'], 'class="sow-carousel-item"' ), 'An AJAX-only template filter and a themed first page can both decorate the next item once.' );
			$expect( false !== strpos( $next['html'], 'Route through Lake' ) && ! $next['more'], 'Pagination preserves the selected post order and remaining count.' );
		}
		$expect( 2 === $ajax_calls && 4 === count( $observed ), 'The template callback runs once per response.' );
	}
	$expect( ( $GLOBALS['post'] ?? null ) === $original_post, 'Custom item templates leave the containing page context intact.' );
} finally {
	remove_filter( 'siteorigin_post_carousel_item_template', $filter, 1 );
	remove_filter( 'siteorigin_post_carousel_ajax_item_template', $ajax, 1 );
	remove_action( 'sowb_test_carousel_items', $listener );
	$GLOBALS['wp_plugin_paths'] = $original_paths;
	foreach ( array_filter( array( $hash, $plain_hash ) ) as $key ) {
		delete_transient( 'sow_inst[sow-post-carousel][' . $key . ']' );
	}
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}
