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
				// instance with no flag displayed its original text verbatim.
				return $data + array( 'autop' => false );
			case 'blog':
				if ( 'grid' === ( $data['template'] ?? '' ) && ! isset( $data['settings']['content'] ) ) {
					$data['settings'] = Values::data( $data['settings'] ?? array() ) + array(
						'columns'        => 1,
						'featured_image' => false,
						'date'           => false,
						'author'         => false,
						'categories'     => false,
						'comment_count'  => false,
						'content'        => 'excerpt',
					);
					foreach ( array(
						'post'    => 'background border',
						'title'   => 'font_size color color_hover',
						'meta'    => 'font_size color color_hover',
						'content' => 'font_size color link_color link_color_hover',
					) as $area => $fields ) {
						$data['design'][ $area ] = Values::data( $data['design'][ $area ] ?? array() ) + array_fill_keys( explode( ' ', $fields ), '' );
					}
				}
				// Older, sparse standard navigation inherited theme typography and
				// link colors. Width and height were set only after the first edit.
				if ( ( $data['settings']['pagination'] ?? 'standard' ) === 'standard' ) {
					$options                      = Values::data( $data['design']['pagination'] ?? array() );
					$data['design']['pagination'] = $options + array_fill_keys(
						array( 'width', 'height', 'font_size', 'top_margin', 'link_margin', 'border_color', 'border_color_hover', 'link_color', 'link_color_hover', 'dots_color' ),
						''
					);
				}
				break;
			case 'image-grid':
				$display = Values::data( $data['display'] ?? array() );
				if ( empty( $display['title_position'] ) ) {
					$display['title_display'] = false;
				}
				if ( ( $display['attachment_size'] ?? '' ) === 'custom_size' ) {
					// 1.x selected the source by width and height, then fitted the
					// grid to the two axes in the opposite order.
					$display['max_width']  = $display['attachment_size_height'] ?? '';
					$display['max_height'] = $display['attachment_size_width'] ?? '';
				}
				$data['display'] = $display + array(
					'alignment_vertical' => 'baseline',
					'title_font_size'    => '',
					'title_padding'      => '',
				);
				break;
			case 'headline':
				foreach ( array( 'headline', 'sub_headline' ) as $part ) {
					$item = Values::data( $data[ $part ] ?? array() );
					if ( $part === 'headline' && empty( $item['tag'] ) ) {
						// Untagged headlines inherited the theme's H2 style.
						$item += array( 'align' => 'inherit' );
					} elseif ( ( $item['line_height'] ?? '' ) === '' ) {
						$item['line_height'] = '1.4em';
					}
					$data[ $part ] = $item;
				}
				$divider = Values::data( $data['divider'] ?? array() );
				if ( ( $divider['style'] ?? 'solid' ) === '' ) {
					$divider['style']     = 'solid';
					$divider['thickness'] = 0;
				}
				$data['divider'] = $divider + array( 'thickness' => 0 );
				break;
			case 'button':
				return self::button( $data );
			case 'cta':
				$data['design']['colors'] = Values::data( $data['design']['colors'] ?? array() ) + array(
					'background_color' => '',
					'border_color'     => '',
				);
				// The original color group migration carried over the fill and
				// heading colors. A border required a saved nested selection.
				if ( isset( $source['design']['border_color'] ) && ! isset( $source['design']['colors']['border_color'] ) && $source['design']['border_color'] === $data['design']['colors']['border_color'] ) {
					$data['design']['colors']['border_color'] = '';
				}
				if ( isset( $data['button'] ) ) {
					$data['button'] = self::button( Legacy::upgrade( 'button', Values::data( $data['button'] ) ) );
				}
				break;
			case 'button-grid':
				foreach ( $data['buttons'] ?? array() as $key => $item ) {
					if ( isset( $item['widget'] ) ) {
						$button                            = Legacy::upgrade( 'button', Values::data( $item['widget'] ) );
						$data['buttons'][ $key ]['widget'] = self::button( $button, true );
					}
				}
				break;
		}
		return $data;
	}

	private static function button( array $data, bool $grid = false ): array {
		$design = Values::data( $data['design'] ?? array() );
		if ( empty( $design['theme'] ) ) {
			$design['theme'] = 'atom';
		}
		if ( ! $grid ) {
			$design['align']        = Css::align( $design['align'] ?? '', 'inherit' );
			$design['mobile_align'] = Css::align( $design['mobile_align'] ?? '', $design['align'] );
		}
		if ( is_numeric( $design['rounding'] ?? '' ) ) {
			$design['rounding'] .= 'em';
		}
		$data['design'] = $design + array( 'hover' => false );
		return $data;
	}
}
