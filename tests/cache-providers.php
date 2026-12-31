<?php
/** Run only through tools/cache-ci.mjs on a fresh, offline, single-provider installation. */
defined( 'WP_CLI' ) && WP_CLI || exit;

$root = getenv( 'SOWB_CACHE_FIXTURE' );
if ( ! $root || ! is_dir( $root ) || realpath( ABSPATH ) !== realpath( $root ) ||
	'local' !== wp_get_environment_type() || '127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) ||
	! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ||
	! current_user_can( 'manage_options' ) || is_multisite() ) {
	WP_CLI::error( 'Cache service tests require the temporary WordPress runner.' );
}

$provider = $args[0] ?? '';
$events   = array(
	'wp-optimize'             => array( 'wpo_single_post_cache_deleted', 'wpo_cache_flush' ),
	'hummingbird-performance' => array( 'wphb_clear_page_cache', 'wphb_clear_page_cache' ),
	'litespeed-cache'         => array( 'litespeed_api_purge_post', 'litespeed_purged_all' ),
	'w3-total-cache'          => array( 'w3tc_flush_post', 'w3tc_flush_all' ),
	'swift-performance-lite'  => array( 'swift_performance_before_clear_post_cache', 'swift_performance_before_clear_all_cache' ),
	'breeze'                  => array(),
);
if ( ! isset( $events[ $provider ] ) ) {
	WP_CLI::error( 'Unknown provider.' );
}

$active = array();
foreach ( (array) get_option( 'active_plugins' ) as $file ) {
	$active[ dirname( $file ) ] = $file;
}
ksort( $active );
$expected = array( $provider, 'so-widgets-bundle' );
sort( $expected );
if ( array_keys( $active ) !== $expected ) {
	WP_CLI::error( 'Install just the cache plugin and the Widgets Bundle.' );
}
if ( 'hummingbird-performance' === $provider && 'activate' === ( $args[1] ?? '' ) ) {
	// On fresh installs the page cache module is off. Activate its local disk backend.
	Hummingbird\Core\Utils::get_module( 'page_cache' )->enable( true );
	return;
}

$header  = get_file_data( WP_PLUGIN_DIR . '/' . $active[ $provider ], array( 'version' => 'Version' ) );
$version = preg_replace( '/[^A-Za-z0-9.-]/', '', $header['version'] );
$expect  = static function ( $condition, $message ) {
	if ( ! $condition ) {
		WP_CLI::error( $message );
	}
};
$pages   = array();
foreach ( array( 'River walks', 'Forest walks' ) as $title ) {
	$id = wp_insert_post(
		array(
			'post_title'  => $title,
			'post_type'   => 'page',
			'post_status' => 'publish',
		),
		true
	);
	$expect( ! is_wp_error( $id ) && $id, 'Create a local test page.' );
	$pages[] = $id;
}

$captured = array();
$paths    = array();
if ( 'breeze' === $provider ) {
	// This is Breeze's URL-based on-disk cache key. Never write outside the temporary site.
	$base = breeze_get_cache_base_path();
	$expect( trailingslashit( WP_CONTENT_DIR ) . 'cache/breeze/' === $base, 'Use the isolated HTML cache.' );
	foreach ( $pages as $page ) {
		$dir = $base . hash( 'sha256', get_permalink( $page ) );
		$expect( wp_mkdir_p( $dir ), 'Create a local cached page.' );
		$paths[] = $dir . '/fixture.html';
	}
} else {
	// Each provider signals a purge through its own actions. Hummingbird
	// listens on one action and uses the first argument as the page ID.
	if ( 'hummingbird-performance' === $provider ) {
		$expect( has_action( 'wphb_clear_page_cache' ), 'Hummingbird listens for the purge action.' );
	}
	foreach ( array_unique( $events[ $provider ] ) as $hook ) {
		add_action(
			$hook,
			static function ( $value = null ) use ( &$captured, $hook ) {
				$captured[] = array( $hook, is_numeric( $value ) ? (int) $value : 0 );
			},
			PHP_INT_MAX
		);
	}
}

$name = 'sow-gallery-grid-c31fe6-' . $pages[0];
// Some providers collapse repeated global purges during the same request.
$changes = 'mode' === ( $args[1] ?? '' ) ? array( 'mode' ) : array( 'added', 'deleted', 'cleared' );
foreach ( $changes as $event ) {
	$all = 'cleared' === $event || 'mode' === $event;
	foreach ( $paths as $path ) {
		$expect( wp_mkdir_p( dirname( $path ) ) && file_put_contents( $path, 'Synthetic page' ), 'Seed a local cached page.' );
	}
	$captured = array();
	if ( 'mode' === $event ) {
		$expect( update_option( 'siteorigin_css_mode', 'legacy' ), 'Select Classic styles.' );
	} elseif ( $all ) {
		$dir = trailingslashit( wp_get_upload_dir()['basedir'] ) . 'siteorigin-widgets';
		$expect( wp_mkdir_p( $dir ), 'Create the synthetic legacy stylesheet folder.' );
		$file = $dir . '/' . $name . '.css';
		$expect( file_put_contents( $file, '.fixture{}' ), 'Create one stylesheet on the disposable site.' );
		SiteOrigin_Widgets_Bundle::clear_file_cache( true );
		$expect( ! file_exists( $file ), 'Only an actual deletion triggers the global provider check.' );
	} else {
		do_action( 'siteorigin_widgets_stylesheet_' . $event, 'added' === $event ? $name : 'widgets/' . $name . '.css', array() );
	}
	if ( $paths ) {
		clearstatcache();
		$expect( ! file_exists( $paths[0] ), 'Breeze removes the selected page.' );
		$expect( $all !== file_exists( $paths[1] ), 'Breeze removes the second page only on a site-wide style change.' );
	} else {
		$hook = $events[ $provider ][ $all ? 1 : 0 ];
		$expect( array( array( $hook, $all ? 0 : $pages[0] ) ) === $captured, 'The provider receives one correctly scoped purge for ' . $event . '. Observed ' . count( $captured ) . ' actions.' );
	}
}
WP_CLI::success( "Verified stylesheet events for $provider $version." );
