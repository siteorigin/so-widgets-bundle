<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Collections {
	public static function features( array $data, bool $portable, \SiteOrigin_Widget $widget ): string {
		$classic   = Context::legacy();
		$design    = $data['fonts'];
		$classes   = array( 'sow-features-list' );
		$classes[] = $data['responsive'] ? 'sow-features-responsive' : 'sow-features-fixed';
		if ( $classic ) {
			$classes[] = 'sow-features-classic';
			if ( Css::length( $design['title_options']['margin_bottom'] ?? '' ) !== '' ) {
				$classes[] = 'sow-features-title-spaced';
			}
			if ( Css::length( $data['icon_spacing'] ) !== '' ) {
				$classes[] = 'sow-features-spaced';
			}
		}
		if ( $data['more_text_bottom_align'] ) {
			$classes[] = 'sow-features-more-at-bottom';
		}
		$breakpoint = Responsive::size( $data['_sow_breakpoint'] ?? $widget->get_global_settings( 'responsive_breakpoint' ) );
		$classes    = array_merge( $classes, explode( ' ', Responsive::classes( 'features', array( '_sow_breakpoint' => $breakpoint ) ) ) );
		$size       = Css::length( $data['container_size'] );
		$cols       = (int) Values::number( $data['per_row'], 1, 24, 3 );
		$gap        = Css::length( $data['feature_spacing'], 2 ) ?: '25px';
		$mobile     = Css::length( $data['feature_spacing_mobile'], 2 ) ?: $gap;
		$desktopGap = explode( ' ', $gap );
		$mobileGap  = explode( ' ', $mobile );
		$style      = array(
			'--cols'          => $cols,
			'--gap-x'         => $desktopGap[1] ?? $desktopGap[0],
			'--gap-y'         => $desktopGap[0],
			'--mobile-gap-x'  => $mobileGap[1] ?? $mobileGap[0],
			'--mobile-gap-y'  => $mobileGap[0],
			'--sow-icon-box'  => $size,
			'--sow-icon-gap'  => Css::length( $data['icon_spacing'] ),
			'justify-content' => $data['center_items'] ? 'center' : '',
		);
		if ( ! empty( $data['_sow_feature_width'] ) ) {
			$classes[]                       = 'sow-features-custom-width';
			$style['--sow-feature-override'] = $data['_sow_feature_width'];
		}
		$html        = '';
		$image_style = array();
		if ( $data['icon_size_custom'] ) {
			$edge        = Css::length( $data['icon_size'] ) ?: ( $classic ? '24px' : '' );
			$image_style = array(
				'width'  => $edge,
				'height' => $edge,
			);
			if ( $classic ) {
				// The classic background used two dimensions. Relative lengths
				// resolved against the numeric icon size expressed in pixels.
				$image_style['object-fit'] = 'fill';
				if ( preg_match( '/^(\d*\.?\d+)(?:em|ex|ch|lh)$/iD', $edge, $unit ) ) {
					$image_style['font-size'] = $unit[1] . 'px';
				}
			}
		}
		$column_index = 0;
		foreach ( $data['features'] as $feature ) {
			$position = Values::choices( $feature['container_position'], array( 'top', 'bottom', 'left', 'right' ), $classic ? 'left' : 'top' );
			$url      = Html::url( $feature['more_url'] );
			$blank    = $data['new_window'];
			$icon     = Html::image(
				$feature['icon_image'],
				$feature['icon_image_fallback'] ?? '',
				$feature['icon_image_size'],
				array(
					'alt'   => $feature['icon_title'],
					'class' => 'sow-icon-image',
					'style' => Css::style( $image_style ),
				)
			);
			if ( $icon ) {
				$icon = Html::tag( 'span', array( 'class' => 'sow-feature-picture' ), $icon );
			} elseif ( $feature['icon'] ) {
				$icon = Icons::render(
					$feature['icon'],
					array(
						'color'     => Css::color( $feature['icon_color'] ),
						'font-size' => Css::length( $data['icon_size'] ),
					),
					$feature['icon_title']
				);
			}
			$label = $feature['title'] ?: ( $feature['more_text'] ?: __( 'Learn more', 'so-widgets-bundle' ) );
			if ( $icon || $classic ) {
				$attrs = array(
					'class' => 'sow-icon-container sow-container-' . sanitize_html_class( $data['container_shape'] ?: 'none' ),
					'title' => $feature['icon_title'],
					'style' => array( '--sow-icon-bg' => Css::color( $feature['container_color'] ) ),
				);
				if ( $url && $data['icon_link'] && ! $data['link_feature'] ) {
					$icon = Html::link( $url, $icon, $blank, $attrs + array( 'aria-label' => wp_strip_all_tags( $label ) ) );
				} else {
					$icon = Html::tag( 'div', $attrs, $icon );
				}
			}
			$text = '';
			if ( $feature['title'] !== '' ) {
				$heading = wp_kses_post( $feature['title'] );
				if ( $data['title_link'] || $data['link_feature'] ) {
					$heading = Html::link( $url, $heading, $blank );
				}
				$text .= Html::tag(
					Html::heading( $design['title_options']['tag'], 'h5' ),
					array(
						'class' => 'sow-features-feature-title',
						'style' => Css::type( $design['title_options'] ),
					),
					$heading
				);
			}
			if ( $feature['text'] !== '' ) {
				$text .= Html::wrap( 'sow-features-feature-text', Html::rich( $feature['text'], false, ! $portable ), Css::type( $design['text_options'] ) );
			}
			$more = '';
			if ( $feature['more_text'] !== '' ) {
				$more = Html::tag(
					'p',
					array(
						'class' => 'sow-more-text',
						'style' => Css::type( $design['more_text_options'] ),
					),
					$data['link_feature'] && ! $portable ? Html::inline( $feature['more_text'] ) : Html::link( $url, Html::inline( $feature['more_text'] ), $blank )
				);
			}
			$overlay = '';
			if ( ! $portable && $data['link_feature'] && $url ) {
				$target = array( 'class' => 'sow-features-feature-linked-column' );
				if ( $feature['title'] !== '' ) {
					// The visible heading already supplies a keyboard link.
					$target['aria-hidden'] = 'true';
					$target['tabindex']    = '-1';
				}
				$overlay = Html::link( $url, Html::tag( 'span', array( 'class' => 'so-sr-only' ), esc_html( $label ) ), $blank, $target );
			} elseif ( $portable && $data['link_feature'] && ! $more ) {
				$more = Html::link( $url, esc_html( $label ), $blank );
			}
			$bottom       = $data['more_text_bottom_align'];
			$classes_item = array( 'sow-features-feature', 'sow-icon-container-position-' . $position );
			if ( $classic ) {
				// Count rendered siblings, independent of sparse repeater keys.
				// The final item only ends a row if that row is complete.
				if ( 0 === $column_index ) {
					$classes_item[] = 'sow-feature-row-start';
				}
				$column_index = ( $column_index + 1 ) % $cols;
				if ( 0 === $column_index ) {
					$classes_item[] = 'sow-feature-row-end';
				}
			}
			if ( $feature['container_position'] === '' ) {
				$classes_item[] = 'sow-position-inherit';
			}
			if ( $classic && ! $more ) {
				$classes_item[] = 'sow-feature-no-more';
			}
			// On narrow screens a side icon precedes the text. A pinned
			// bottom icon also stacks above it when the link is absent.
			if ( $classic && ( in_array( $feature['container_position'], array( 'left', 'right' ), true ) || ( $bottom && 'bottom' === $position && ! $more ) ) ) {
				$classes_item[] = 'sow-feature-mobile-text';
			}
			if ( $classic && $bottom && in_array( $position, array( 'top', 'bottom' ), true ) ) {
				$column = Html::wrap( 'textwidget', $text ) . $more;
				$body   = 'bottom' === $position ? $column . $icon : $icon . $column;
			} elseif ( $classic ) {
				$column = Html::wrap( 'textwidget', ( $bottom ? $text : Html::wrap( 'sow-features-feature-content', $text ) ) . $more );
				$body   = Html::wrap( 'sow-features-feature-right-left-container', $icon . $column );
			} else {
				$column = Html::wrap( 'textwidget', $text . ( $bottom ? '' : $more ) );
				$body   = Html::wrap( 'sow-features-feature-right-left-container', $icon . $column ) . ( $bottom ? $more : '' );
			}
			$html .= Html::tag(
				'li',
				array( 'class' => $classes_item ),
				$body . $overlay
			);
		}
		return Html::tag(
			'ul',
			array(
				'class'           => $classes,
				'style'           => $style,
				'data-breakpoint' => $breakpoint,
			),
			$html
		);
	}

	public static function panel( string $slug, array $panel, array $instance, bool $portable ): string {
		$is_item  = 'anything-carousel' === $slug;
		$selected = Values::text( $panel['content_type'] ?? 'text' );
		$text     = '' === $selected || 'text' === $selected;
		// A previous text value can remain in the editor after switching to a
		// layout. Do not run its shortcodes or expose it when an add-on is off.
		if ( $portable && ! $text ) {
			$hook = $is_item ? 'siteorigin_widgets_anything_carousel_portable_item_content' : 'siteorigin_widgets_' . $slug . '_portable_panel_content';
			return Values::text( apply_filters( $hook, '', $panel, $instance ) );
		}
		$hook  = $is_item ? 'siteorigin_widgets_anything_carousel_render_item_content' : 'siteorigin_widgets_' . $slug . '_render_panel_content';
		$autop = 'accordion' === $slug && Values::yes( $panel['autop'] ?? false );
		$body  = $text ? Html::rich( $panel['content_text'] ?? '', $autop, ! $portable ) : '';
		return Values::text( apply_filters( $hook, $body, $panel, $instance ) );
	}

	public static function testimonialClasses( array $design ): string {
		return 'sow-user-' . sanitize_key( $design['user_position'] ?? '' ) . ' sow-layout-' . str_replace( '_', '-', sanitize_key( $design['layout'] ?? '' ) );
	}

	public static function columnClasses( array $column, int $index, int $count ): string {
		$classes = array();
		if ( $index === 0 ) {
			$classes[] = 'ow-pt-first';
		}
		if ( $index === $count - 1 ) {
			$classes[] = 'ow-pt-last';
		}
		if ( Values::yes( $column['featured'] ?? false ) ) {
			$classes[] = 'ow-pt-featured';
		}
		$classes[] = $index % 2 ? 'ow-pt-odd' : 'ow-pt-even';
		if ( ! empty( $column['sale_price'] ) ) {
			$classes[] = 'ow-pt-on-sale';
		}
		return implode( ' ', $classes );
	}

	public static function columnImage( array $column ): string {
		return Html::image(
			$column['image'] ?? '',
			$column['image_fallback'] ?? '',
			'full',
			array(
				'alt'   => $column['image_alt'] ?? '',
				'title' => $column['image_title'] ?? '',
			)
		);
	}

	public static function prices( array $data, array $args, bool $portable = false ): string {
		return PriceTable::render( $data, $args, $portable );
	}

	public static function testimonials( array $data, array $args, bool $portable ): string {
		return Testimonials::render( $data, $args );
	}

	/** In the original panel form a color without a width drew no edge. */
	private static function borders( array $styles ): array {
		foreach ( array( '', 'pane-', 'list-' ) as $group ) {
			$key = '--sow-' . $group;
			if ( array_key_exists( $key . 'weight', $styles ) ) {
				if ( '' === $styles[ $key . 'weight' ] ) {
					$styles[ $key . 'edge' ] = '';
				} else {
					$styles[ $key . 'border-style' ] = 'solid';
				}
			}
		}
		if ( ! empty( $styles['--sow-weight-hover'] ) ) {
			$styles['--sow-border-hover-style'] = 'solid';
		} elseif ( array_key_exists( '--sow-weight-hover', $styles ) ) {
			$styles['--sow-edge-hover'] = '';
		}
		return $styles;
	}

	/** Keep per-site scrolling preferences independent of individual panel data. */
	private static function scrolling( string $slug, bool $portable ): array {
		if ( $portable ) {
			return array();
		}
		$widget  = Catalog::widget( $slug );
		$enabled = $widget ? $widget->get_global_settings( 'scrollto_after_change' ) : null;
		$offset  = apply_filters( 'siteorigin_widgets_' . $slug . '_scrollto_offset', 90 );
		$attrs   = array(
			'data-scroll'        => Values::yes( $enabled ?? true ) ? '1' : '0',
			'data-scroll-offset' => Values::number( $offset, 0, 2000, 90 ),
		);
		if ( 'tabs' === $slug && Values::yes( apply_filters( 'siteorigin_widgets_tabs_always_scroll', false ) ) ) {
			$attrs['data-always-scroll'] = '1';
		}
		return $attrs;
	}

	/** Preserve the actual element for consent plugins and visitors without scripts. */
	private static function frameLoading( string $html, array $row, array $data ): string {
		$lazy = apply_filters( 'siteorigin_widgets_accordion_lazy_iframes', true, $row, $data );
		if ( ! Values::yes( $lazy ) || stripos( $html, '<iframe' ) === false ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag( 'iframe' ) ) {
			if ( $tags->get_attribute( 'src' ) && null === $tags->get_attribute( 'loading' ) ) {
				$tags->set_attribute( 'loading', 'lazy' );
			}
		}
		return $tags->get_updated_html();
	}

	public static function accordion( array $data, array $args, bool $portable ): string {
		$design  = $data['design'];
		$header  = $design['heading'];
		$panel   = $design['panels'];
		$styles  = array(
			'--sow-head'        => Css::color( $header['background_color'] ),
			'--sow-head-hover'  => Css::color( $header['background_hover_color'] ),
			'--sow-title'       => Css::color( $header['title_color'] ),
			'--sow-title-hover' => Css::color( $header['title_hover_color'] ),
			'--sow-edge'        => Css::color( $header['border_color'] ),
			'--sow-edge-hover'  => Css::color( $header['border_hover_color'] ),
			'--sow-weight'      => Css::length( $header['border_width'], 4 ),
			'--sow-pane'        => Css::color( $panel['background_color'] ),
			'--sow-pane-text'   => Css::color( $panel['font_color'] ),
			'--sow-pane-edge'   => Css::color( $panel['border_color'] ),
			'--sow-pane-weight' => Css::length( $panel['border_width'], 4 ),
			'--sow-gap'         => Css::length( $panel['margin_bottom'] ),
		);
		$classic = Context::legacy();
		$icons   = '';
		if ( $classic ) {
			$styles = self::borders( $styles );
		}
		$custom = ! $classic && ! empty( $data['_sow_filtered_icons'] );
		if ( ! $portable && ( $classic || $custom ) && ! empty( $data['panels'] ) ) {
			// Empty picks used the bundled icons. An unavailable family must
			// never turn both controls into literal text in feeds or copies.
			$open  = Icons::render( Values::text( $header['icon_open'] ?? 'ionicons-plus' ) );
			$close = Icons::render( Values::text( $header['icon_close'] ?? 'ionicons-minus' ) );
			$icons = Html::tag(
				'span',
				array(
					'class'       => 'sow-accordion-open-close-button',
					'aria-hidden' => 'true',
				),
				Html::tag( 'span', array( 'class' => 'sow-accordion-open-button' ), $open ) .
				Html::tag( 'span', array( 'class' => 'sow-accordion-close-button' ), $close )
			);
		}
		$tag        = Html::heading( $header['title_tag'], 'div' );
		$attributes = array( 'class' => 'sow-accordion-title' );
		if ( ! preg_match( '/^h[1-6]$/D', $tag ) ) {
			// Keep the native summary interactive. Only the text is a heading.
			$attributes['role']       = 'heading';
			$attributes['aria-level'] = $data['_sow_heading_level'] ?? 2;
		}
		$content = '';
		foreach ( $data['panels'] as $row ) {
			$heading = Html::inline( $row['title'] );
			$label   = Html::tag(
				$tag,
				$attributes,
				Values::text( $row['before_title'] ?? '' ) . $heading . Values::text( $row['after_title'] ?? '' )
			);
			$text    = self::panel( 'accordion', $row, $data, $portable );
			if ( $portable ) {
				$content .= Html::tag( 'h4', array(), $heading ) . "\n" . $text . "\n";
				continue;
			}
			$text     = self::frameLoading( $text, $row, $data );
			$summary  = Html::tag( 'summary', array( 'class' => 'sow-accordion-panel-header-container' ), Html::tag( 'span', array( 'class' => 'sow-accordion-panel-header' ), $label . $icons ) );
			$inner    = Html::wrap( 'sow-accordion-panel-content', Html::wrap( 'sow-accordion-panel-border', $text ) );
			$content .= Html::tag(
				'details',
				array(
					'class'          => 'sow-accordion-panel',
					'open'           => in_array( $row['initial_state'], array( 'open', '' ), true ),
					'data-anchor-id' => sanitize_title( Values::text( $row['anchor'] ?? $row['title'] ) ),
				),
				$summary . "\n" . $inner
			) . "\n";
		}
		return "\n" . Html::title( $data['title'], $args ) . "\n" . Html::wrap( $custom ? 'sow-accordion sow-accordion-custom-icons' : 'sow-accordion', $content, $styles, self::scrolling( 'accordion', $portable ) + array( 'data-spacing' => $classic ? 'legacy' : ( $header['border_width'] === '' ? 'classic' : '' ) ) );
	}

	public static function tabs( array $data, array $args, bool $portable ): string {
		$design  = $data['design'];
		$list    = $design['tabs_container'];
		$tab     = $design['tabs'];
		$panel   = $design['panels'];
		$styles  = array(
			'--sow-list'         => Css::color( $list['background_color'] ),
			'--sow-list-edge'    => Css::color( $list['border_color'] ),
			'--sow-list-weight'  => Css::length( $list['border_width'], 4 ),
			'--sow-head'         => Css::color( $tab['background_color'] ),
			'--sow-head-hover'   => Css::color( $tab['background_hover_color'] ),
			'--sow-title'        => Css::color( $tab['title_color'] ),
			'--sow-title-hover'  => Css::color( $tab['title_hover_color'] ),
			'--sow-edge'         => Css::color( $tab['border_color'] ),
			'--sow-weight'       => Css::length( $tab['border_width'], 4 ),
			'--sow-edge-hover'   => Css::color( $tab['border_hover_color'] ),
			'--sow-weight-hover' => Css::length( $tab['border_hover_width'], 4 ),
			'--sow-pane'         => Css::color( $panel['background_color'] ),
			'--sow-pane-text'    => Css::color( $panel['font_color'] ),
			'--sow-pane-edge'    => Css::color( $panel['border_color'] ),
			'--sow-pane-weight'  => Css::length( $panel['border_width'], 4 ),
		);
		$classic = Context::legacy();
		if ( $classic ) {
			$styles = self::borders( $styles );
		}
		$headers  = '';
		$contents = '';
		$first    = (int) Values::number( $data['initial_tab_position'], 1, count( $data['tabs'] ), 1 ) - 1;
		$uid      = wp_unique_id( 'sow-tabs-' );
		foreach ( array_values( $data['tabs'] ) as $i => $entry ) {
			$label = Html::inline( $entry['title'] );
			$inner = self::panel( 'tabs', $entry, $data, $portable );
			if ( $portable ) {
				$contents .= Html::tag( 'h4', array(), $label ) . $inner;
				continue;
			}
			$key       = $uid . '-' . $i;
			$headers  .= Html::tag(
				'button',
				array(
					'class'          => 'sow-tabs-tab' . ( $first === $i ? ' sow-tabs-tab-selected' : '' ),
					'type'           => 'button',
					'role'           => 'tab',
					'id'             => $key,
					'aria-controls'  => $key . '-pane',
					'aria-selected'  => $first === $i ? 'true' : 'false',
					'data-anchor-id' => sanitize_title( Values::text( $entry['anchor'] ?? $entry['title'] ) ),
				),
				Html::tag( 'span', array( 'class' => 'sow-tabs-title' ), Values::text( $entry['before_title'] ?? '' ) . $label . Values::text( $entry['after_title'] ?? '' ) )
			);
			$contents .= Html::wrap(
				'sow-tabs-panel',
				Html::wrap( 'sow-tabs-panel-content', $inner ),
				array(),
				array(
					'id'              => $key . '-pane',
					'role'            => 'tabpanel',
					'aria-labelledby' => $key,
					'tabindex'        => '0',
				)
			);
		}
		$navigators = $headers ? Html::wrap(
			'sow-tabs-tab-container',
			$headers,
			array(),
			array(
				'role'       => 'tablist',
				'aria-label' => $data['title'] ?: __( 'Sections', 'so-widgets-bundle' ),
			)
		) : '';
		return Html::title( $data['title'], $args ) . Html::wrap( 'sow-tabs', $navigators . Html::wrap( 'sow-tabs-panel-container', $contents ), $styles, self::scrolling( 'tabs', $portable ) + array( 'data-spacing' => $classic ? 'legacy' : ( $list['border_width'] === '' ? 'classic' : '' ) ) );
	}
}
