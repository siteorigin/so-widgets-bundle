<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Posts {
	private static $rendering       = array();
	private static $carousel_titles = array();

	/** Give post-level filters the correct loop context and restore every changed global. */
	public static function withPost( \WP_Query $query, \WP_Post $post, callable $render ) {
		$names  = array( 'post', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' );
		$before = array();
		foreach ( $names as $name ) {
			if ( array_key_exists( $name, $GLOBALS ) ) {
				$before[ $name ] = $GLOBALS[ $name ];
			}
		}
		try {
			$GLOBALS['post'] = $post;
			$query->setup_postdata( $post );
			return $render();
		} finally {
			foreach ( $names as $name ) {
				if ( array_key_exists( $name, $before ) ) {
					$GLOBALS[ $name ] = $before[ $name ];
				} else {
					unset( $GLOBALS[ $name ] );
				}
			}
		}
	}

	/** A saved page cannot recheck an article's visibility or refresh its title. */
	public static function archive( string $slug, array $data, array $args ): string {
		$label       = Values::text( $data['title'] ?? '' );
		$title       = Html::title( 'post-carousel' === $slug ? esc_html( $label ) : $label, $args );
		$custom_blog = 'blog' === $slug && ( has_filter( 'siteorigin_widgets_blog_query' ) || BlogPaging::portfolio( array(), $data ) );
		if ( $custom_blog || has_filter( 'siteorigin_widgets_posts_selector_query' ) ) {
			return $title;
		}
		$field = 'recent-posts' === $slug ? 'recent_query' : 'posts';
		$url   = Queries::archive( $data[ $field ] ?? '' );
		return $url ? $title . Html::tag( 'p', array(), Html::link( $url, esc_html__( 'View all posts', 'so-widgets-bundle' ) ) ) : $title;
	}

	public static function listing( string $slug, array $data, array $args, bool $portable, $widget = null ): string {
		if ( $portable ) {
			return self::archive( $slug, $data, $args );
		}
		// A card or a full article can contain a different listing. Stop a
		// repeated query in the same ancestry without hiding its siblings.
		$key = md5(
			(string) wp_json_encode(
				array(
					$slug,
					$data['template'] ?? '',
					$data['settings']['content'] ?? '',
					$data['design']['theme'] ?? '',
					$data['posts'] ?? $data['recent_query'] ?? '',
				)
			)
		);
		if ( isset( self::$rendering[ $key ] ) || count( self::$rendering ) >= 4 ) {
			return '';
		}
		self::$rendering[ $key ] = true;
		try {
			$prepared = $data['_sow_carousel_query'] ?? $data['_sow_recent_query'] ?? $data['_sow_blog_query'] ?? null;
			unset( $data['_sow_carousel_query'], $data['_sow_recent_query'], $data['_sow_blog_query'] );
			if ( $prepared instanceof \WP_Query ) {
				$vars = $prepared->query;
			} elseif ( $slug === 'blog' ) {
				$vars = BlogPaging::args( $data );
			} else {
				$vars                  = Queries::args( $data['recent_query'] ?? $data['posts'] );
				$vars['no_found_rows'] = true;
			}
			$query = $prepared instanceof \WP_Query ? $prepared : ( $slug === 'post-carousel' ? CarouselPages::query( $vars ) : new \WP_Query( $vars ) );
			// An extension may have replaced the original query. Only decide
			// after it ran, and retain a path back from an outdated bookmark.
			if ( Context::legacy() && ! $query->posts && (int) $query->get( 'paged' ) <= 1 && ! $query->found_posts ) {
				return '';
			}
			// Slides supplies its own literal heading.
			$title  = 'post-carousel' === $slug ? '' : Html::title( $data['title'], $args );
			$before = $slug === 'blog' ? Html::action( 'siteorigin_widgets_blog_output_before', $data['settings'] ) : '';
			if ( $slug === 'recent-posts' ) {
				$title  = Html::action( 'siteorigin_widgets_recent_posts_title_before', $data ) . $title;
				$before = Html::action( 'siteorigin_widgets_recent_posts_loop_before', $data );
			}
			$render = null;
			if ( $slug === 'blog' ) {
				$data['template'] = Blog::layout( $data );
				$render           = Blog::renderer( $data, $query );
			}
			if ( $slug === 'post-carousel' && ( $data['_sow_carousel_theme'] ?? null ) instanceof CarouselTheme ) {
				$theme                  = $data['_sow_carousel_theme'];
				list( $custom, $total ) = $theme->render( $query, $data, $args, false, $widget );
				$args['sow_more']       = CarouselPages::source( $data, $vars, $query );
				return Slides::carousel( $data, $args, array_fill( 0, $total, '' ), false, $custom );
			}
			$items = array();
			foreach ( $query->posts as $post ) {
				if ( ! Queries::visible( $post ) ) {
					$item = self::titleOnly( $slug, $data, $post );
					if ( '' !== $item ) {
						$items[] = $item;
					}
					continue;
				}
				$items[] = self::withPost(
					$query,
					$post,
					static function () use ( $slug, $data, $post, $render ) {
						if ( $slug === 'blog' ) {
							return $render( $post );
						}
						return $slug === 'recent-posts' ? RecentPosts::row( $data, $post ) : self::slide( $data, $post );
					}
				);
			}
			if ( $slug === 'recent-posts' ) {
				$list = 'sow-recent-posts' . ( Context::legacy() ? ' sow-recent-classic' : '' );
				return $title . $before . Html::tag( 'ul', array( 'class' => $list ), implode( '', $items ) ) . Html::action( 'siteorigin_widgets_recent_posts_loop_after', $data );
			}
			if ( $slug === 'post-carousel' ) {
				$args['sow_more'] = CarouselPages::source( $data, $vars, $query );
				return Slides::carousel( $data, $args, $items, false );
			}
			$layout = $data['template'];
			$title  = $title ? Html::wrap( 'sow-blog-title', $title ) : '';
			$body   = BlogTerms::menu( $data['template_settings'] ?? array(), (array) $data['design']['filter_categories'], Context::legacy() && $layout === 'portfolio' );
			$body  .= Html::wrap( 'sow-blog-posts', implode( '', $items ), BlogStyle::grid( $data ) );
			$client = BlogClient::attributes( $data, $query );
			$body  .= BlogPaging::navigation( $data['settings'], $query, $data, $client['data-hash'] !== '' );
			$after  = Html::action( 'siteorigin_widgets_blog_output_after', $data['settings'] );
			return $title . Html::wrap( 'sow-blog sow-blog-layout-' . $layout . Blog::responsive( $data ) . ( Context::legacy() ? ' sow-blog-classic' : '' ), $before . $body . $after, array(), $client + BlogPaging::scroll( $data, Context::active() ) );
		} finally {
			unset( self::$rendering[ $key ] );
		}
	}

	public static function excerpt( $post, int $length, string $end, bool $trim_manual = true ): string {
		$manual = Values::text( $post->post_excerpt ?? '' );
		if ( '' !== $manual && ! $trim_manual ) {
			return wp_kses_post( Excerpt::article( $manual ) );
		}
		if ( $length <= 0 ) {
			return '';
		}
		$source = '' !== $manual ? Excerpt::article( $manual ) : strip_shortcodes( Excerpt::article( $post->post_content ) );
		return esc_html( wp_trim_words( wp_strip_all_tags( $source ), $length, $end ) );
	}

	/** A restricted listing never enters the original loop or a theme template. */
	public static function titleOnly( string $slug, array $data, $post ): string {
		$title = Queries::listingTitle( $post );
		if ( ! $title ) {
			return '';
		}
		if ( 'blog' === $slug ) {
			return BlogParts::notice( $data, $title );
		}
		return 'recent-posts' === $slug ? RecentPosts::titleOnly( $data, $title ) : self::slide( $data, $title, true );
	}

	public static function slide( array $data, $post, bool $title_only = false ): string {
		$url     = get_permalink( $post );
		$name    = get_the_title( $post );
		$new     = $data['link_target'] === 'new';
		$style   = $data['design']['item_title'];
		$heading = Css::type( $style );
		$classic = Context::legacy() && 'base' === \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data );
		$attrs   = array( 'style' => array( 'color' => Css::color( $style['color'] ?? '' ) ) );
		if ( $classic ) {
			// In the base theme the title color belongs to the link alone.
			unset( $heading['color'] );
			if ( ! $title_only && '' !== trim( wp_strip_all_tags( $name ) ) && $url ) {
				// A page can include the same post in several carousels. Keep
				// the original fragment on the first and label each copy locally.
				$key                           = 'sow-carousel-id-' . absint( $post->ID );
				$copy                          = ( self::$carousel_titles[ $key ] ?? 0 ) + 1;
				self::$carousel_titles[ $key ] = $copy;
				$attrs['id']                   = 1 === $copy ? $key : $key . '-' . $copy;
			}
		}
		$title = Html::tag(
			Html::heading( $style['tag'] ),
			array(
				'class' => 'sow-carousel-item-title',
				'style' => $heading,
			),
			Html::link( $url, esc_html( $name ), $new, $attrs )
		);
		if ( $title_only ) {
			return $title;
		}
		$src = get_the_post_thumbnail( $post, $data['image_size'] ?: 'medium' );
		if ( ! $src ) {
			$src = Html::image( $data['default_thumbnail'], $data['default_thumbnail_fallback'] ?? '', $data['image_size'] ?: 'medium', array( 'alt' => $name ) );
		}
		$empty = '' === $src;
		$src   = apply_filters( 'siteorigin_widgets_post_carousel_thumbnail', $src, $post, $data );
		$media = '';
		if ( isset( $attrs['id'] ) && ( $src || ( $empty && '' === $src ) ) ) {
			$thumbnail = array( 'aria-labelledby' => $attrs['id'] );
			if ( ! $src ) {
				// Theme CSS supplies the picture. Keep the visible title as the tab stop.
				$thumbnail['class']    = 'sow-carousel-default-thumbnail';
				$thumbnail['tabindex'] = '-1';
			}
			$media = Html::link( $url, $src . '<span class="overlay" aria-hidden="true"></span>', $new, $thumbnail );
		} elseif ( $src ) {
			$media = Html::link( $url, $src, $new, array( 'aria-label' => $name ) );
		}
		$html = Html::wrap( 'sow-carousel-thumbnail', $media ) . $title;
		return apply_filters( 'siteorigin_widgets_post_carousel_item_content', $html, $post, $data );
	}

	public static function author( array $data, bool $portable, int $fallback_author = 0 ): string {
		$author = $fallback_author ?: (int) get_post_field( 'post_author', get_the_ID() );
		if ( ! $author ) {
			return '';
		}
		// Premium 1 registers these children only while rendering a box. Its
		// cleanup used a different method name for Recent Posts, so a second
		// box could inherit the first box's query.
		$class = 'SiteOrigin_Premium_Plugin_Author_Box';
		if ( ! $portable && class_exists( $class, false ) && is_callable( array( $class, 'single' ) ) ) {
			$addon = $class::single();
			if ( is_object( $addon ) && $class === get_class( $addon ) && false !== has_action( 'siteorigin_widgets_author_box_before', array( $addon, 'setup_widget_hooks' ) ) ) {
				$slot     = 'siteorigin_widgets_author_box_description_below';
				$recent   = array( $addon, 'add_recent_posts_widget' );
				$previous = has_action( $slot, $recent );
				try {
					return self::authorContent( $data, false, $author, $addon );
				} finally {
					if ( false === $previous ) {
						remove_action( $slot, $recent );
					}
				}
			}
		}
		return self::authorContent( $data, $portable, $author );
	}

	private static function authorContent( array $data, bool $portable, int $author, $addon = null ): string {
		$classic  = Context::legacy();
		$settings = $data['settings'];
		$design   = $data['design'];
		$profile  = get_author_posts_url( $author );
		$name     = esc_html( get_the_author_meta( 'display_name', $author ) );
		$hook     = static function ( $part ) use ( $data, $portable, $addon ) {
			if ( $portable ) {
				return '';
			}
			$tag = 'siteorigin_widgets_author_box_' . $part;
			if ( ! $addon ) {
				return Html::action( $tag, $data );
			}
			// The old template checks class_exists() but dereferences the
			// WordPress factory. A disabled widget still has a PHP class.
			$children = array(
				'recent_posts'         => 'SiteOrigin_Widget_Recent_Posts_Widget',
				'social_media_buttons' => 'SiteOrigin_Widget_SocialMediaButtons_Widget',
			);
			$skipped  = array();
			foreach ( $children as $field => $class ) {
				$child = $GLOBALS['wp_widget_factory']->widgets[ $class ] ?? null;
				$call  = array( $addon, 'add_' . $field . '_widget' );
				if ( ( empty( $data['settings'][ $field ] ) || empty( $data['settings'][ $field . '_widget' ] ) || ! is_callable( array( $child, 'widget' ) ) )
					&& remove_action( $tag, $call ) ) {
					$skipped[] = $call;
				}
			}
			try {
				return Html::action( $tag, $data );
			} finally {
				foreach ( $skipped as $call ) {
					add_action( $tag, $call );
				}
			}
		};
		$before   = $hook( 'before' );
		$avatar   = '';
		if ( $settings['avatar'] && ! $portable ) {
			$size       = (int) Values::number( $design['avatar']['size'], 16, 512, 100 );
			$requested  = (int) Values::number( apply_filters( 'siteorigin_widgets_avatar_size', $size ), 1, 512, $size );
			$resolution = $classic ? 2 * $requested : $requested;
			$picture    = get_avatar(
				$author,
				$resolution,
				'',
				'',
				array(
					'height' => $size,
					'width'  => $size,
				)
			);
			if ( $settings['link_avatar'] ) {
				$picture = Html::link( $profile, $picture, false, array( 'aria-label' => $name ) );
			}
			$avatar = Html::wrap( 'sow-author-box-avatar', $hook( 'avatar_above' ) . $picture . $hook( 'avatar_below' ), array( '--sow-avatar-radius' => TypeStyle::pixels( $design['avatar']['border_radius'], '0px' ) ) );
		}
		$nameStyle  = Css::type( $design['name'] );
		$headingGap = $nameStyle['margin-bottom'];
		unset( $nameStyle['margin-bottom'] );
		if ( $classic ) {
			unset( $nameStyle['color'] );
		}
		$heading = Html::tag(
			Html::heading( $design['name']['tag'] ),
			array(
				'class' => 'sow-author-box-title',
				'style' => $nameStyle,
			),
			$settings['link_name'] ? Html::link( $profile, $name, false, array( 'class' => 'sow-author-box-author' ) ) : $name
		);
		$copy    = $hook( 'description_above' );
		$inline  = $hook( 'description_inline' );
		if ( '' !== $inline ) {
			$heading .= Html::wrap( 'sow-author-box-inline-title', $inline );
		}
		$copy .= Html::wrap( 'sow-author-box-title-wrapper', $heading, array( 'margin-bottom' => $headingGap ) );
		if ( $settings['link_all_posts'] ) {
			$linkStyle                      = Css::type( $design['all'] );
			$linkStyle['--sow-author-link'] = $linkStyle['color'];
			unset( $linkStyle['color'] );
			$linkStyle['margin'] = TypeStyle::spacing( $design['all']['spacing'] );
			$copy               .= Html::wrap(
				'sow-author-box-info',
				Html::link(
					$profile,
					esc_html__( 'View all posts', 'so-widgets-bundle' ),
					false,
					array(
						'class' => 'sow-author-box-author-all',
						'style' => $linkStyle,
					)
				),
				$classic ? array( 'font-size' => $nameStyle['font-size'] ) : array()
			);
		}
		if ( $settings['author_bio'] ) {
			$bio   = $hook( 'description_bio_before' ) . wp_kses_post( get_the_author_meta( 'description', $author ) ) . $hook( 'description_bio_after' );
			$copy .= Html::wrap(
				'sow-author-box-bio',
				$bio,
				Css::type( $design['bio'] ) + array(
					'--sow-author-link'      => Css::color( $design['bio']['link'] ),
					'--sow-author-bio-hover' => Css::color( $design['bio']['link_hover'] ),
				)
			);
		}
		$container = $design['container'];
		return Html::wrap(
			'sow-author-box' . ( $classic ? ' sow-author-classic' : '' ) . Responsive::classes( 'author-box', $data ),
			$before . $avatar . Html::wrap( 'sow-author-box-description', $copy . $hook( 'description_below' ) ) . $hook( 'after' ),
			array(
				'--sow-name-color' => $classic ? Css::color( $design['name']['color'] ) : '',
				'background-color' => Css::color( $container['background_color'] ),
				'border-color'     => Css::color( $container['border_color'] ),
				'border-radius'    => Css::length( $container['border_radius'] ),
				'border-width'     => Css::length( $container['border_thickness'], 4 ),
				'padding'          => Css::length( $container['padding'], 4 ),
			),
			array( 'data-avatar' => $design['avatar']['position'] )
		);
	}

	public static function taxonomy( array $data, array $args, bool $portable ): string {
		return Terms::render( $data, $args );
	}
}
