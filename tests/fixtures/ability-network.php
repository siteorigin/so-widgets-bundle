<?php
/** Permission, parsing and editing must stay bound to the authorizing site and account. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $id, $main, $account, $temp, $other, $state, $visit, $revisions, $drift, $expect ) {
	$actions = SiteOrigin_Widgets_Block_Abilities::single();
	$reader  = SiteOrigin_Widgets_Bundle_AI_Exposure::single();
	$edit    = static function () use ( $actions, $id ) {
		return $actions->widget_update(
			array(
				'post_id'     => $id,
				'widget_data' => array( 'text' => 'Updated pier' ),
			)
		);
	};
	$read    = static function () use ( $actions, $id ) {
		return $actions->widget_get( array( 'post_id' => $id ) );
	};
	$rest    = static function () use ( $reader, $id ) {
		return $reader->rest_get_widgets( array( 'id' => $id ) );
	};
	$expect( 'Network walk' === $read()['widgets'][0]['widget_data']['text'], 'A permitted ability can see the draft on this site.' );
	$expect( $rest() instanceof WP_REST_Response, 'A permitted REST reader can see the selected draft.' );
	foreach ( array( false, true ) as $as_user ) {
		$drift( 'block_parser_class', $as_user, 'ability-read', $read );
		$drift( 'block_parser_class', $as_user, 'rest-read', $rest );
		foreach ( array( 'block_parser_class', 'siteorigin_widgets_sanitize_instance_sow-button', 'wp_insert_post_data', 'pre_post_update' ) as $hook ) {
			$prior = $revisions();
			$drift( $hook, $as_user, 'ability', $edit );
			$expect( $prior === $revisions(), 'An interrupted edit does not create a local revision at ' . $hook );
		}
	}

	// An unchanged account can also lose the capability in the same request.
	$deny   = static function ( $caps, $capability, $user, $args ) use ( $id ) {
		if ( 'edit_post' === $capability && $id === (int) ( $args[0] ?? 0 ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	};
	$revoke = static function ( $value ) use ( $deny ) {
		add_filter( 'map_meta_cap', $deny, 99, 4 );
		return $value;
	};
	foreach ( array(
		array( 'block_parser_class', $read ),
		array( 'block_parser_class', $rest ),
		array( 'siteorigin_widgets_sanitize_instance_sow-button', $edit ),
		array( 'pre_post_update', $edit ),
	) as $case ) {
		list( $phase, $run ) = $case;
		$before              = $state();
		$saved               = $revisions();
		add_filter( $phase, $revoke );
		try {
			$result = $run();
			$expect( has_filter( 'map_meta_cap', $deny ) && is_wp_error( $result ), 'Honor withdrawn editing rights during ' . $phase );
		} finally {
			remove_filter( $phase, $revoke );
			remove_filter( 'map_meta_cap', $deny, 99 );
		}
		$expect( $before === $state() && $saved === $revisions(), 'Leave a revoked edit and its revisions intact.' );
	}

	// Another editor can open the draft while a widget is being validated.
	$locked = static function ( $value, $post_id, $name ) use ( $id, $temp ) {
		return (int) $post_id === $id && '_edit_lock' === $name ? time() . ':' . $temp : $value;
	};
	$lock   = static function () use ( $locked ) {
		add_filter( 'get_post_metadata', $locked, 10, 3 );
	};
	$before = $state();
	$saved  = $revisions();
	add_action( 'pre_post_update', $lock );
	try {
		$expect( is_wp_error( $edit() ), 'Respect a concurrent lock immediately before saving.' );
	} finally {
		remove_action( 'pre_post_update', $lock );
		remove_filter( 'get_post_metadata', $locked );
	}
	$expect( $before === $state() && $saved === $revisions(), 'Do not edit or create revisions while locked.' );

	// A complete independent edit inside a hook may legitimately touch another site.
	$nested = false;
	$inner  = static function ( $record ) use ( $id, $main, $other, $visit, $actions, $expect, &$nested ) {
		if ( (int) $record !== $id || $main !== get_current_blog_id() || $nested ) {
			return;
		}
		$nested = true;
		$inside = $visit(
			$other,
			static function () use ( $actions, $id ) {
				return $actions->widget_update(
					array(
						'post_id'     => $id,
						'widget_data' => array( 'text' => 'Second park' ),
					)
				);
			}
		);
		$expect( ! is_wp_error( $inside ) && 'ok' === $inside['status'], 'Allow an independent nested edit on the second site.' );
	};
	add_action( 'pre_post_update', $inner );
	try {
		$result = $edit();
	} finally {
		remove_action( 'pre_post_update', $inner );
	}
	$expect( $nested && ! is_wp_error( $result ) && 'ok' === $result['status'], 'The balanced operation can finish on the current site.' );
	$local  = $state()[0];
	$remote = $visit( $other, $state )[0];
	$expect( false !== strpos( $local, 'Updated pier' ) && false === strpos( $local, 'Second park' ), 'Keep the first edit on its own site.' );
	$expect( false !== strpos( $remote, 'Second park' ) && false === strpos( $remote, 'Updated pier' ), 'Keep the second edit on its own site.' );

	// The block parser also runs after a successful write.
	$inspect = static function ( $record ) use ( $id, $revoke ) {
		if ( (int) $record === $id ) {
			add_filter( 'block_parser_class', $revoke );
		}
	};
	add_action( 'wp_after_insert_post', $inspect, 999 );
	try {
		$result = $actions->widget_update(
			array(
				'post_id'     => $id,
				'widget_data' => array( 'text' => 'First pier' ),
			)
		);
		$expect( has_filter( 'map_meta_cap', $deny ) && ! is_wp_error( $result ) && 'readback-failed' === $result['status'] && ! (array) $result['widget_data'], 'Recheck permission after parsing the new draft.' );
	} finally {
		remove_action( 'wp_after_insert_post', $inspect, 999 );
		remove_filter( 'block_parser_class', $revoke );
		remove_filter( 'map_meta_cap', $deny, 99 );
	}
	$expect( false !== strpos( $state()[0], 'First pier' ), 'The completed first save is available to the original editor.' );

	// Once core has saved, report the completed write without another account's readback.
	$after = static function ( $record ) use ( $id, $temp ) {
		if ( (int) $record === $id ) {
			wp_set_current_user( $temp );
		}
	};
	add_action( 'wp_after_insert_post', $after, 999 );
	try {
		$result = $actions->widget_update(
			array(
				'post_id'     => $id,
				'widget_data' => array( 'text' => 'New pier' ),
			)
		);
		$expect( $temp === get_current_user_id(), 'Leave the replacement user in place.' );
		$expect( ! is_wp_error( $result ) && 'readback-failed' === $result['status'] && $result['updated'] && ! (array) $result['widget_data'], 'Report a committed change without a cross-account readback.' );
	} finally {
		remove_action( 'wp_after_insert_post', $after, 999 );
		wp_set_current_user( $account );
	}
	$expect( false !== strpos( $state()[0], 'New pier' ) && $visit( $other, $state )[0] === $remote, 'Confirm the saved change and the neighboring site.' );
} )();
