<?php
/**
 * Seed, check or remove an isolated multisite MU-plugin fixture. Run from a
 * disposable installation in separate WordPress CLI requests.
 */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! is_multisite() || ! is_super_admin() || ms_is_switched() || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use an isolated loopback network with a super administrator.' );
}
$mode     = $args[0] ?? '';
$marker   = 'sowb_registration_probe';
$setup    = get_site_option( $marker );
$main     = get_current_blog_id();
$bundle   = SiteOrigin_Widgets_Bundle::single();
$network  = get_network();
$baseline = static function () {
	return hash(
		'sha256',
		serialize(
			array(
				get_option( 'siteorigin_widgets_active' ),
				get_option( 'widget_sow-editor' ),
				get_option( 'so_widget_settings[SiteOrigin_Widget_Editor_Widget]' ),
				get_option( 'date_format' ),
			)
		)
	);
};
if ( 'create' === $mode ) {
	if ( $setup ) {
		WP_CLI::error( 'The multisite registration test is already running.' );
	}
	$path       = trailingslashit( $network->path ) . 'sowb-cli-' . strtolower( wp_generate_password( 12, false ) ) . '/';
	$installing = wp_installing();
	$site       = wpmu_create_blog( $network->domain, $path, 'Clifftop', get_current_user_id(), array(), (int) $network->id );
	wp_installing( $installing );
	if ( is_wp_error( $site ) ) {
		WP_CLI::error( 'Could not create the test site.' );
	}
	$site   = (int) $site;
	$stored = array_fill_keys( array_keys( Catalog::all() ), false );
	unset( $stored['accordion'] );
	$stored['so-accordion-widget'] = true;
	$stored['image']               = true;
	$stored['editor']              = true;
	update_blog_option( $site, 'siteorigin_widgets_active', $stored );
	update_blog_option(
		$site,
		'widget_sow-editor',
		array(
			23             => array( 'text' => 'Clifftop' ),
			'_multiwidget' => 1,
		)
	);
	update_blog_option( $site, 'so_widget_settings[SiteOrigin_Widget_Editor_Widget]', array( 'autop_default' => false ) );
	add_site_option(
		$marker,
		array(
			'site'     => $site,
			'main'     => $main,
			'path'     => $path,
			'hold'     => false,
			'baseline' => $baseline(),
			'stored'   => $stored,
		)
	);
	WP_CLI::success( 'Created a separate site for a must-use plugin.' );
	return;
}
if ( ! is_array( $setup ) || $setup['main'] !== $main || $setup['site'] === $main || ! preg_match( '~/sowb-cli-[a-z0-9]{12}/$~D', $setup['path'] ) ||
	( get_site( $setup['site'] )->path ?? null ) !== $setup['path'] ) {
	WP_CLI::error( 'Create the temporary site before running this check.' );
}
if ( 'remove' === $mode ) {
	$result = wp_delete_site( $setup['site'] );
	if ( is_wp_error( $result ) ) {
		WP_CLI::error( 'Could not remove the test site.' );
	}
	delete_site_option( $marker );
	WP_CLI::success( 'Removed the temporary site.' );
	return;
}
$modes = array(
	'check' => false,
	'hold'  => true,
	'late'  => 'late',
);
if ( ! array_key_exists( $mode, $modes ) ) {
	WP_CLI::error( 'Use create, check, hold, late or remove.' );
}
$issues = array();
$steps  = $GLOBALS['sowb_registration_checks'] ?? array();
$purges = array( $setup['site'] );
if ( 'hold' === $mode ) {
	array_unshift( $purges, $main );
} elseif ( 'late' === $mode ) {
	$purges[] = $main;
}
if ( $purges !== ( $GLOBALS['sowb_registration_purges'] ?? null ) ) {
	$issues[] = 'queued stylesheet cleanup site';
}
if ( 6 !== count( $steps ) || $modes[ $mode ] !== $setup['hold'] ) {
	$issues[] = 'missing lifecycle checks';
}
foreach ( $steps as $phase => $results ) {
	foreach ( $results as $check => $passed ) {
		if ( ! $passed ) {
			$issues[] = $phase . ' ' . $check;
		}
	}
}
if ( $setup['stored'] !== get_blog_option( $setup['site'], 'siteorigin_widgets_active' ) || $baseline() !== $setup['baseline'] ) {
	$issues[] = 'original settings changed';
}
$active  = $bundle->get_active_widgets();
$images  = wp_get_additional_image_sizes();
$manager = SiteOrigin_Widgets_Widget_Manager::single();
foreach ( Catalog::all() as $slug => $details ) {
	list( $class, $id ) = $details;
	$expected           = ! empty( $active[ $slug ] );
	$block              = WP_Block_Type_Registry::get_instance()->get_registered( Catalog::block( $class ) );
	if ( $expected !== isset( $GLOBALS['wp_widget_factory']->widgets[ $class ] ) ||
		$expected !== isset( $manager->get_registered_widgets()[ $id ] ) ||
		! $block || $expected !== ( $block->supports['inserter'] ?? null ) ) {
		$issues[] = 'main site registry for ' . $slug;
	}
}
if ( ! empty( $active['blog'] ) !== isset( $images['sow-blog-grid'] ) || ! empty( $active['post-carousel'] ) !== isset( $images['sow-carousel-default'] ) ) {
	$issues[] = 'main site image sizes';
}
$setup['hold'] = 'hold' === $mode ? 'late' : 'check' === $mode;
update_site_option( $marker, $setup );
if ( $issues ) {
	WP_CLI::error( 'MU plugin site switch checks failed for ' . implode( ', ', $issues ) );
}
WP_CLI::success( 'Must-use plugin passed six stages of WordPress registration in ' . $mode . ' mode.' );
