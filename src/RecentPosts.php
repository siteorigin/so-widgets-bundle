<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Shared rendering for the widget, template filters and public loop helpers. */
final class RecentPosts {
	public static function template( array $data ): array {
		$args                  = Queries::args( $data['recent_query'] ?? 'posts_per_page=5' );
		$args['no_found_rows'] = true;
		return array(
			'query'    => new \WP_Query( $args ),
			'settings' => (array) ( $data['recent_settings'] ?? array() ),
		);
	}

	/** Called by the published static PHP methods inside a theme's own loop. */
	public static function current( string $part, $settings ) {
		$post = get_post();
		if ( Queries::visible( $post ) ) {
			echo self::part( $part, (array) $settings, $post );
		}
	}

	private static function part( string $name, array $settings, \WP_Post $post, array $design = array() ): string {
		if ( empty( $settings[ $name ] ) ) {
			return '';
		}
		$url  = get_permalink( $post );
		$new  = Values::yes( $settings['new_window'] ?? false );
		$type = (array) ( $design[ $name ] ?? array() );
		switch ( $name ) {
			case 'featured_image':
				$image = get_the_post_thumbnail( $post, has_image_size( 'sow-recent-post' ) ? 'sow-recent-post' : 'thumbnail' );
				if ( ! $image ) {
					return '';
				}
				$style = array(
					'max-width'    => Css::length( $type['max_width'] ?? '' ),
					'padding'      => Css::length( $type['padding'] ?? '' ),
					'border-color' => Css::color( $type['border_color'] ?? '' ),
					'border-width' => Css::length( $type['border_thickness'] ?? '' ),
					'border-style' => Css::keyword( $type['border_style'] ?? '', array( 'none', 'solid', 'dotted', 'dashed', 'double', 'groove', 'ridge', 'inset', 'outset' ) ),
				);
				if ( Context::legacy() ) {
					// The original border and padding belong to the image. The
					// anchor itself stretches to the height of the title group.
					$picture = array();
					foreach ( $style as $key => $value ) {
						$picture[ '--sow-photo-' . $key ] = $value;
					}
					$style = $picture;
				}
				$media = Html::link(
					$url,
					$image,
					$new,
					array(
						'class'      => 'sow-recent-posts-thumbnail',
						'aria-label' => get_the_title( $post ),
						'style'      => $style,
					)
				);
				return Values::text( apply_filters( 'siteorigin_widgets_recent_posts_featured_image_markup', $media, $settings ) );
			case 'post_title':
				$style = Css::type( $design['title'] ?? array() );
				if ( Context::legacy() ) {
					$style['--sow-link-color'] = $style['color'];
					unset( $style['color'] );
				}
				return Html::tag(
					Html::heading( $settings['tag'] ?? 'h3' ),
					array(
						'class' => 'sow-recent-posts-title',
						'style' => $style,
					),
					Html::link( $url, esc_html( get_the_title( $post ) ), $new )
				);
			case 'date':
				$format = Values::text( $settings['date_output_format'] ?? $settings['date_format'] ?? '' );
				if ( $format === 'default' ) {
					$format = '';
				}
				$published = Html::tag(
					'time',
					array(
						'class'      => 'published',
						'datetime'   => get_the_date( 'c', $post ),
						/* translators: %s is the post publication date. */
						'aria-label' => sprintf( __( 'Published on %s', 'so-widgets-bundle' ), get_the_date( $format, $post ) ),
					),
					esc_html( get_the_date( $format, $post ) )
				);
				$updated   = Html::tag(
					'time',
					array(
						'class'      => 'updated',
						'datetime'   => get_the_modified_date( 'c', $post ),
						/* translators: %s is the latest modification date. */
						'aria-label' => sprintf( __( 'Last updated on %s', 'so-widgets-bundle' ), get_the_modified_date( $format, $post ) ),
					),
					esc_html( get_the_modified_date( $format, $post ) )
				);
				return Html::tag(
					'span',
					array(
						'class' => 'sow-recent-posts-date',
						'style' => Css::type( $type ),
					),
					$published . $updated
				);
			case 'post_content':
				$length  = (int) Values::number( $settings['excerpt_length'] ?? 10, 0, 10000, 10 );
				$excerpt = Posts::excerpt( $post, $length, Values::text( $settings['excerpt_trim'] ?? '...' ), false );
				return $excerpt === '' ? '' : Html::wrap( 'sow-recent-posts-excerpt', $excerpt, Css::type( $design['excerpt'] ?? array() ) );
			case 'read_more':
				$style                     = Css::type( $type );
				$style['--sow-link-color'] = $style['color'];
				unset( $style['color'] );
				$label = Values::text( $settings['read_more_text'] ?? '' ) ?: __( 'Continue reading', 'so-widgets-bundle' );
				return Html::link(
					$url,
					esc_html( $label ),
					$new,
					array(
						'class' => 'sow-read-more sow-recent-posts-read-more',
						'style' => $style + array( 'margin-top' => Css::length( $type['top_margin'] ?? '' ) ),
					)
				);
		}
		return '';
	}

