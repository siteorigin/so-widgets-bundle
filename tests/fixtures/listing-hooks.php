<?php
/** Published query and template hooks also have an empty-state contract. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $expect, $post_id ) {
	$mode          = static function () {
		return 'legacy';
	};
	$query         = array(
		'post__in'       => array( $post_id ),
		'post__not_in'   => array( $post_id ),
		'posts_per_page' => 1,
	);
	$hooks         = array(
		'siteorigin_widgets_recent_posts_title_before',
		'siteorigin_widgets_recent_posts_loop_before',
		'siteorigin_widgets_recent_posts_loop_after',
		'siteorigin_widgets_blog_output_before',
		'siteorigin_widgets_blog_output_after',
	);
	$notifications = array();
	$capture       = static function ( $data ) use ( &$notifications ) {
		$notifications[] = current_filter();
	};
	$blog          = Catalog::widget( 'blog' );
	$data          = array(
		'title'    => 'Museum schedule',
		'posts'    => $query,
		'settings' => array( 'content' => 'none' ),
	);
	$size          = static function ( $settings ) {
		return array(
			$settings['featured_image_size'] ?? null,
			$settings['featured_image_size_width'] ?? null,
			$settings['featured_image_size_height'] ?? null,
		);
	};
	$reads         = array();
	$record        = static function ( $vars, $instance ) use ( &$reads, $size ) {
		if ( 'Museum schedule' === ( $instance['title'] ?? '' ) ) {
			$reads[] = $size( $instance['settings'] );
		}
		return $vars;
	};
	add_filter( 'siteorigin_css_mode', $mode, 999 );
	add_filter( 'siteorigin_widgets_blog_query', $record, 5, 2 );
	foreach ( $hooks as $event ) {
		add_action( $event, $capture );
	}
	try {
		foreach ( array( 'standard', 'alternate', 'grid', 'portfolio', 'offset', 'masonry' ) as $layout ) {
			$row      = array( 'template' => $layout ) + $data;
			$expected = array( in_array( $layout, array( 'grid', 'alternate', 'portfolio' ), true ) ? 'sow-blog-' . $layout : 'full', 0, 0 );
			$modified = $blog->modify_instance( $row );
			$saved    = $blog->update( $row, array() );
			$expect( $expected === $size( $modified['settings'] ), 'The original featured image defaults are available on ' . $layout . '.' );
			$expect( $expected === $size( $saved['settings'] ), 'The editor saves the selected layout crop for ' . $layout . '.' );
			$reads = array();
			$html  = $blog->html( $row );
			$expect( array( $expected ) === $reads, 'An extension receives the selected crop before the ' . $layout . ' query, even with no posts.' );
			$expect( false === strpos( $html, 'Museum schedule' ) && false === strpos( $html, 'sow-blog-posts' ), 'No heading or list for an empty ' . $layout . ' query.' );
		}
		foreach ( array( '', 'full', 'medium', array( 61, '' ) ) as $explicit ) {
			$row                                    = $data;
			$row['template']                        = 'grid';
			$row['settings']['featured_image_size'] = $explicit;
			$expect( $row['settings'] === $blog->modify_instance( $row )['settings'], 'An explicit image setting remains intact, including a blank or partial dimension pair.' );
		}
		foreach ( array(
			'recent-posts'  => 'sow-recent-posts-item',
			'post-carousel' => 'sow-carousel-navigation',
		) as $slug => $part ) {
			$html = Catalog::widget( $slug )->html( array( 'recent_query' => $query ) + $data );
			$expect( false === strpos( $html, 'Museum schedule' ) && false === strpos( $html, $part ), 'An empty ' . $slug . ' does not show the widget heading or controls.' );
		}
		$expect( ! $notifications, 'An empty query does not send notifications for a missing list.' );
		$replace = static function ( $vars ) use ( $post_id ) {
			unset( $vars['post__not_in'] );
			$vars['post__in'] = array( $post_id );
			return $vars;
		};
		add_filter( 'siteorigin_widgets_blog_query', $replace, 1000 );
		try {
			$html = $blog->html( $data );
			$expect( false !== strpos( $html, 'Museum schedule' ) && false !== strpos( $html, 'sow-blog-posts' ), 'A query filter can repopulate an otherwise empty Blog.' );
			$expect( array_slice( $hooks, -2 ) === $notifications, 'A populated Blog still delivers both list actions in order.' );
		} finally {
			remove_filter( 'siteorigin_widgets_blog_query', $replace, 1000 );
		}
		$pager = static function () {
			return '<a href="?sow-index=1">Back to the first page</a>';
		};
		add_filter( 'siteorigin_widgets_blog_pagination_markup', $pager, 999 );
		try {
			$html = $blog->html(
				array(
					'paged'    => 12,
					'paged_id' => 'index',
				) + $data
			);
			$expect( false !== strpos( $html, 'Back to the first page' ), 'A deep bookmark can still show an extension link back to an available page.' );
		} finally {
			remove_filter( 'siteorigin_widgets_blog_pagination_markup', $pager, 999 );
		}
	} finally {
		foreach ( $hooks as $event ) {
			remove_action( $event, $capture );
		}
		remove_filter( 'siteorigin_widgets_blog_query', $record, 5 );
		remove_filter( 'siteorigin_css_mode', $mode, 999 );
	}
} )( $expect, $ids[0] );
