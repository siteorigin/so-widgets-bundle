<?php
/** Classic price text should carry a shadow only on a darker fill. */
use SiteOrigin\Widgets\PriceContrast;
use SiteOrigin\Widgets\PriceStyle;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $expect ) {
	foreach ( array(
		array( '#121212', '#d4e7ef', true ),
		array( '#c2daff', '#192b45', false ),
		array( '#00f', '#f00', true ),
		array( '#0f0', '#f00', false ),
		array( '#555', '#555', false ),
		array( '#7e7e7e', '#ff0000', false ),
		array( 'red', 'turquoise', true ),
		array( 'Blue', 'red', true ),
		array( 'inherit', '#eee', false ),
		array( 'var(--text)', '#eee', false ),
		array( 'black', 'currentColor', false ),
		array( 'hsl(120, 100%, 50%)', '#fff', true ),
		array( 'rgb(100%,0%,0%)', '#00f', false ),
		array( 'rgba(255,255,255,0.05)', '#333', false ),
		array( 'transparent', '#1000ff', true ),
		array( 'rgb(10, 20)', 'white', false ),
	) as $trial ) {
		list( $text, $background, $dark ) = $trial;
		$expect( PriceContrast::dark( $text, $background ) === $dark, 'Compare a pricing color pair: ' . $text . ' and ' . $background );
	}
	$base = array(
		'header_text_color'          => '#101010',
		'featured_header_text_color' => '#fafafa',
	);
	$expect( 'none' === PriceStyle::column( $base, '' )['--sow-pt-head-shadow'], 'Compare explicitly dark text against the regular default fill.' );
	$expect( ! isset( PriceStyle::column( $base, 'featured_' )['--sow-pt-head-shadow'] ), 'A bright featured title retains its own default shadow.' );
	$expect( ! isset( PriceStyle::column( array(), '' )['--sow-pt-head-shadow'] ), 'An unconfigured plan keeps the static gradient and type treatment.' );
} )();
