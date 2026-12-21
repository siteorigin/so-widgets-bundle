<?php
/**
 * Check new upload derivatives on a disposable local site. Run with WP-CLI
 * and a Media Library administrator. Delete every file through core.
 */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'delete_posts' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a disposable local WordPress installation with uploads enabled.' );
}
require_once ABSPATH . 'wp-admin/includes/image.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
require_once ABSPATH . 'wp-admin/includes/media.php';

$assertions = 0;
$expect     = static function ( $ok, $message ) use ( &$assertions ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$assertions;
};
$active     = SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
$known      = array(
	'sow-carousel-default' => array( 'post-carousel', 272, 182, true ),
	'sow-blog-portfolio'   => array( 'blog', 375, 375, true ),
	'sow-blog-grid'        => array( 'blog', 720, 480, true ),
	'sow-blog-alternate'   => array( 'blog', 950, 630, true ),
	'sow-recent-post'      => array( 'recent-posts', 216, 216, array( 'center', 'center' ) ),
);
$sizes      = wp_get_registered_image_subsizes();
$names      = get_intermediate_image_sizes();
$choices    = siteorigin_widgets_get_image_sizes();
foreach ( $known as $name => $spec ) {
	list( $slug, $width, $height, $crop ) = $spec;
	$installed                            = ! empty( $active[ $slug ] );
	$expect( isset( $sizes[ $name ] ) === $installed, 'Unexpected registration for ' . $name );
	$expect( in_array( $name, $names, true ) === $installed && isset( $choices[ $name ] ) === $installed, 'WordPress and widget choices disagree for ' . $name );
	if ( $installed ) {
		$expect( $sizes[ $name ] === compact( 'width', 'height', 'crop' ), 'Unexpected crop dimensions for ' . $name );
	}
}

$source = ABSPATH . 'wp-admin/images/about-texture.png';
if ( ! file_exists( $source ) ) {
	$source = get_theme_root() . '/twentytwentyfive/screenshot.png';
}
$expect( is_readable( $source ), 'Use a recent WordPress installation or install Twenty Twenty-Five.' );
$original = wp_getimagesize( $source );
$expect( $original && $original[0] >= 950 && $original[1] >= 630, 'The local WordPress fixture needs at least 950 × 630 pixels.' );
$file       = 'sowb-test-' . wp_generate_password( 12, false, false ) . '.png';
$temporary  = wp_tempnam( $file );
$attachment = 0;
$created    = array();
try {
	$expect( copy( $source, $temporary ), 'Could not prepare the local upload.' );
	$upload     = array(
		'name'     => $file,
		'type'     => 'image/png',
		'tmp_name' => $temporary,
		'error'    => 0,
		'size'     => filesize( $temporary ),
	);
	$attachment = media_handle_sideload( $upload, 0, 'Widget test, image crop dimensions' );
	$expect( ! is_wp_error( $attachment ) && $attachment, 'The WordPress Media Library should accept a local PNG.' );
	$metadata = wp_get_attachment_metadata( $attachment );
	$path     = get_attached_file( $attachment );
	foreach ( $known as $name => $spec ) {
		list( $slug, $width, $height ) = $spec;
		if ( empty( $active[ $slug ] ) ) {
			$expect( empty( $metadata['sizes'][ $name ] ), 'An inactive widget generated an unnecessary file ' . $name );
			continue;
		}
		$expect( ! empty( $metadata['sizes'][ $name ]['file'] ), 'The upload is missing a crop for ' . $name );
		$filename         = $metadata['sizes'][ $name ]['file'];
		$created[ $name ] = path_join( dirname( $path ), $filename );
		$actual           = wp_getimagesize( $created[ $name ] );
		$expect( $actual && $actual[0] === $width && $actual[1] === $height, 'The physical dimensions are wrong for ' . $name );
		$image = siteorigin_widgets_get_attachment_image_src( $attachment, $name );
		$expect( $image && $image[1] === $width && $image[2] === $height && $image[3] && wp_basename( $image[0] ) === $filename, 'The public image API should select ' . $name );
		$markup = Catalog::widget( 'image' )->html(
			array(
				'image' => $attachment,
				'size'  => $name,
			)
		);
		$expect( strpos( $markup, $filename ) !== false, 'The Image widget should display ' . $name );
	}
} finally {
	if ( is_int( $attachment ) && $attachment > 0 ) {
		wp_delete_attachment( $attachment, true );
	}
	if ( is_file( $temporary ) ) {
		wp_delete_file( $temporary );
	}
}
$expect( ! array_filter( $created, 'file_exists' ) && ! is_file( $path ), 'Media cleanup should remove the original and generated files.' );
WP_CLI::success( sprintf( '%d image checks passed, with %d active widget crops.', $assertions, count( $created ) ) );
