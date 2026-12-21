<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Each template supplies composition, while the individual parts own the hooks. */
final class BlogEntry {
	private $post;
	private $options;
	private $design;
	private $terms;
	private $layout;

	public function __construct( \WP_Post $post, array $settings, array $design, array $context, string $layout ) {
		$this->post    = $post;
		$this->options = array( 'template' => $layout ) + $settings;
		$this->design  = $design;
		$this->layout  = $layout;
		$taxonomy      = Values::text( $context['taxonomy'] ?? '' );
		$this->terms   = $taxonomy !== '' ? BlogTerms::attached( $post, $taxonomy ) : array();
	}

	private function article( string $html, array $classes = array(), array $styles = array() ): string {
		$slugs     = wp_list_pluck( $this->terms, 'slug' );
		$classes[] = 'sow-blog-entry';
		$color     = $this->design['post'] ?? array();
		if ( Context::legacy() && Css::color( $color['border'] ?? '' ) ) {
			$classes[] = 'sow-blog-bordered';
		}
		return Html::tag(
			'article',
			array(
				'class'          => get_post_class( array_merge( $classes, $slugs ), $this->post->ID ),
				'data-sow-terms' => implode( ' ', $slugs ),
				'style'          => $styles + array(
					'background-color' => in_array( $this->layout, array( 'standard', 'offset', 'masonry', 'portfolio' ), true ) && Context::legacy() ? '' : Css::color( $color['background'] ?? '' ),
					'border-color'     => Css::color( $color['border'] ?? '' ),
				),
			),
			$html
		);
	}

	private function imageSize() {
		$crop    = 'sow-blog-' . $this->layout;
		$default = has_image_size( $crop ) ? $crop : 'full';
		$size    = ImageSize::requested( $this->options, 'featured_image_size', $default );
		if ( is_array( $size ) && ( ! $size[0] || ! $size[1] ) ) {
			$size = ImageSize::proportional( get_post_thumbnail_id( $this->post ), $size, true );
		}
		return $size;
	}
	private function image( bool $overlay = false ): string {
		return BlogParts::media( $this->options, $this->post, $overlay, $this->imageSize(), $this->design );
	}

	private function body( array $settings, array $wrapper, int $space, $additional = null ): string {
		$title      = BlogParts::title( $settings, $this->post, $this->design['title'] ?? array() );
		$meta       = $additional ?? BlogParts::meta( $settings, $this->post );
		$meta_style = Css::type( $this->design['meta'] ?? array() );
		$classic    = Context::legacy() && in_array( $this->layout, array( 'standard', 'grid', 'alternate', 'offset', 'masonry' ), true );
		if ( $classic ) {
			$meta_style['--sow-entry-meta-color'] = $meta_style['color'];
			unset( $meta_style['color'] );
		}
		$header = Html::tag(
			'header',
			array( 'class' => 'sow-entry-header' ),
			$title . ( $meta || $classic && 'offset' !== $this->layout ? Html::wrap( 'sow-entry-meta', $meta, $meta_style ) : '' )
		);
		$body   = BlogParts::content( $this->options, $this->post, $space, $this->design['content'] ?? array() );
		$html   = BlogParts::wrapper( $settings, $wrapper ) . $header . $body . '</div>';
		return Html::wrap( 'sow-blog-copy', $html );
	}

	public function standard( string $padding, int $space, bool $overlay = false ): string {
		$masonry = Context::legacy() && 'masonry' === $this->layout;
		// The shipped Masonry template put linked categories in the byline.
		$overlay  = $overlay && ! $masonry;
		$media    = $this->image( $overlay );
		$settings = $this->options;
		if ( $media && $overlay ) {
			$settings['categories'] = false;
		}
		if ( Context::legacy() && in_array( $this->layout, array( 'grid', 'masonry', 'alternate' ), true ) ) {
			$padding = '25px 30px 33px';
			$space   = 'alternate' === $this->layout ? 18 : 20;
		}
		$wrapper = $padding !== '' ? array( 'padding' => Css::length( $padding, 4 ) ) : array();
		if ( $masonry || $this->layout === 'standard' && Context::legacy() ) {
			$wrapper['background-color'] = Css::color( $this->design['post']['background'] ?? '' );
		}
		return $this->article( $media . $this->body( $settings, $wrapper, $space ), $masonry ? array( 'sow-masonry-item' ) : array() );
	}

	public function offset(): string {
		$settings         = $this->options;
		$style            = $this->design['offset_post_meta'] ?? array();
		$date             = ! empty( $settings['date'] ) ? BlogParts::date( $settings, $this->post ) : '';
		$settings['date'] = false;
		$classic          = Context::legacy();
		$author           = $this->post->post_author;
		$avatar           = ! empty( $settings['author'] ) && $author ? get_avatar( $author, $classic ? 140 : 100 ) : '';
		$wrapper          = array();
		if ( $classic ) {
			if ( $avatar ) {
				$avatar = Html::wrap(
					'sow-entry-author-avatar',
					Html::link(
						get_author_posts_url( $author ),
						$avatar,
						false,
						array(
							'aria-label' => get_the_author_meta( 'display_name', $author ),
							'rel'        => 'author',
						)
					)
				);
			}
			$wrapper = array(
				'padding'          => '25px 30px 33px',
				'background-color' => Css::color( $this->design['post']['background'] ?? '' ),
			);
		}
		$sidebar = Html::wrap(
			'sow-blog-entry-offset',
			$avatar . BlogParts::meta( $settings, $this->post ),
			Css::type( $style ) + array(
				'--sow-entry-link'  => Css::color( $style['link_color'] ?? '' ),
				'--sow-entry-hover' => Css::color( $style['link_color_hover'] ?? '' ),
				'--sow-offset-size' => Css::length( $style['link_font_size'] ?? '' ),
			)
		);
		$main    = $this->image() . $this->body(
			array(
				'author'        => false,
				'tags'          => false,
				'categories'    => false,
				'comment_count' => false,
			) + $settings,
			$wrapper,
			20,
			$date
		);
		return $this->article( $sidebar . Html::wrap( 'sow-blog-main', $main ), array( 'sow-blog-columns' ) );
	}
	private static function typography( array $style, string $prefix ): array {
		return Css::type(
			array(
				'font'      => $style[ $prefix . '_font' ] ?? '',
				'font_size' => $style[ $prefix . '_font_size' ] ?? '',
				'color'     => $style[ $prefix . '_color' ] ?? '',
			)
		);
	}

