<?php
/** Observe extension-facing cache events on an isolated WordPress installation. */
defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ||
	! current_user_can( 'manage_options' ) || defined( 'LSCWP_V' ) ) {
	WP_CLI::error( 'Use a local temporary site without live cache providers.' );
}
foreach ( array( 'w3tc_flush_post', 'w3tc_flush_all', 'run_litespeed_cache', 'breeze_varnish_purge_cache', 'rocket_clean_post', 'rocket_clean_domain', 'rocket_clean_minify' ) as $provider ) {
	if ( function_exists( $provider ) ) {
		WP_CLI::error( 'Choose a test site without active cache services.' );
	}
}
foreach ( array( 'Breeze_PurgeCache', 'WP_Optimize', 'WPO_Page_Cache', 'Swift_Performance_Cache', 'Hummingbird\WP_Hummingbird' ) as $provider ) {
	if ( class_exists( $provider ) ) {
		WP_CLI::error( 'Choose a test site without active cache services.' );
	}
}
$events = array( 'litespeed_purge_all', 'litespeed_purge_post', 'wphb_clear_page_cache' );
foreach ( $events as $event ) {
	if ( has_action( $event ) ) {
		WP_CLI::error( 'A cache listener is already active on this site.' );
	}
}
$count  = 0;
$expect = static function ( $ok, $description ) use ( &$count ) {
	if ( ! $ok ) {
		throw new RuntimeException( $description );
	}
	++$count;
};
$compat = SiteOrigin_Widgets_Bundle_Compatibility::single();
$id     = wp_insert_post(
	array(
		'post_title'  => 'Temporary stylesheet observer ' . wp_generate_password( 12, false ),
		'post_type'   => 'page',
		'post_status' => 'publish',
	)
);
$expect( $id > 0, 'Create one temporary page.' );
try {
	$name   = 'sow-gallery-grid-c31fe6-' . $id;
	$before = array_map( 'did_action', $events );
	$compat->clear_page_cache( $name );
	$compat->clear_all_cache();
	$expect( $before === array_map( 'did_action', $events ), 'Do not request a purge when the provider is absent.' );

	define( 'SOWB_LOCAL_CACHE_HANDLERS', true );
	require __DIR__ . '/fixtures/cache-rocket.php';
	require __DIR__ . '/fixtures/cache-styles.php';
	require __DIR__ . '/fixtures/cache-observers.php';
	$sets = array(
		'litespeed_purge_all'   => 'lite',
		'litespeed_purge_post'  => 'lite',
		'wphb_clear_page_cache' => 'hummingbird',
	);
	foreach ( $sets as $event => $key ) {
		add_action(
			$event,
			static function ( $value = '' ) use ( $key ) {
				SOWB_Cache_Observer::add( $key, '' === $value ? null : $value );
			}
		);
	}
	$targeted           = array_fill_keys( array( 'breeze', 'hummingbird', 'lite', 'optimize', 'rocket', 'swift', 'w3' ), array( $id ) );
	$targeted['breeze'] = array( get_permalink( $id ) );
	$global             = array_fill_keys( array_keys( $targeted ), array( null ) );
	$global['breeze']   = array( array( true, true, true ) );
	$global['minify']   = array( 'css' );
	ksort( $global );
	$instance = array(
		'panels_info' => array(
			'id'   => $id,
			'grid' => $id,
			'cell' => $id,
		),
	);
	foreach ( array(
		'sow-gallery-base-abcdef.css',
		'sow-gallery-base-abcd-.css',
		'sow-gallery-base-13e2.css',
		'sow-gallery-base-0.css',
		'sow-gallery-base-99999999999999999999999999999.css',
		'',
		'../' . $name . '.css.old',
		$name . '.css?debug=1',
	) as $invalid ) {
		do_action( 'siteorigin_widgets_stylesheet_deleted', $invalid, $instance );
		$expect( ! SOWB_Cache_Observer::take(), 'An unrelated change cannot identify a page from its position.' );
	}
	do_action( 'siteorigin_widgets_stylesheet_added', $name, $instance );
	$expect( SOWB_Cache_Observer::take() === $targeted, 'A handle purges the selected post once for each provider.' );
	do_action( 'siteorigin_widgets_stylesheet_deleted', 'widgets/' . $name . '.css', array() );
	$expect( SOWB_Cache_Observer::take() === $targeted, 'A filename selects the same provider operations as its handle.' );
	do_action( 'siteorigin_widgets_stylesheet_cleared' );
	$expect( SOWB_Cache_Observer::take() === $global, 'Site cleanup clears cached HTML and requests only CSS minification cleanup.' );
	$key = SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_OPTION;
	update_option( $key, array( $name . '.css' ), false );
	try {
		do_action( 'siteorigin_widgets_stylesheet_added', $name . '.css', $instance, true );
		$expect( SOWB_Cache_Observer::take() === $targeted, 'Adding any second cache disables domain-based rebuild suppression.' );
		do_action( 'siteorigin_widgets_stylesheet_cleared', array( $name . '.css' ) );
		$expect( SOWB_Cache_Observer::take() === $global && null === get_option( $key, null ), 'Remove receipts when another provider participates.' );
	} finally {
		delete_option( $key );
	}
	WPO_Page_Cache::$available = false;
	unset( $targeted['optimize'] );
	$compat->clear_page_cache( $name );
	$expect( SOWB_Cache_Observer::take() === $targeted, 'Optional classes may exist without an available cache.' );
	wp_delete_post( $id, true );
	$compat->clear_page_cache( $name );
	$expect( ! SOWB_Cache_Observer::take(), 'An expired page number cannot purge another record.' );
} finally {
	if ( get_post( $id ) ) {
		wp_delete_post( $id, true );
	}
}
WP_CLI::success( $count . ' isolated cache API checks.' );
