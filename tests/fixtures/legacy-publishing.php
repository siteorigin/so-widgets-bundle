<?php
/** Old site-wide templates use the factory directly, even when a widget was disabled. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $expect ) {
	global $wp_widget_factory, $wp_filter, $wp_query, $wp_the_query, $post;

	$owner = array(
		'author-box' => array( 'SiteOrigin_Premium_Plugin_Author_Box', 'add_author_box', 11 ),
		'blog'       => array( 'SiteOrigin_Premium_Plugin_Related_Posts', 'add_related_posts', 13 ),
	);
	$hooks = array();
	foreach ( $owner as $slug => list( $class, $method, $priority ) ) {
		$hooks[ $slug ] = array( $class::single(), $method );
		$expect( $priority === has_filter( 'the_content', $hooks[ $slug ] ), 'Keep the installed Premium callback for ' . $slug );
	}
	$posts = get_posts(
		array(
			'numberposts' => 1,
			'post_type'   => 'post',
		)
	);
	if ( ! $posts || is_admin() ) {
		return;
	}
	$options = array(
		'plugin/author-box'    => array(
			'types'    => array( 'post' ),
			'position' => 'after',
			'widget'   => array(
				'settings' => array(
					'avatar'       => false,
					'author_bio'   => false,
					'recent_posts' => false,
				),
			),
		),
		'plugin/related-posts' => array(
			'types'  => array( 'post' ),
			'widget' => array(
				'title'    => 'Local stories',
				'posts'    => 'posts_per_page=2',
				'settings' => array( 'content' => 'none' ),
			),
		),
	);
	$filters = array();
	foreach ( $options as $addon => $value ) {
		$filter             = 'pre_option_so_premium_addon_settings[' . $addon . ']';
		$filters[ $filter ] = static function () use ( $value ) {
			return $value;
		};
		add_filter( $filter, $filters[ $filter ] );
	}
	$original                 = $wp_widget_factory->widgets;
	$prior                    = array( $wp_query, $wp_the_query, $post );
	$content                  = $wp_filter['the_content'];
	$wp_filter['the_content'] = clone $content;
	$priorities               = array( 4, 10, 11, 12, 13, 14, 98, 100 );
	$trace                    = array();
	foreach ( $priorities as $priority ) {
		add_filter(
			'the_content',
			static function ( $body ) use ( &$trace, $priority, $expect ) {
				$trace[] = $priority;
				if ( 11 === $priority || 13 === $priority ) {
					$addon = 11 === $priority ? 'plugin/author-box' : 'plugin/related-posts';
					$other = SiteOrigin_Premium_Options::single()->get_settings( $addon );
					$expect( ! empty( $other['widget'] ), 'An independent callback sees the complete ' . $addon . ' settings at its own priority.' );
				}
				return $body;
			},
			$priority
		);
	}
	$visibility = static function ( $result, $id, $key ) use ( $posts ) {
		if ( $id === $posts[0]->ID && 'siteorigin_premium_meta' === $key ) {
			return array(
				array(
					'toggle_visibility' => array(
						'action'  => 'disable_logged_in',
						'target'  => 'content',
						'content' => array(
							'content_type'    => 'text',
							'message_tinymce' => 'Only invited readers',
						),
					),
				),
			);
		}
		return $result;
	};
	$blocked    = has_filter( 'siteorigin_panels_filter_content_enabled', '__return_false' );
	try {
		$post         = $posts[0];
		$wp_query     = new WP_Query( array( 'p' => $post->ID ) );
		$wp_the_query = $wp_query;
		$expect( is_singular( 'post' ), 'The global add-ons see the actual post.' );
		foreach ( array( 'both', 'blog', 'author-box', 'none', 'both', 'detached' ) as $state ) {
			foreach ( $owner as $slug => $setup ) {
				$name = Catalog::all()[ $slug ][0];
				if ( 'none' === $state || $slug === $state || 'detached' === $state ) {
					unset( $wp_widget_factory->widgets[ $name ] );
				} else {
					$wp_widget_factory->widgets[ $name ] = Catalog::widget( $slug );
				}
				if ( 'detached' === $state ) {
					remove_filter( 'the_content', $hooks[ $slug ], $setup[2] );
				}
			}
			$trace = array();
			$body  = apply_filters( 'the_content', 'Trail directions' );
			$expect( false !== strpos( $body, 'Trail directions' ) && $trace === $priorities, 'Every adjacent content filter keeps its original priority in ' . $state );
			foreach ( $owner as $slug => $setup ) {
				$show  = 'both' === $state || ( in_array( $state, array( 'blog', 'author-box' ), true ) && $state !== $slug );
				$class = 'blog' === $slug ? 'sow-blog' : 'sow-author-box';
				$expect( $show === ( false !== strpos( $body, $class ) ), 'Render only an available global ' . $slug . ' in ' . $state );
				$expect( ( 'detached' === $state ? false : $setup[2] ) === has_filter( 'the_content', $hooks[ $slug ] ), 'Respect a separate callback removal for ' . $slug );
			}
			foreach ( $options as $addon => $source ) {
				$values = SiteOrigin_Premium_Options::single()->get_settings( $addon );
				$expect( ! empty( $values['widget'] ) && $source === get_option( 'so_premium_addon_settings[' . $addon . ']' ), 'Preserve editable ' . $addon . ' settings outside the content callback.' );
			}
			if ( 'none' === $state ) {
				$nested = static function ( $body ) {
					static $inside = false;
					if ( ! $inside ) {
						$inside = true;
						$body  .= apply_filters( 'the_content', 'Coastal path' );
						$inside = false;
					}
					return $body;
				};
				add_filter( 'the_content', $nested, 9 );
				$article = apply_filters( 'the_content', 'Outer guide' );
				remove_filter( 'the_content', $nested, 9 );
				$expect( false !== strpos( $article, 'Outer guide' ) && false !== strpos( $article, 'Coastal path' ), 'Both documents survive recursive rendering at a different priority.' );
			}
			if ( 'none' === $state || 'both' === $state ) {
				add_filter( 'get_post_metadata', $visibility, 10, 3 );
				$hidden = apply_filters( 'the_content', 'Trail directions' );
				remove_filter( 'get_post_metadata', $visibility );
				$expect( false !== strpos( $hidden, 'Only invited readers' ) && false === strpos( $hidden, 'Trail directions' ) && false === strpos( $hidden, 'sow-author-box' ) && false === strpos( $hidden, 'sow-blog' ), 'Keep the old document visibility decision in ' . $state );
			}
		}
	} finally {
		remove_filter( 'get_post_metadata', $visibility );
		if ( false === $blocked ) {
			remove_filter( 'siteorigin_panels_filter_content_enabled', '__return_false' );
		}
		foreach ( $filters as $filter => $callback ) {
			remove_filter( $filter, $callback );
		}
		$wp_filter['the_content']             = $content;
		$wp_widget_factory->widgets           = $original;
		list($wp_query, $wp_the_query, $post) = $prior;
	}
};
