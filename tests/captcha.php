<?php
/**
 * Verify the local provider's public image rendering and cleanup only.
 * Run with wp eval-file tests/captcha.php --user=administrator.
 */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! current_user_can( 'manage_options' ) || ! class_exists( 'ReallySimpleCaptcha' ) || ! function_exists( 'imagettftext' ) ) {
	WP_CLI::error( 'Use a local test site with GD, FreeType and Really Simple CAPTCHA active.' );
}

$count   = 0;
$expect  = static function ( $value, $message ) use ( &$count ) {
	if ( ! $value ) {
		throw new RuntimeException( $message );
	}
	++$count;
};
$widget  = Catalog::widget( 'contact' );
$data    = array(
	'fields' => array(
		array(
			'label' => 'Route',
			'type'  => 'text',
		),
	),
	'spam'   => array(
		'simple' => array(
			'enabled'    => true,
			'background' => '#def',
			'color'      => '#123654',
		),
	),
);
$seen    = array();
$observe = static function ( $provider ) use ( &$seen ) {
	$seen[] = $provider;
	return $provider;
};
$prefix  = '';
$file    = '';
add_filter( 'siteorigin_widgets_contact_really_simple_captcha', $observe );
try {
	$portable = $widget->html( $data, array(), true );
	$preview  = Context::preview(
		static function () use ( $widget, $data ) {
			return $widget->html( $data );
		}
	);
	$expect( ! $seen && strpos( $preview . $portable, 'sowb_simple_' ) === false, 'Only an active contact form creates temporary images.' );
	$markup = $widget->html( $data );
	$parser = new WP_HTML_Tag_Processor( $markup );
	$url    = '';
	while ( $parser->next_tag() ) {
		if ( $parser->get_attribute( 'name' ) === 'sowb_simple_id' ) {
			$prefix = $parser->get_attribute( 'value' );
		}
		if ( $parser->get_tag() === 'IMG' ) {
			$url = $parser->get_attribute( 'src' );
		}
	}
	$expect( count( $seen ) === 1 && $seen[0] instanceof ReallySimpleCaptcha, 'The provider filter runs once on the live form.' );
	$expect( is_string( $prefix ) && ctype_digit( $prefix ), 'A live form carries the current image identifier.' );
	$expect( $seen[0]->bg === array( 221, 238, 255 ) && $seen[0]->fg === array( 18, 54, 84 ), 'The provider received both short and long color settings.' );
	$expect( $url && wp_parse_url( $url, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST ), 'Image rendering uses a local public URL.' );
	$file = trailingslashit( $seen[0]->tmp_dir ) . wp_basename( $url );
	$expect( is_file( $file ), 'The provider created the referenced image.' );
	$dimensions = wp_getimagesize( $file );
	$expect( array_slice( $dimensions, 0, 2 ) === $seen[0]->img_size, 'The reference resolves to an image with the configured dimensions.' );
} finally {
	remove_filter( 'siteorigin_widgets_contact_really_simple_captcha', $observe );
	if ( $seen && $prefix && ctype_digit( $prefix ) ) {
		$seen[0]->remove( $prefix );
	}
}
$expect( ! is_file( $file ), 'The local image was removed with the provider cleanup method.' );
WP_CLI::success( sprintf( '%d image integration checks passed.', $count ) );
