<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Media {
	public static function source( $file, $fallback = '' ): string {
		if ( is_numeric( $file ) && (int) $file > 0 ) {
			$attachment = wp_get_attachment_url( (int) $file );
			if ( $attachment ) {
				return $attachment;
			}
		}
		$source = Values::text( $fallback ) ?: ( is_numeric( $file ) ? '' : Values::text( $file ) );
		return esc_url_raw( $source, array( 'http', 'https' ) );
	}

	/**
	 * Let WordPress decide priority for attachments exactly once, inside
	 * wp_get_attachment_image(). For external sources core can still choose
	 * decoding when it does not know enough about their dimensions to defer.
	 */
	public static function loading( array $attrs, string $group, $instance, $widget, $source ): array {
		$defaults = array(
			'loading'       => false,
			'decoding'      => false,
			'fetchpriority' => false,
		);
		if ( ! apply_filters( 'siteorigin_widgets_' . $group . '_lazy_load', 'lazy', $instance, $widget ) ) {
			return $attrs + $defaults;
		}
		if ( is_numeric( $source ) && (int) $source > 0 ) {
			return $attrs;
		}
		return array_merge( $attrs, wp_get_loading_optimization_attributes( 'img', $attrs, 'wp_get_attachment_image' ) ) + $defaults;
	}

	public static function imageArgs( array $data, \SiteOrigin_Widget $widget ): array {
		$id    = is_numeric( $data['image'] ) ? absint( $data['image'] ) : 0;
		$title = $data['title'];
		if ( $title === '' && $id && apply_filters( 'siteorigin_widgets_auto_title', true, 'sow-image' ) ) {
			$title = wp_get_attachment_caption( $id ) ?: '';
			if ( ! $title && get_post_type( $id ) === 'attachment' ) {
				$label = get_the_title( $id );
				$file  = get_post_meta( $id, '_wp_attached_file', true );
				if ( sanitize_title( $label ) !== sanitize_title( pathinfo( Values::text( $file ), PATHINFO_FILENAME ) ) ) {
					$title = $label;
				}
			}
		}
		$attrs = array(
			'title' => $title,
			'alt'   => $data['alt'] === '' && $id ? get_post_meta( $id, '_wp_attachment_image_alt', true ) : $data['alt'],
		);
		$attrs = apply_filters( 'siteorigin_widgets_image_attr', $attrs, $data, $widget );
		$attrs = self::loading( (array) $attrs, 'image', $data, $widget, $id );
		$link  = array( 'rel' => $data['rel'] );
		$vars  = array(
			'title'           => $title,
			'title_position'  => $data['title_position'],
			'url'             => $data['url'],
			'link_title'      => $data['link_title'],
			'new_window'      => $data['new_window'],
			'link_attributes' => $link,
			'attributes'      => $attrs,
			'classes'         => array( 'so-widget-image' ),
		);
		return (array) apply_filters( 'siteorigin_widgets_image_args', $vars, $data, $widget );
	}

	public static function image( array $data, array $args ): string {
		$style         = array(
			'width'     => $data['full_width'] ? '100%' : '',
			'max-width' => $data['bound'] ? '100%' : '',
		);
		$classic       = Context::legacy();
		$external      = ! is_numeric( $data['image'] ) || absint( $data['image'] ) === 0;
		$external_size = $data['size_external'] === 'custom_size' || is_array( $data['size_external'] );
		$prefix        = $external && $external_size ? 'size_external' : 'size';
		$size          = ImageSize::requested( $data, $prefix );
		$native_size   = $classic && empty( $args['sow_block'] ) && ! $external && is_array( $data['size'] );
		// The released Image control used a named size or custom_size.
		// In Gutenberg, imported arrays selected WordPress's thumbnail.
		// Direct widgets used the supplied dimensions.
		// Keep the original value available to extensions and the editor.
		if ( $classic && ! empty( $args['sow_block'] ) && ! $external && is_array( $data['size'] ) ) {
			$size = 'thumbnail';
		}
		$enforce = false;
		if ( is_array( $size ) ) {
			$enforce = ! $external && $size[0] && $size[1] && Values::yes( $data[ $prefix . '_enforce' ] ?? false );
			if ( $enforce ) {
				$style['width']  = $size[0] . 'px';
				$style['height'] = $classic ? 'var(--sow-fixed-height,' . $size[1] . 'px)' : $size[1] . 'px';
			}
			if ( ! $external && ! $native_size && ( ! $enforce || $classic ) ) {
				// Keep the natural ratio available when enforcement ends at the
				// mobile breakpoint. The desktop CSS controls the fixed box.
				$size = ImageSize::proportional( $data['image'], $size );
			}
		}
		foreach ( array( 'width', 'height', 'max-width' ) as $property ) {
			if ( isset( $data['_sow_dimensions'][ $property ] ) ) {
				$style[ $property ] = Css::length( $data['_sow_dimensions'][ $property ] );
			}
		}
		$shape = $data['image_shape'];
		$mask  = $shape['enable'] && \SiteOrigin_Widget_Image_Shapes::single()->prepare( $shape['shape'] );
		if ( $mask ) {
			$style['--sow-mask-size']     = Css::length( $shape['size'] );
			$style['--sow-mask-position'] = Css::align( $shape['alignment'] );
			$style['--sow-mask-repeat']   = Css::keyword( $shape['repeat'], array( 'repeat', 'repeat-x', 'repeat-y', 'no-repeat', 'space' ) );
		}
		$classes = $data['_sow_image_classes'] ?? array( 'so-widget-image' );
		if ( $classic && ! $data['bound'] ) {
			$classes[] = 'sow-unbound';
		}
		$classes        = implode( ' ', array_map( 'sanitize_html_class', array_filter( $classes, 'is_string' ) ) );
		$attrs          = ( $data['_sow_image_attributes'] ?? array() ) + array(
			'class' => $classes,
			'alt'   => $data['alt'],
			'title' => $data['title'],
		);
		$attrs['style'] = trim( Css::style( $style ) . ';' . Values::text( $attrs['style'] ?? '' ), ';' );
		$picture        = Html::image( $data['image'], $data['image_fallback'] ?? '', $size, $attrs, $native_size );
		$link           = $data['_sow_image_link'] ?? array( 'rel' => $data['rel'] );
		$image          = Html::link( $data['url'], $picture, $data['new_window'], $link );
		$alignment      = Css::align( $data['align'] );
		$layout         = array( 'text-align' => $alignment );
		$container      = 'sow-image-container';
		if ( $classic ) {
			$container .= $data['bound'] ? ' sow-image-classic sow-image-bound' : ' sow-image-classic';
			if ( $enforce ) {
				$container .= ' sow-image-fixed' . Responsive::classes( 'image', $data );
			}
			$positions                 = array(
				'left'   => 'flex-start',
				'right'  => 'flex-end',
				'center' => 'center',
				'start'  => 'start',
				'end'    => 'end',
			);
			$layout['justify-content'] = $positions[ $alignment ] ?? '';
			if ( $data['full_width'] ) {
				$container .= ' sow-image-full';
			}
		}
		$image = Html::wrap(
			$container,
			$image,
			$layout,
			array(
				'data-shape' => $mask ? sanitize_key( $shape['shape'] ) : '',
			)
		);
		$title = esc_html( $data['title'] );
		if ( $title !== '' && in_array( $data['title_position'], array( 'above', 'below' ), true ) ) {
			$destination = $data['link_title'] ? Values::text( $data['url'] ) : '';
			$caption     = Html::title( $title, $args, $destination, (bool) $data['new_window'] );
			if ( $data['title_align'] !== 'default' ) {
				$caption = Html::wrap( 'sow-image-title', $caption, array( 'text-align' => Css::align( $data['title_align'] ) ) );
			}
			return $data['title_position'] === 'above' ? $caption . $image : $image . $caption;
		}
		return $image;
	}

	private static function caption( string $title, array $style, string $position, string $picture ): string {
		if ( $title === '' ) {
			return $picture;
		}
		$text = Html::wrap( 'image-title', esc_html( $title ), $style );
		return $position === 'above' ? $text . $picture : $picture . $text;
	}

	public static function grid( array $data ): string {
		$view      = $data['display'];
		$align     = array( 'flex-start', 'center', 'flex-end', 'start', 'end' );
		$styles    = array(
			'align-items'      => Css::keyword( $view['alignment_vertical'], array_merge( $align, array( 'baseline' ) ), 'end' ),
			'justify-content'  => Css::keyword( $view['alignment_horizontal'], $align, 'center' ),
			'--sow-padding'    => Css::length( $view['padding'], 4 ),
			'--sow-max-width'  => Css::length( $view['max_width'] ),
			'--sow-max-height' => Css::length( $view['max_height'] ),
		);
		$caption   = Css::font( $view['title_font'] ) + array(
			'font-size'  => Css::length( $view['title_font_size'] ),
			'text-align' => Css::align( $view['title_alignment'] ),
			'color'      => Css::color( $view['title_color'] ),
			'padding'    => Css::length( $view['title_padding'], 4 ),
		);
		$contents  = '';
		$requested = ImageSize::requested( $view, 'attachment_size' );
		foreach ( $data['images'] as $item ) {
			$size      = is_array( $requested ) ? ImageSize::proportional( $item['image'], $requested, true ) : $requested;
			$picture   = Html::image(
				$item['image'],
				$item['image_fallback'] ?? '',
				$size,
				self::loading(
					array(
						'class' => 'sow-image-grid-image_html',
						'alt'   => $item['alt'],
						'title' => $item['title'],
					),
					'image_grid',
					$data,
					Context::active() ?: Catalog::widget( 'image-grid' ),
					$item['image']
				)
			);
			$picture   = Html::link( $item['url'], $picture, $item['new_window'] );
			$contents .= Html::wrap(
				'sow-image-grid-image',
				self::caption(
					$view['title_display'] ? $item['title'] : '',
					$caption,
					$view['title_position'],
					$picture
				)
			);
		}
		$classes = 'sow-image-grid-wrapper';
		if ( Context::legacy() ) {
			$classes .= ' sow-image-grid-classic';
			if ( ! is_array( $requested ) && $styles['--sow-max-height'] !== '' ) {
				$classes .= ' sow-image-grid-fit';
			}
		}
		return Html::wrap( $classes, $contents, $styles );
	}

	public static function masonry( array $data, array $args ): string {
		$layout  = $data['layout'];
		$title   = $data['title'];
		$caption = Css::type( $title ) + array(
			'padding'    => Css::length( $title['padding'], 4 ),
			'text-align' => Css::align( $title['alignment'] ),
		);
		$gutter  = '';
		$style   = array( 'direction' => $layout['origin_left'] === 'false' ? 'rtl' : '' );
		foreach ( array(
			'desktop' => '',
			'tablet'  => 'tablet-',
			'mobile'  => 'mobile-',
		) as $key => $prefix ) {
			$size                                 = $layout[ $key ];
			$style[ '--sow-' . $prefix . 'cols' ] = (int) Values::number( $size['columns'], 1, 24, 1 );
			if ( $size['gutter'] !== '' ) {
				$gutter = Css::length( $size['gutter'] );
			}
			$style[ '--sow-' . $prefix . 'gap' ] = $gutter;
			$style[ '--sow-' . $prefix . 'row' ] = Css::length( $size['row_height'] );
		}
		$contents = '';
		foreach ( $data['items'] as $item ) {
			$src       = Html::image(
				$item['image'],
				$item['image_fallback'] ?? '',
				'full',
				self::loading(
					array(
						'class' => 'sow-masonry-grid-image',
						'title' => $item['title'],
						'alt'   => $item['title'],
					),
					'masonry_grid',
					$data,
					Context::active() ?: Catalog::widget( 'simple-masonry' ),
					$item['image']
				)
			);
			$image     = Html::link( $item['url'], $src, $item['new_window'] );
			$contents .= Html::wrap(
				'sow-masonry-grid-item',
				self::caption(
					$title['display'] ? $item['title'] : '',
					$caption,
					$title['position'],
					$image
				),
				array(
					'--span-x' => (int) Values::number( $item['column_span'], 1, 24, 1 ),
					'--span-y' => (int) Values::number( $item['row_span'], 1, 24, 1 ),
				)
			);
		}
		return Html::title( $data['widget_title'], $args ) . Html::wrap(
			'sow-masonry-grid',
			$contents,
			$style,
			array(
				'data-tablet' => (int) Values::number( $layout['tablet']['break_point'], 1, 4096, 768 ),
				'data-mobile' => (int) Values::number( $layout['mobile']['break_point'], 1, 4096, 480 ),
			)
		);
	}

	public static function videoArgs( array $data, bool $portable = false ): array {
		$video    = (array) ( $data['video'] ?? array() );
		$play     = (array) ( $data['playback'] ?? array() );
		$external = ( $data['host_type'] ?? '' ) === 'external';
		$embed    = $external && Values::yes( $play['oembed'] ?? true );
		$sources  = array();
		$url      = '';
		$provider = '';
		if ( $external ) {
			$url      = self::source( $video['external_video'] ?? '' );
			$host     = preg_replace( '/^(?:www|player|m)\./', '', strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
			$provider = explode( '.', $host )[0];
			if ( ! $embed && $url ) {
				$sources[] = array(
					'src'  => $url,
					'type' => 'mp4',
				);
			}
		} else {
			foreach ( (array) ( $video['self_sources'] ?? array() ) as $item ) {
				$file = self::source( $item['self_video'] ?? '', $item['self_video_fallback'] ?? '' );
				if ( ! $file ) {
					continue;
				}
				$type      = wp_check_filetype( (string) wp_parse_url( $file, PHP_URL_PATH ) );
				$sources[] = array(
					'src'        => $file,
					'video_type' => $type['type'],
				);
			}
		}
		return array(
			'player_id'               => wp_unique_id( 'sow-player-' ),
			'host_type'               => $external ? 'external' : 'self',
			'src'                     => $url,
			'sources'                 => $sources,
			'video_type'              => $external ? 'video/' . $provider : '',
			'is_skinnable_video_host' => ! $external || ! $embed && in_array( $provider, array( 'youtube', 'youtu', 'vimeo' ), true ),
			'poster'                  => self::source( $video['self_poster'] ?? '', $video['self_poster_fallback'] ?? '' ),
			'autoplay'                => Values::yes( $play['autoplay'] ?? false ),
			'loop'                    => Values::yes( $play['loop'] ?? false ),
			'skin_class'              => 'default',
			'fitvids'                 => Values::yes( $play['fitvids'] ?? true ),
			'hide_controls'           => ( ! $external || $embed ) && Values::yes( $play['hide_controls'] ?? false ),
			'show_cover_on_end'       => ! $portable && (bool) apply_filters( 'sow_video_show_cover_on_end', false, $data ),
		);
	}

	/** Local player attributes are a theme integration point. */
	private static function player( array $data, array $play ): array {
		$defaults = array(
			'id'      => $play['player_id'],
			'class'   => 'sow-video-widget',
			'preload' => 'auto',
			'style'   => 'width:100%;height:100%;',
		);
		if ( ! $play['hide_controls'] ) {
			$defaults['controls'] = '';
		}
		if ( $play['autoplay'] ) {
			$defaults['autoplay']    = '';
			$defaults['playsinline'] = '';
			$defaults['muted']       = true;
		}
		if ( $play['loop'] ) {
			$defaults['loop'] = 'true';
		}
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Public 1.x theme filter includes the sow-video widget slug.
		$attrs = apply_filters( 'siteorigin_widgets_sow-video_local_video_args', $defaults, $data );
		if ( ! is_array( $attrs ) ) {
			$attrs = $defaults;
		}
		$player = array(
			'id'      => sanitize_html_class( Values::text( $attrs['id'] ?? '' ) ),
			'class'   => preg_split( '/\s+/', Values::text( $attrs['class'] ?? '' ) ),
			'style'   => safecss_filter_attr( Values::text( $attrs['style'] ?? '' ) ),
			'preload' => Values::choices( $attrs['preload'] ?? '', array( 'auto', 'none', 'metadata' ), 'metadata' ),
		);
		foreach ( array( 'controls', 'autoplay', 'playsinline', 'muted', 'loop' ) as $flag ) {
			$player[ $flag ] = isset( $attrs[ $flag ] ) && ( $attrs[ $flag ] === '' || Values::yes( $attrs[ $flag ] ) );
		}
		foreach ( array( 'width', 'height' ) as $axis ) {
			if ( ! empty( $attrs[ $axis ] ) && is_numeric( $attrs[ $axis ] ) ) {
				$player[ $axis ] = absint( $attrs[ $axis ] );
			}
		}
		return $player;
	}

	public static function video( array $data, array $args, bool $portable ): string {
		$play  = $data['_sow_video'] ?? self::videoArgs( $data, $portable );
		$play += array(
			'player_id'     => '',
			'hide_controls' => false,
			'autoplay'      => false,
			'loop'          => false,
		);
		foreach ( array( 'autoplay', 'loop', 'hide_controls' ) as $flag ) {
			$play[ $flag ] = Values::yes( $play[ $flag ] );
		}
		$play['player_id'] = sanitize_html_class( Values::text( $play['player_id'] ) );
		$title             = Html::title( $data['title'], $args );
		$external          = ( $play['host_type'] ?? '' ) === 'external';
		$sources           = (array) ( $play['sources'] ?? array() );
		$format            = '';
		if ( $external ) {
			$src     = self::source( $play['src'] ?? '' );
			$sources = array();
			if ( preg_match( '/\.(mp4|webm|ogg|ogv|m4v|mov)(?:[?#]|$)/i', $src ) ) {
				$sources[]             = array( 'src' => $src );
				$play['hide_controls'] = false;
			} elseif ( $src ) {
				if ( ! $portable && ! Context::isPreview() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
					$provider = new \SiteOrigin_Video();
					$format   = $data['playback']['oembed'] && $provider->can_oembed( $src )
						? $provider->get_video_oembed( $src, $play['autoplay'], false, $play['loop'], Context::inSlider() )
						: $provider->direct( $src, $play['autoplay'], $play['loop'], Context::inSlider() );
				}
				if ( $format && Context::inSlider() ) {
					$processor = new \WP_HTML_Tag_Processor( $format );
					if ( $processor->next_tag( 'iframe' ) ) {
						$processor->set_attribute( 'data-autoplay', $play['autoplay'] ? '1' : '0' );
						$format = $processor->get_updated_html();
					}
				}
				if ( ! $format ) {
					$format = Html::link( $src, esc_html__( 'Watch video', 'so-widgets-bundle' ) );
				}
			}
		}
		$inside = '';
		$first  = '';
		foreach ( $sources as $source ) {
			$url = self::source( $source['src'] ?? '' );
			if ( ! $url ) {
				continue;
			}
			$first = $first ?: $url;
			if ( $portable ) {
				break;
			}
			$type    = Values::text( $source['video_type'] ?? '' );
			$inside .= '<source' . Html::attrs(
				array(
					'src'  => $url,
					'type' => preg_match( '~^video/[a-z0-9.+-]+$~iD', $type ) ? $type : '',
				)
			) . '>';
		}
		if ( $first ) {
			$inside .= Html::link( $first, esc_html__( 'Download video', 'so-widgets-bundle' ) );
			$attrs   = ! $portable && ! $external ? self::player( $data, $play ) : array();
			$attrs  += array(
				'class'           => 'sow-video-widget',
				'id'              => $portable ? '' : $play['player_id'],
				'data-show-cover' => ! $portable && ! empty( $play['show_cover_on_end'] ) ? '1' : '',
				'poster'          => self::source( $play['poster'] ?? '' ),
				'controls'        => ! $play['hide_controls'] || $portable,
				'autoplay'        => $play['autoplay'] && ! $portable,
				'muted'           => $play['autoplay'] && ! $portable,
				'loop'            => $play['loop'],
				'playsinline'     => true,
				'preload'         => 'metadata',
			);
			if ( $portable ) {
				// Core strips <source> in post HTML. Keep one playable URL.
				$attrs['src'] = $first;
			}
			if ( ! $attrs['controls'] ) {
				$attrs['data-toggle-playback'] = __( 'Play or pause video', 'so-widgets-bundle' );
				// Keep native controls until the keyboard and click handlers load.
				$attrs['controls'] = true;
			}
			$format = Html::tag( 'video', $attrs, $inside );
		}
		$class = 'sow-video-wrapper sow-video-' . sanitize_html_class( Values::text( $play['skin_class'] ?? 'default' ) );
		return $title . Html::wrap( $class, $format, array(), array( 'data-fitvids' => ! empty( $play['fitvids'] ) ? '1' : '0' ) );
	}

	public static function lottie( array $data, bool $portable ): string {
		$source = self::source( $data['file'], $data['file_fallback'] ?? '' );
		if ( ! $source ) {
			return '';
		}
		$link = Html::link( $data['url'] ?: $source, esc_html__( 'View animation', 'so-widgets-bundle' ), $data['new_window'] );
		if ( $portable ) {
			return $link;
		}
		wp_enqueue_script( 'sowb-lottie' );
		$player = Html::wrap( 'sow-motion-art', $link );
		if ( $data['controls'] || ! $data['autoplay'] ) {
			$player .= Html::tag(
				'button',
				array(
					'type'         => 'button',
					'class'        => 'sow-motion-toggle',
					'aria-pressed' => 'false',
				),
				esc_html__( 'Play animation', 'so-widgets-bundle' )
			);
		}
		return Html::wrap(
			'sow-lottie-player',
			$player,
			array(),
			array(
				'data-src'        => $source,
				'data-loop'       => $data['loop'] ? '1' : '0',
				'data-autoplay'   => $data['autoplay'] ? '1' : '0',
				'data-link'       => Html::url( $data['url'] ),
				'data-new-window' => $data['new_window'] ? '1' : '0',
			)
		);
	}
}
