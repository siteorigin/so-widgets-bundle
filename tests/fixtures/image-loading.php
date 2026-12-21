<?php
/**
 * Loaded from tests/media.php after WordPress creates a real image.
 */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

$external      = home_url( '/garden/fallback.jpg' );
$pair          = array(
	array( 'image' => $attachment ),
	array( 'image_fallback' => $external ),
);
$images        = static function ( $markup ) {
	$tags       = new WP_HTML_Tag_Processor( $markup );
	$attributes = array();
	while ( $tags->next_tag( 'img' ) ) {
		$attributes[] = array(
			$tags->get_attribute( 'loading' ),
			$tags->get_attribute( 'decoding' ),
			$tags->get_attribute( 'fetchpriority' ),
		);
	}
	return $attributes;
};
$loading_tests = array(
	'image'        => array( 'image', $pair[0], 1 ),
	'image_grid'   => array( 'image-grid', array( 'images' => $pair ), 2 ),
	'masonry_grid' => array( 'simple-masonry', array( 'items' => $pair ), 2 ),
	'sliders'      => array(
		'slider',
		array(
			'frames' => array(
				array(
					'foreground_image' => $attachment,
					'background_image' => $attachment,
				),
			),
		),
		2,
	),
);
foreach ( $loading_tests as $group => $case ) {
	list( $slug, $settings, $expected ) = $case;
	$owner                              = Catalog::widget( $slug );
	$seen                               = 0;
	$hook                               = 'siteorigin_widgets_' . $group . '_lazy_load';
	$skip                               = static function ( $value, $instance, $widget ) use ( $owner, $group, $expect, &$seen ) {
		$expect( $value === 'lazy' && $widget === $owner, 'The original filter argument and widget are available to ' . $group );
		$expect( 'sliders' === $group ? $instance instanceof stdClass : is_array( $instance ), 'Preserve the public instance argument for ' . $group );
		++$seen;
		return false;
	};
	add_filter( $hook, $skip, 1, 3 );
	try {
		$tags = $images( $owner->html( $settings ) );
		$expect( $seen === $expected && count( $tags ) === $expected, 'The loading decision runs once per visible image in ' . $group );
		foreach ( $tags as $attributes ) {
			$expect( array( null, null, null ) === $attributes, 'Core cannot reapply image loading attributes after an opt-out from ' . $group );
		}
	} finally {
		remove_filter( $hook, $skip, 1 );
	}
}

$observed      = 0;
$count_loading = static function ( $attrs, $tag, $inputs, $context ) use ( &$observed ) {
	if ( 'img' === $tag && 'wp_get_attachment_image' === $context ) {
		++$observed;
	}
	return $attrs;
};
add_filter( 'wp_get_loading_optimization_attributes', $count_loading, 1, 4 );
try {
	$tags = $images( Catalog::widget( 'image-grid' )->html( array( 'images' => $pair ) ) );
	$expect( count( $tags ) === 2 && $observed === 2, 'Only one core loading decision for each attachment or URL.' );
	$expect( ! $tags[1][0] && 'async' === $tags[1][1], 'An external image without dimensions can be decoded asynchronously without forced lazy loading.' );
} finally {
	remove_filter( 'wp_get_loading_optimization_attributes', $count_loading, 1 );
}

// The released Vantage theme installs a temporary opt-out around this
// sidebar. Exercise its real callbacks when running the theme matrix.
if ( has_action( 'dynamic_sidebar_before', 'vantage_lazy_load_exclude_header' ) ) {
	$render_photo = static function () use ( $attachment ) {
		echo Catalog::widget( 'image' )->html( array( 'image' => $attachment ) );
	};
	$header       = static function ( $sidebars ) {
		$sidebars['sidebar-header'] = array( 'sowb-loading-fixture' );
		return $sidebars;
	};
	wp_register_sidebar_widget( 'sowb-loading-fixture', 'Header image fixture', $render_photo );
	add_filter( 'sidebars_widgets', $header );
	ob_start();
	try {
		$before = $images( Catalog::widget( 'image' )->html( $pair[0] ) );
		dynamic_sidebar( 'sidebar-header' );
		$inside = $images( ob_get_contents() );
		$after  = $images( Catalog::widget( 'image' )->html( $pair[0] ) );
		$expect( array( array( null, null, null ) ) === $inside, 'Vantage excludes only images inside its header.' );
		$expect( 'async' === $before[0][1] && 'async' === $after[0][1], 'Vantage restores image loading after rendering the header.' );
	} finally {
		ob_end_clean();
		remove_filter( 'sidebars_widgets', $header );
		wp_unregister_sidebar_widget( 'sowb-loading-fixture' );
	}
}
