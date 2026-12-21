<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Slides {
	public static function nav( int $count, bool $buttons, bool $dots, bool $auto, bool $carousel, $nav_style = 'thin' ): string {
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
					Html::tag(
						'span',
						array(
							'aria-hidden' => 'true',
							'class'       => $carousel ? '' : 'sow-sld-icon-' . sanitize_key( $nav_style ) . '-' . ( $dir === 'prev' ? 'left' : 'right' ),
						),
						''
					)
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
			$items .= Html::tag(
				'ol',
				array(
					'class'      => $carousel ? 'sow-carousel-dots' : 'sow-slider-pagination',
					/* translators: %d is the one-based slide number. */
					'data-label' => __( 'Show slide %d', 'so-widgets-bundle' ),
				),
				$list
			);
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
				''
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

	/** Apply the public template variables. Only PHP providers can choose the list template. */
	public static function configured( array $data, array $settings ): array {
		if ( ! isset( $settings['attributes'] ) ) {
			$data['carousel_settings'] = $settings + $data['carousel_settings'];
			return $data;
		}
		foreach ( array( 'title', 'items', 'link_target', 'default_thumbnail', 'image_size' ) as $name ) {
			if ( isset( $settings[ $name ] ) ) {
				$data[ $name ] = $settings[ $name ];
			}
		}
		if ( isset( $settings['posts'] ) && $settings['posts'] instanceof \WP_Query ) {
			$data['_sow_carousel_query'] = $settings['posts'];
			$data['_sow_carousel_theme'] = CarouselTheme::from( $settings );
		} elseif ( isset( $settings['items'] ) && is_array( $settings['items'] ) ) {
			$data['_sow_carousel_theme'] = CarouselTheme::from( $settings );
		}
		if ( isset( $settings['item_title_tag'] ) ) {
			$data['design']['item_title']['tag'] = Html::heading( $settings['item_title_tag'] );
		}
		if ( isset( $settings['theme'] ) ) {
			$data['design']['theme'] = sanitize_key( Values::text( $settings['theme'] ) );
		}
		if ( 'anything' === ( $settings['attributes']['widget'] ?? '' ) && isset( $settings['navigation'] ) ) {
			$data['design']['navigation']['arrows_location'] = in_array( $settings['navigation'], array( 'container', 'bottom_right' ), true ) ? 'bottom_right' : 'left_right';
		}
		if ( isset( $settings['container_classes'] ) ) {
			$data['_sow_classes'] = array_map( 'sanitize_html_class', array_filter( (array) $settings['container_classes'], 'is_string' ) );
		}
		$controls = Values::data( $settings['attributes']['carousel_settings'] ?? array() );
		$map      = array(
			'loop'            => 'loop',
			'animation'       => 'animation',
			'animation_speed' => 'animation_speed',
			'autoplay'        => 'autoplay',
			'pauseOnHover'    => 'autoplay_pause_hover',
			'autoplaySpeed'   => 'timeout',
			'adaptive_height' => 'adaptive_height',
			'dots'            => 'dots',
		);
		foreach ( $map as $key => $name ) {
			if ( isset( $controls[ $key ] ) ) {
				$data['carousel_settings'][ $name ] = $controls[ $key ];
			}
		}
		foreach ( array( 'arrows', 'dots' ) as $key ) {
			if ( isset( $settings[ 'navigation_' . $key ] ) ) {
				$data['carousel_settings'][ $key ] = Values::yes( $settings[ 'navigation_' . $key ] );
			}
		}
		// Base Post Carousel sizes items from the thumbnail width. Other themes
		// can opt in to dots and a fixed item count via their settings filter.
		$base = 'post' === ( $settings['attributes']['widget'] ?? '' ) && 'base' === ( $settings['theme'] ?? '' );
		if ( $base && ! isset( $controls['dots'] ) ) {
			$data['carousel_settings']['dots'] = false;
		}
		$responsive = Values::data( $settings['attributes']['responsive'] ?? array() );
		foreach ( array( 'desktop', 'tablet_landscape', 'tablet_portrait', 'mobile' ) as $screen ) {
			foreach ( array( 'slides_to_show', 'slides_to_scroll', 'breakpoint' ) as $key ) {
				$value = $responsive[ $screen . '_' . $key ] ?? null;
				if ( ! is_numeric( $value ) ) {
					continue;
				}
				if ( strpos( $screen, 'tablet_' ) === 0 ) {
					$data['responsive']['tablet'][ substr( $screen, 7 ) ][ $key ] = $value;
				} else {
					$data['responsive'][ $screen ][ $key ] = $value;
				}
			}
		}
		return $data;
	}

	public static function items( array $data, array $args, bool $portable, $widget = null ): string {
		$theme = $data['_sow_carousel_theme'] ?? null;
		if ( ! $portable && $theme instanceof CarouselTheme ) {
			$markup = $theme->items( $data, $args, $widget ?: Catalog::widget( 'anything-carousel' ) );
			return self::carousel( $data, $args, $data['items'], false, $markup );
		}
		return self::carousel( $data, $args, self::itemList( $data, $portable, $widget ), $portable );
	}

	public static function itemList( array $data, bool $portable, $widget ): array {
		$view          = $data['design'];
		$list          = array();
		$content_style = Context::legacy() && ! $portable ? array() : Css::type( $view['item'] );
		foreach ( $data['items'] as $item ) {
			$title = $item['title'] ? Html::tag(
				Html::heading( $view['item_title']['tag'] ),
				array(
					'class' => 'sow-carousel-item-title',
					'style' => array( 'margin-block-end' => Css::length( $view['item_title']['bottom_margin'] ?? '' ) ) + Css::type( $view['item_title'] ),
				),
				esc_html( $item['title'] )
			) : '';
			if ( ! $portable && $widget instanceof \SiteOrigin_Widget_Anything_Carousel_Widget ) {
				ob_start();
				try {
					$widget->render_item_content( $item, $data );
					$body = ob_get_contents();
				} finally {
					ob_end_clean();
				}
			} else {
				$body = Collections::panel( 'anything-carousel', $item, $data, $portable );
			}
			$list[] = $title . Html::wrap( 'sow-carousel-content', $body, $content_style );
		}
		return $list;
	}

	public static function itemMarkup( array $data, array $items, bool $classic ): string {
		$view       = $data['design'];
		$item_style = $classic ? Css::type( $view['item'] ) : array();
		if ( $classic && ( $view['item']['size'] ?? '' ) === ( $data['_sow_item_size'] ?? '' ) ) {
			unset( $item_style['font-size'] );
		}
		$contents = '';
		foreach ( $items as $item ) {
			$contents .= Html::wrap( 'sow-carousel-item', $item, $item_style );
		}
		return $contents;
	}

	public static function responsive( array $specific, $defaults ): array {
		foreach ( (array) $defaults as $key => $value ) {
			if ( is_array( $value ) ) {
				$specific[ $key ] = self::responsive( Values::data( $specific[ $key ] ?? array() ), $value );
			} elseif ( ! isset( $specific[ $key ] ) || $specific[ $key ] === '' ) {
				$specific[ $key ] = $value;
			}
		}
		return $specific;
	}

	public static function carousel( array $data, array $args, array $items, bool $portable, $custom = null ): string {
		$controls           = $data['carousel_settings'];
		$slug               = isset( $data['items'] ) ? 'anything-carousel' : 'post-carousel';
		$defaults           = Catalog::widget( $slug )->get_global_settings( 'responsive' );
		$data['responsive'] = self::responsive( $data['responsive'], $defaults );
		if ( 'post-carousel' === $slug && 'base' === \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data ) ) {
			unset(
				$data['responsive']['desktop']['slides_to_show'],
				$data['responsive']['tablet']['landscape']['slides_to_show'],
				$data['responsive']['tablet']['portrait']['slides_to_show'],
				$data['responsive']['mobile']['slides_to_show']
			);
		}
		if ( $controls['autoplay'] === 'continuous' && empty( $controls['animation_speed'] ) ) {
			$controls['animation_speed'] = 8000;
		}
		$design     = $data['design'];
		$navigation = $design['navigation'];
		if ( 'anything-carousel' === $slug ) {
			// Templates can leave colors from Post Carousel on a converted instance.
			unset( $navigation['navigation_color'], $navigation['navigation_color_hover'], $navigation['navigation_background'], $navigation['navigation_hover_background'] );
		}
		$desktop  = $data['responsive']['desktop'];
		$autoplay = Values::yes( $controls['autoplay'] ) || $controls['autoplay'] === 'continuous';
		$label    = $data['title'] ? Html::title( esc_html( $data['title'] ), $args ) : '';
		$title    = $label ? Html::wrap( 'sow-carousel-title has-title', $label ) : '';
		$styles   = array(
			'--sow-visible'        => (int) Values::number( $desktop['slides_to_show'] ?? '', 1, 20, isset( $data['items'] ) ? 1 : 4 ),
			'--sow-nav'            => Css::color( $navigation['navigation_color'] ?? $navigation['arrow_color'] ?? '' ),
			'--sow-nav-hover'      => Css::color( $navigation['navigation_color_hover'] ?? $navigation['arrow_color_hover'] ?? '' ),
			'--sow-nav-bg'         => Css::color( $navigation['navigation_background'] ?? '' ),
			'--sow-nav-hover-bg'   => Css::color( $navigation['navigation_hover_background'] ?? '' ),
			'--sow-dot'            => Css::color( $navigation['dots_color'] ?? '' ),
			'--sow-active-dot'     => Css::color( $navigation['dots_color_hover'] ?? '' ),
			'--sow-arrow-margin'   => Css::length( $navigation['arrow_margin'] ?? '' ),
			'--sow-nav-top-margin' => Css::length( $navigation['nav_top_margin'] ?? '' ),
			'--sow-item-margin'    => Css::length( $design['item']['margin'] ?? '', 4 ),
		);
		if ( $slug === 'post-carousel' ) {
			if ( 'base' === \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data ) ) {
				$styles += CarouselStyle::thumbnail( $data );
			} else {
				list( $width, $height )          = \SiteOrigin_Widget_PostCarousel_Widget::dimensions( $data['image_size'] );
				$styles['--sow-thumbnail-width'] = $width . 'px';
				$styles['--sow-thumbnail-ratio'] = $width . '/' . $height;
			}
			$styles['--sow-thumbnail-color']   = Css::color( $design['thumbnail']['thumbnail_overlay_hover_color'] ?? '' );
			$styles['--sow-thumbnail-opacity'] = Values::number( $design['thumbnail']['thumbnail_overlay_hover_opacity'] ?? '', 0, 1, 0.5 );
		}
		$classic_items = ! $portable && Context::legacy() && 'anything-carousel' === $slug;
		if ( $classic_items ) {
			if ( ! $title ) {
				$title = Html::wrap( 'sow-carousel-title', '' );
			}
			$styles += CarouselStyle::sides( $styles['--sow-item-margin'] );
		}
		$contents = $custom ?? self::itemMarkup( $data, $items, $classic_items );
		if ( $portable ) {
			return $title . $contents;
		}
		$classic_post = Context::legacy() && 'post-carousel' === $slug && 'base' === \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data );
		$track        = Html::wrap( 'sow-carousel-wrapper', Html::wrap( 'sow-carousel-items', $contents, array(), array( 'tabindex' => '0' ) ) );
		$more         = Values::text( $args['sow_more'] ?? '' );
		$count        = $more || $classic_post || $classic_items ? max( 2, count( $items ) ) : count( $items );
		$arrows       = $controls['arrows'] && $controls['autoplay'] !== 'continuous';
		$nav          = self::nav( $count, $arrows, ! empty( $controls['dots'] ), $autoplay, true );
		if ( $classic_post ) {
			$heading    = $label ? 'sow-carousel-title has-title' : 'sow-carousel-title';
			$nav_styles = array_intersect_key( $styles, array_flip( array( '--sow-nav', '--sow-nav-hover', '--sow-nav-bg', '--sow-nav-hover-bg' ) ) );
			$nav_class  = $arrows || $autoplay ? 'sow-carousel-navigation' : 'sow-carousel-navigation sow-carousel-navigation-hidden';
			$title      = Html::wrap( $heading, $label . Html::wrap( $nav_class, $nav, $nav_styles ) );
			$nav        = '';
		}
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
			'data-responsive' => wp_json_encode( Values::safeTree( $data['responsive'] ), JSON_HEX_AMP ),
			'data-step'       => (int) Values::number( $desktop['slides_to_scroll'], 1, 20, 1 ),
			'data-adaptive'   => ! empty( $controls['adaptive_height'] ) ? '1' : '0',
		);
		$classes = array_merge( array( 'sow-carousel-container' ), array_map( 'sanitize_html_class', array_filter( (array) ( $data['_sow_classes'] ?? array() ), 'is_string' ) ) );
		if ( $slug === 'post-carousel' ) {
			$classes[] = 'sow-post-carousel-' . \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data );
		}
		if ( $classic_items && $arrows ) {
			$classes[] = 'sow-carousel-arrows';
		}
		if ( $classic_post || $classic_items ) {
			$options['data-sow-classic']    = $classic_post ? 'post' : 'anything';
			$options['data-sow-navigation'] = implode( ',', CarouselStyle::limits( $defaults, (array) ( $data['_sow_navigation_limits'] ?? array() ) ) );
			if ( ! empty( $data['_sow_inherit_title'] ) ) {
				$classes[] = 'sow-carousel-inherit';
			}
		}
		$section = Html::wrap( implode( ' ', $classes ), $track . $nav, $styles, $options );
		if ( $classic_post ) {
			return Html::wrap( 'sow-post-carousel-wrapper sow-post-carousel-theme-base', $title . $section );
		}
		return $title . $section;
	}

	public static function hero( array $entry, bool $portable ): string {
		$content = Html::rich( $entry['content'] ?? '', $entry['autop'] ?? false, ! $portable );
		if ( strpos( $content, '[buttons]' ) !== false ) {
			$buttons = '';
			foreach ( (array) ( $entry['buttons'] ?? array() ) as $button ) {
				$buttons .= Catalog::widget( 'button' )->html( $button['button'], array(), $portable );
			}
			$content = str_replace( array( '<p>[buttons]</p>', '[buttons]' ), Html::wrap( 'sow-hero-buttons', $buttons ), $content );
		}
		return apply_filters( 'siteorigin_hero_frame_content', $content, $entry );
	}

	public static function nested( $data, bool $portable ): string {
		$layout = Values::data( BuilderField::display( $data ) );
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

	public static function videos( array $settings, array $classes = array(), bool $portable = false ): string {
		$sources  = '';
		$auto     = false;
		$loop     = ! empty( $settings['loop_background_videos'] );
		$opacity  = Values::number( $settings['background_video_opacity'] ?? '', 0, 100, 100 ) / 100;
		$classes  = array_merge( array( 'sow-slider-background-video' ), $classes );
		$provider = new \SiteOrigin_Video();
		foreach ( (array) ( $settings['videos'] ?? array() ) as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$source += array(
				'file'     => '',
				'url'      => '',
				'format'   => '',
				'autoplay' => false,
			);
			$file    = Media::source( $source['file'], $source['file_fallback'] ?? '' ) ?: Media::source( $source['url'] );
			if ( ! $file ) {
				continue;
			}
			$auto = $auto || Values::yes( $source['autoplay'] );
			if ( $portable ) {
				return Html::link( $file, esc_html__( 'Watch video', 'so-widgets-bundle' ) );
			}
			if ( ! preg_match( '/\.(mp4|webm|ogg|ogv|m4v|mov)(?:[?#]|$)/i', $file ) ) {
				// A provider frame replaces the native source list, so a slide
				// has exactly one player and one set of sound controls.
				$registered = $provider->can_oembed( $file );
				$frame      = $registered
					? $provider->get_video_oembed( $file, $auto, false, $loop, true )
					: $provider->direct( $file, $auto, $loop, true );
				if ( $frame ) {
					$tags = new \WP_HTML_Tag_Processor( $frame );
					if ( $tags->next_tag( 'iframe' ) ) {
						foreach ( $classes as $class ) {
							$tags->add_class( sanitize_html_class( $class ) );
						}
						$tags->set_attribute( 'style', Css::style( array( 'opacity' => $opacity ) ) );
						$tags->set_attribute( 'data-autoplay', $auto ? '1' : '0' );
						$tags->set_attribute( 'loading', 'lazy' );
					}
					return $tags->get_updated_html();
				}
				if ( $registered ) {
					continue;
				}
			}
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
				'class'       => $classes,
				'playsinline' => true,
				'muted'       => true,
				'autoplay'    => $auto,
				'loop'        => $loop,
				'controls'    => ! $auto,
				'preload'     => 'metadata',
				'style'       => array( 'opacity' => $opacity ),
			),
			$sources
		);
	}

	public static function background( array $frame ): array {
		$layer      = $frame['background'] ?? array(
			'color'          => $frame['background_color'] ?? '',
			'image'          => $frame['background_image'] ?? '',
			'image_fallback' => $frame['background_image_fallback'] ?? '',
			'image_type'     => $frame['background_image_type'] ?? 'cover',
			'videos'         => $frame['background_videos'] ?? array(),
			'url'            => $frame['url'] ?? '',
			'new_window'     => $frame['new_window'] ?? false,
		);
		$id         = $layer['image'] ?? '';
		$attachment = Values::id( $id );
		$source     = $attachment ? wp_get_attachment_image_src( $attachment, $layer['size'] ?? 'full' ) : false;
		$result     = array(
			'color'        => Css::color( $layer['color'] ?? '' ) ?: false,
			'image'        => $source ? $source[0] : ( Media::source( $id, $layer['image_fallback'] ?? '' ) ?: false ),
			'image-width'  => $source ? $source[1] : 0,
			'image-height' => $source ? $source[2] : 0,
			'image-sizing' => sanitize_key( $layer['image_type'] ?? 'cover' ),
			'opacity'      => Values::number( $layer['opacity'] ?? '', 0, 100, 100 ) / 100,
			'videos'       => ! empty( $layer['videos'] ) ? $layer['videos'] : null,
			'video-sizing' => isset( $frame['background'] ) ? 'background' : 'full',
			'url'          => Html::url( $layer['url'] ?? '' ) ?: false,
			'new_window'   => Values::yes( $layer['new_window'] ?? false ),
		);
		if ( isset( $frame['background'] ) ) {
			$result['image-alt'] = Values::text( $layer['alt'] ?? '' );
			if ( $result['image-alt'] === '' && $source ) {
				$result['image-alt'] = get_post_meta( $attachment, '_wp_attachment_image_alt', true );
			}
		}
		return $result;
	}

	/** The older hook supplies CSS declarations in an indexed list. */
	private static function attributes( $hook, $classes, $style, $entry, $background ): array {
		$attrs = array(
			'class' => $classes,
			'style' => $style,
		);
		$attrs = (array) apply_filters( $hook, $attrs, $entry, $background );
		if ( isset( $attrs['style'] ) ) {
			$styles = array();
			foreach ( array_filter( (array) $attrs['style'], 'is_string' ) as $rule ) {
				// Older WordPress releases omit opacity from the style list.
				// Accept only a single numeric value here and bound the result.
				if ( preg_match( '/^\s*opacity\s*:\s*(\d+(?:\.\d+)?|\.\d+)\s*;?\s*$/iD', $rule, $number ) ) {
					$styles[] = 'opacity:' . Values::number( $number[1], 0, 1, 1 );
				} else {
					$styles[] = safecss_filter_attr( $rule );
				}
			}
			$attrs['style'] = implode( ';', array_filter( $styles, 'strlen' ) );
		}
		return $attrs;
	}

	public static function foreground( array $frame, $index, $widget = null ): string {
		if ( empty( $frame['foreground_image'] ) && empty( $frame['foreground_image_fallback'] ) ) {
			return '';
		}
		$attrs = apply_filters(
			'siteorigin_widgets_slider_attr',
			array(
				'class' => 'sow-slider-foreground-image',
				'style' => SlideStyle::image( $frame, true ),
			),
			$frame,
			$index
		);
		$owner = $widget ?: ( Context::active() ?: Catalog::widget( 'slider' ) );
		$attrs = Media::loading( (array) $attrs, 'sliders', new \stdClass(), $owner, $frame['foreground_image'] ?? '' );
		$image = Html::image( $frame['foreground_image'] ?? '', $frame['foreground_image_fallback'] ?? '', 'full', (array) $attrs );
		return $image ? Html::wrap( 'sow-slider-image-foreground-wrapper', $image ) : '';
	}

	private static function picture( array $bg, array $entry, $index, bool $portable, $widget ): string {
		if ( empty( $bg['image'] ) ) {
			return '';
		}
		$source = $entry['background']['image'] ?? $entry['background_image'] ?? '';
		$size   = $entry['background']['size'] ?? 'full';
		$attrs  = array(
			'class' => 'sow-slider-background-image',
			'style' => $widget instanceof \SiteOrigin_Widget_Slider_Widget ? SlideStyle::image( $entry, false ) : '',
		);
		if ( isset( $bg['image-alt'] ) ) {
			$attrs['alt'] = Values::text( $bg['image-alt'] );
		}
		$attrs = apply_filters( 'siteorigin_widgets_slider_attr', $attrs, $entry, $index );
		// Retain WordPress srcsets when the extension uses the original source.
		$source = Values::id( $source );
		if ( ! $source || wp_get_attachment_image_url( $source, $size ) !== $bg['image'] ) {
			$source = '';
		}
		if ( $widget instanceof \SiteOrigin_Widget_Slider_Widget ) {
			$attrs = Media::loading( (array) $attrs, 'sliders', new \stdClass(), $widget, $source );
		}
		$image = Html::image( $source, $bg['image'], $size, (array) $attrs );
		if ( ! $image || $portable ) {
			return $image;
		}
		$mode = sanitize_key( $bg['image-sizing'] );
		if ( ! isset( $entry['background'] ) && 'tile' !== $mode ) {
			return $image;
		}
		$styles = array( 'opacity:' . Values::number( $bg['opacity'], 0, 1, 1 ) );
		if ( 'tile' === $mode ) {
			$styles[] = 'background-image:url("' . esc_url_raw( $bg['image'], array( 'https', 'http' ) ) . '")';
		}
		$overlay = self::attributes( 'siteorigin_widgets_slider_overlay_attributes', array( 'sow-slider-image-overlay', 'sow-slider-image-' . $mode ), $styles, $entry, $bg );
		return Html::tag( 'div', $overlay, $image );
	}

	public static function frame( string $slug, array $entry, array $options, $index, bool $portable, \SiteOrigin_Widget_Base_Slider $widget ): string {
		$background  = (array) $widget->get_frame_background( $index, $entry );
		$background += array(
			'color'        => '',
			'url'          => '',
			'new_window'   => false,
			'image-sizing' => 'cover',
			'opacity'      => 1,
			'videos'       => array(),
		);
		$picture     = self::picture( $background, $entry, $index, $portable, $widget );
		$media       = array( 'videos' => (array) $background['videos'] ) + ( $entry['background'] ?? $entry );
		$caption     = '';
		if ( $background['url'] ) {
			$attributes = 'slider' === $slug && isset( $entry['link_attributes'] )
				? ButtonStyles::link( (array) $entry['link_attributes'] )
				: ButtonStyles::link( $background['new_window'] ? array( 'target' => '_blank' ) : array() );
			$label      = esc_html( ( $background['image-alt'] ?? '' ) ?: __( 'Open slide', 'so-widgets-bundle' ) );
			if ( ! $portable ) {
				$attributes['class'][] = 'sow-slider-link';
				$label                 = Html::tag( 'span', array( 'class' => 'so-sr-only' ), $label );
			}
			$caption = Html::link( $background['url'], $label, false, $attributes );
		}
		if ( $portable ) {
			if ( $slug === 'hero' ) {
				$body = self::hero( $entry, true );
			} elseif ( $slug === 'slider' ) {
				$body = self::foreground( $entry, $index, $widget );
			} else {
				$body = self::nested( $entry['content'] ?? array(), true );
			}
			return $picture . $body . $caption . self::videos( $media, array(), true );
		}

		$styles = array();
		if ( Css::color( $background['color'] ) ) {
			$styles[] = 'background-color:' . Css::color( $background['color'] );
		}
		$wrapper = self::attributes( 'siteorigin_widgets_slider_wrapper_attributes', array( 'sow-slider-image', 'sow-slider-image-' . sanitize_key( $background['image-sizing'] ) ), $styles, $entry, $background );
		ob_start();
		try {
			do_action( 'siteorigin_widgets_slider_before_contents', $entry );
			$widget->render_frame_contents( $index, $entry );
			do_action( 'siteorigin_widgets_slider_after_contents', $entry );
			$body = ob_get_contents();
		} finally {
			ob_end_clean();
		}

		$video = self::videos( $media );
		if ( $video && ! empty( $options['unmute'] ) ) {
			$video .= Html::tag(
				'button',
				array(
					'type'          => 'button',
					'class'         => 'sow-slider-unmute',
					'data-position' => $options['unmute_position'] ?? 'top_right',
					'aria-label'    => __( 'Sound', 'so-widgets-bundle' ),
					'aria-pressed'  => 'false',
				),
				'<svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 9h4l5-4v14l-5-4H3z"/><path class="sow-sound-off" d="m16 10 5 5m0-5-5 5"/><path class="sow-sound-on" d="M16 9a5 5 0 0 1 0 6m3-9a9 9 0 0 1 0 12"/></svg>'
			);
		}
		if ( $slug === 'slider' && Context::legacy() ) {
			if ( $body === '' && $picture === '' && $video === '' ) {
				$wrapper['data-empty'] = '1';
			} elseif ( $body !== '' ) {
				$wrapper['data-content'] = '1';
			}
		}
		$inside  = $picture . $video . $caption;
		$inside .= Html::wrap( 'sow-slider-image-container', Html::wrap( 'sow-slider-image-wrapper', $body ) );
		return Html::tag( 'li', $wrapper, $inside );
	}

	public static function slider( string $slug, array $data, bool $portable, \SiteOrigin_Widget_Base_Slider $widget, string $part = 'all' ): string {
		$design  = $data['design'];
		$options = $data['controls'];
		$frames  = '';
		$desktop = $data['layout']['desktop'] ?? $design;
		$mobile  = $data['layout']['mobile'] ?? $design;
		$heading = Css::font( $design['heading_font'] ?? '' );
		$text    = Css::font( $design['text_font'] ?? '' );
		$style   = array(
			'--sow-height'         => SlideStyle::height( $desktop['height'] ?? '' ),
			'--sow-small-height'   => SlideStyle::height( $mobile['height_responsive'] ?? '' ),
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
			'--sow-heading-font'   => $heading['font-family'] ?? '',
			'--sow-heading-weight' => $heading['font-weight'] ?? '',
			'--sow-heading-style'  => $heading['font-style'] ?? '',
			'--sow-heading-shadow' => Values::number( $design['heading_shadow'] ?? 0, 0, 100, 0 ) / 100,
			'--sow-text-size'      => Css::length( $design['text_size'] ?? '' ),
			'--sow-text'           => Css::color( $design['text_color'] ?? '' ),
			'--sow-text-font'      => $text['font-family'] ?? '',
			'--sow-text-weight'    => $text['font-weight'] ?? '',
			'--sow-text-style'     => $text['font-style'] ?? '',
			'--sow-text-shadow'    => Values::number( $design['text_shadow'] ?? 0, 0, 100, 0 ) / 100,
			'--sow-link'           => Css::color( $design['link_color'] ?? '' ),
			'--sow-link-hover'     => Css::color( $design['link_color_hover'] ?? '' ),
		);
		// Clearing side padding restores the original Layout Slider gutter.
		if ( $slug === 'layout-slider' && $style['--sow-inset'] === '' ) {
			$style['--sow-inset'] = '10px';
		}
		if ( ! $data['frames'] ) {
			return '';
		}
		if ( $part === 'all' || $part === 'slides' ) {
			foreach ( $data['frames'] as $index => $entry ) {
				$frames .= self::frame( $slug, $entry, $options, $index, $portable, $widget );
			}
		}
		if ( $portable ) {
			return $frames;
		}
		$settings               = $widget->slider_settings( $options );
		$settings['breakpoint'] = Responsive::size( $data['_sow_breakpoint'] ?? $settings['breakpoint'] );
		$classes                = 'sow-slider-base' . Responsive::slider( $settings['breakpoint'] );
		if ( Context::legacy() ) {
			$classes .= ' sow-slider-classic';
			// Older controls used a number input whose unit was always px.
			$style['--sow-nav-size'] = Values::number( $options['nav_size'] ?? 25, 1, 200, 25 ) . 'px';
			foreach ( array( 'heading-font', 'text-font', 'heading-shadow', 'text-shadow', 'link', 'link-hover' ) as $key ) {
				if ( ! empty( $style[ '--sow-' . $key ] ) ) {
					$classes .= ' sow-slide-' . $key;
				}
			}
		}
		foreach ( array( 'heading-weight', 'heading-style', 'heading', 'text', 'text-size' ) as $key ) {
			if ( ! empty( $style[ '--sow-' . $key ] ) ) {
				$classes .= ' sow-slide-' . $key;
			}
		}
		$autoplay                  = ! $settings['paused'] && $settings['timeout'] > 0;
		$options['speed']          = $settings['speed'];
		$options['timeout']        = $settings['timeout'];
		$options['autoplay_hover'] = $settings['pause_on_hover'];
		$count                     = count( $data['frames'] );
		$attrs                     = self::options( $options, __( 'Slides', 'so-widgets-bundle' ), $autoplay ) + array(
			'class'             => $classes,
			'style'             => $style,
			'data-small-height' => $style['--sow-small-height'] ? '1' : '',
			'data-height'       => $style['--sow-height'] ? '1' : '',
			'data-multiple'     => $count > 1 ? '1' : '',
			'data-kind'         => $slug,
			'data-swipe'        => $settings['swipe'] ? '1' : '0',
			'data-nav-align'    => $options['nav_align'],
			'data-breakpoint'   => $settings['breakpoint'],
			'data-desktop-nav'  => $settings['nav_always_show_desktop'] ? '1' : '0',
			'data-mobile-nav'   => $settings['nav_always_show_mobile'] ? '1' : '0',
			'data-mobile-video' => $options['background_video_mobile'] ? '1' : '0',
			'data-fitvids'      => $options['fitvids'] ? '1' : '0',
			'data-align-center' => Values::yes( $data['layout']['vertically_align'] ?? false ) ? '1' : '0',
		);
		$sections                  = array(
			'before_slider' => '<div' . Html::attrs( $attrs ) . '>',
			'before_slides' => '<ul class="sow-slider-images" tabindex="0">',
			'slides'        => $frames,
			'after_slides'  => '</ul>',
			'navigation'    => self::nav( $count, true, $settings['pagination'], $autoplay, false, $options['nav_style'] ),
			'after_slider'  => '</div>',
		);
		return $part === 'all' ? implode( '', $sections ) : ( $sections[ $part ] ?? '' );
	}
}
