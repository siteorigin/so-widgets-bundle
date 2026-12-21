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
foreach ( Catalog::all() as $slug => $descriptor ) {
	$widget = Catalog::widget( $slug );
	$fields = Assets::publicFields( $widget->form_options(), $widget );
	$expect( $fields && is_string( wp_json_encode( $fields ) ), 'Editor schema with all extensions for ' . $slug );
}
WP_CLI::success( sprintf( '%d upgrade checks passed with %d legacy Premium modules.', $count, count( $addons ) ) );