	private static function marker( array $style ): string {
		$kind = Values::choices( $style['icon'] ?? '', array( 'disc', 'circle', 'square', 'image' ), '' );
		if ( ! $kind ) {
			return '';
		}
		$inside = '';
		if ( $kind === 'image' ) {
			$inside = Html::image( $style['image'] ?? '', $style['image_fallback'] ?? '', 'thumbnail', array( 'alt' => '' ) );
			if ( ! $inside ) {
				return '';
			}
		}
		return Html::tag(
			'span',
			array(
				'class'       => 'sow-recent-posts-indicator',
				'data-icon'   => $kind,
				'aria-hidden' => 'true',
				'style'       => array(
					'color'             => Css::color( $style['color'] ?? '' ),
					'margin-inline-end' => Css::length( $style['indent'] ?? '' ),
					'max-width'         => Css::length( $style['max_size'] ?? '' ),
				),
			),
			$inside
		);
	}

	public static function titleOnly( array $data, \WP_Post $post ): string {
		$title = self::part( 'post_title', $data['recent_settings'], $post, $data['recent_design'] );
		return '' !== $title ? Html::tag( 'li', array( 'class' => 'sow-recent-posts-item' ), Html::wrap( 'sow-recent-posts-item-hgroup', $title ) ) : '';
	}

	public static function row( array $data, \WP_Post $post ): string {
		$design    = $data['recent_design'];
		$thumbnail = $design['featured_image'];
		$settings  = $data['recent_settings'];
		$before    = Html::action( 'siteorigin_widgets_recent_posts_item_start', $data );
		$media     = self::part( 'featured_image', $settings, $post, $design );
		$text      = '';
		foreach ( array( 'post_title', 'date', 'post_content', 'read_more' ) as $part ) {
			$text .= self::part( $part, $settings, $post, $design );
		}
		$style = array( 'margin-bottom' => Css::length( $design['post']['bottom_margin'] ) );
		if ( Context::legacy() ) {
			$style['color'] = Css::color( $design['list_style']['color'] ?? '' );
		}
		$inner = array( 'gap' => Css::length( $thumbnail['gutter'] ) );
		if ( Context::legacy() && $media && in_array( $thumbnail['placement'], array( 'above', 'below' ), true ) ) {
			$inner['--sow-gutter'] = $inner['gap'];
		}
		$row   = Html::wrap(
			'sow-recent-posts-item-inner',
			$media . Html::wrap( 'sow-recent-posts-item-hgroup', $text ),
			$inner,
			array( 'data-placement' => $thumbnail['placement'] )
		);
		$class = 'sow-recent-posts-item';
		if ( Context::legacy() && '' === $design['list_style']['icon'] ) {
			$class .= ' sow-recent-bullet';
		}
		return Html::tag(
			'li',
			array(
				'class' => $class,
				'style' => $style,
			),
			$before . self::marker( $design['list_style'] ) . $row . Html::action( 'siteorigin_widgets_recent_posts_item_end', $data )
		);
	}
}
