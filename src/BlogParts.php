<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** WordPress loop helpers shared by theme templates and the built-in layouts. */
final class BlogParts {
	private static $bodies = array();

	public static function more( array $settings, \WP_Post $post, bool $excerpt ): string {
		$default = Context::legacy() ? __( 'Continue reading', 'so-widgets-bundle' ) : __( 'Read more', 'so-widgets-bundle' );
		$label   = Values::text( $settings['read_more_text'] ?? '' ) ?: $default;
		$arrow   = Html::tag(
			'span',
			array(
				'class'       => 'sow-more-link-arrow',
				'aria-hidden' => 'true',
			),
			'&rarr;'
		);
		$classes = 'sow-read-more sow-more-link more-link' . ( $excerpt ? ' excerpt' : '' );
		return Html::link( get_permalink( $post ), esc_html( $label ) . $arrow, false, array( 'class' => $classes ) );
	}

	/** Build a public heading and optional replacement without evaluating a protected post body. */
	public static function notice( array $data, \WP_Post $post ): string {
		$settings = array( 'template' => $data['template'] ) + $data['settings'];
		$title    = self::title( $settings, $post, $data['design']['title'] ?? array() );
		$body     = '';
		if ( 'full' === ( $settings['content'] ?? null ) && ! isset( self::$bodies[ $post->ID ] ) &&
			has_filter( 'siteorigin_widgets_blog_post_content' ) && apply_filters( 'siteorigin_widgets_blog_show_content', true, $settings, $post ) ) {
			self::$bodies[ $post->ID ] = true;
			try {
				$body = Values::text( apply_filters( 'siteorigin_widgets_blog_post_content', '', $post, $settings ) );
			} finally {
				unset( self::$bodies[ $post->ID ] );
			}
			if ( '' !== $body && ! empty( $settings['read_more'] ) && apply_filters( 'siteorigin_widgets_blog_full_content_read_more', true ) ) {
				$body .= self::more( $settings, $post, false );
			}
		}
		$header = Html::tag( 'header', array( 'class' => 'sow-entry-header' ), $title );
		$notice = '' !== $body ? Html::wrap( 'sow-entry-content', $body, Css::type( $data['design']['content'] ?? array() ) ) : '';
		return Html::tag( 'article', array( 'class' => 'sow-blog-entry' ), Html::wrap( 'sow-blog-copy', $header . $notice ) );
	}

	public static function length( $length ): int {
		return (int) Values::number( apply_filters( 'siteorigin_widgets_blog_excerpt_length', $length ), 0, 100000, 55 );
	}

	public static function indicator( int $length ): string {
		return Values::text( apply_filters( 'siteorigin_widgets_blog_excerpt_trim', $length > 0 ? '...' : '' ) );
	}

	public static function excerpt( array $settings, \WP_Post $post ): string {
		$missing = Context::legacy() && isset( $settings['excerpt_length'] ) && '' === $settings['excerpt_length'];
		$length  = self::length( $missing ? 0 : ( $settings['excerpt_length'] ?? 55 ) );
		// A native block with no length used the trim indicator alone. The
		// explicit zero setting hides it. Manual excerpts remain independent.
		$indicator = self::indicator( $missing ? 1 : $length );
		$body      = Posts::excerpt( $post, $length, $indicator, ! empty( $settings['trim_manual_excerpt'] ) );
		if ( $missing && ! $length && '' === $body && '' !== trim( wp_strip_all_tags( $post->post_content ) ) ) {
			$body = esc_html( $indicator );
		}
		$body = Values::text( apply_filters( 'siteorigin_widgets_blog_post_content', $body, $post, $settings ) );
		if ( ! empty( $settings['read_more'] ) ) {
			// Manual excerpts intentionally replace a longer article. A generated
			// excerpt on an older site omitted the link if the article fit.
			$always = apply_filters( 'siteorigin_widgets_blog_always_add_read_more', ! Context::legacy() );
			if ( $always || '' !== $post->post_excerpt || self::reachesLimit( $body, $length ) ) {
				$body .= self::more( $settings, $post, true );
			}
		}
		return $body === '' ? '' : wpautop( $body );
	}

