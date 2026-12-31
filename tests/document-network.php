<?php
/**
 * Exercise document and widget-area reviews in a temporary second site.
 * Use WP-CLI on an isolated loopback multisite as its super administrator.
 */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\DocumentScope;
use SiteOrigin\Widgets\Rollback;
use SiteOrigin\Widgets\SavedCopies;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! is_multisite() || ! is_super_admin() || ms_is_switched() || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a disposable loopback network and a super administrator.' );
}

global $wpdb;
$account = get_current_user_id();
$main    = get_current_blog_id();
$network = get_network();
$areas   = get_option( 'widget_block', null );
if ( get_option( SavedCopies::AREA ) || get_option( Rollback::AREA ) || ( null !== $areas && ! is_array( $areas ) ) ) {
	WP_CLI::error( 'Use a site without pending preparations.' );
}
$checks         = 0;
$expect         = static function ( $ok, $message ) use ( &$checks ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$visit          = static function ( $site, callable $operation ) {
	switch_to_blog( $site );
	try {
		return $operation();
	} finally {
		restore_current_blog();
	}
};
$highest        = static function () {
	global $wpdb;
	return (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
};
$class          = Catalog::all()['button'][0];
$body           = get_comment_delimited_block_content(
	Catalog::block( $class ),
	array(
		'widgetClass' => $class,
		'widgetData'  => array( 'text' => 'Network walk' ),
	),
	''
);
$token          = strtolower( wp_generate_password( 10, false ) );
$was_installing = wp_installing();
$other          = wpmu_create_blog( $network->domain, trailingslashit( $network->path ) . 'sowb-reviews-' . $token . '/', 'Review', $account, array(), (int) $network->id );
// wpmu_create_blog() leaves installation mode enabled, bypassing
// WordPress option caches. A real review runs under ordinary caching.
wp_installing( $was_installing );
$expect( ! is_wp_error( $other ), 'Create the second site.' );
$other     = (int) $other;
$made      = 0;
$temp      = 0;
$save_area = remove_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18 );
try {
	$id   = max( $highest(), $visit( $other, $highest ) ) + 8;
	$seed = static function () use ( $id, $body, $expect ) {
		global $wpdb;
		$page = wp_insert_post(
			array(
				'import_id'   => $id,
				'post_type'   => 'page',
				'post_title'  => 'Harbour walk',
				'post_status' => 'draft',
			),
			true
		);
		$expect( $id === $page, 'Use the exact same document ID on each site.' );
		$wpdb->update( $wpdb->posts, array( 'post_content' => $body ), array( 'ID' => $id ) );
		clean_post_cache( $id );
		update_option( 'widget_block', array( 1 => array( 'content' => $body ) ) );
	};
	$seed();
	$made = $id;
	$visit( $other, $seed );
	$temp = wp_create_user( 'sowb-review-' . $token, wp_generate_password( 24 ), $token . '@example.invalid' );
	$expect( ! is_wp_error( $temp ), 'Create a separate temporary administrator.' );
	add_user_to_blog( $main, $temp, 'administrator' );
	$state     = static function () use ( $id ) {
		global $wpdb;
		// A callback may have populated or invalidated a different site's
		// caches. Compare both cold WordPress lookups and persisted rows.
		clean_post_cache( $id );
		wp_cache_delete( $id, 'post_meta' );
		foreach ( array( 'alloptions', 'notoptions', 'widget_block', SavedCopies::AREA, Rollback::AREA ) as $option ) {
			wp_cache_delete( $option, 'options' );
		}
		return array(
			$wpdb->get_var( $wpdb->prepare( "SELECT post_content FROM {$wpdb->posts} WHERE ID=%d", $id ) ),
			$wpdb->get_results( $wpdb->prepare( "SELECT meta_key,meta_value FROM {$wpdb->postmeta} WHERE post_id=%d AND meta_key IN (%s,%s) ORDER BY meta_key", $id, SavedCopies::META, Rollback::META ), ARRAY_A ),
			$wpdb->get_results( $wpdb->prepare( "SELECT option_name,option_value FROM {$wpdb->options} WHERE option_name IN ('widget_block',%s,%s) ORDER BY option_name", SavedCopies::AREA, Rollback::AREA ), ARRAY_A ),
			get_post_field( 'post_content', $id, 'raw' ),
			get_post_meta( $id, SavedCopies::META, true ),
			get_post_meta( $id, Rollback::META, true ),
			get_option( 'widget_block' ),
			get_option( SavedCopies::AREA ),
			get_option( Rollback::AREA ),
		);
	};
	$revisions = static function () use ( $id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( "SELECT ID,post_content FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision' ORDER BY ID", $id ), ARRAY_A );
	};
	$before    = $state();
	$remote    = $visit( $other, $state );
	$expect( $before === $remote, 'Identical sources must still have independent authorization.' );
	foreach ( array( $id, 'widgets' ) as $target ) {
		$proof   = SavedCopies::result( $target )['check'];
		$foreign = $visit(
			$other,
			static function () use ( $target, $proof ) {
				return SavedCopies::result( $target, false, true, $proof );
			}
		);
		$expect( is_wp_error( $foreign ) && 'sowb_copies_stale' === $foreign->get_error_code(), 'Reject the same review on a different blog.' );
		wp_set_current_user( $temp );
		$foreign = SavedCopies::result( $target, false, true, $proof );
		$expect( is_wp_error( $foreign ) && 'sowb_copies_stale' === $foreign->get_error_code(), 'Another administrator must obtain a separate review.' );
		wp_set_current_user( $account );
	}
	$drift = static function ( $phase, $as_user, $target, $operation, $expected = 'error' ) use ( $id, $account, $temp, $main, $other, $remote, $state, $visit, $expect, $revisions ) {
		$other_revisions = $visit( $other, $revisions );
		$saved           = $state();
		$ran             = false;
		$change          = static function ( $value, $second = null, $third = null ) use ( $phase, $id, $as_user, $temp, $other, $expected, $target, &$ran ) {
			if ( $ran ) {
				return $value;
			}
			if ( 'added_post_meta' === $phase && ( (int) $second !== $id || ! in_array( $third, array( SavedCopies::META, Rollback::META ), true ) ) ) {
				return $value;
			}
			if ( 'add_post_meta' === $phase && ( (int) $value !== $id || SavedCopies::META !== $second ) ) {
				return $value;
			}
			if ( in_array( $phase, array( 'add_option', 'added_option' ), true ) && SavedCopies::AREA !== $value ) {
				return $value;
			}
			if ( 'wp_insert_post_data' === $phase ) {
				$revision = 'revision' === ( $value['post_type'] ?? '' );
				if ( 'ability' === $target ? $revision : ! $revision ) {
					return $value;
				}
			}
			$ran = true;
			if ( $as_user ) {
				wp_set_current_user( $temp );
			} else {
				switch_to_blog( $other );
				if ( 'balanced' === $expected ) {
					restore_current_blog();
				}
			}
			return $value;
		};
		$prior           = $GLOBALS['wp_current_filter'];
		if ( 'wp_insert_post_data' === $phase ) {
			// Force the pre-write revision even when the last one is identical.
			add_filter( 'wp_save_post_revision_check_for_changes', '__return_false', 200 );
		}
		add_filter( $phase, $change, 15, 3 );
		try {
			$result = $operation( $target );
		} finally {
			remove_filter( $phase, $change, 15 );
			if ( 'wp_insert_post_data' === $phase ) {
				remove_filter( 'wp_save_post_revision_check_for_changes', '__return_false', 200 );
			}
		}
		$expect( $prior === $GLOBALS['wp_current_filter'], 'Restore the WordPress hook stack after ' . $phase );
		$expect( $ran, 'Reach the intended ' . $phase . ' callback.' );
		$expect( get_current_blog_id() === $main && ! ms_is_switched(), 'Recover only the extra site switch for ' . $phase . ' in ' . $target );
		$expect( get_current_user_id() === ( $as_user ? $temp : $account ), 'Never reset the acting account in ' . $phase );
		wp_set_current_user( $account );
		if ( 'error' === $expected ) {
			$expect( is_wp_error( $result ) && $saved === $state(), 'Keep local values unchanged for ' . $phase );
		} else {
			$expect( ! is_wp_error( $result ) && $result['applied'], 'Allow a completed or balanced operation for ' . $phase );
		}
		$expect( $remote === $visit( $other, $state ), 'Keep the second site untouched during ' . $phase );
		$expect( $other_revisions === $visit( $other, $revisions ), 'Preserve all neighboring revisions during ' . $phase );
	};
	$apply = static function ( $target ) {
		return SavedCopies::result( $target, false, true );
	};
	$undo  = static function ( $target ) {
		return SavedCopies::result( $target, true, true );
	};
	foreach ( array( false, true ) as $as_user ) {
		foreach ( array( 'siteorigin_widgets_template_html_sow-button', 'add_post_meta', 'added_post_meta', 'wp_revisions_to_keep', 'wp_insert_post_data' ) as $phase ) {
			$drift( $phase, $as_user, $id, $apply );
		}
		foreach ( array( 'siteorigin_widgets_template_html_sow-button', 'add_option', 'added_option' ) as $phase ) {
			$drift( $phase, $as_user, 'widgets', $apply );
		}
	}
	// An extension can also leave the same account signed in but remove
	// permission during a preparation. Confirm both documents roll back.
	foreach ( array( $id, 'widgets' ) as $target ) {
		$widget = 'widgets' === $target;
		$hook   = $widget ? 'added_option' : 'added_post_meta';
		$deny   = static function ( $caps, $name ) use ( $widget ) {
			return $name === ( $widget ? 'edit_theme_options' : 'edit_post' ) ? array( 'do_not_allow' ) : $caps;
		};
		$revoke = static function ( $first, $second = null, $key = null ) use ( $widget, $deny ) {
			if ( $widget ? SavedCopies::AREA === $first : SavedCopies::META === $key ) {
				add_filter( 'map_meta_cap', $deny, 100, 2 );
			}
		};
		add_action( $hook, $revoke, 5, 3 );
		try {
			$expect( is_wp_error( $apply( $target ) ), 'Recheck document and widget permissions after preparing the snapshot.' );
		} finally {
			remove_filter( 'map_meta_cap', $deny, 100 );
			remove_action( $hook, $revoke, 5 );
		}
		$expect( $before === $state() && $remote === $visit( $other, $state ), 'A lost permission leaves neither a new copy nor a pending snapshot.' );
	}

	$outer = $visit(
		$other,
		static function () use ( $main, $other, $expect ) {
			$scope = new DocumentScope();
			switch_to_blog( $main );
			switch_to_blog( $other );
			$expect( ! $scope->current() && $scope->restore() && $scope->current(), 'An unbalanced stack can end on the same site.' );
			return ms_is_switched() && $other === get_current_blog_id();
		}
	);
	$expect( $outer && ! ms_is_switched(), 'Do not unwind a caller-owned switch.' );
	$drift( 'added_post_meta', false, $id, $apply, 'balanced' );
	foreach ( array( false, true ) as $as_user ) {
		$drift( 'get_post_metadata', $as_user, $id, $undo );
		$drift( 'wp_insert_post_data', $as_user, $id, $undo );
		$drift( 'wp_revisions_to_keep', $as_user, $id, $undo );
	}

	$drift(
		'added_post_meta',
		false,
		$id,
		static function ( $target ) {
			return Rollback::result( $target, false, true );
		}
	);
	$drift( SavedCopies::UPDATED, false, $id, $undo, 'complete' );
	$drift( 'added_option', false, 'widgets', $apply, 'balanced' );
	foreach ( array( false, true ) as $as_user ) {
		$drift( 'option_' . SavedCopies::AREA, $as_user, 'widgets', $undo );
	}
	$drift( 'update_option_widget_block', false, 'widgets', $undo, 'complete' );
	$expect( $before === $state(), 'Rollback consumes the correct snapshots.' );
	// A plugin is allowed to perform its own balanced save on another
	// site, even with the same target ID and the same metadata key.
	foreach ( array( $id, 'widgets' ) as $target ) {
		$widget = 'widgets' === $target;
		$hook   = $widget ? 'add_option' : 'add_post_meta';
		$nested = false;
		$write  = static function ( $first, $second ) use ( &$nested, $widget, $target, $apply, $undo, $visit, $other, $expect ) {
			if ( $nested || ( $widget ? SavedCopies::AREA !== $first : SavedCopies::META !== $second ) ) {
				return;
			}
			$nested = true;
			$visit(
				$other,
				static function () use ( $target, $apply, $undo, $expect ) {
					$result = $apply( $target );
					$expect( ! is_wp_error( $result ) && $result['applied'], 'Allow a nested review on a second site.' );
					$result = $undo( $target );
					$expect( ! is_wp_error( $result ) && $result['applied'], 'Restore only the nested snapshot.' );
				}
			);
		};
		add_action( $hook, $write, 10, 2 );
		try {
			$result = $apply( $target );
			$expect( $nested && ! is_wp_error( $result ) && $result['applied'], 'Continue the independent outer operation.' );
		} finally {
			remove_action( $hook, $write, 10 );
		}
		$result = $undo( $target );
		$expect( ! is_wp_error( $result ) && $result['applied'] && $before === $state() && $remote === $visit( $other, $state ), 'Reversing both saves preserves all sources.' );
	}
	require __DIR__ . '/fixtures/ability-network.php';
	require __DIR__ . '/fixtures/import-network.php';
} finally {
	while ( ms_is_switched() ) {
		restore_current_blog();
	}
	wp_set_current_user( $account );
	if ( $made ) {
		wp_delete_post( $made, true );
	}
	if ( null === $areas ) {
		delete_option( 'widget_block' );
	} else {
		update_option( 'widget_block', $areas );
	}
	if ( $save_area ) {
		add_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18, 2 );
	}
	delete_option( SavedCopies::AREA );
	delete_option( Rollback::AREA );
	wp_delete_site( $other );
	if ( $temp && ! is_wp_error( $temp ) ) {
		if ( ! function_exists( 'wpmu_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/ms.php';
		}
		wpmu_delete_user( $temp );
	}
}
WP_CLI::success( $checks . ' network saved-copy, rollback and draft widget checks.' );
