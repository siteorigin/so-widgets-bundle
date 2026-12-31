<?php
/** Exercise the three-argument Video SEO filter without a commercial plugin. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Indexing;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$hook = 'wpseo_video_index_content';
	$check( 20 === has_filter( $hook, array( Indexing::class, 'video' ) ), 'Widget video analysis follows the Page Builder pass.' );
	$class   = Catalog::all()['video'][0];
	$block   = static function ( string $name, string $file, int $attachment = 0 ) use ( $class ) {
		$source = array( 'self_video_fallback' => home_url( '/wp-content/uploads/' . $file . '.mp4' ) );
		if ( $attachment ) {
			$source['self_video'] = $attachment;
		}
		$settings = array(
			'host_type' => 'self',
			'video'     => array( 'self_sources' => array( $source ) ),
		);
		return get_comment_delimited_block_content(
			$name,
			array(
				'widgetClass' => $class,
				'widgetData'  => $settings,
			),
			''
		);
	};
	$generic = $block( Blocks::LEGACY, 'tide-review' );
	$named   = $block( Catalog::block( $class ), 'bird-review' );
	$hidden  = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $block( Blocks::LEGACY, 'mist-review' ) );
	$native  = '<p>Between clips [sowb_test_scan]</p>';
	$id      = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_title'  => 'Local video scan',
			'post_status' => 'publish',
		)
	);
	$check( $id > 0, 'Create a disposable public video page.' );
	$parent = wp_insert_post(
		array(
			'post_title'  => 'Local video parent',
			'post_status' => 'private',
		)
	);
	$clip   = wp_insert_attachment(
		array(
			'post_title'     => 'Private video',
			'post_status'    => 'inherit',
			'post_mime_type' => 'video/mp4',
			'guid'           => home_url( '/locked-scan.mp4' ),
		),
		'',
		$parent
	);
	$body   = $generic . $native . $hidden . $named . $block( Blocks::LEGACY, 'private-fallback', $clip );
	$old    = $GLOBALS['post'] ?? null;
	$legacy = static function ( $data, $input ) use ( $id, $body ) {
		if ( $id === ( $input['ID'] ?? 0 ) ) {
			$data['post_content'] = wp_slash( $body );
		}
		return $data;
	};
	$called = 0;
	add_shortcode(
		'sowb_test_scan',
		static function () use ( &$called ) {
			++$called;
		}
	);
	add_filter( 'wp_insert_post_data', $legacy, PHP_INT_MAX, 2 );
	try {
		$check( $parent && $clip, 'Create a media record with a private parent.' );
		wp_update_post(
			array(
				'ID'           => $id,
				'post_content' => $body,
			)
		);
		$page = get_post( $id );
		$check( $body === $page->post_content, 'The 1.x post still uses self-closing widget blocks.' );
		$GLOBALS['post'] = null;
		$read            = apply_filters( $hook, $body, array(), $page );
		$check( false === strpos( $read, 'wp:sowb/' ) && false !== strpos( $read, 'tide-review.mp4' ) && false !== strpos( $read, 'bird-review.mp4' ), 'Both public videos reach the read-only scan.' );
		$check( false === strpos( $read, 'mist-review.mp4' ) && false !== strpos( $read, $native ) && ! $called, 'A hidden parent stays hidden and neighboring shortcodes never run.' );
		$check( false === strpos( $read, 'locked-scan.mp4' ) && false === strpos( $read, 'private-fallback.mp4' ), 'A private attachment contributes neither its source nor its fallback.' );
		$check( $body === get_post_field( 'post_content', $id, 'raw' ), 'A scan never writes a portable copy.' );
		$GLOBALS['post'] = $page;
		foreach ( array( '', false, null, $native, $generic ) as $override ) {
			$check( $override === Indexing::video( $override, array(), $page ), 'A provider override is left intact.' );
		}
		$check( $body === Indexing::video( $body, $page ), 'Neither the global post nor the second argument becomes the source.' );
		$other               = clone $page;
		$other->post_content = $named;
		$check( $named === Indexing::video( $named, array(), $other ), 'A stale post object cannot render a substituted body.' );
		foreach ( array(
			array( 'post_password' => '0' ),
			array(
				'post_status'   => 'draft',
				'post_password' => '',
			),
		) as $changes ) {
			wp_update_post( array( 'ID' => $id ) + $changes );
			$restricted = Indexing::video( $body, array(), $page );
			$check( false === strpos( $restricted, '.mp4' ) && false !== strpos( $restricted, $native ), 'Current visibility wins over stale public data.' );
		}
	} finally {
		remove_filter( 'wp_insert_post_data', $legacy, PHP_INT_MAX );
		remove_shortcode( 'sowb_test_scan' );
		$GLOBALS['post'] = $old;
		wp_delete_attachment( $clip, true );
		wp_delete_post( $parent, true );
		wp_delete_post( $id, true );
	}
} )();
