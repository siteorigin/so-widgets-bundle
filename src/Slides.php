<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Slides {
	private static function nav( int $count, bool $buttons, bool $dots, bool $auto, bool $carousel ): string {
		if ( $count <= 1 ) {
			return '';
		}
		$items = '';
		$base  = $carousel ? 'sow-carousel' : 'sow-slide';
		if ( $buttons ) {
			foreach ( array(
				'prev' => __( 'Previous slide', 'so-widgets-bundle' ),
				'next' => __( 'Next slide', 'so-widgets-bundle' ),
			) as $dir => $label ) {
				$classes = $carousel ? 'sow-carousel-navigation sow-carousel-navigation-' . $dir . ' sow-carousel-' . ( $dir === 'prev' ? 'previous' : 'next' ) : 'sow-slide-nav sow-slide-nav-' . $dir;
				$items  .= Html::tag(
					'button',
					array(
						'type'        => 'button',
						'data-action' => $dir,
						'aria-label'  => $label,
						'class'       => $classes,
					),
					$dir === 'prev' ? '‹' : '›'
				);
			}
		}
		if ( $dots ) {
			$list = '';
			for ( $i = 0; $i < $count; $i++ ) {
				$list .= Html::tag(
					'li',
					array(),
					Html::tag(
						'button',
						array(
							'type'         => 'button',
							'data-goto'    => $i,
							'aria-current' => $i === 0 ? 'true' : 'false',
							/* translators: %d is the one-based slide number. */
							'aria-label'   => sprintf( __( 'Show slide %d', 'so-widgets-bundle' ), $i + 1 ),
						),
						''
					)
				);
			}
			$items .= Html::tag( 'ol', array( 'class' => $carousel ? 'sow-carousel-dots' : 'sow-slider-pagination' ), $list );
		}
		if ( $auto ) {
			$items .= Html::tag(
				'button',
				array(
					'type'         => 'button',
					'data-action'  => 'pause',
					'aria-label'   => __( 'Pause slideshow', 'so-widgets-bundle' ),
					'aria-pressed' => 'false',
					'class'        => $base . '-pause',
				),
				'Ⅱ'
			);
		}
		return Html::wrap( 'sow-slide-controls', $items );
	}

	private static function options( array $controls, string $name, bool $auto ): array {
		return array(
			'role'                 => 'region',
			'aria-roledescription' => __( 'carousel', 'so-widgets-bundle' ),
			'aria-label'           => $name,
			'data-sow-slides'      => '1',
			'data-loop'            => ( $controls['loop'] ?? true ) ? '1' : '0',
			'data-speed'           => (int) Values::number( $controls['animation_speed'] ?? $controls['speed'] ?? 400, 0, 60000, 400 ),
			'data-timeout'         => $auto ? (int) Values::number( $controls['timeout'], 0, 3600000, 8000 ) : 0,
			'data-pause-on-hover'  => ! empty( $controls['autoplay_pause_hover'] ) || ! empty( $controls['autoplay_hover'] ) ? '1' : '0',
		);
	}

	public static function items( array $data, array $args, bool $portable ): string {
		$view = $data['design'];
		$list = array();
		foreach ( $data['items'] as $item ) {
			$title  = $item['title'] ? Html::tag(
				Html::heading( $view['item_title']['tag'] ),
				array(
					'class' => 'sow-carousel-item-title',
					'style' => Css::type( $view['item_title'] ),
				),
				esc_html( $item['title'] )
			) : '';
			$body   = Html::rich( $item['content_text'], false, ! $portable );
			$body   = apply_filters( 'siteorigin_widgets_anything_carousel_render_item_content', $body, $item, $data );
			$list[] = $title . Html::wrap( 'sow-carousel-content', $body, Css::type( $view['item'] ) );
		}
		return self::carousel( $data, $args, $list, $portable );
	}

	private static function responsive( array $specific, $defaults ): array {
		foreach ( (array) $defaults as $key => $value ) {
			if ( is_array( $value ) ) {
				$specific[ $key ] = self::responsive( Values::data( $specific[ $key ] ?? array() ), $value );
			} elseif ( ! isset( $specific[ $key ] ) || $specific[ $key ] === '' ) {
				$specific[ $key ] = $value;
			}
		}
		return $specific;
	}

	public static function carousel( array $data, array $args, array $items, bool $portable ): string {
		$controls           = $data['carousel_settings'];
		$slug               = isset( $data['items'] ) ? 'anything-carousel' : 'post-carousel';
		$defaults           = Catalog::widget( $slug )->get_global_settings( 'responsive' );
		$data['responsive'] = self::responsive( $data['responsive'], $defaults );
		if ( $controls['autoplay'] === 'continuous' && empty( $controls['animation_speed'] ) ) {
			$controls['animation_speed'] = 5000;
		}
		$design     = $data['design'];
		$navigation = $design['navigation'];
		$desktop    = $data['responsive']['desktop'];
		$autoplay   = Values::yes( $controls['autoplay'] ) || $controls['autoplay'] === 'continuous';
		$title      = $data['title'] ? Html::wrap( 'sow-carousel-title has-title', Html::title( $data['title'], $args ) ) : '';
		$contents   = '';
		$styles     = array(
			'--sow-visible'      => (int) Values::number( $desktop['slides_to_show'] ?? '', 1, 20, isset( $data['items'] ) ? 1 : 4 ),
			'--sow-nav'          => Css::color( $navigation['navigation_color'] ?? $navigation['arrow_color'] ?? '' ),
			'--sow-nav-hover'    => Css::color( $navigation['navigation_color_hover'] ?? $navigation['arrow_color_hover'] ?? '' ),
			'--sow-nav-bg'       => Css::color( $navigation['navigation_background'] ?? '' ),
			'--sow-nav-hover-bg' => Css::color( $navigation['navigation_hover_background'] ?? '' ),
			'--sow-dot'          => Css::color( $navigation['dots_color'] ?? '' ),
			'--sow-active-dot'   => Css::color( $navigation['dots_color_hover'] ?? '' ),
			'--sow-item-margin'  => Css::length( $design['item']['margin'] ?? '', 4 ),
		);
		foreach ( $items as $item ) {
			$contents .= Html::wrap( 'sow-carousel-item', $item );
		}
		if ( $portable ) {
			return $title . $contents;
		}
		$track = Html::wrap( 'sow-carousel-wrapper', Html::wrap( 'sow-carousel-items', $contents, array(), array( 'tabindex' => '0' ) ) );
		$more  = Values::text( $args['sow_more'] ?? '' );
		$count = $more ? max( 2, count( $items ) ) : count( $items );
		$nav   = self::nav( $count, $controls['arrows'], ! empty( $controls['dots'] ), $autoplay, true );
		if ( $more ) {
			$nav .= Html::tag(
				'button',
				array(
					'type'   => 'button',
					'class'  => 'sow-carousel-more',
					'hidden' => true,
				),
				esc_html__( 'Load more posts', 'so-widgets-bundle' )
			);
		}
		$options = self::options( $controls, $data['title'] ?: __( 'Highlights', 'so-widgets-bundle' ), $autoplay ) + array(
			'data-location'   => $navigation['arrows_location'] ?? '',
			'data-sow-more'   => $more,
			'data-animation'  => strtolower( Values::text( $controls['animation'] ?? '' ) ) === 'linear' ? 'linear' : 'ease',
			'data-continuous' => $controls['autoplay'] === 'continuous' ? '1' : '0',
			'data-responsive' => wp_json_encode( Values::safeTree( $data['responsive'] ) ),
			'data-step'       => (int) Values::number( $desktop['slides_to_scroll'], 1, 20, 1 ),
			'data-adaptive'   => ! empty( $controls['adaptive_height'] ) ? '1' : '0',
		);
		return $title . Html::wrap( 'sow-carousel-container', $track . $nav, $styles, $options );
	}

	private static function hero( array $entry, bool $portable ): string {
		$content = Html::rich( $entry['content'], $entry['autop'], ! $portable );
		if ( strpos( $content, '[buttons]' ) !== false ) {
			$buttons = '';
			foreach ( $entry['buttons'] as $button ) {
				$buttons .= Catalog::widget( 'button' )->html( $button['button'], array(), $portable );
			}
			$content = str_replace( array( '<p>[buttons]</p>', '[buttons]' ), Html::wrap( 'sow-hero-buttons', $buttons ), $content );
		}
		return apply_filters( 'siteorigin_hero_frame_content', $content, $entry );
	}

	private static function nested( $data, bool $portable ): string {
		$layout = Values::data( $data );
		if ( isset( $layout['panels_data'] ) ) {
			$layout = Values::data( $layout['panels_data'] );
		}
		if ( ! $layout ) {
			return '';
		}
		if ( ! $portable && function_exists( 'siteorigin_panels_render' ) ) {
			return (string) siteorigin_panels_render( wp_unique_id( 'sow-layout-' ), true, $layout );
		}
		$content = '';
		foreach ( (array) ( $layout['widgets'] ?? array() ) as $widget ) {
			if ( ! is_array( $widget ) ) {
				continue;
			}
			$class = $widget['panels_info']['class'] ?? $widget['info']['class'] ?? '';
			$inner = Catalog::widget( $class );
			if ( $inner ) {
				$content .= $inner->html( $widget, array(), true );
			} else {
				$content .= Html::title( $widget['title'] ?? '' ) . Html::rich( $widget['text'] ?? $widget['content'] ?? '', false, false );
			}
		}
		return $content;
	}

	private static function videos( array $settings ): string {
		$sources = '';
		$auto    = false;
		foreach ( $settings['videos'] as $source ) {
			$file = Media::source( $source['file'], $source['file_fallback'] ?? $source['url'] );
			if ( ! $file ) {
				continue;
			}
			$auto     = $auto || $source['autoplay'];
			$sources .= '<source' . Html::attrs(
				array(
					'src'  => $file,
					'type' => $source['format'],
				)
			) . '>';
		}
		if ( ! $sources ) {
			return '';
		}
		return Html::tag(
			'video',
			array(
				'class'       => 'sow-slider-background-video',
				'playsinline' => true,
				'muted'       => true,
				'autoplay'    => $auto,
				'loop'        => $settings['loop_background_videos'],
				'controls'    => ! $auto,
				'preload'     => 'metadata',
				'style'       => array( 'opacity' => Values::number( $settings['background_video_opacity'], 0, 100, 100 ) / 100 ),
			),
			$sources
		);
	}

	public static function slider( string $slug, array $data, bool $portable ): string {
		$design  = $data['design'];
		$options = $data['controls'];
		$frames  = '';
		$desktop = $data['layout']['desktop'] ?? $design;
		$mobile  = $data['layout']['mobile'] ?? $design;
		$style   = array(
			'--sow-height'         => (float) $desktop['height'] > 0 ? Css::length( $desktop['height'] ) : '',
			'--sow-small-height'   => (float) $mobile['height_responsive'] > 0 ? Css::length( $mobile['height_responsive'] ) : '',
			'--sow-pad'            => Css::length( $desktop['padding'] ?? '' ),
			'--sow-pad-top'        => Css::length( $desktop['padding_extra_top'] ?? '' ),
			'--sow-inset'          => Css::length( $desktop['padding_sides'] ?? '' ),
			'--sow-small-pad'      => Css::length( $mobile['padding'] ?? '' ),
			'--sow-small-pad-top'  => Css::length( $mobile['padding_extra_top'] ?? '' ),
			'--sow-small-inset'    => Css::length( $mobile['padding_sides'] ?? '' ),
			'--sow-width'          => Css::length( $desktop['width'] ?? '' ),
			'--sow-nav-size'       => Css::length( $options['nav_size'] ),
			'--sow-nav'            => Css::color( $options['nav_color_hex'] ),
			'--sow-heading'        => Css::color( $design['heading_color'] ?? '' ),
			'--sow-heading-size'   => Css::length( $design['heading_size'] ?? '' ),
			'--sow-heading-font'   => Css::font( $design['heading_font'] ?? '' )['font-family'] ?? '',
			'--sow-heading-shadow' => Values::number( $design['heading_shadow'] ?? 0, 0, 100, 0 ) / 100,
			'--sow-text-size'      => Css::length( $design['text_size'] ?? '' ),
			'--sow-text'           => Css::color( $design['text_color'] ?? '' ),
			'--sow-text-font'      => Css::font( $design['text_font'] ?? '' )['font-family'] ?? '',
			'--sow-text-shadow'    => Values::number( $design['text_shadow'] ?? 0, 0, 100, 0 ) / 100,
			'--sow-link'           => Css::color( $design['link_color'] ?? '' ),
			'--sow-link-hover'     => Css::color( $design['link_color_hover'] ?? '' ),
		);
		foreach ( $data['frames'] as $entry ) {
			$bg      = $entry['background'] ?? array(
				'image'                    => $entry['background_image'],
				'image_fallback'           => $entry['background_image_fallback'] ?? '',
				'color'                    => $entry['background_color'],
				'image_type'               => $entry['background_image_type'],
				'videos'                   => $entry['background_videos'],
				'url'                      => $entry['url'],
				'new_window'               => $entry['new_window'],
				'loop_background_videos'   => $entry['loop_background_videos'],
				'background_video_opacity' => $entry['background_video_opacity'],
			);
			$picture = Html::image(
				$bg['image'],
				$bg['image_fallback'] ?? '',
				$bg['size'] ?? 'full',
				array(
					'alt'   => $bg['alt'] ?? '',
					'class' => 'sow-slider-background-image',
					'style' => Css::style( array( 'opacity' => Values::number( $bg['opacity'] ?? 100, 0, 100, 100 ) / 100 ) ),
				)
			);
			if ( $slug === 'slider' ) {
				$body = Html::image( $entry['foreground_image'], $entry['foreground_image_fallback'] ?? '', 'full', array( 'class' => 'sow-slider-foreground-image' ) );
			} elseif ( $slug === 'hero' ) {
				$body = self::hero( $entry, $portable );
			} else {
				$body = self::nested( $entry['content'], $portable );
			}
			$caption = '';
			if ( $bg['url'] ) {
				$caption = Html::link( $bg['url'], Html::tag( 'span', array( 'class' => 'so-sr-only' ), esc_html( ( $bg['alt'] ?? '' ) ?: __( 'Open slide', 'so-widgets-bundle' ) ) ), $bg['new_window'], array( 'class' => 'sow-slider-link' ) );
			}
			if ( $portable ) {
				$frames .= $picture . $body . $caption;
				continue;
			}
			$inside  = $picture . self::videos( $bg ) . $caption;
			$inside .= Html::wrap( 'sow-slider-image-container', Html::wrap( 'sow-slider-image-wrapper', $body ) );
			$frames .= Html::tag(
				'li',
				array(
					'class' => 'sow-slider-image sow-slider-image-' . sanitize_key( $bg['image_type'] ),
					'style' => array( 'background-color' => Css::color( $bg['color'] ) ),
				),
				$inside
			);
		}
		if ( ! $frames || $portable ) {
			return $frames;
		}
		$inside                     = Html::tag(
			'ul',
			array(
				'class'    => 'sow-slider-images',
				'tabindex' => '0',
			),
			$frames
		);
		$inside                    .= self::nav( count( $data['frames'] ), true, true, $options['autoplay'], false );
		$attrs                      = self::options( $options, __( 'Slides', 'so-widgets-bundle' ), $options['autoplay'] );
		$attrs['data-height']       = $style['--sow-height'] ? '1' : '';
		$attrs['data-multiple']     = count( $data['frames'] ) > 1 ? '1' : '';
		$attrs['data-kind']         = $slug;
		$attrs['data-swipe']        = $options['swipe'] ? '1' : '0';
		$attrs['data-nav-align']    = $options['nav_align'];
		$attrs['data-align-center'] = ! empty( $data['layout']['vertically_align'] ) ? '1' : '0';
		if ( ! empty( $design['fittext'] ) ) {
			$attrs['data-fit-text-compressor'] = Values::number( $design['fittext_compressor'], 0.1, 5, 0.85 );
		}
		return Html::wrap( 'sow-slider-base', $inside, $style, $attrs );
	}
}
