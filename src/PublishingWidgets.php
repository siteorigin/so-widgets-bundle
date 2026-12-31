<?php
defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widget_Blog_Widget extends SiteOrigin_Bundled_Widget {
	private $content_settings = array();

	/** Older instances selected a crop through their layout alone. */
	public function modify_instance( $instance ) {
		if ( ! is_array( $instance ) ) {
			return $instance;
		}
		$settings = \SiteOrigin\Widgets\Values::data( $instance['settings'] ?? array() );
		if ( ! isset( $settings['featured_image_size'] ) ) {
			$layout                                 = \SiteOrigin\Widgets\Values::text( $instance['template'] ?? '' );
			$settings['featured_image_size']        = isset( \SiteOrigin\Widgets\Blog::CROPS[ $layout ] ) ? 'sow-blog-' . $layout : 'full';
			$settings['featured_image_size_width']  = 0;
			$settings['featured_image_size_height'] = 0;
		}
		$instance['settings'] = $settings;
		return $instance;
	}

	public function get_stored_instance( $hash ) {
		if ( is_string( $hash ) && preg_match( '/^[a-zA-Z0-9_-]{1,96}$/D', $hash ) ) {
			$source = parent::get_stored_instance( $hash );
			if ( \SiteOrigin\Widgets\BlogClient::valid( $source ) ) {
				return $source;
			}
		}
		// The earlier AJAX handler sets 'paged' directly on the return value.
		return \SiteOrigin\Widgets\BlogClient::request() ? array() : false;
	}

	public function get_template_variables( $instance, $args ) {
		// An expired transient cannot identify the template for an AJAX loop.
		if ( ! \SiteOrigin\Widgets\BlogClient::request() ) {
			return parent::get_template_variables( $instance, $args );
		}
		if ( ! \SiteOrigin\Widgets\BlogClient::valid( $instance ) ) {
			return array();
		}
		return \SiteOrigin\Widgets\Languages::render(
			absint( $instance['_sow_blog_document'] ?? 0 ),
			function () use ( $instance, $args ) {
				return parent::get_template_variables( $instance, $args );
			}
		);
	}

	public static function get_template( $instance ) {
		return \SiteOrigin\Widgets\Blog::file( (array) $instance );
	}

	public function enqueue_frontend_scripts( $instance ) {
		parent::enqueue_frontend_scripts( $instance );
		if ( ! did_action( 'siteorigin_widgets_blog_template_stylesheets' ) ) {
			$this->register_template_assets();
		}
	}

	public static function post_meta( $settings ) {
		$post = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) ) {
			echo \SiteOrigin\Widgets\BlogParts::meta( (array) $settings, $post );
		}
	}

	public static function post_featured_image( $settings, $categories = false, $size = 'full' ) {
		$post = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) ) {
			echo \SiteOrigin\Widgets\BlogParts::media( (array) $settings, $post, (bool) $categories, $size );
		}
	}

	public static function generate_post_title( $settings ) {
		$post = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) ) {
			echo \SiteOrigin\Widgets\BlogParts::title( (array) $settings, $post );
		}
	}

	public static function output_content( $settings, $space_above = 20 ) {
		$post = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) ) {
			echo \SiteOrigin\Widgets\BlogParts::content( (array) $settings, $post, $space_above );
		}
	}

	public static function content_wrapper( $settings, $styles = array() ) {
		echo \SiteOrigin\Widgets\BlogParts::wrapper( (array) $settings, (array) $styles );
	}

	public static function generate_excerpt( $settings ) {
		$post = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) ) {
			echo \SiteOrigin\Widgets\BlogParts::excerpt( (array) $settings, $post );
		}
	}

	/** Older custom templates can enable an excerpt override more than once. */
	public function html( $instance, $args = array(), $portable = false ) {
		$previous = $this->content_settings;
		try {
			return parent::html( $instance, $args, $portable );
		} finally {
			$this->set_content_settings( $previous );
		}
	}

	/** A theme may run its own excerpt loop or nest a second set of filters. */
	public function override_read_more( $settings, $setup = true ) {
		$stack = $this->content_settings;
		if ( $setup ) {
			$stack[] = (array) $settings;
		} else {
			array_pop( $stack );
		}
		$this->set_content_settings( $stack );
	}

	private function set_content_settings( array $stack ) {
		$enabled                = ! empty( $this->content_settings );
		$this->content_settings = $stack;
		if ( $enabled === (bool) $stack ) {
			return;
		}
		if ( $stack ) {
			add_filter( 'the_content_more_link', array( $this, 'alter_read_more_link' ) );
			add_filter( 'excerpt_more', array( $this, 'alter_excerpt_more_indicator' ) );
			add_filter( 'excerpt_length', array( $this, 'alter_excerpt_length' ) );
		} else {
			remove_filter( 'the_content_more_link', array( $this, 'alter_read_more_link' ) );
			remove_filter( 'excerpt_more', array( $this, 'alter_excerpt_more_indicator' ) );
			remove_filter( 'excerpt_length', array( $this, 'alter_excerpt_length' ) );
		}
	}

	public function alter_read_more_link( $link ) {
		$settings = end( $this->content_settings );
		$post     = get_post();
		if ( \SiteOrigin\Widgets\Queries::visible( $post ) && apply_filters( 'siteorigin_widgets_blog_full_content_read_more', true ) ) {
			return \SiteOrigin\Widgets\BlogParts::more( $settings ?: array(), $post, false );
		}
		return $link;
	}

	public function alter_excerpt_more_indicator( $indicator ) {
		$settings = end( $this->content_settings );
		return \SiteOrigin\Widgets\BlogParts::indicator( (int) ( $settings['excerpt_length'] ?? 55 ) );
	}

	public function alter_excerpt_length( $length = 55 ) {
		$settings = end( $this->content_settings );
		return \SiteOrigin\Widgets\BlogParts::length( $settings['excerpt_length'] ?? $length );
	}

	public function get_widget_form() {
		return \SiteOrigin\Widgets\Blog::form( parent::get_widget_form() );
	}

	public function register_template_assets() {
		\SiteOrigin\Widgets\Assets::widget( 'blog', $this );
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
			\SiteOrigin\Widgets\Blog::CROPS
		);
		foreach ( (array) $sizes as $key => $dimensions ) {
			if ( ! is_string( $key ) || ! sanitize_key( $key ) || ! is_array( $dimensions ) ||
				! is_numeric( $dimensions[0] ?? null ) || ! is_numeric( $dimensions[1] ?? null ) ) {
				continue;
			}
			$width  = absint( $dimensions[0] );
			$height = absint( $dimensions[1] );
			if ( $width || $height ) {
				\SiteOrigin\Widgets\NetworkWidgets::image( 'sow-blog-' . sanitize_key( $key ), $width, $height, true );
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
		\SiteOrigin\Widgets\NetworkWidgets::image( 'sow-recent-post', 216, 216, array( 'center', 'center' ) );
	}

	public function exclude_from_widgets_block_cache( $exclude, $widget_class ) {
		return $widget_class === self::class ? true : $exclude;
	}
}
