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
		if ( ! apply_filters( 'siteorigin_widgets_image_lazy_load', 'lazy', $data, $widget ) ) {
			$attrs['loading'] = false;
		}
		$link = array( 'rel' => $data['rel'] );
		$vars = array(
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
		$style      = array(
			'width'     => $data['full_width'] ? '100%' : '',
			'max-width' => $data['bound'] ? '100%' : '',
		);
		$size       = $data['size'] ?: 'full';
		$prefix     = ! is_numeric( $data['image'] ) && ( $data['size_external'] === 'custom_size' || is_array( $data['size_external'] ) ) ? 'size_external' : 'size';
		$dimensions = array();
		if ( is_array( $data[ $prefix ] ) ) {
			$size = Values::imageSize( $data[ $prefix ] );
		} elseif ( $data[ $prefix ] === 'custom_size' ) {
			foreach ( array( 'width', 'height' ) as $axis ) {
				$dimension = Values::number( $data[ $prefix . '_' . $axis ] ?? 0, 0, 65535, 0 );
				if ( $dimension > 0 ) {
					$dimensions[ $axis ] = (int) $dimension;
				}
			}
			$size = count( $dimensions ) === 2 ? array_values( $dimensions ) : 'full';
			if ( count( $dimensions ) === 2 && Values::yes( $data[ $prefix . '_enforce' ] ?? false ) ) {
				$style['width']  = $dimensions['width'] . 'px';
				$style['height'] = $dimensions['height'] . 'px';
			}
		}
		$shape = $data['image_shape'];
		$mask  = $shape['enable'] && \SiteOrigin_Widget_Image_Shapes::single()->prepare( $shape['shape'] );
		if ( $mask ) {
			$style['--sow-mask-size']     = Css::length( $shape['size'] );
			$style['--sow-mask-position'] = Css::align( $shape['alignment'] );
			$style['--sow-mask-repeat']   = Css::keyword( $shape['repeat'], array( 'repeat', 'repeat-x', 'repeat-y', 'no-repeat', 'space' ) );
		}
		$classes        = $data['_sow_image_classes'] ?? array( 'so-widget-image' );
		$classes        = implode( ' ', array_map( 'sanitize_html_class', array_filter( $classes, 'is_string' ) ) );
		$attrs          = ( $data['_sow_image_attributes'] ?? array() ) + array(
			'class' => $classes,
			'alt'   => $data['alt'],
			'title' => $data['title'],
		);
		$attrs['style'] = trim( Css::style( $style ) . ';' . Values::text( $attrs['style'] ?? '' ), ';' );
		$picture        = Html::image( $data['image'], $data['image_fallback'] ?? '', $size, $dimensions + $attrs );
		$link           = $data['_sow_image_link'] ?? array( 'rel' => $data['rel'] );
		$image          = Html::link( $data['url'], $picture, $data['new_window'], $link );
		$image          = Html::wrap(
			'sow-image-container',
			$image,
			array( 'text-align' => Css::align( $data['align'] ) ),
			array(
				'data-shape' => $mask ? sanitize_key( $shape['shape'] ) : '',
			)
		);
		$title          = esc_html( $data['title'] );
		if ( $data['link_title'] && $title !== '' ) {
			$title = Html::link( $data['url'], $title, $data['new_window'] );
		}
		if ( $title !== '' && in_array( $data['title_position'], array( 'above', 'below' ), true ) ) {
			$caption = Html::title( $title, $args );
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
		$view     = $data['display'];
		$align    = array( 'flex-start', 'center', 'flex-end', 'start', 'end' );
		$styles   = array(
			'align-items'      => Css::keyword( $view['alignment_vertical'], $align, 'end' ),
			'justify-content'  => Css::keyword( $view['alignment_horizontal'], $align, 'center' ),
			'--sow-padding'    => Css::length( $view['padding'], 4 ),
			'--sow-max-width'  => Css::length( $view['max_width'] ),
			'--sow-max-height' => Css::length( $view['max_height'] ),
		);
		$caption  = Css::font( $view['title_font'] ) + array(
			'font-size'  => Css::length( $view['title_font_size'] ),
			'text-align' => Css::align( $view['title_alignment'] ),
			'color'      => Css::color( $view['title_color'] ),
			'padding'    => Css::length( $view['title_padding'], 4 ),
		);
		$contents = '';
		foreach ( $data['images'] as $item ) {
			$picture   = Html::image(
				$item['image'],
				$item['image_fallback'] ?? '',
				$view['attachment_size'],
				array(
					'class' => 'sow-image-grid-image_html',
					'alt'   => $item['alt'],
					'title' => $item['title'],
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
		return Html::wrap( 'sow-image-grid-wrapper', $contents, $styles );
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
				array(
					'class' => 'sow-masonry-grid-image',
					'title' => $item['title'],
					'alt'   => $item['title'],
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

	/** Local player attributes are a theme integration point. */
	private static function player( array $data, array $play ): array {
		$defaults = array(
			'id'      => wp_unique_id( 'sow-player-' ),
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
		$video   = $data['video'];
		$play    = $data['playback'];
		$title   = Html::title( $data['title'], $args );
		$sources = array();
		$format  = '';
		if ( $data['host_type'] === 'external' ) {
			$url = self::source( $video['external_video'] );
			if ( $url ) {
				if ( $play['oembed'] && ! $portable && ! defined( 'REST_REQUEST' ) ) {
					$format = wp_oembed_get( $url, array( 'discover' => false ) ) ?: '';
				}
				if ( preg_match( '/\.(mp4|webm|ogg|ogv|m4v|mov)(\?|$)/i', $url ) ) {
					$sources[] = $url;
				} elseif ( ! $format ) {
					$format = Html::link( $url, esc_html__( 'Watch video', 'so-widgets-bundle' ) );
				}
			}
		} else {
			foreach ( $video['self_sources'] as $item ) {
				$src = self::source( $item['self_video'], $item['self_video_fallback'] ?? '' );
				if ( $src ) {
					$sources[] = $src;
				}
			}
		}
		if ( $sources ) {
			$inside = '';
			foreach ( $sources as $url ) {
				$inside .= '<source' . Html::attrs( array( 'src' => $url ) ) . '>';
			}
			$inside  .= Html::link( $sources[0], esc_html__( 'Download video', 'so-widgets-bundle' ) );
			$filtered = ! $portable && $data['host_type'] === 'self' ? self::player( $data, $play ) : array();
			$format   = Html::tag(
				'video',
				$filtered + array(
					'class'           => 'sow-video-widget',
					'data-show-cover' => ! $portable && apply_filters( 'sow_video_show_cover_on_end', false, $data ) ? '1' : '',
					'poster'          => self::source( $video['self_poster'], $video['self_poster_fallback'] ?? '' ),
					'controls'        => ! $play['hide_controls'] || $portable,
					'autoplay'        => $play['autoplay'] && ! $portable,
					'muted'           => $play['autoplay'] && ! $portable,
					'loop'            => $play['loop'],
					'playsinline'     => true,
					'preload'         => 'metadata',
				),
				$inside
			);
		}
		return $title . Html::wrap( 'sow-video-wrapper', $format );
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
