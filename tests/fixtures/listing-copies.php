<?php
/** A listing's public copy must outlive changes to the articles it selects. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Posts;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $expect ) {
	$mode    = 'posts';
	$page    = 0;
	$reads   = 0;
	$front   = static function () use ( &$mode ) {
		return $mode;
	};
	$posts   = static function () use ( &$page ) {
		return $page;
	};
	$observe = static function ( $query ) use ( &$reads ) {
		if ( in_array( 'post', (array) $query->get( 'post_type' ), true ) ) {
			++$reads;
		}
	};
	$cleared = 'post_type=post&date_type=specific&date_query={"after":"","before":""}&date_query_relative={"from":{"value":0,"unit":"days"},"to":{"value":0,"unit":"days"}}&orderby=date&order=DESC';
	$archive = static function () {
		return esc_url( get_post_type_archive_link( 'post' ) );
	};
	add_filter( 'pre_option_show_on_front', $front );
	add_filter( 'pre_option_page_for_posts', $posts );
	add_action( 'pre_get_posts', $observe );
	try {
		foreach ( array( 'blog', 'recent-posts', 'post-carousel' ) as $slug ) {
			$widget = Catalog::widget( $slug );
			$field  = $slug === 'recent-posts' ? 'recent_query' : 'posts';
			$data   = array(
				'title' => 'Trail reports',
				$field  => $cleared,
			);
			$markup = $widget->html( $data, array( 'anchor' => 'trails' ), true );
			$expect( false !== strpos( $markup, 'Trail reports' ) && 1 === substr_count( $markup, 'href="' . $archive() . '"' ), 'Cleared dates still point to the public index for ' . $slug );
			$expect( false !== strpos( $markup, 'id="trails"' ) && false === strpos( $markup, '<li' ), 'The copy retains its anchor without materializing a list for ' . $slug );
			$data[ $field ] = 'post_type=post&cat=12';
			$expect( 'Trail reports' === wp_strip_all_tags( $widget->html( $data, array(), true ) ), 'A filtered copy keeps just its own heading for ' . $slug );
			$expect( false === strpos( Posts::listing( $slug, $data, array(), true ), '<a' ), 'Portable template calls also respect selectors for ' . $slug );
			$class  = get_class( $widget );
			$old    = '<ul><li>Earlier public title</li></ul>';
			$attrs  = array(
				'widgetClass'     => $class,
				'widgetData'      => $data,
				'sowVersion'      => 2,
				'sowFallbackHash' => hash( 'sha256', $old ),
			);
			$block  = get_comment_delimited_block_content( Catalog::block( $class ), $attrs, $old );
			$saved  = Blocks::rewrite( $block, $block );
			$parsed = parse_blocks( $saved )[0];
			$expect( 'Trail reports' === wp_strip_all_tags( $parsed['innerHTML'] ) && false === strpos( $saved, 'Earlier public title' ), 'A normal save retires the stale copy for ' . $slug );
			$expect( $parsed['attrs']['widgetData'] === $data && Blocks::rewrite( $saved, $saved ) === $saved, 'Future saves retain the editable query and new copy for ' . $slug );
		}
		foreach ( array( 'cat=5', 'author=1', 'additional=tag%3Dridge', 'post_type=page', 'post_type=_all', 'post_type=post,page', 'post__in=5', 's=coast', 'offset=2', 'date_type=relative', 'date_type=specific&date_query={"after":"2025-01-01","before":""}', array( 'post_type' => null ), '{broken' ) as $limit ) {
			$expect( Queries::archive( $limit ) === '', 'Specific or unknown selections have no general archive link.' );
		}
		$expect( 0 === $reads, 'Writing widget copies never selects articles.' );
		remove_action( 'pre_get_posts', $observe );
		$mode = 'page';
		$expect( '' === Queries::archive( '' ), 'A static homepage without a posts index is not the archive.' );
		$page = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Trail news',
			)
		);
		$expect( $page > 0 && esc_url( Queries::archive( 'posts_per_page=5' ) ) === $archive(), 'A dedicated public posts page is a valid destination.' );
		update_post_meta(
			$page,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'page',
					'action' => 'hide',
				),
			)
		);
		$expect( '' === Queries::archive( '' ), 'The author cannot freeze a restricted posts page into a shared link.' );
		delete_post_meta( $page, 'siteorigin_premium_meta' );
		wp_update_post(
			array(
				'ID'            => $page,
				'post_password' => '0',
			)
		);
		$expect( '' === Queries::archive( '' ), 'A password of zero still protects the posts page.' );
		wp_update_post(
			array(
				'ID'            => $page,
				'post_status'   => 'private',
				'post_password' => '',
			)
		);
		$expect( '' === Queries::archive( '' ), 'An unpublished posts page cannot supply the index.' );
	} finally {
		remove_action( 'pre_get_posts', $observe );
		remove_filter( 'pre_option_show_on_front', $front );
		remove_filter( 'pre_option_page_for_posts', $posts );
		if ( $page ) {
			wp_delete_post( $page, true );
		}
	}
} )();
