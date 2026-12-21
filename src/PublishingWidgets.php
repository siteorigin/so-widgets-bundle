<?php
defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widget_Blog_Widget extends SiteOrigin_Bundled_Widget {
	public function get_widget_form() {
		return \SiteOrigin\Widgets\Blog::form( parent::get_widget_form() );
	}

	public function register_template_assets() {
		\SiteOrigin\Widgets\Assets::frontend( 'blog' );
		do_action( 'siteorigin_widgets_blog_template_stylesheets' );
	}

	public static function get_terms_for_taxonomy( $taxonomy, $post_id = 0, $error_check = true ) {
		return \SiteOrigin\Widgets\BlogTerms::terms( \SiteOrigin\Widgets\Values::text( $taxonomy ), absint( $post_id ), (bool) $error_check );
	}

	public static function get_query_terms( $instance, $query, $post_id = 0 ) {
		return \SiteOrigin\Widgets\BlogTerms::query( (array) $instance, (array) $query, absint( $post_id ) );
	}

	public static function portfolio_get_terms( $instance, $post_id = 0 ) {
		return self::get_query_terms( $instance, \SiteOrigin\Widgets\Queries::args( $instance['posts'] ?? array() ), $post_id );
	}

	public function get_style_name( $instance ) {
		return sanitize_key( \SiteOrigin\Widgets\Values::text( $instance['template'] ?? '' ) ) ?: 'standard';
	}

	public function get_less_variables( $instance ) {
		$breakpoint = \SiteOrigin\Widgets\Css::length( $this->get_global_settings( 'responsive_breakpoint' ) ) ?: '780px';
		return \SiteOrigin\Widgets\BlogStyle::values( (array) $instance, $breakpoint );
	}

	public function portfolio_filter_posts( $query, $instance ) {
		return \SiteOrigin\Widgets\BlogPaging::portfolio( (array) $query, (array) $instance );
	}

	public function total_pages( $posts ) {
		return \SiteOrigin\Widgets\BlogPaging::total( $posts );
	}

	public function paginate_links( $settings, $posts, $instance ) {
		echo \SiteOrigin\Widgets\BlogPaging::navigation( (array) $settings, $posts, (array) $instance );
	}

	public function localize_scrollto( $instance, $widget ) {
		if ( $widget instanceof self && $widget->get_global_settings( 'scrollto' ) ) {
			// The offset and target are scoped to each listing's HTML.
			\SiteOrigin\Widgets\Assets::frontend( 'blog' );
		}
	}

	/** Register named crops used in saved templates and theme image pickers. */
	public function register_image_sizes() {
		$sizes = apply_filters(
			'siteorigin_widgets_blog_image_sizes',
			array(
				'portfolio' => array( 375, 375 ),
				'grid'      => array( 720, 480 ),
				'alternate' => array( 950, 630 ),
			)
		);
		foreach ( (array) $sizes as $key => $dimensions ) {
			if ( ! is_string( $key ) || ! sanitize_key( $key ) || ! is_array( $dimensions ) ||
				! is_numeric( $dimensions[0] ?? null ) || ! is_numeric( $dimensions[1] ?? null ) ) {
				continue;
			}
			$width  = absint( $dimensions[0] );
			$height = absint( $dimensions[1] );
			if ( $width || $height ) {
				add_image_size( 'sow-blog-' . sanitize_key( $key ), $width, $height, true );
			}
		}
	}
}

class SiteOrigin_Widget_Recent_Posts_Widget extends SiteOrigin_Bundled_Widget {
	public static function featured_image( $settings ) {
		\SiteOrigin\Widgets\RecentPosts::current( 'featured_image', $settings );
	}

	public static function post_title( $settings ) {
		\SiteOrigin\Widgets\RecentPosts::current( 'post_title', $settings );
	}

	public static function post_date( $settings ) {
		\SiteOrigin\Widgets\RecentPosts::current( 'date', $settings );
	}

	public static function content( $settings ) {
		\SiteOrigin\Widgets\RecentPosts::current( 'post_content', $settings );
	}

	public static function read_more( $settings ) {
		\SiteOrigin\Widgets\RecentPosts::current( 'read_more', $settings );
	}

	public function register_image_size() {
		add_image_size( 'sow-recent-post', 216, 216, array( 'center', 'center' ) );
	}

	public function exclude_from_widgets_block_cache( $exclude, $widget_class ) {
		return $widget_class === self::class ? true : $exclude;
	}
}
