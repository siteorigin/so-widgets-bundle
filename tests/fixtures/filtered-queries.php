<?php
/** A filtered save must not turn a selected pair of posts into the latest posts. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $check, $admin, $author ) {
	$prefix = 'sowb-query-' . wp_generate_uuid4();
	$ids    = array();
	$prior  = $GLOBALS['post'] ?? null;
	try {
		foreach ( array( 'east', 'west', 'other' ) as $slug ) {
			$id = wp_insert_post(
				array(
					'post_title'   => $prefix . '-' . $slug,
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_content' => '<p>Along the coast.</p>',
					'post_excerpt' => 'Along the coast.',
				)
			);
			$check( $id > 0, 'Publish a temporary query choice.' );
			$ids[ $slug ] = $id;
		}
		$selected = array( $ids['west'], $ids['east'] );
		$extra    = 'posts_per_page=2&order=ASC&orderby=post__in&post__in=' . implode( ',', $selected );
		$queries  = array(
			'post_type=post&' . $extra,
			array(
				'post_type'  => 'post',
				'additional' => $extra,
			),
		);
		$source   = '';
		$keys     = array();
		foreach ( array(
			'blog'          => 'posts',
			'post-carousel' => 'posts',
			'recent-posts'  => 'recent_query',
		) as $slug => $key ) {
			$class = Catalog::all()[ $slug ][0];
			foreach ( $queries as $query ) {
				$keys[]   = $key;
				$settings = array( $key => $query );
				// Full articles may include an independent Related Posts list.
				if ( 'blog' === $slug ) {
					$settings['settings'] = array( 'content' => 'excerpt' );
				} elseif ( 'recent-posts' === $slug ) {
					$settings['recent_settings'] = array( 'post_title' => true );
				}
				$source .= get_comment_delimited_block_content(
					Catalog::block( $class ),
					array(
						'widgetClass' => $class,
						'widgetData'  => $settings,
					),
					''
				);
			}
		}
		$previous = require __DIR__ . '/previous-queries.php';
		$previous( $check, $admin, $author, $selected );
		foreach ( array( $admin, $author ) as $account ) {
			wp_set_current_user( $account );
			$check( ( $account === $admin ) === current_user_can( 'unfiltered_html' ), 'Test a normal and a KSES-filtered role.' );
			$draft = array(
				'post_type'    => 'post',
				'post_status'  => 'draft',
				'post_title'   => $prefix . '-query-' . $account,
				'post_content' => $source,
			);
			$id    = wp_insert_post( wp_slash( $draft ) );
			$check( $id > 0, 'Save selected posts through the WordPress post API.' );
			$ids[]   = $id;
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
			$request->set_body_params( array( 'content' => $source ) );
			foreach ( array( 'classic', 'rest' ) as $method ) {
				if ( 'rest' === $method ) {
					$check( 200 === rest_do_request( $request )->get_status(), 'Save the same choices through the block editor API.' );
				}
				wp_cache_delete( $id, 'posts' );
				$GLOBALS['post'] = get_post( $id );
				$blocks          = parse_blocks( $GLOBALS['post']->post_content );
				$check( count( $blocks ) === count( $keys ), 'Both query shapes survive for each widget.' );
				foreach ( $keys as $index => $key ) {
					$block = $blocks[ $index ];
					$args  = Queries::args( $block['attrs']['widgetData'][ $key ], false );
					$check( 2 === $args['posts_per_page'] && 'ASC' === $args['order'] && 'post__in' === $args['orderby'] && $selected === ( $args['post__in'] ?? array() ), 'Keep the selected order, limit and IDs after a ' . $method . ' save.' );
					$markup = render_block( $block );
					$check( false !== strpos( $markup, $prefix . '-west' ) && false !== strpos( $markup, $prefix . '-east' ) && false === strpos( $markup, $prefix . '-other' ), 'Only the two requested posts appear in ' . $block['blockName'] . '.' );
				}
			}
		}
	} finally {
		wp_set_current_user( $admin );
		$GLOBALS['post'] = $prior;
		foreach ( array_reverse( $ids ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
};
