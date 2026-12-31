<?php
/**
 * Follow sidebar callbacks across cold requests, including a real settings form
 * redirect. Run the phases together on the disposable install in wordpress-ci.
 */
use SiteOrigin\Shared\SidebarRecovery;

defined( 'WP_CLI' ) && WP_CLI || exit;

list( $step, $token ) = $args;
if ( ! preg_match( '/^[a-f0-9]{16}$/D', $token ) || ! is_admin() || ! current_user_can( 'manage_options' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a disposable local site with an administrator and a new session ID.' );
}

$check  = static function ( $ok, $message ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
};
$key    = '_sowb_toggle_test_' . $token;
$active = 'siteorigin_widgets_active';
$bundle = SiteOrigin_Widgets_Bundle::single();
$copy   = get_option( $key );
if ( 'cleanup' === $step ) {
	if ( $copy ) {
		foreach ( $copy as $name => $value ) {
			if ( null === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		delete_option( SidebarRecovery::OPTION );
		delete_option( $key );
	}
	return;
}

$area   = 'sowb-' . $token;
$footer = $area . '-footer';
foreach ( array( $area, $footer ) as $name ) {
	register_sidebar(
		array(
			'id'   => $name,
			'name' => $name,
		)
	);
}
$order   = array( 'text-21', 'sow-button-41', 'sow-editor-31', 'text-22', 'sow-button-42' );
$buttons = array( '_multiwidget' => 1 );
foreach ( array( 41, 42, 43, 44 ) as $id ) {
	$buttons[ $id ] = array(
		'text' => 'Estuary ' . $id,
		'url'  => '/guide/',
	);
}
if ( 'seed' === $step ) {
	$check( ! $copy && ! get_option( SidebarRecovery::OPTION ), 'Use a clean install with no pending recovery.' );
	$before = array();
	foreach ( array( $active, 'widget_sow-button', 'widget_sow-editor', 'widget_text', 'sidebars_widgets' ) as $name ) {
		$before[ $name ] = get_option( $name, null );
	}
	$check( add_option( $key, $before, '', false ), 'Save the original settings for cleanup.' );
	delete_option( $active );
	update_option( 'widget_sow-button', $buttons );
	update_option(
		'widget_sow-editor',
		array(
			31             => array( 'text' => 'Tide table' ),
			'_multiwidget' => 1,
		)
	);
	update_option(
		'widget_text',
		array(
			21             => array( 'text' => 'North' ),
			22             => array( 'text' => 'South' ),
			'_multiwidget' => 1,
		)
	);
	// Fresh installations ship block widgets in sidebars from another theme.
	// Park those blocks explicitly so core does not migrate them into our footer.
	$areas                          = array_fill_keys( array_keys( $GLOBALS['wp_registered_sidebars'] ), array() );
	$areas['wp_inactive_widgets']   = array_values( preg_grep( '/^block-[0-9]+$/D', array_keys( $GLOBALS['wp_registered_widgets'] ) ) );
	$areas[ $area ]                 = $order;
	$areas[ $footer ]               = array( 'sow-button-43' );
	$areas['wp_inactive_widgets'][] = 'sow-button-44';
	wp_set_sidebars_widgets( $areas );
	return;
}
$check( $copy, 'Seed this session before testing the settings.' );

$submit = static function ( $off ) use ( $bundle ) {
	$choices = $bundle->get_active_widgets( false );
	foreach ( array( 'hero', 'cta', 'button', 'editor' ) as $slug ) {
		$choices[ $slug ] = $slug !== $off;
	}
	$_POST    = array(
		'action'   => 'sowb_save',
		'_wpnonce' => wp_create_nonce( 'sowb_save' ),
		'active'   => array_keys( array_filter( $choices ) ),
	);
	$_REQUEST = $_POST;
	do_action( 'admin_post_sowb_save' );
	throw new RuntimeException( 'Settings should redirect after the write.' );
};
if ( 'disable' === $step ) {
	$check( false === get_option( $active ) && isset( $GLOBALS['wp_registered_widgets']['sow-button-41'] ), 'Button works before the first settings save.' );
	$submit( 'button' );
}
$settings = $bundle->get_active_widgets();
$areas    = get_option( 'sidebars_widgets' );
$check( get_option( 'widget_sow-button' ) === $buttons, 'Keep the original instances, including the inactive button.' );
$check( ! empty( $settings['hero'] ) && ! empty( $settings['cta'] ), 'The settings form enabled both Button consumers.' );
if ( 'verify' === $step ) {
	$check( $order === $areas[ $area ] && array( 'sow-button-43' ) === $areas[ $footer ], 'Restore the original order on both sidebars.' );
	$check( in_array( 'sow-button-44', $areas['wp_inactive_widgets'], true ) && ! get_option( SidebarRecovery::OPTION ), 'Leave inactive instances inactive and clear pending slots.' );
	ob_start();
	dynamic_sidebar( $area );
	dynamic_sidebar( $footer );
	$html = ob_get_clean();
	foreach ( array( 'North', 'Estuary 41', 'Tide table', 'South', 'Estuary 42', 'Estuary 43' ) as $label ) {
		$check( 1 === substr_count( $html, $label ), 'The restored sidebar must contain one copy of ' . $label );
	}
	$check( false === strpos( $html, 'Estuary 44' ), 'The inactive button stays off the page.' );
	$check( $bundle->deactivate_widget( 'button' ), 'Disable Button before an explicit move.' );
	return;
}

$button  = 'api' !== $step;
$missing = $button ? 'sow-button-41' : 'sow-editor-31';
$check( empty( $settings[ $button ? 'button' : 'editor' ] ) && ! isset( $GLOBALS['wp_registered_widgets'][ $missing ] ), 'The disabled widget is absent from the factory.' );
$check( $order === $areas[ $area ] && array( 'sow-button-43' ) === $areas[ $footer ], 'Restore earlier positions before the ' . $step . ' preload.' );
$check( false === strpos( wp_json_encode( get_option( SidebarRecovery::OPTION ) ), 'Estuary' ), 'Recovery data must not copy widget text.' );

// The editor requests this list without an explicit sidebar edit. Core can
// persist the remaining entries with sparse integer keys.
$GLOBALS['sidebars_widgets'] = wp_get_sidebars_widgets();
$request                     = new WP_REST_Request( 'GET', '/wp/v2/widgets' );
$request->set_param( 'context', 'edit' );
$check( 200 === rest_do_request( $request )->get_status(), 'Open the Widgets editor.' );
$areas = get_option( 'sidebars_widgets' );
$check( ! in_array( $missing, $areas[ $area ], true ), 'Core removed the unregistered entry.' );
if ( 'swap' === $step ) {
	// Saving another control may also renumber all remaining positions.
	$areas[ $area ] = array_values( $areas[ $area ] );
	wp_set_sidebars_widgets( $areas );
	$submit( 'editor' );
} elseif ( 'api' === $step ) {
	$check( $bundle->activate_widget( 'editor' ) && $bundle->deactivate_widget( 'button' ), 'Swap the two providers using the public API.' );
} elseif ( 'move' === $step ) {
	// Explicitly parking one instance must not restore it in two places.
	$areas['wp_inactive_widgets'][] = 'sow-button-41';
	wp_set_sidebars_widgets( $areas );
	$check( $bundle->activate_widget( 'button' ), 'Reactivate after the move.' );
	$areas = get_option( 'sidebars_widgets' );
	$check( in_array( 'sow-button-41', $areas['wp_inactive_widgets'], true ), 'Respect the new placement.' );
	$check( array_values( array_diff( $order, array( 'sow-button-41' ) ) ) === array_values( $areas[ $area ] ), 'Restore just the other button.' );
	$check( array( 'sow-button-43' ) === $areas[ $footer ] && ! get_option( SidebarRecovery::OPTION ), 'Recover the other sidebar independently.' );
	WP_CLI::success( 'Sidebar placements survived the settings screen and activation API.' );
} elseif ( 'enable' === $step ) {
	$check( $bundle->activate_widget( 'button' ), 'Reactivate the dependency.' );
} else {
	WP_CLI::error( 'Unknown sidebar test step.' );
}
