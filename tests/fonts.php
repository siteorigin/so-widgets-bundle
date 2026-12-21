<?php
/** Local font catalogs, upgrade policy and public loading in an isolated request. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Fonts;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) || ! current_user_can( 'manage_options' ) ) {
	WP_CLI::error( 'Use an administrator on a disposable local site.' );
}
$checks   = 0;
$expect   = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$option   = Fonts::OPTION;
$previous = get_option( $option, null );
$button   = Catalog::widget( 'button' );
$render   = static function ( string $family, bool $portable = false ) use ( $button ) {
	return $button->html(
		array(
			'text'   => 'See the trail',
			'url'    => '/trail/',
			'design' => array( 'font' => $family ),
		),
		array(),
		$portable
	);
};
$lookup   = static function ( string $query ) {
	$request = new WP_REST_Request( 'GET', '/sowb/v2/fonts' );
	$request->set_param( 'query', $query );
	$response = rest_do_request( $request );
	if ( $response->get_status() !== 200 ) {
		throw new RuntimeException( 'An authenticated editor should be able to search font names.' );
	}
	return $response->get_data();
};
$old      = static function () {
	return '1.77.1';
};
$new      = static function () {
	return '2.0.0';
};
$version  = 'pre_option_siteorigin_widget_bundle_version';
try {
	delete_option( $option );
	add_filter( $version, $new );
	$expect( ! siteorigin_widgets_can_load_google_fonts(), 'A fresh installation defaults to local fonts.' );
	$expect( siteorigin_widgets_can_load_google_fonts( true ), 'An independently configured extension can supply a default.' );
	Fonts::migrate( false );
	Fonts::migrate( '2.0.0' );
	$expect( get_option( $option, null ) === null, 'Fresh installations and reinstalls without a previous choice leave the setting absent.' );
	remove_filter( $version, $new );
	add_filter( $version, $old );
	$expect( Fonts::enabled(), 'A first frontend request immediately after an upgrade keeps the original site behavior.' );
	Fonts::migrate( '1.77.1' );
	remove_filter( $version, $old );
	$expect( Fonts::enabled() && get_option( $option ) === '1', 'An existing site retains its Google font loading preference.' );
	update_option( $option, '0' );
	Fonts::migrate( '1.77.1' );
	$expect( ! Fonts::enabled() && ! siteorigin_widgets_can_load_google_fonts( true ), 'Reinstalling from backup must retain an explicit opt-out.' );
	if ( is_multisite() ) {
		$expect( is_super_admin() && get_site_option( $option, null ) === null, 'Use a fresh test network and its administrator.' );
		try {
			delete_option( $option );
			update_site_option( $option, '1' );
			$expect( ! Fonts::enabled(), 'A network permission alone must not opt a fresh site in.' );
			update_option( $option, '1' );
			update_site_option( $option, '0' );
			$expect( Fonts::networkDisabled() && ! Fonts::enabled( true ), 'A multisite opt-out takes precedence over the site.' );
			$expect( ! isset( siteorigin_widget_get_font( 'Lato' )['url'] ), 'The network can suppress all remote requests.' );
		} finally {
			delete_site_option( $option );
		}
		$expect( Fonts::enabled(), 'Removing the network lock restores the explicit local setting.' );
		update_option( $option, '0' );
	}

	$catalog  = siteorigin_widgets_fonts_google_webfonts();
	$families = siteorigin_widgets_font_families();
	$expect( count( $catalog ) >= 1810 && count( $families ) >= 6832, 'Retain the complete released family and style catalog.' );
	$expect( $families['Lato:700italic'] === 'Lato (700 italic)' && $families['Georgia'] === 'Georgia', 'Label variants and system fonts independently of CSS stacks.' );
	$expect( siteorigin_widgets_is_google_webfont( 'Work Sans:700italic' ) && ! siteorigin_widgets_is_google_webfont( 'Georgia' ), 'Determine the provider before applying loading preferences.' );
	$expect( count( $lookup( '' )['choices'] ) === 64, 'The editor receives a limited result set.' );
	$search = $lookup( 'lato (700 italic)' );
	$expect( in_array( 'Lato:700italic', array_column( $search['choices'], 'value' ), true ), 'Case-insensitive search includes the historical descriptive label.' );
	$expect( $lookup( 'Lato:700italic' )['unavailable'] && ! $lookup( 'Georgia' )['unavailable'], 'Only an unavailable external choice needs an editor notice.' );
	$font = siteorigin_widget_get_font( 'Lato:700italic' );
	$expect( ! isset( $font['url'] ) && $font['family'] === 'Lato' && $font['weight_raw'] === '700' && $font['style'] === 'italic', 'Respect the local choice while preserving font metadata.' );
	list( $html, $sources, $unavailable ) = Fonts::preview(
		static function () use ( $render ) {
			return $render( 'Lato:700italic' );
		}
	);
	$expect( $unavailable && ! $sources && strpos( $html, 'Lato' ) !== false && strpos( $html, 'font-weight:700' ) !== false, 'Withhold remote URLs in previews, retaining local CSS.' );
	$render( 'Lato:300' );
	$expect( ! wp_style_is( 'sow-google-font-lato' ), 'Disabling external loading also applies to public pages.' );
	$custom = static function ( $font ) {
		$font['family'] = 'Local Serif, serif';
		return $font;
	};
	add_filter( 'siteorigin_widget_get_custom_font_family', $custom );
	$expect( siteorigin_widget_get_font( 'Custom Display' )['family'] === 'Local Serif, serif', 'Extensions can resolve a local family without activating a provider.' );
	remove_filter( 'siteorigin_widget_get_custom_font_family', $custom );
	$choices = static function ( $values ) {
		return array( 'Local' => 'Our own font' ) + $values;
	};
	add_filter( 'siteorigin_widgets_font_families', $choices );
	$expect( $lookup( 'Our own font' )['choices'][0]['value'] === 'Local', 'Custom choices reach the search control.' );
	remove_filter( 'siteorigin_widgets_font_families', $choices );

	foreach ( array( '/local-fonts.css', home_url( 'local-fonts.css' ) ) as $endpoint ) {
		$proxy = static function () use ( $endpoint ) {
			return $endpoint;
		};
		add_filter( 'siteorigin_web_font_url', $proxy );
		$expect( ! $lookup( 'Open Sans' )['unavailable'], 'Sites serving a local font need no provider notice.' );
		$expect( siteorigin_widget_get_font( 'Open Sans:700italic' )['url'] === $endpoint . '?family=Open+Sans:700italic', 'A locally hosted provider stays available without contacting Google.' );
		remove_filter( 'siteorigin_web_font_url', $proxy );
	}
	$processed = static function ( $url ) {
		return '/local/font-set.css?family=' . urlencode( wp_parse_url( $url, PHP_URL_QUERY ) );
	};
	add_filter( 'siteorigin_web_font_url_processed', $processed );
	$expect( strpos( siteorigin_widget_get_font( 'Work Sans' )['url'], '/local/font-set.css' ) === 0, 'Support the historical final URL proxy filter.' );
	remove_filter( 'siteorigin_web_font_url_processed', $processed );

	update_option( $option, '1' );
	$expect( ! $lookup( 'Lato:700italic' )['unavailable'], 'An editor can distinguish a permitted remote font.' );
	add_filter( 'siteorigin_web_font_url', '__return_false' );
	$expect( ! isset( siteorigin_widget_get_font( 'Lato' )['url'] ), 'A site endpoint filter can still prevent loading.' );
	remove_filter( 'siteorigin_web_font_url', '__return_false' );
	add_filter( 'siteorigin_widgets_google_webfonts', '__return_empty_array' );
	$expect( ! siteorigin_widgets_is_google_webfont( 'Lato' ) && ! isset( siteorigin_widget_get_font( 'Lato' )['url'] ), 'Respect an existing provider opt-out filter.' );
	remove_filter( 'siteorigin_widgets_google_webfonts', '__return_empty_array' );
	list( $html, $sources, $unavailable ) = Fonts::preview(
		static function () use ( $render ) {
			return $render( 'Lato:700italic' );
		}
	);
	$expect( ! $unavailable && count( $sources ) === 1 && strpos( $sources[0], 'https://fonts.googleapis.com/css?' ) === 0 && strpos( $sources[0], 'display=swap' ) !== false, 'Editor previews can load one stylesheet in their own document.' );
	$expect( ! wp_style_is( 'sow-google-font-lato' ), 'Server previews are isolated from the public asset queue.' );
	$render( 'Lato:700italic', true );
	$expect( ! wp_style_is( 'sow-google-font-lato' ), 'Generating static copies never loads a remote stylesheet.' );
	foreach ( array( 'Lato:700italic', 'Lato:300', 'Lato:700italic' ) as $family ) {
		$render( $family );
	}
	$handle = 'sow-google-font-lato';
	$expect( count( array_keys( wp_styles()->queue, $handle, true ) ) === 1, 'Each family queues once.' );
	parse_str( wp_parse_url( wp_styles()->registered[ $handle ]->src, PHP_URL_QUERY ), $params );
	$expect(
		$params === array(
			'family'  => 'Lato:700i,300',
			'display' => 'swap',
		),
		'Load every chosen weight once without inserting an extra regular face.'
	);
	ob_start();
	wp_print_styles( array( $handle ) );
	$printed = ob_get_clean();
	$expect( strpos( $printed, 'fonts.googleapis.com' ) !== false, 'WordPress prints the allowed stylesheet.' );
	$render( 'Lato:900' );
	$expect( wp_style_is( $handle . '-900' ), 'A sidebar can request a new weight after the initial stylesheet printed.' );
	$extra = static function ( $values ) {
		return array_merge( $values, array( 'Roboto:700' ) );
	};
	add_filter( 'siteorigin_widgets_google_font_fields_sow-editor', $extra );
	Catalog::widget( 'editor' )->html( array( 'text' => 'Editorial note' ) );
	$expect( wp_style_is( 'sow-google-font-roboto' ), 'Extensions can supply extra font fields.' );
	remove_filter( 'siteorigin_widgets_google_font_fields_sow-editor', $extra );
} finally {
	if ( $previous === null ) {
		delete_option( $option );
	} else {
		update_option( $option, $previous );
	}
}
WP_CLI::success( $checks . ' font catalog, consent, preview and loading checks.' );
