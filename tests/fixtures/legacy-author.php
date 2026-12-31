<?php
/** Existing posts can still render an Author Box while its nested controls are disabled. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Posts;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( callable $expect ) {
	global $wp_widget_factory;
	$widget                                    = Catalog::widget( 'author-box' );
	$settings                                  = array(
		'avatar'                      => false,
		'recent_posts'                => true,
		'recent_posts_widget'         => array( 'recent_query' => 'post_type=post&posts_per_page=1' ),
		'social_media_buttons'        => true,
		'social_media_buttons_widget' => array(
			'position' => 'author_above',
			'networks' => array(
				array(
					'name' => 'facebook',
					'url'  => 'https://example.test/profile',
				),
			),
		),
	);
	$instance                                  = $widget->add_defaults( $widget->form_options(), array( 'settings' => $settings ) );
	$plain                                     = $instance;
	$plain['settings']['recent_posts']         = false;
	$plain['settings']['social_media_buttons'] = false;

	$regions               = 'siteorigin_widgets_author_box_description_below';
	$other                 = static function () {
		echo '<span>Public profile</span>';
	};
	$recent                = 'SiteOrigin_Widget_Recent_Posts_Widget';
	$social                = 'SiteOrigin_Widget_SocialMediaButtons_Widget';
	$original              = $wp_widget_factory->widgets;
	$author                = $GLOBALS['authordata'] ?? null;
	$GLOBALS['authordata'] = wp_get_current_user();
	add_action( $regions, $other, 9 );
	try {
		$posts   = Catalog::widget( 'recent-posts' );
		$buttons = Catalog::widget( 'social-media-buttons' );
		foreach ( array( 3, 1, 2, 0, 3 ) as $enabled ) {
			unset( $wp_widget_factory->widgets[ $recent ], $wp_widget_factory->widgets[ $social ] );
			if ( $enabled & 1 ) {
				$wp_widget_factory->widgets[ $recent ] = $posts;
			}
			if ( $enabled & 2 ) {
				$wp_widget_factory->widgets[ $social ] = $buttons;
			}
			$html = Posts::author( $instance, false, get_current_user_id() );
			$expect( (int) (bool) ( $enabled & 1 ) === substr_count( $html, 'sow-author-box-recent-posts' ), 'Only registered Recent Posts can be embedded by legacy Premium.' );
			$expect( (int) (bool) ( $enabled & 2 ) === substr_count( $html, 'sow-author-box-social-media' ), 'Only registered social buttons can be embedded by legacy Premium.' );
			$expect( 1 === substr_count( $html, 'Public profile' ), 'Independent author action output is not suppressed.' );
			$expect( (bool) ( $enabled & 1 ) === isset( $wp_widget_factory->widgets[ $recent ] ) && (bool) ( $enabled & 2 ) === isset( $wp_widget_factory->widgets[ $social ] ), 'Rendering never reactivates a child.' );
			$next = Posts::author( $plain, false, get_current_user_id() );
			$expect( false === strpos( $next, 'sow-author-box-recent-posts' ) && false === strpos( $next, 'sow-author-box-social-media' ), 'The following Author Box does not inherit child callbacks.' );
		}
	} finally {
		remove_action( $regions, $other, 9 );
		$wp_widget_factory->widgets = $original;
		$GLOBALS['authordata']      = $author;
	}
};
