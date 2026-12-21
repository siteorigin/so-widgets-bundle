<?php
/**
 * Check new upload derivatives on a disposable local site. Run with WP-CLI
 * and a Media Library administrator. Delete every file through core.
 */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImageSize;
use SiteOrigin\Widgets\Responsive;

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
	require __DIR__ . '/fixtures/image-loading.php';
	$metadata = wp_get_attachment_metadata( $attachment );
	$path     = get_attached_file( $attachment );
	$photo    = Catalog::widget( 'image' );
	$fields   = $photo->form_options();
	$expect( $fields['size']['custom_size_enforce'] && $fields['size_external']['custom_size'] && empty( $fields['size_external']['custom_size_enforce'] ), 'Only the Media Library control offers enforced dimensions.' );
	$expect( ! empty( Catalog::widget( 'image-grid' )->form_options()['display']['fields']['attachment_size']['custom_size'] ), 'Image Grid exposes custom dimensions.' );
	$expect( ! empty( Catalog::widget( 'blog' )->form_options()['settings']['fields']['featured_image_size']['custom_size'] ), 'Blog exposes a custom featured image size.' );
	$custom = array(
		'featured_image_size'        => 'custom_size',
		'featured_image_size_width'  => '145',
		'featured_image_size_height' => 87,
	);
	$expect( ImageSize::requested( $custom, 'featured_image_size' ) === array( 145, 87 ), 'Both Blog dimensions reach WordPress as integers.' );
	$theme = static function () {
		return 'legacy';
	};
	$size  = static function ( $data ) {
		$data['responsive_breakpoint'] = '36em';
		return $data;
	};
	add_filter( 'siteorigin_css_mode', $theme, 999 );
	add_filter( 'siteorigin_widgets_less_variables_sow-image', $size, 999 );
	try {
		$preserved = array(
			'image' => $attachment,
			'size'  => array( 640, 420 ),
		);
		$classic   = $photo->html( $preserved, array( 'sow_block' => true ) );
		$thumbnail = wp_get_attachment_image_src( $attachment, 'thumbnail' );
		$native    = new WP_HTML_Tag_Processor( $classic );
		$expect( $thumbnail && $native->next_tag( 'IMG' ) && $native->get_attribute( 'src' ) === $thumbnail[0], 'An imported block pair originally displayed a thumbnail until edited.' );
		foreach ( array( array( 640, 420 ), array( 70, 35 ), array( 220, '' ) ) as $dimensions ) {
			$direct = new WP_HTML_Tag_Processor(
				$photo->html(
					array(
						'image' => $attachment,
						'size'  => $dimensions,
					)
				)
			);
			$crop   = wp_get_attachment_image_src( $attachment, array_map( 'absint', $dimensions ) );
			$expect( $crop && $direct->next_tag( 'IMG' ) && $direct->get_attribute( 'src' ) === $crop[0], 'Raw widget dimensions let WordPress choose an intermediate crop.' );
			$expect( (int) $direct->get_attribute( 'width' ) === $crop[1] && (int) $direct->get_attribute( 'height' ) === $crop[2], 'Direct widgets use the natural crop dimensions.' );
		}
		$expect( $photo->update_without_saving( $preserved )['size'] === $preserved['size'], 'An untouched pair is never rewritten.' );
		$sample  = array(
			'image'        => $attachment,
			'size'         => 'custom_size',
			'size_width'   => 220,
			'size_enforce' => true,
		);
		$partial = $photo->html( $sample );
		$tag     = new WP_HTML_Tag_Processor( $partial );
		$expect( $tag->next_tag( 'IMG' ) && $tag->get_attribute( 'width' ) === '220', 'A custom width is applied.' );
		$expected = round( 220 * $metadata['height'] / $metadata['width'] );
		$expect( (int) $tag->get_attribute( 'height' ) === (int) $expected && strpos( $partial, 'sow-image-fixed' ) === false, 'The other axis follows the intrinsic dimensions.' );
		list( $enforced, $css ) = Responsive::preview(
			static function () use ( $sample, $photo ) {
				return $photo->html( $sample + array( 'size_height' => 95 ) );
			}
		);
		$expect( strpos( $enforced, 'sow-image-breakpoint-36em' ) !== false && strpos( $enforced, 'var(--sow-fixed-height,95px)' ) !== false, 'A completed pair can enforce the desktop height.' );
		$expect( strpos( $css, '@media(max-width:36em)' ) !== false && strpos( $css, '@container sowb-preview (max-width:36em)' ) !== false, 'The rendered page and canvas use the same custom breakpoint.' );
	} finally {
		remove_filter( 'siteorigin_widgets_less_variables_sow-image', $size, 999 );
		remove_filter( 'siteorigin_css_mode', $theme, 999 );
	}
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
