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
		$html       = '';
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
					'style' => $data['icon_size_custom'] ? Css::style( array( 'width' => Css::length( $data['icon_size'] ) ) ) : '',
				)
			);
			if ( ! $icon && $feature['icon'] ) {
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
					$data['link_feature'] && ! $portable ? esc_html( $feature['more_text'] ) : Html::link( $url, esc_html( $feature['more_text'] ), $blank )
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
			$bottom = $data['more_text_bottom_align'];
			if ( $classic && $bottom && in_array( $position, array( 'top', 'bottom' ), true ) ) {
				$body = $icon . Html::wrap( 'textwidget', $text ) . $more;
			} elseif ( $classic ) {
				$column = Html::wrap( 'textwidget', Html::wrap( 'sow-features-feature-content', $text ) . $more );
				$body   = Html::wrap( 'sow-features-feature-right-left-container', $icon . $column );
			} else {
				$column = Html::wrap( 'textwidget', $text . ( $bottom ? '' : $more ) );
				$body   = Html::wrap( 'sow-features-feature-right-left-container', $icon . $column ) . ( $bottom ? $more : '' );
			}
			$html .= Html::tag(
				'li',
				array( 'class' => 'sow-features-feature sow-icon-container-position-' . $position . ( $feature['container_position'] === '' ? ' sow-position-inherit' : '' ) ),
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
		$autop = $slug === 'accordion' && Values::yes( $panel['autop'] ?? false );
		$body  = Html::rich( $panel['content_text'] ?? '', $autop, ! $portable );
		return Values::text( apply_filters( 'siteorigin_widgets_' . $slug . '_render_panel_content', $body, $panel, $instance ) );
	}

	public static function testimonialClasses( array $design ): string {
		return 'sow-user-' . sanitize_key( $design['user_position'] ?? 'left' ) . ' sow-layout-' . sanitize_key( $design['layout'] ?? 'default' );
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

	public static function prices( array $data, array $args ): string {
		$vars    = ButtonStyles::variables( $data );
		$columns = '';
		$maximum = count( $data['columns'] );
		$rows    = 1;
		foreach ( array_values( $data['columns'] ) as $index => $column ) {
			$rows     = max( $rows, count( $column['features'] ) );
			$featured = $column['featured'] ? 'featured_' : '';
			$classes  = array_merge( array( 'ow-pt-column' ), explode( ' ', self::columnClasses( $column, $index, $maximum ) ) );
			$title    = Html::wrap( 'ow-pt-title', esc_html( $column['title'] ), PriceStyle::type( $vars, 'title' ) );
			if ( $column['subtitle'] !== '' ) {
				$title .= Html::wrap( 'ow-pt-subtitle', esc_html( $column['subtitle'] ), PriceStyle::type( $vars, 'subtitle' ) );
			}
			$header = Html::wrap(
				'ow-pt-heading',
				$title,
				array(
					'background-color' => Css::color( $vars[ $featured . 'header_color' ] ),
					'color'            => Css::color( $vars[ $featured . 'header_text_color' ] ),
				)
			);
			$image  = self::columnImage( $column );
			$price  = esc_html( $column['price'] );
			if ( $column['sale_price'] !== '' ) {
				$price = Html::tag(
					'del',
					array(
						'class' => 'ow-pt-original-price',
						'style' => PriceStyle::type( $vars, 'original_price' ),
					),
					$price
				) .
					' ' . Html::tag(
						'ins',
						array(
							'class' => 'ow-pt-sale-price',
							'style' => PriceStyle::type( $vars, 'sale_price' ),
						),
						esc_html( $column['sale_price'] )
					);
			}
			$details  = Html::wrap( 'ow-pt-price', $price, $column['sale_price'] !== '' ? array() : PriceStyle::type( $vars, 'price' ) );
			$details .= Html::wrap( 'ow-pt-per', esc_html( $column['per'] ), PriceStyle::type( $vars, 'period' ) );
			$details  = Html::wrap( 'ow-pt-details', $details );
			$features = '';
			foreach ( array_values( $column['features'] ) as $i => $feature ) {
				$icon      = Icons::render( $feature['icon_new'], array( 'color' => Css::color( $feature['icon_color'] ) ) );
				$label     = Html::tag( 'span', array( 'class' => 'sow-feature-text' ), wp_kses_post( $feature['text'] ) );
				$features .= Html::wrap(
					'ow-pt-feature ow-pt-feature-' . ( $i % 2 ? 'odd' : 'even' ) . ' ow-pt-feature-index-' . $i,
					( $icon ? Html::tag( 'span', array( 'class' => 'sow-feature-icon' ), $icon ) : '' ) . $label,
					array(),
					array( 'title' => $feature['hover'] )
				);
			}
			$features = Html::wrap( 'ow-pt-features', $features, PriceStyle::type( $vars, 'features' ) + array( '--sow-feature-text' => Css::color( $vars['feature_text_color'] ) ) );
			$button   = '';
			if ( $column['button'] !== '' ) {
				$button = PriceStyle::button( $vars, $column, (bool) $data['button_new_window'], $featured );
			}
			$columns .= Html::tag( 'div', array( 'class' => $classes ), $header . $image . $details . $features . $button );
		}
		return Html::title( $data['title'], $args ) . Html::wrap(
			'ow-pt-columns-atom',
			$columns,
			array(
				'--sow-cols' => max( 1, $maximum ),
				'--sow-rows' => $rows,
			),
			array(
				'data-equalize' => $data['equalize_row_heights'] ? 'true' : '',
			)
		);
	}

	public static function testimonials( array $data, array $args, bool $portable ): string {
		$design   = $data['design'];
		$colors   = $design['colors'];
		$settings = $data['settings'];
		$style    = array(
			'--sow-cols'            => (int) Values::number( $settings['per_line'], 1, 24, 3 ),
			'--sow-avatar'          => Css::length( $design['image']['image_size'] ),
			'--sow-avatar-rounding' => $design['image']['image_shape'] === 'round' ? '50%' : '0',
			'--sow-pad'             => Css::length( $design['padding'] ),
			'--sow-radius'          => Css::length( $design['border_radius'] ),
		);
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$values                                  = $settings['responsive'][ $device ];
			$style[ '--sow-' . $device . '-cols' ]   = (int) Values::number( $values['per_line'], 1, 24, 1 );
			$style[ '--sow-' . $device . '-avatar' ] = Css::length( $values['image_size'] );
		}
		$content = '';
		foreach ( $data['testimonials'] as $item ) {
			$image = Html::image( $item['image'], $item['image_fallback'] ?? '', 'thumbnail', array( 'alt' => $item['name'] ) );
			$name  = esc_html( $item['name'] );
			if ( $item['link_name'] ) {
				$name = Html::link( $item['url'], $name, $item['new_window'] );
			}
			if ( $item['link_image'] && $image ) {
				$image = Html::link( $item['url'], $image, $item['new_window'] );
			}
			$user     = Html::wrap( 'sow-testimonial-name', $name, array( 'color' => Css::color( $colors['name_color'] ) ) );
			$user    .= Html::wrap( 'sow-testimonial-location', esc_html( $item['location'] ), array( 'color' => Css::color( $colors['location_color'] ) ) );
			$profile  = Html::wrap( 'sow-testimonial-user', $image . Html::wrap( 'sow-text', $user ) );
			$quote    = Html::wrap(
				'sow-testimonial-text',
				Html::rich( $item['text'], true, ! $portable ),
				array(
					'background-color' => Css::color( $colors['text_background'] ),
					'color'            => Css::color( $colors['text_color'] ),
				)
			);
			$class    = 'sow-testimonial-wrapper ' . self::testimonialClasses( $design );
			$content .= Html::wrap( $class, Html::wrap( 'sow-testimonial', $profile . $quote ), array( 'background-color' => Css::color( $colors['testimonial_background'] ) ) );
		}
		$class = 'sow-testimonials' . ( $design['equalize_testimonial_height'] ? ' sow-equal-height' : '' );
		return Html::title( $data['title'], $args ) . Html::wrap( $class . Responsive::testimonials( $settings ), $content, $style );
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
		if ( $classic && ! empty( $data['panels'] ) ) {
			// Empty picks used the bundled icons. An unavailable family must
			// never turn both controls into literal text in feeds or copies.
			$open  = Icons::render( Values::text( $header['icon_open'] ?? '' ) ?: 'ionicons-plus' );
			$close = Icons::render( Values::text( $header['icon_close'] ?? '' ) ?: 'ionicons-minus' );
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
		$content = '';
		foreach ( $data['panels'] as $row ) {
			$tag   = Html::heading( $header['title_tag'], 'div' );
			$label = Html::tag(
				$tag,
				array( 'class' => 'sow-accordion-title' ),
				Values::text( $row['before_title'] ?? '' ) . esc_html( $row['title'] ) . Values::text( $row['after_title'] ?? '' )
			);
			$text  = self::panel( 'accordion', $row, $data, $portable );
			if ( $portable ) {
				$content .= Html::tag( 'h4', array(), esc_html( $row['title'] ) ) . "\n" . $text . "\n";
				continue;
			}
			$summary  = Html::tag( 'summary', array( 'class' => 'sow-accordion-panel-header-container' ), Html::tag( 'span', array( 'class' => 'sow-accordion-panel-header' ), $label . $icons ) );
			$inner    = Html::wrap( 'sow-accordion-panel-content', Html::wrap( 'sow-accordion-panel-border', $text ) );
			$content .= Html::tag(
				'details',
				array(
					'class'          => 'sow-accordion-panel',
					'open'           => in_array( $row['initial_state'], array( 'open', '' ), true ),
					'data-anchor-id' => sanitize_title( $row['title'] ),
				),
				$summary . "\n" . $inner
			) . "\n";
		}
		return "\n" . Html::title( $data['title'], $args ) . "\n" . Html::wrap( 'sow-accordion', $content, $styles, array( 'data-spacing' => $classic ? 'legacy' : ( $header['border_width'] === '' ? 'classic' : '' ) ) );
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
			$label = esc_html( $entry['title'] );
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
					'data-anchor-id' => sanitize_title( $entry['title'] ),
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
		return Html::title( $data['title'], $args ) . Html::wrap( 'sow-tabs', $navigators . Html::wrap( 'sow-tabs-panel-container', $contents ), $styles, array( 'data-spacing' => $classic ? 'legacy' : ( $list['border_width'] === '' ? 'classic' : '' ) ) );
	}
}
