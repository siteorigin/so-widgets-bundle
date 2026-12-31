<?php
/** Page Builder 2 can serve a previous Add Widget list and category tabs across requests. */

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $expect ) {
	$entries = array();
	foreach ( SiteOrigin\Widgets\Catalog::all() as $item ) {
		$entries[ $item[0] ] = array();
	}
	$grouped = siteorigin_widget_add_bundle_groups( $entries );
	foreach ( SiteOrigin\Widgets\Catalog::all() as $item ) {
		$icons  = explode( ' ', $grouped[ $item[0] ]['icon'] );
		$needed = array( 'so-widget-icon', 'dashicons', 'dashicons-' . $item[3] );
		$expect( ! array_diff( $needed, $icons ), $item[2] . ' has a visible core icon in the classic picker.' );
	}
	$expect( $grouped === siteorigin_widget_add_bundle_groups( $grouped ), 'Repeating the filter cannot duplicate the icon classes.' );
	$class                       = 'SiteOrigin_Widget_Headline_Widget';
	$entries[ $class ]['icon']   = 'brand custom-heading';
	$entries[ $class ]['groups'] = array( 'custom' );
	$custom                      = siteorigin_widget_add_bundle_groups( $entries )[ $class ];
	$expect( 'so-widget-icon so-widget-icon-headline brand custom-heading' === $custom['icon'], 'Keep both legacy classes and a custom icon without adding a second glyph.' );
	$expect( in_array( 'custom', $custom['groups'], true ), 'Keep an earlier widget category.' );
	$entries[ $class ]['icon'] = 'dashicons-screenoptions';
	$expect( $grouped[ $class ]['icon'] === siteorigin_widget_add_bundle_groups( $entries )[ $class ]['icon'], 'The generic Page Builder 3 placeholder can use the widget icon.' );
} )( $expect );

( static function ( $expect ) {
	$bundle = SiteOrigin_Widgets_Bundle::single();
	$option = 'siteorigin_widgets_active';
	$before = get_option( $option );
	$keys   = array( 'siteorigin_panels_widgets', 'siteorigin_panels_widget_dialog_tabs' );
	$other  = 'sowb_dialog_fixture_' . wp_generate_uuid4();
	$prime  = static function () use ( $keys ) {
		foreach ( $keys as $key ) {
			set_transient( $key, array( 'warm' ), MINUTE_IN_SECONDS );
		}
	};
	$check  = static function ( $event, $changed = true ) use ( $expect, $keys, $other ) {
		$expected = $changed && defined( 'SITEORIGIN_PANELS_VERSION' ) ? false : array( 'warm' );
		foreach ( $keys as $key ) {
			$expect( $expected === get_transient( $key ), $event . ' should keep the correct state for ' . $key );
		}
		$expect( 'keep' === get_transient( $other ), $event . ' leaves unrelated data alone.' );
	};
	try {
		delete_option( $option );
		set_transient( $other, 'keep', MINUTE_IN_SECONDS );
		$prime();
		$expect( $bundle->activate_widget( 'headline', false ), 'Enable Headline on a fresh site.' );
		$check( 'First activation' );
		$prime();
		$expect( $bundle->deactivate_widget( 'headline' ), 'Disable Headline via the public API.' );
		$check( 'Deactivation' );
		$prime();
		$settings = get_option( $option );
		update_option( $option, $settings );
		$check( 'Unchanged settings', false );
		$settings['headline'] = true;
		update_option( $option, $settings );
		$check( 'Settings save' );
		$prime();
		delete_option( $option );
		$check( 'Reset to defaults' );
	} finally {
		if ( false !== $before ) {
			update_option( $option, $before );
		} else {
			delete_option( $option );
		}
		foreach ( $keys as $key ) {
			delete_transient( $key );
		}
		delete_transient( $other );
	}
} )( $expect );
