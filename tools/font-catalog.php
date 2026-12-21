<?php
/**
 * Export the public identifiers from an unmodified reference installation.
 * Usage: wp eval-file tools/font-catalog.php > assets/fonts/web-families.json
 */
defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! function_exists( 'siteorigin_widgets_fonts_google_webfonts' ) || has_filter( 'siteorigin_widgets_google_webfonts' ) ) {
	WP_CLI::error( 'Run this on a clean installation with the reference Widgets Bundle active.' );
}
$families = array();
foreach ( siteorigin_widgets_fonts_google_webfonts() as $name => $styles ) {
	if ( ! is_string( $name ) || ! preg_match( '/^[a-z0-9 .-]+$/iD', $name ) || ! is_array( $styles ) || ! $styles ) {
		WP_CLI::error( 'Unexpected font family.' );
	}
	foreach ( $styles as $variant ) {
		if ( ! is_string( $variant ) || ! preg_match( '/^(?:regular|italic|[1-9]00(?:italic)?)$/D', $variant ) ) {
			WP_CLI::error( 'Unexpected variant in ' . $name );
		}
	}
	$families[ $name ] = array_values( array_unique( $styles ) );
}
ksort( $families, SORT_STRING );
$lines = array();
foreach ( $families as $family => $styles ) {
	$lines[] = "\t" . wp_json_encode( $family ) . ': ' . wp_json_encode( $styles );
}
echo "{\n" . implode( ",\n", $lines ) . "\n}\n";
