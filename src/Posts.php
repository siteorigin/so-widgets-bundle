<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Posts {
	private static $rendering = false;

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

	private static function dateFormat( array $options ): string {
		$format = Values::text( $options['date_output_format'] ?? '' );
		return $format === 'default' ? '' : $format;
	}

	public static function listing( string $slug, array $data, array $args, bool $portable ): string {
		$title = Html::title( $data['title'], $args );
		if ( self::$rendering ) {
			return $title;
		}
		self::$rendering = true;
		try {
			$prepared = $data['_sow_carousel_query'] ?? null;
			unset( $data['_sow_carousel_query'] );
			$vars = $prepared instanceof \WP_Query ? $prepared->query : Queries::args( $data['recent_query'] ?? $data['posts'] );
			if ( $slug === 'blog' ) {
				$vars['paged'] = max( 1, absint( get_query_var( 'paged' ) ), absint( get_query_var( 'page' ) ) );
				$vars          = apply_filters( 'siteorigin_widgets_blog_query', $vars, $data );
			} else {
				$vars['no_found_rows'] = true;
			}
			$query  = $slug === 'post-carousel' ? ( $prepared instanceof \WP_Query ? $prepared : CarouselPages::query( $vars ) ) : new \WP_Query( $vars );
			$before = $slug === 'blog' && ! $portable ? Html::action( 'siteorigin_widgets_blog_output_before', $data['settings'] ) : '';
			$items  = array();
			foreach ( $query->posts as $post ) {
				if ( ! Queries::visible( $post ) || $portable && $post->post_password !== '' ) {
					continue;
				}
				if ( $portable ) {
					$items[] = Html::tag( 'li', array(), Html::link( get_permalink( $post ), esc_html( get_the_title( $post ) ) ) );
					continue;
				}
				$items[] = self::withPost(
					$query,
					$post,
					static function () use ( $slug, $data, $post ) {
						if ( $slug === 'blog' ) {
							return self::entry( $data, $post );
						}
						return $slug === 'recent-posts' ? self::recent( $data, $post ) : self::slide( $data, $post );
					}
				);
			}
			if ( $portable ) {
				return $title . ( $items ? Html::tag( 'ul', array(), implode( '', $items ) ) : '' );
			}
			if ( $slug === 'recent-posts' ) {
				return $title . Html::tag( 'ul', array( 'class' => 'sow-recent-posts' ), implode( '', $items ) );
			}
			if ( $slug === 'post-carousel' ) {
				$args['sow_more'] = CarouselPages::source( $data, $vars, $query );
				return Slides::carousel( $data, $args, $items, false );
			}
			$layout  = Values::choices( $data['template'], array( 'grid', 'masonry', 'portfolio', 'alternate', 'offset', 'standard' ), 'standard' );
			$columns = in_array( $layout, array( 'standard', 'offset', 'alternate' ), true ) ? 1 : (int) Values::number( $data['settings']['columns'], 1, 12, 3 );
			$body    = Html::wrap( 'sow-blog-posts', implode( '', $items ), array( '--sow-cols' => $columns ) );
			if ( $query->max_num_pages > 1 && apply_filters( 'siteorigin_widgets_blog_pagination_enabled', true, $data['settings'], $query, $data ) ) {
				$custom = apply_filters( 'siteorigin_widgets_blog_pagination_markup', false, $data['settings'], $query, $data );
				$links  = $custom ?: paginate_links(
					array(
						'total'   => $query->max_num_pages,
						'current' => $vars['paged'],
					)
				);
				$body  .= Html::wrap( 'sow-blog-pagination', (string) $links );
			}
			$after = Html::action( 'siteorigin_widgets_blog_output_after', $data['settings'] );
			return $title . Html::wrap( 'sow-blog sow-blog-layout-' . $layout, $before . $body . $after );
		} finally {
			self::$rendering = false;
		}
	}

	public static function excerpt( $post, int $length, string $end, bool $trim_manual = true ): string {
		$manual = Values::text( $post->post_excerpt ?? '' );
		if ( $manual !== '' && ! $trim_manual ) {
			return wp_kses_post( $manual );
		}
		if ( $length <= 0 ) {
			return '';
		}
		$source = $manual ?: strip_shortcodes( $post->post_content );
		return esc_html( wp_trim_words( wp_strip_all_tags( $source ), $length, $end ) );
	}

	private static function recent( array $data, $post ): string {
		$options   = $data['recent_settings'];
		$design    = $data['recent_design'];
		$thumbnail = $design['featured_image'];
		$url       = get_permalink( $post );
		$new       = $options['new_window'];
		$media     = '';
		if ( $options['featured_image'] && has_post_thumbnail( $post ) ) {
			$src   = get_the_post_thumbnail( $post, has_image_size( 'sow-recent-post' ) ? 'sow-recent-post' : 'thumbnail' );
			$media = Html::link(
				$url,
				$src,
				$new,
				array(
					'class'      => 'sow-recent-posts-thumbnail',
					'aria-label' => get_the_title( $post ),
					'style'      => array(
						'max-width'    => Css::length( $thumbnail['max_width'] ),
						'padding'      => Css::length( $thumbnail['padding'] ),
						'border-color' => Css::color( $thumbnail['border_color'] ),
						'border-width' => Css::length( $thumbnail['border_thickness'] ),
						'border-style' => Css::keyword( $thumbnail['border_style'], array( 'none', 'solid', 'dotted', 'dashed', 'double', 'groove', 'ridge', 'inset', 'outset' ) ),
					),
				)
			);
			$media = apply_filters( 'siteorigin_widgets_recent_posts_featured_image_markup', $media, $options );
		}
		$text = '';
		if ( $options['post_title'] ) {
			$text .= Html::tag(
				Html::heading( $options['tag'] ),
				array(
					'class' => 'sow-recent-posts-title',
					'style' => Css::type( $design['title'] ),
				),
				Html::link( $url, esc_html( get_the_title( $post ) ), $new )
			);
		}
		if ( $options['date'] ) {
			$text .= Html::tag(
				'time',
				array(
					'datetime' => get_the_date( 'c', $post ),
					'style'    => Css::type( $design['date'] ),
				),
				esc_html( get_the_date( self::dateFormat( $options ), $post ) )
			);
		}
		if ( $options['post_content'] === 'excerpt' ) {
			$text .= Html::wrap( 'sow-recent-posts-excerpt', self::excerpt( $post, (int) $options['excerpt_length'], $options['excerpt_trim'] ), Css::type( $design['excerpt'] ) );
		}
		if ( $options['read_more'] ) {
			$text .= Html::link(
				$url,
				esc_html( $options['read_more_text'] ),
				$new,
				array(
					'class' => 'sow-read-more',
					'style' => Css::type( $design['read_more'] ),
				)
			);
		}
		$row = Html::wrap(
			'sow-recent-posts-item-inner',
			$media . Html::wrap( 'sow-recent-posts-item-hgroup', $text ),
			array(
				'gap' => Css::length( $thumbnail['gutter'] ),
			),
			array( 'data-placement' => $thumbnail['placement'] )
		);
		return Html::tag(
			'li',
			array(
				'class' => 'sow-recent-posts-item',
				'style' => array( 'margin-bottom' => Css::length( $design['post']['bottom_margin'] ) ),
			),
			$row
		);
	}

	public static function slide( array $data, $post ): string {
		$url   = get_permalink( $post );
		$name  = get_the_title( $post );
		$new   = $data['link_target'] === 'new';
		$style = $data['design']['item_title'];
		$src   = get_the_post_thumbnail( $post, $data['image_size'] ?: 'medium' );
		if ( ! $src ) {
			$src = Html::image( $data['default_thumbnail'], $data['default_thumbnail_fallback'] ?? '', $data['image_size'] ?: 'medium', array( 'alt' => $name ) );
		}
		$src   = apply_filters( 'siteorigin_widgets_post_carousel_thumbnail', $src, $post, $data );
		$media = $src ? Html::link( $url, $src, $new, array( 'aria-label' => $name ) ) : '';
		$html  = Html::wrap( 'sow-carousel-thumbnail', $media ) . Html::tag(
			Html::heading( $style['tag'] ),
			array(
				'class' => 'sow-carousel-item-title',
				'style' => Css::type( $style ),
			),
			Html::link( $url, esc_html( $name ), $new )
		);
		return apply_filters( 'siteorigin_widgets_post_carousel_item_content', $html, $post, $data );
	}

	private static function entry( array $data, $post ): string {
		$options = $data['settings'];
		$design  = $data['design'];
		$url     = get_permalink( $post );
		$media   = '';
		if ( $options['featured_image'] ) {
			$size  = $options['featured_image_size'] ?: 'large';
			$photo = get_the_post_thumbnail( $post, $size ) ?: apply_filters( 'siteorigin_widgets_blog_featured_image_fallback', '', $options, $post->ID );
			if ( $photo ) {
				$linked = Html::link( $url, $photo, false, array( 'aria-label' => get_the_title( $post ) ) );
				$media  = apply_filters( 'siteorigin_widgets_blog_featured_image_markup', Html::wrap( 'sow-entry-thumbnail', $linked ), $options, false, $size );
			} elseif ( $options['featured_image_empty'] && $data['template'] === 'portfolio' ) {
				return '';
			}
		}
		$title = Html::tag(
			Html::heading( $options['tag'] ),
			array(
				'class' => 'sow-entry-title',
				'style' => Css::type( $design['title'] ),
			),
			Html::link( $url, esc_html( get_the_title( $post ) ) )
		);
		$parts = array();
		if ( $options['date'] ) {
			$parts[] = Html::tag(
				'time',
				array(
					'class'    => 'sow-posted-on',
					'datetime' => get_the_date( 'c', $post ),
				),
				esc_html( get_the_date( self::dateFormat( $options ), $post ) )
			);
		}
		if ( $options['author'] ) {
			$parts[] = Html::link( get_author_posts_url( $post->post_author ), esc_html( get_the_author_meta( 'display_name', $post->post_author ) ) );
		}
		if ( $options['categories'] ) {
			$parts[] = get_the_category_list( ', ', '', $post->ID );
		}
		if ( $options['tags'] ) {
			$parts[] = get_the_tag_list( '', ', ', '', $post->ID ) ?: '';
		}
		if ( $options['comment_count'] && get_comments_number( $post ) ) {
			$parts[] = esc_html( get_comments_number_text( false, false, false, $post ) );
		}
		$meta    = implode( ' · ', array_filter( $parts, 'is_string' ) );
		$meta    = apply_filters( 'siteorigin_widgets_blog_post_meta', $meta, $options );
		$header  = Html::tag( 'header', array( 'class' => 'sow-entry-header' ), $title . Html::wrap( 'sow-entry-meta', $meta, Css::type( $design['meta'] ) ) );
		$article = '';
		if ( $data['template'] !== 'portfolio' && apply_filters( 'siteorigin_widgets_blog_show_content', true, $options, $post ) ) {
			if ( $options['content'] === 'full' ) {
				$saved = function_exists( 'siteorigin_panels_render' ) ? get_post_meta( $post->ID, 'panels_data', true ) : null;
				if ( is_array( $saved ) && ! empty( $saved['widgets'] ) && apply_filters( 'siteorigin_panels_filter_content_enabled', true, $post ) ) {
					$content = (string) siteorigin_panels_render( $post->ID, true, $saved );
				} else {
					$content = has_blocks( $post->post_content ) ? do_blocks( $post->post_content ) : wpautop( $post->post_content );
				}
				$body = Context::isPreview() ? wp_kses_post( $content ) : do_shortcode( $content );
			} else {
				$length = (int) apply_filters( 'siteorigin_widgets_blog_excerpt_length', $options['excerpt_length'] );
				$suffix = apply_filters( 'siteorigin_widgets_blog_excerpt_trim', $length ? '...' : '' );
				$body   = self::excerpt( $post, $length, Values::text( $suffix ), ! empty( $options['trim_manual_excerpt'] ) );
			}
			// A visibility provider can replace this article without processing
			// the parent post or triggering an entire second content filter pass.
			$body = Values::text( apply_filters( 'siteorigin_widgets_blog_post_content', $body, $post, $options ) );
			if ( $options['read_more'] ) {
				$read_more = Values::text( $options['read_more_text'] ?? '' ) ?: __( 'Read more', 'so-widgets-bundle' );
				$body     .= ' ' . Html::link( $url, esc_html( $read_more ), false, array( 'class' => 'sow-read-more sow-more-link more-link' ) );
			}
			$article = Html::wrap( 'sow-entry-content', $body, Css::type( $design['content'] ) );
		}
		return Html::tag(
			'article',
			array(
				'class' => 'sow-blog-entry',
				'style' => array(
					'background-color' => Css::color( $design['post']['background'] ),
					'border-color'     => Css::color( $design['post']['border'] ),
				),
			),
			$media . Html::wrap( 'sow-blog-copy', $header . $article )
		);
	}

	public static function author( array $data, bool $portable, int $fallback_author = 0 ): string {
		$author = $fallback_author ?: (int) get_post_field( 'post_author', get_the_ID() );
		if ( ! $author ) {
			return '';
		}
		$settings = $data['settings'];
		$design   = $data['design'];
		$profile  = get_author_posts_url( $author );
		$name     = esc_html( get_the_author_meta( 'display_name', $author ) );
		$hook     = static function ( $part ) use ( $data, $portable ) {
			return $portable ? '' : Html::action( 'siteorigin_widgets_author_box_' . $part, $data );
		};
		$before   = $hook( 'before' );
		$avatar   = '';
		if ( $settings['avatar'] && ! $portable ) {
			$size    = (int) Values::number( $design['avatar']['size'], 16, 512, 100 );
			$picture = get_avatar(
				$author,
				$size,
				'',
				'',
				array(
					'size'   => $size,
					'height' => $size,
					'width'  => $size,
				)
			);
			if ( $settings['link_avatar'] ) {
				$picture = Html::link( $profile, $picture, false, array( 'aria-label' => $name ) );
			}
			$avatar = Html::wrap( 'sow-author-box-avatar', $hook( 'avatar_above' ) . $picture . $hook( 'avatar_below' ), array( '--sow-avatar-radius' => (int) $design['avatar']['border_radius'] . '%' ) );
		}
		$heading = Html::tag(
			Html::heading( $design['name']['tag'] ),
			array(
				'class' => 'sow-author-box-title',
				'style' => Css::type( $design['name'] ),
			),
			$settings['link_name'] ? Html::link( $profile, $name, false, array( 'class' => 'sow-author-box-author' ) ) : $name
		);
		$copy    = $hook( 'description_above' ) . Html::wrap( 'sow-author-box-title-wrapper', $heading . $hook( 'description_inline' ) );
		if ( $settings['link_all_posts'] ) {
			$copy .= Html::wrap(
				'sow-author-box-info',
				Html::link(
					$profile,
					esc_html__( 'View all posts', 'so-widgets-bundle' ),
					false,
					array(
						'class' => 'sow-author-box-author-all',
						'style' => Css::type( $design['all'] ),
					)
				)
			);
		}
		if ( $settings['author_bio'] ) {
			$bio   = $hook( 'description_bio_before' ) . wp_kses_post( get_the_author_meta( 'description', $author ) ) . $hook( 'description_bio_after' );
			$copy .= Html::wrap( 'sow-author-box-bio', $bio, Css::type( $design['bio'] ) );
		}
		$container = $design['container'];
		return Html::wrap(
			'sow-author-box',
			$before . $avatar . Html::wrap( 'sow-author-box-description', $copy . $hook( 'description_below' ) ) . $hook( 'after' ),
			array(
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
		$taxonomy = get_taxonomy( $data['taxonomy'] ?: 'category' );
		$terms    = $taxonomy && $taxonomy->public ? get_the_terms( get_the_ID(), $taxonomy->name ) : array();
		$content  = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$url       = get_term_link( $term );
				$label     = esc_html( $term->name );
				$content[] = $data['display_format'] === 'text' || is_wp_error( $url ) ? $label : Html::link( $url, $label, $data['new_window'] );
			}
		}
		$label = $data['label'] ? esc_html( $data['label'] ) . ' ' : '';
		return Html::title( $data['title'], $args ) . Html::wrap(
			'sow-taxonomy so-taxonomy-' . sanitize_key( $data['display_format'] ),
			$label . implode( ', ', $content ),
			array(
				'--sow-term-color' => Css::color( $data['color'] ),
				'--sow-link-hover' => Css::color( $data['hover_color'] ),
			)
		);
	}
}