	private function caption( array $style, bool $classic ): string {
		$title = esc_html( get_the_title( $this->post ) );
		if ( ! $classic ) {
			$title = Html::link(
				get_permalink( $this->post ),
				$title,
				false,
				array(
					'class' => 'sow-entry-link-overlay',
					'rel'   => 'bookmark',
				)
			);
		}
		$copy = Html::tag(
			Html::heading( $this->options['tag'] ?? 'h2', 'h2' ),
			array(
				'class' => 'sow-entry-title',
				'style' => self::typography( $style, 'post_title' ),
			),
			$title
		);
		if ( ! empty( $this->options['categories'] ) && $this->terms ) {
			$terms = apply_filters( 'siteorigin_widgets_blog_filter_categories_output', $this->terms, $this->options );
			$names = array();
			foreach ( (array) $terms as $term ) {
				if ( $term instanceof \WP_Term ) {
					$names[] = esc_html( $term->name );
				}
			}
			if ( $names ) {
				$copy .= Html::wrap(
					'sow-entry-divider',
					'',
					array(
						'border-color' => Css::color( $style['divider_border_color'] ?? '' ),
						( $classic ? 'border-width' : 'border-top-width' ) => Css::length( $style['divider_border_thickness'] ?? '' ),
						'border-style' => $classic && Css::length( $style['divider_border_thickness'] ?? '' ) ? 'solid' : '',
						'margin-block' => Css::length( $style['divider_border_margin'] ?? '' ),
					)
				);
				$copy .= Html::wrap( 'sow-entry-project-type', implode( ', ', $names ), self::typography( $style, 'post_meta' ) );
			}
		}
		return $copy;
	}

	/** Use a single named link covering the thumbnail, including the caption on hover. */
	private function project( array $style ): string {
		$size  = $this->imageSize();
		$photo = BlogParts::photo( $this->options, $this->post, $size );
		if ( ! $photo && ! empty( $this->options['featured_image_empty'] ) ) {
			return '';
		}
		$width = Css::length( $this->options['_sow_image_size'] ?? '' );
		if ( ! $width ) {
			$registered = wp_get_additional_image_sizes();
			$width      = is_array( $size ) ? absint( $size[0] ) : absint( $registered[ $size ]['width'] ?? 0 );
			$width      = $width ? $width . 'px' : '';
		}
		$label     = wp_strip_all_tags( get_the_title( $this->post ) );
		$link      = Html::link(
			get_permalink( $this->post ),
			'',
			false,
			array(
				'class'      => 'sow-entry-link-overlay',
				'rel'        => 'bookmark',
				'aria-label' => $label !== '' ? $label : ( get_post_type_object( $this->post->post_type )->labels->view_item ?? __( 'View post', 'so-widgets-bundle' ) ),
			)
		);
		$inside    = $link . Html::tag(
			'span',
			array(
				'class'       => 'sow-entry-overlay',
				'aria-hidden' => 'true',
			),
			''
		);
		$inside   .= Html::wrap( 'sow-entry-content', $this->caption( $style, true ) );
		$thumbnail = Html::wrap(
			'sow-entry-thumbnail' . ( $photo ? '' : ' sow-portfolio-empty' ),
			$inside . $photo,
			array(
				'width'                 => $width,
				'--sow-project-overlay' => Css::color( $style['hover_overlay_color'] ?? '' ),
				'--sow-project-border'  => Css::color( $style['border_color'] ?? '' ),
			)
		);
		$thumbnail = Values::text( apply_filters( 'siteorigin_widgets_blog_featured_image_markup', $thumbnail, $this->options, false, $size ) );
		return $this->article( $thumbnail, array( 'sow-portfolio-item' ), array( 'border-color' => '' ) );
	}

	public function portfolio(): string {
		$style = $this->design['featured_image'] ?? array();
		if ( Context::legacy() ) {
			return $this->project( $style );
		}
		$media = $this->image();
		if ( ! $media && ! empty( $this->options['featured_image_empty'] ) ) {
			return '';
		}
		$copy = $this->caption( $style, false );
		$body = Html::wrap(
			'sow-blog-copy sow-entry-overlay',
			Html::wrap( 'sow-entry-content', $copy ),
			array(
				'--sow-project-overlay' => Css::color( $style['hover_overlay_color'] ?? '' ),
			)
		);
		return $this->article( $media . $body, array( 'sow-portfolio-item' ), array( 'border-color' => Css::color( $style['border_color'] ?? '' ) ) );
	}
}