	private static function reachesLimit( string $body, int $length ): bool {
		if ( $length < 1 ) {
			return true;
		}
		$text = trim( wp_strip_all_tags( html_entity_decode( $body, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ) );
		if ( strpos( wp_get_word_count_type(), 'characters' ) === 0 ) {
			return wp_trim_words( $text, $length - 1, '' ) !== $text;
		}
		return count( (array) preg_split( '/[^\pL\pN]+/u', $text, $length ) ) >= $length;
	}

	private static function full( array $settings, \WP_Post $post ): string {
		$saved = function_exists( 'siteorigin_panels_render' ) ? get_post_meta( $post->ID, 'panels_data', true ) : null;
		$split = false;
		if ( is_array( $saved ) && ! empty( $saved['widgets'] ) && apply_filters( 'siteorigin_panels_filter_content_enabled', true, $post ) ) {
			$content = (string) siteorigin_panels_render( $post->ID, true, $saved );
		} else {
			$source = Excerpt::article( $post->post_content, true );
			$parts  = get_extended( $source );
			$split  = $parts['extended'] !== '';
			if ( $split ) {
				$source = $parts['main'];
				// A core/more block opens immediately before its HTML marker.
				$source = preg_replace( '/<!--\s+wp:more\b[^>]*-->\s*$/', '', $source );
			}
			$content = has_blocks( $source ) ? do_blocks( $source ) : wpautop( $source );
		}
		$body = Context::isPreview() ? wp_kses_post( $content ) : do_shortcode( $content );
		// Attach article-level extensions before a visibility provider decides
		// whether the complete body can be shown.
		$body = Values::text( apply_filters( 'siteorigin_widgets_blog_full_post_content', $body, $post, $settings ) );
		// A visibility provider can replace this article without a second
		// pass through the main page's the_content hook.
		$original = $body;
		$body     = Values::text( apply_filters( 'siteorigin_widgets_blog_post_content', $body, $post, $settings ) );
		// A replacement message can still offer the separately requested link.
		$replacement_link = $body !== $original && ! empty( $settings['read_more'] );
		if ( ( $split || $replacement_link ) && apply_filters( 'siteorigin_widgets_blog_full_content_read_more', true ) ) {
			$link = self::more( $settings, $post, false );
			$body = preg_match( '~</p>\s*$~i', $body ) ?
				preg_replace_callback(
					'~</p>\s*$~i',
					static function () use ( $link ) {
						return $link . '</p>';
					},
					$body
				) : $body . $link;
		}
		return $body;
	}

	public static function content( array $settings, \WP_Post $post, $space = 20, array $style = array() ): string {
		if ( ! apply_filters( 'siteorigin_widgets_blog_show_content', true, $settings, $post ) ) {
			return '';
		}
		// Different selectors can still resolve to an ancestor post. Allow its
		// title and permalink, but never enter the same body twice.
		if ( isset( self::$bodies[ $post->ID ] ) ) {
			return '';
		}
		self::$bodies[ $post->ID ] = true;
		try {
			$article = ( $settings['content'] ?? '' ) === 'full' ? self::full( $settings, $post ) : self::excerpt( $settings, $post );
		} finally {
			unset( self::$bodies[ $post->ID ] );
		}
		return Html::wrap(
			'sow-entry-content',
			$article,
			Css::type( $style ) + array(
				'margin-top'        => is_numeric( $space ) ? $space . 'px' : Css::length( $space ),
				'--sow-entry-link'  => Css::color( $style['link_color'] ?? '' ),
				'--sow-entry-hover' => Css::color( $style['link_color_hover'] ?? '' ),
			)
		);
	}

	public static function wrapper( array $settings, array $styles ): string {
		$styles = apply_filters( 'siteorigin_widgets_blog_content_wrapper_styles', $styles, $settings );
		return '<div' . Html::attrs(
			array(
				'class' => 'sow-blog-content-wrapper',
				'style' => (array) $styles,
			)
		) . '>';
	}

	public static function title( array $settings, \WP_Post $post, array $style = array() ): string {
		$tag    = Values::choices( $settings['tag'] ?? '', array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p' ), 'h2' );
		$type   = Css::type( $style );
		$link   = array( 'rel' => 'bookmark' );
		$layout = $settings['template'] ?? '';
		if ( Context::legacy() && in_array( $layout, array( 'standard', 'grid', 'alternate', 'offset', 'masonry' ), true ) ) {
			// Standard styles just the link. The other templates apply typography
			// to the surrounding heading. Unstyled links retain theme colors.
			if ( 'standard' === $layout ) {
				$link['style'] = array_diff_key(
					$type,
					array(
						'color'            => true,
						'--sow-link-hover' => true,
					)
				);
				$type          = array_intersect_key(
					$type,
					array(
						'color'            => true,
						'--sow-link-hover' => true,
					)
				);
			}
			if ( $type['color'] ) {
				$link['class']                   = 'sow-entry-title-color';
				$type['--sow-entry-title-color'] = $type['color'];
			}
			unset( $type['color'] );
		}
		return Html::tag(
			$tag,
			array(
				'class' => 'sow-entry-title',
				'style' => $type,
			),
			Html::link( get_permalink( $post ), esc_html( get_the_title( $post ) ), false, $link )
		);
	}
	public static function date( array $settings, \WP_Post $post ): string {
		$format = Values::text( $settings['date_output_format'] ?? $settings['date_format'] ?? '' );
		$format = $format === 'default' ? '' : $format;
		$offset = Context::legacy() && ( $settings['template'] ?? '' ) === 'offset';
		$time   = Html::tag(
			'time',
			array(
				'class'    => $offset ? 'entry-date published updated' : 'published',
				'datetime' => get_the_date( 'c', $post ),
			),
			esc_html( get_the_date( $format, $post ) )
		);
		if ( $offset ) {
			$link = Html::link( get_permalink( $post ), $time, false, array( 'rel' => 'bookmark' ) );
			/* translators: %s is a link to the post date. */
			return Html::tag( 'span', array( 'class' => 'sow-posted-on' ), sprintf( esc_html__( 'Posted on %s', 'so-widgets-bundle' ), $link ) );
		}
		$time .= ' ' . Html::tag(
			'time',
			array(
				'class'    => 'updated',
				'datetime' => get_the_modified_date( 'c', $post ),
			),
			esc_html( get_the_modified_date( $format, $post ) )
		);
		return Html::tag(
			'span',
			array( 'class' => 'sow-entry-date sow-posted-on' ),
			Html::link( get_permalink( $post ), $time, false, array( 'rel' => 'bookmark' ) ) . ( Context::legacy() ? ' ' : '' )
		);
	}

	public static function categories( array $settings, \WP_Post $post, string $taxonomy = 'category' ): string {
		$items = BlogTerms::attached( $post, $taxonomy );
		$items = apply_filters( 'siteorigin_widgets_blog_filter_categories_output', $items, $settings );
		$links = array();
		foreach ( (array) $items as $term ) {
			if ( ! $term instanceof \WP_Term ) {
				continue;
			}
			$url = get_term_link( $term );
			if ( ! is_wp_error( $url ) ) {
				$links[] = Html::link( $url, esc_html( $term->name ) );
			}
		}
		return implode( ', ', $links );
	}

	public static function meta( array $settings, \WP_Post $post ): string {
		$items = array();
		if ( is_sticky( $post->ID ) ) {
			$items[] = Html::tag( 'span', array( 'class' => 'sow-entry-sticky' ), esc_html__( 'Sticky', 'so-widgets-bundle' ) );
		}
		if ( ! empty( $settings['date'] ) ) {
			$items[] = self::date( $settings, $post );
		}
		$offset = Context::legacy() && ( $settings['template'] ?? '' ) === 'offset';
		$links  = array();
		if ( ! empty( $settings['author'] ) && $post->post_author ) {
			$name            = get_the_author_meta( 'display_name', $post->post_author );
			$links['author'] = Html::link(
				get_author_posts_url( $post->post_author ),
				esc_html( $name ),
				false,
				array(
					'rel'   => 'author',
					'class' => 'url fn n',
				)
			);
		}
		if ( ! empty( $settings['categories'] ) ) {
			$links['categories'] = self::categories( $settings, $post );
		}
		if ( ! empty( $settings['tags'] ) ) {
			$list          = get_the_tag_list( '', ', ', '', $post->ID );
			$links['tags'] = is_string( $list ) ? $list : '';
		}
		if ( ! empty( $settings['comment_count'] ) && comments_open( $post ) && ! post_password_required( $post ) ) {
			$url               = get_comments_number( $post ) ? get_comments_link( $post ) : apply_filters( 'respond_link', get_permalink( $post ) . '#respond', $post->ID );
			$label             = get_comments_number_text( $offset ? __( 'Post a comment', 'so-widgets-bundle' ) : __( 'Leave a comment', 'so-widgets-bundle' ), __( 'One Comment', 'so-widgets-bundle' ), false, $post );
			$links['comments'] = Html::link( $url, esc_html( $label ) );
		}
		if ( $offset ) {
			$labels = array(
				'author'     => esc_html__( 'Written by', 'so-widgets-bundle' ),
				'categories' => esc_html__( 'Posted in', 'so-widgets-bundle' ),
				'tags'       => esc_html__( 'Tagged', 'so-widgets-bundle' ),
				'comments'   => esc_html__( 'Comments', 'so-widgets-bundle' ),
			);
		}
		foreach ( array_filter( $links ) as $name => $link ) {
			if ( $offset ) {
				$label   = Html::tag( 'span', array( 'class' => 'sow-meta-text' ), $labels[ $name ] );
				$class   = 'author' === $name ? 'sow-entry-author-link' : 'sow-entry-' . $name;
				$items[] = Html::wrap( $class, $label . ' ' . $link );
				continue;
			}
			if ( ( $settings['template'] ?? '' ) === 'offset' ) {
				$link = Html::tag( 'span', array( 'class' => 'sow-meta-text' ), $link );
			}
			$class = 'sow-entry-' . $name;
			if ( $name === 'author' ) {
				$class .= ' sow-entry-author-link byline';
				$link   = Html::tag( 'span', array( 'class' => 'sow-author author vcard' ), $link ) . ( Context::legacy() ? ' ' : '' );
			}
			$items[] = Html::tag( 'span', array( 'class' => $class ), $link );
		}
		return Values::text( apply_filters( 'siteorigin_widgets_blog_post_meta', implode( ' ', $items ), $settings ) );
	}

	/** Share the thumbnail and the final provider fallback across all six layouts. */
	public static function photo( array $settings, \WP_Post $post, $size ): string {
		$photo = get_the_post_thumbnail( $post, $size );
		if ( ! $photo ) {
			$photo = Values::text( apply_filters( 'siteorigin_widgets_blog_featured_image_fallback', false, $settings, $post->ID ) );
		}
		return $photo;
	}

	public static function media( array $settings, \WP_Post $post, bool $categories, $size, array $design = array() ): string {
		if ( empty( $settings['featured_image'] ) && ( $settings['template'] ?? '' ) !== 'portfolio' ) {
			return '';
		}
		$photo = self::photo( $settings, $post, $size );
		if ( ! $photo ) {
			return '';
		}
		$linked = Html::link( get_permalink( $post ), $photo, false, array( 'aria-label' => get_the_title( $post ) ) );
		if ( $categories && ! empty( $settings['categories'] ) ) {
			$overlay = $design['overlay_post_category'] ?? array();
			$linked .= Html::wrap(
				'sow-entry-categories',
				self::categories( $settings, $post ),
				Css::type( $overlay ) + array(
					'--sow-category-bg'    => Css::color( $overlay['background'] ?? '' ),
					'--sow-category-hover' => Css::color( $overlay['background_hover'] ?? '' ),
				)
			);
		}
		return Values::text( apply_filters( 'siteorigin_widgets_blog_featured_image_markup', Html::wrap( 'sow-entry-thumbnail', $linked ), $settings, $categories, $size ) );
	}
}
