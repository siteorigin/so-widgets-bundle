<?php
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ClassicDrafts;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $contains ) {
	$page      = $GLOBALS['pagenow'] ?? '';
	$owner     = wp_get_current_user();
	$secondary = 0;
	$original  = $owner->allcaps;
	$data      = array(
		'text'  => 'Sand',
		'extra' => array( 'saved' => true ),
	);
	$widget    = clone Catalog::widget( 'editor' );
	$widget->_set( 14 );
	try {
		$GLOBALS['pagenow'] = 'post.php';
		$check( '' === ClassicDrafts::scope(), 'Leave post editor recovery to Gutenberg and Page Builder.' );
		$editor = wp_scripts()->registered['sowb-editor'];
		$deps   = $editor->deps;
		$check( ! in_array( 'sowb-classic-recovery', $deps, true ), 'The normal editor bundle has no recovery dependency.' );
		$GLOBALS['pagenow'] = 'widgets.php';
		add_filter( 'use_widgets_block_editor', '__return_true', PHP_INT_MAX );
		$check( '' === ClassicDrafts::scope(), 'Do not duplicate block editor recovery in the widget area.' );
		remove_filter( 'use_widgets_block_editor', '__return_true', PHP_INT_MAX );
		add_filter( 'use_widgets_block_editor', '__return_false', PHP_INT_MAX );
		$scope = ClassicDrafts::scope();
		$check( $scope && $scope === ClassicDrafts::scope(), 'Reopening the same Widgets screen has the same opaque account and permission scope.' );
		add_filter( 'siteorigin_widgets_backup', '__return_false' );
		$check( '' === ClassicDrafts::scope(), 'Respect the old opt-out filter.' );
		remove_filter( 'siteorigin_widgets_backup', '__return_false' );
		$owner->allcaps['sowb_test_restricted_feature'] = true;
		$check( $scope !== ClassicDrafts::scope(), 'Even a permission change that preserves access invalidates the previous draft.' );
		$owner->allcaps = $original;
		$check( $scope === ClassicDrafts::scope(), 'Use the original session after restoring the permission set.' );
		wp_set_current_user( 0 );
		$check( '' === ClassicDrafts::scope(), 'A signed out visitor has no editor recovery scope.' );
		if ( ! is_multisite() ) {
			$secondary = wp_insert_user(
				array(
					'user_login' => 'classic-restore-' . wp_generate_uuid4(),
					'user_pass'  => wp_generate_password( 30 ),
					'role'       => 'subscriber',
				)
			);
			$check( is_int( $secondary ) && $secondary > 0, 'Create a second local test user.' );
			$other = wp_set_current_user( $secondary );
			$check( '' === ClassicDrafts::scope(), 'An account without widget permissions has no recovery key.' );
			$other->allcaps = $original;
			$alternate      = ClassicDrafts::scope();
			$check( $alternate && $alternate !== $scope, 'Even with the same in-memory permissions, a second user receives a different scope.' );
		}
		wp_set_current_user( $owner->ID );
		$signature = ClassicDrafts::baseline( $widget, $data, 'widget' );
		$check( $signature && false === strpos( $signature, $data['text'] ), 'Only a baseline identifier is exposed.' );
		$check( $signature === ClassicDrafts::baseline( $widget, $data, 'widget' ), 'Reopening unchanged fields is stable.' );
		$data['extra']['saved'] = false;
		$check( $signature !== ClassicDrafts::baseline( $widget, $data, 'widget' ), 'Even an extension-only change requires a new baseline.' );
		$data['extra']['saved'] = true;
		$check( '' === ClassicDrafts::baseline( $widget, $data, 'settings' ), 'Global plugin settings cannot be restored from tab data.' );
		$widget->_set( 15 );
		$check( $signature !== ClassicDrafts::baseline( $widget, $data, 'widget' ), 'An adjacent identical widget has a different identity.' );
		$widget->_set( '__i__' );
		$check( '' === ClassicDrafts::baseline( $widget, $data, 'widget' ), 'A new widget without a saved position is ineligible.' );
		foreach ( array( 'contact', 'google-map', 'lottie-player' ) as $slug ) {
			$item = clone Catalog::widget( $slug );
			$item->_set( 17 );
			$check( '' === ClassicDrafts::baseline( $item, $data, 'widget' ), 'Exclude provider or contact controls in ' . $slug . '.' );
		}

		$declared                 = Catalog::schema( 'editor' );
		$exposed                  = $declared;
		$exposed['extra']         = array( 'type' => 'text' );
		$exposed['title']['type'] = 'password';
		ClassicDrafts::controls( $exposed, $declared );
		$check( ! empty( $exposed['text']['draft'] ), 'Original rich text can be restored as source.' );
		$check( ! isset( $exposed['extra']['draft'] ) && ! isset( $exposed['title']['draft'] ), 'An added control and a changed type are both excluded.' );

		$widget->_set( 14 );
		ob_start();
		$widget->form( $data );
		$markup = ob_get_clean();
		$check( 1 === count( array_keys( $editor->deps, 'sowb-classic-recovery', true ) ), 'The classic screen loads a single recovery dependency.' );
		$contains( $markup, ' data-sow-draft="', 'A classic form provides an opaque baseline for this numbered widget.' );
	} finally {
		wp_set_current_user( $owner->ID );
		$owner->allcaps = $original;
		if ( is_int( $secondary ) && $secondary > 0 ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( $secondary );
		}
		$GLOBALS['pagenow'] = $page;
		if ( isset( $editor, $deps ) ) {
			$editor->deps = $deps;
		}
		remove_filter( 'siteorigin_widgets_backup', '__return_false' );
		remove_filter( 'use_widgets_block_editor', '__return_true', PHP_INT_MAX );
		remove_filter( 'use_widgets_block_editor', '__return_false', PHP_INT_MAX );
	}
} )();
