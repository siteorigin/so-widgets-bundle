<?php
/** Optional comparison with the active Premium 1.x metabox on a local upgrade site. */
use SiteOrigin\Widgets\Audience;
use SiteOrigin\Widgets\WidgetDocuments;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $image, $path, $insert ) {
	if ( function_exists( 'siteorigin_premium_document_restricted' ) ||
		! class_exists( 'SiteOrigin_Premium_Plugin_Toggle_Visibility_Metabox', false ) ) {
		return;
	}
	$active   = SiteOrigin_Premium_Plugin_Toggle_Visibility_Metabox::single();
	$hook     = array( $active, 'content_visibility' );
	$priority = has_filter( 'the_content', $hook );
	if ( false === $priority ) {
		return;
	}

	$reader    = get_current_user_id();
	$prior     = $GLOBALS['post'] ?? null;
	$had       = array_key_exists( 'post', $GLOBALS );
	$context   = $active->premiumMeta;
	$source    = $insert( '<p>Apple orchard</p>' . $image( $path ), array( 'post_type' => 'page' ) );
	$host      = $insert( '<p>Another page</p>', array( 'post_type' => 'page' ) );
	$document  = get_post( $source );
	$block     = parse_blocks( $image( $path ) )[0];
	$native    = new WP_Block( $block, array( 'postId' => $source ) );
	$original  = array(
		'redirect' => '',
		'content'  => array(
			'message_tinymce' => 'Members only',
			'message_builder' => '',
			'content_type'    => 'text',
		),
		'advanced' => array(
			'scheduling' => array(),
			'user_roles' => array( 'administrator' ),
		),
	);
	$window    = static function ( $start, $end ) {
		return array(
			'action'   => 'show',
			'advanced' => array(
				'scheduling' => array(
					'toggle_date_from' => $start,
					'toggle_date_to'   => $end,
				),
			),
		);
	};
	$two_times = $window( '2005-03-05 08:00', '2095-03-05' );
	$two_times['advanced']['scheduling']['toggle_time_from'] = '8:00 am';
	$tests   = array(
		'after login'                => array( array( 'action' => 'disable_logged_out' ), true, false ),
		'prior status'               => array( array( 'status' => 'disable_logged_out' ), true, false ),
		'guest only'                 => array( array( 'action' => 'disable_logged_in' ), false, true ),
		'during season'              => array( $window( '2005-03-05', '2095-03-05' ), true, true ),
		'historic date picker'       => array( $window( 'Sat Mar 5 2005', '2095-03-05' ), true, true ),
		'login with single boundary' => array( array( 'action' => 'disable_logged_out' ) + $window( '2095-03-05', '' ), true, false ),
		'future season'              => array( $window( '2095-03-05', '2095-04-01' ), false, false ),
		'incomplete season'          => array( $window( '2095-03-05', '' ), false, false ),
		'duplicate clock'            => array( $two_times, false, false ),
		'invalid season'             => array( $window( '2005-02-30', '2095-03-05' ), false, false ),
		'hidden'                     => array( array( 'action' => 'disabled' ), false, false ),
		'original form'              => array( array( 'action' => 'show' ) + $original, true, true ),
		'original exclusion'         => array( array( 'action' => 'disabled' ) + $original, false, false ),
		'unrecognized list'          => array(
			array(
				'action'   => 'show',
				'advanced' => array( 'user_roles' => array( 'administrator' ) ),
			),
			false,
			false,
		),
		'migrated original policy'   => array(
			array(
				'action'                 => 'show',
				'siteorigin_role_policy' => 'original',
				'advanced'               => array( 'user_roles' => 'administrator' ),
			),
			true,
			true,
		),
		'new role setting'           => array(
			array(
				'action'                 => 'show',
				'siteorigin_role_policy' => 'selected',
			) + $original,
			false,
			false,
		),
	);
	$removed = false;
	try {
		require __DIR__ . '/legacy-excerpt.php';
		$GLOBALS['post'] = get_post( $host );
		$surrounding     = $GLOBALS['post'];
		foreach ( $tests as $label => list( $options, $signed, $guest ) ) {
			$meta = array( 'toggle_visibility' => $options + array( 'target' => 'content' ) );
			update_post_meta( $source, 'siteorigin_premium_meta', $meta );
			foreach ( array(
				$reader => $signed,
				0       => $guest,
			) as $user => $granted ) {
				wp_set_current_user( $user );
				$before = $active->premiumMeta;
				$check( $granted === Audience::available( $document ), 'Only a live provider can authorize the original rule for ' . $label );
				$html = call_user_func( $native->block_type->render_callback, $block['attrs'], '', $native );
				$check( $granted === ( false !== strpos( $html, 'Eastern shore' ) ), 'The requested post controls a nested widget for ' . $label );
				$check( $granted === ! WidgetDocuments::withheld( $document ), 'The document agrees with its widget for ' . $label );
				$check( WidgetDocuments::withheld( $document, true ), 'Live eligibility cannot authorize sharing for ' . $label );
				$check( $surrounding === $GLOBALS['post'] && $active->premiumMeta === $before, 'The outer loop and original metabox stay intact for ' . $label );
				$check( get_post_meta( $source, 'siteorigin_premium_meta', true ) === $meta, 'Original data stays intact for ' . $label );
			}
			wp_set_current_user( $reader );
		}
		update_post_meta(
			$source,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'page',
					'action' => 'disable_logged_out',
				),
			)
		);
		$check( Audience::available( $document ), 'An active original page rule can recognize its reader.' );
		$removed = remove_filter( 'the_content', $hook, $priority );
		$check( ! Audience::available( $document ), 'An inactive original metabox cannot grant live access.' );
	} finally {
		wp_set_current_user( $reader );
		if ( $removed ) {
			add_filter( 'the_content', $hook, $priority );
		}
		$active->premiumMeta = $context;
		if ( $had ) {
			$GLOBALS['post'] = $prior;
		} else {
			unset( $GLOBALS['post'] );
		}
	}
} )();
