<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Form defaults describe a newly inserted widget. The released frontend also
 * accepted sparse instances whose omitted style options had older defaults.
 * Apply those to a render-only copy before the common schema is expanded.
 */
final class Classic {
	public static function design( string $slug, array $data, array $source = array(), bool $block = false ): array {
		switch ( $slug ) {
			case 'video':
				// Videos saved before the FitVids control kept their original
				// aspect ratio. New forms save their explicit responsive default.
				$playback = Values::data( $data['playback'] ?? null );
				if ( ! isset( $playback['fitvids'] ) ) {
					$playback['fitvids'] = false;
				}
				$data['playback'] = $playback;
				return $data;
			case 'testimonial':
				return $block ? Testimonials::block( $data ) : $data;
			case 'contact':
				return $block ? ContactStyle::classic( $data ) : $data;
			case 'post-carousel':
			case 'anything-carousel':
				return CarouselStyle::classic( $slug, $data, $block );
			case 'hero':
				if ( $block ) {
					foreach ( Values::data( $data['frames'] ?? array() ) as $index => $frame ) {
						if ( ! is_array( $frame ) ) {
							continue;
						}
						foreach ( Values::data( $frame['buttons'] ?? array() ) as $key => $item ) {
							if ( isset( $item['button'] ) ) {
								$data['frames'][ $index ]['buttons'][ $key ]['button'] = self::button( Values::data( $item['button'] ), true, true );
							}
						}
					}
				}
				return SlideStyle::classic( $slug, $data, $block, $source );
			case 'layout-slider':
			case 'slider':
				return SlideStyle::classic( $slug, $data, $block );
			case 'accordion':
			case 'tabs':
				$design = Values::data( $data['design'] ?? array() );
				if ( 'accordion' === $slug ) {
					$design['heading'] = Values::data( $design['heading'] ?? array() ) + array(
						'icon_open'  => 'ionicons-plus',
						'icon_close' => 'ionicons-minus',
					);
				}
				if ( ! $block ) {
					$data['design'] = $design;
					break;
				}
				// Old blocks stored before the first form save inherited theme
				// colors. Filling in the current picker defaults repaints them.
				$areas = array( 'panels' => 'background_color border_color' );
				if ( 'accordion' === $slug ) {
					$areas['heading'] = 'background_color background_hover_color title_color title_hover_color border_color border_hover_color';
					$design['panels'] = Values::data( $design['panels'] ?? array() );
					if ( '' === ( $design['panels']['margin_bottom'] ?? '' ) ) {
						$design['panels']['margin_bottom'] = '10px';
					}
					// The initial disclosure state used to be opt-out. An
					// explicitly saved "closed" still takes precedence.
					foreach ( Values::data( $data['panels'] ?? array() ) as $index => $panel ) {
						if ( is_array( $panel ) && ! isset( $panel['initial_state'] ) ) {
							$data['panels'][ $index ]['initial_state'] = 'open';
						}
					}
				} else {
					$areas['tabs_container'] = 'background_color border_color';
					$areas['tabs']           = 'background_color background_hover_color title_color title_hover_color border_color border_hover_color';
				}
				foreach ( $areas as $area => $fields ) {
					$design[ $area ] = Values::data( $design[ $area ] ?? array() ) + array_fill_keys( explode( ' ', $fields ), '' );
				}
				$data['design'] = $design;
				break;
			case 'editor':
				// A new Editor uses the configured insertion default. An older
				// native block with no flag displayed its original text verbatim.
				return $block ? $data + array( 'autop' => false ) : $data;
			case 'recent-posts':
				if ( $block ) {
					$settings                = Values::data( $data['recent_settings'] ?? array() );
					$data['recent_settings'] = $settings + array(
						'post_title'     => false,
						'date'           => false,
						'featured_image' => false,
					);
					$design                  = Values::data( $data['recent_design'] ?? array() );
					foreach ( array(
						'post'           => 'bottom_margin',
						'featured_image' => 'gutter max_width padding border_style border_color border_thickness',
						'title'          => 'font_size color color_hover',
						'date'           => 'font_size color',
						'excerpt'        => 'font_size color',
						'read_more'      => 'font_size color color_hover top_margin',
						'list_style'     => 'icon color',
					) as $area => $fields ) {
						$design[ $area ] = Values::data( $design[ $area ] ?? array() ) + array_fill_keys( explode( ' ', $fields ), '' );
					}
					$data['recent_design'] = $design;
				}
				break;
			case 'social-media-buttons':
				if ( $block ) {
					$design = Values::data( $data['design'] ?? array() );
					// Old native blocks selected numeric presets. A missing padding
					// field left a row of inline theme links with no button styles.
					$data['_sow_social_plain'] = '' === Values::text( $design['padding'] ?? '' );
					$fields                    = Catalog::schema( 'social-media-buttons' )['design']['fields'];
					foreach ( array( 'icon_size', 'padding', 'margin', 'rounding' ) as $field ) {
						if ( isset( $design[ $field ] ) && ! isset( $fields[ $field ]['options'][ Values::text( $design[ $field ] ) ] ) ) {
							$design[ $field ] = $fields[ $field ]['default'] ?? '1';
						}
					}
					$design        += array(
						'rounding'   => '0',
						'margin'     => '0',
						'align'      => '',
						'hover'      => false,
						'new_window' => false,
					);
					$data['design'] = $design;
				}
				break;
			case 'author-box':
				if ( $block ) {
					$data['settings'] = Values::data( $data['settings'] ?? array() ) + array_fill_keys(
						array( 'avatar', 'link_avatar', 'link_name', 'link_all_posts', 'author_bio' ),
						false
					);
					foreach ( array(
						'avatar' => 'border_radius',
						'name'   => 'font_size color color_hover margin_bottom',
						'all'    => 'size color color_hover spacing',
						'bio'    => 'font_size color link link_hover',
					) as $area => $fields ) {
						$data['design'][ $area ] = Values::data( $data['design'][ $area ] ?? array() ) + array_fill_keys( explode( ' ', $fields ), '' );
					}
				}
				break;
			case 'blog':
				$data = $block ? BlogStyle::block( $data ) : BlogStyle::direct( $data );
				break;
			case 'features':
				if ( $block ) {
					$data += array(
						'container_shape' => '',
						'icon_size'       => '',
						'responsive'      => false,
					);
					foreach ( Values::data( $data['features'] ?? array() ) as $index => $feature ) {
						if ( is_array( $feature ) ) {
							// Unset positions in native blocks preceded the top icon
							// default. Such rows had a right-aligned, unframed icon.
							$data['features'][ $index ] += array(
								'container_position' => '',
								'icon_color'         => '',
							);
						}
					}
				}
				break;
			case 'simple-masonry':
				if ( $block ) {
					// Unedited native blocks used three columns. A missing
					// breakpoint left the corresponding layout disabled.
					$layout            = Values::data( $data['layout'] ?? array() );
					$layout['desktop'] = Values::data( $layout['desktop'] ?? array() ) + array( 'columns' => 3 );
					foreach ( array( 'tablet', 'mobile' ) as $device ) {
						$layout[ $device ] = Values::data( $layout[ $device ] ?? array() ) + array( 'break_point' => 0 );
					}
					$data['layout'] = $layout;
					$title          = Values::data( $data['title'] ?? array() );
					if ( empty( $title['position'] ) ) {
						$title['display'] = false;
					}
					$data['title'] = $title + array(
						'font_size' => '',
						'padding'   => '',
					);
				}
				break;
			case 'image':
				if ( $block ) {
					// A native block with no saved checkbox displayed the same
					// way as an unchecked one. Direct calls used the form default.
					$data += array( 'bound' => false );
				}
				break;
			case 'image-grid':
				$display = Values::data( $data['display'] ?? array() );
				if ( $block && empty( $display['title_position'] ) ) {
					$display['title_display'] = false;
				}
				$data['display'] = $display;
				if ( $block ) {
					$data['display'] += array(
						'alignment_vertical' => 'baseline',
						'title_font_size'    => '',
						'title_padding'      => '',
					);
				}
				break;
			case 'headline':
				foreach ( array( 'headline', 'sub_headline' ) as $part ) {
					$item = Values::data( $data[ $part ] ?? array() );
					if ( $block && $part === 'headline' && empty( $item['tag'] ) ) {
						// Untagged headlines inherited the theme's H2 style.
						if ( empty( $item['align'] ) ) {
							$item['align'] = 'inherit';
						}
					} elseif ( Values::text( $item['line_height'] ?? '' ) === '' ) {
						// Corp exports false for an unset measurement. The original
						// style (8a441ad2) supplied its own line height in this case.
						$item['line_height'] = '1.4em';
					} elseif ( ! $block && is_numeric( $item['line_height'] ) && (float) $item['line_height'] <= 5 ) {
						// Direct widget measurements without a stored unit were em.
						$item['line_height'] .= 'em';
					}
					if ( ! $block && strpos( trim( Values::text( $item['margin'] ?? '' ) ), ' ' ) !== false ) {
						// This control accepted only a single vertical spacing value.
						$item['margin'] = '';
					}
					$data[ $part ] = $item;
				}
				$divider = Values::data( $data['divider'] ?? array() );
				if ( ( $divider['style'] ?? 'solid' ) === '' ) {
					$divider['style']     = 'solid';
					$divider['thickness'] = $block ? 0 : ( $divider['thickness'] ?? 1 );
				}
				$data['divider'] = $block ? $divider + array( 'thickness' => 0 ) : $divider;
				break;
			case 'button':
				return self::button( $data, $block );
			case 'cta':
				// A fully materialized 1.x form saved the picker pair h4/h5.
				// Its template actually displayed both lines as h4.
				if ( 'h4' === ( $data['design']['fonts']['title_tag'] ?? '' ) && 'h5' === ( $data['design']['fonts']['sub_title_tag'] ?? '' ) ) {
					$data['design']['fonts']['sub_title_tag'] = 'h4';
				}
				$data['design']['colors'] = Values::data( $data['design']['colors'] ?? array() );
				if ( $block ) {
					$data['design']['colors'] += array(
						'background_color' => '',
						'border_color'     => '',
					);
				}
				// The original color group migration carried over the fill and
				// heading colors. A border required a saved nested selection.
				if ( isset( $source['design']['border_color'], $data['design']['colors']['border_color'] ) && ! isset( $source['design']['colors']['border_color'] ) && $source['design']['border_color'] === $data['design']['colors']['border_color'] ) {
					unset( $data['design']['colors']['border_color'] );
					if ( $block ) {
						$data['design']['colors']['border_color'] = '';
					}
				}
				if ( isset( $data['button'] ) ) {
					$data['button'] = self::button( Legacy::upgrade( 'button', Values::data( $data['button'] ) ), $block );
				}
				break;
			case 'button-grid':
				$layout = Values::data( $data['layout'] ?? array() );
				foreach ( array( 'desktop', 'mobile' ) as $device ) {
					$part = Values::data( $layout[ $device ] ?? array() );
					$gap  = trim( Values::text( $part['gap'] ?? '' ) );
					if ( ! $gap || ( $block && preg_match( '/^0(?:\s+0)+$/D', $gap ) ) ) {
						$part['gap'] = '20px 20px';
					} elseif ( is_numeric( $gap ) && 0.0 === (float) $gap ) {
						$part['gap'] = '0px';
					} elseif ( ! $block && preg_match( '/(?:^|\s)[1-9]\d*(?:\s|$)/D', $gap ) ) {
						// An unqualified gap in a direct call fell back to CSS normal.
						$part['gap'] = 'normal';
					}
					$layout[ $device ] = $part;
				}
				$data['layout'] = $layout;
				foreach ( $data['buttons'] ?? array() as $key => $item ) {
					if ( isset( $item['widget'] ) ) {
						$button = Legacy::upgrade( 'button', Values::data( $item['widget'] ), true );
						$button = self::button( $button, $block, true );
						// Direct forms used "default" for both inherited controls.
						// An unsaved block child had no mobile selector.
						if ( $block ) {
							$button['design'] += array(
								'align'        => '',
								'mobile_align' => '',
							);
						}
						$data['buttons'][ $key ]['widget'] = $button;
					}
				}
				break;
		}
		return $data;
	}

	private static function button( array $data, bool $block, bool $grid = false ): array {
		$design = Values::data( $data['design'] ?? array() );
		if ( $block && empty( $design['theme'] ) ) {
			$design['theme'] = 'atom';
		}
		if ( $block && ! $grid ) {
			$design['align']        = Css::align( $design['align'] ?? '', 'inherit' );
			$design['mobile_align'] = 'inherit' === $design['align'] ? 'inherit' : Css::align( $design['mobile_align'] ?? '', $design['align'] );
		}
		if ( is_numeric( $design['rounding'] ?? '' ) ) {
			$design['rounding'] .= 'em';
		}
		$data['design'] = $block ? $design + array( 'hover' => false ) : $design;
		return $data;
	}
}
