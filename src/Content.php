<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Content {
	public static function headline( array $data ): string {
		$classic  = Context::legacy();
		$elements = array();
		$order    = $data['order'] ?: array( 'headline', 'divider', 'sub_headline' );
		$visible  = array();
		foreach ( $order as $slot ) {
			$slot = Values::text( $slot );
			if ( $slot === 'divider' ) {
				if ( $data['divider']['style'] !== 'none' && ( $data['divider']['style'] || ( $data['headline']['text'] !== '' && $data['sub_headline']['text'] !== '' ) ) ) {
					$visible[] = $slot;
				}
			} elseif ( ( $data[ $slot ]['text'] ?? '' ) !== '' ) {
				$visible[] = $slot;
			}
		}
		foreach ( array( 'headline', 'sub_headline' ) as $name ) {
			$item = $data[ $name ];
			if ( $item['text'] === '' ) {
				continue;
			}
			$tag    = Html::heading( $item['tag'] );
			$label  = Html::headingLabel( $item['text'], Values::text( $item['destination_url'] ), (bool) $item['new_window'], '<' . $tag . '>' );
			$styles = Css::type( $item ) + array(
				'--sow-align'        => Css::align( $item['align'], 'center' ),
				'--sow-mobile-align' => Css::align( $item['mobile_align'] ),
				'line-height'        => Css::length( $item['line_height'] ),
			);
			// Classic statistics in narrow columns can be wider than their
			// entire heading. Count one three-digit group and its separator
			// only for a plain number. Leave links and rich labels untouched.
			if ( $classic && 'headline' === $name && 'h' === $tag[0] && ! empty( $styles['font-size'] ) &&
				preg_match( '/^\p{Nd}{1,3}[.,\x{066c}\x{00a0}\x{202f}]\p{Nd}{3}$/uD', $label ) ) {
				$label = Html::tag(
					'span',
					array(
						'class' => 'sow-headline-number',
						'style' => array( '--sow-number-width' => preg_match_all( '/\p{Nd}/u', $label ) + 0.5 ),
					),
					$label
				);
			}
			$margin = Css::length( $item['margin'], 4 );
			if ( $classic ) {
				$margin = explode( ' ', $margin )[0];
			}
			if ( strpos( $margin, ' ' ) !== false ) {
				$styles['margin'] = $margin;
			} elseif ( $margin !== '' ) {
				$styles['margin-top']    = $name === reset( $visible ) ? '0' : $margin;
				$styles['margin-bottom'] = $name === end( $visible ) ? '0' : $margin;
			}
			$elements[ $name ] = Html::tag(
				$tag,
				array(
					'class' => 'sow-' . str_replace( '_', '-', $name ),
					'style' => $styles,
				),
				$label
			);
		}
		$divider = $data['divider'];
		$gap     = Css::length( $divider['margin'], 4 );
		if ( $classic ) {
			$size = $gap === '' ? '20px' : explode( ' ', $gap )[0];
			$gap  = ( reset( $visible ) === 'divider' ? '0' : $size ) . ' 0 ' . ( end( $visible ) === 'divider' ? '0' : $size );
		} elseif ( $gap !== '' && strpos( $gap, ' ' ) === false ) {
			$gap .= ' 0';
		}
		$type = Css::keyword( $divider['style'], array( 'solid', 'dotted', 'dashed', 'double', 'groove', 'inset', 'outset', 'ridge' ) );
		if ( $type !== '' ) {
			$elements['divider'] = Html::wrap(
				'decoration',
				Html::wrap(
					'decoration-inside',
					'',
					array(
						'border-top-style' => $type,
						'border-top-width' => TypeStyle::pixels( $divider['thickness'], '0px' ),
						'border-top-color' => Css::color( $divider['color'] ),
						'width'            => Css::length( $divider['width'] ),
					)
				),
				array(
					'margin'             => $gap,
					'padding'            => $gap !== '' ? '0' : '',
					'--sow-align'        => Css::align( $divider['align'], 'center' ),
					'--sow-mobile-align' => Css::align( $divider['mobile_align'] ),
				)
			);
		}
		// A saved empty style is a spacer. An explicit "none" removes it.
		if ( $divider['style'] === '' && isset( $elements['headline'], $elements['sub_headline'] ) ) {
			$elements['divider'] = Html::wrap( 'decoration sow-headline-spacer', '', array( 'margin' => $gap ), array( 'aria-hidden' => 'true' ) );
		}
		$inside = '';
		foreach ( $visible as $name ) {
			$inside .= $elements[ Values::text( $name ) ] ?? '';
		}
		return Html::wrap( 'sow-headline-container' . ( $classic ? ' sow-headline-classic' : '' ) . Responsive::classes( 'headline', $data ), $inside );
	}

	public static function button( array $data, bool $portable = false ): string {
		$design = $data['design'];
		$icon   = $data['button_icon'];
		$vars   = ButtonStyles::variables( $data );
		$align  = Css::align( $vars['align'], 'center' );
		$mobile = Css::align( $vars['mobile_align'], $align );
		$base   = 'ow-button-base ow-button-align-' . $align . ButtonStyles::responsive( $vars, 'button' );
		$theme  = Values::choices( $design['theme'], array( 'atom', 'flat', 'wire' ), 'flat' );
		$width  = Css::length( $vars['button_width'] ) ?: 'auto';
		$style  = ButtonStyles::font( $vars, 'button_font' ) + array(
			'--sow-bg'           => Css::color( $vars['button_color'] ),
			'--sow-text'         => Css::color( $vars['text_color'] ),
			'--sow-active-bg'    => Css::color( $vars['hover_background_color'] ),
			'--sow-active-text'  => Css::color( $vars['hover_text_color'] ),
			'--sow-icon-size'    => Css::length( $vars['icon_size'] ),
			'font-size'          => Css::length( $vars['font_size'] ),
			'border-radius'      => Css::length( $vars['rounding'], 4 ),
			'--sow-padding'      => Css::length( $vars['padding'] ),
			'--sow-width'        => $align === 'justify' ? '100%' : $width,
			'--sow-mobile-width' => $mobile === 'justify' ? '100%' : $width,
		);
		if ( Context::legacy() ) {
			$base .= ' sow-button-classic';
			if ( ! Values::yes( $vars['has_text'] ) ) {
				$style['--sow-button-pad-factor'] = '1';
			}
			if ( ! empty( $data['_sow_in_grid'] ) ) {
				if ( $width === 'auto' ) {
					$base .= ' sow-grid-natural';
				} else {
					$style['--sow-mobile-width'] = $width;
				}
			}
			$hover = in_array( 'ow-button-hover', (array) ( $data['_sow_link_props']['class'] ?? array() ), true );
			$style = ButtonStyles::classic( $style, $theme, $hover );
		}
		$pictogram = Html::image( $data['_sow_icon_source'] ?? '', '', 'thumbnail', array( 'alt' => '' ) );
		if ( ! $portable && ! $pictogram && $icon['icon_selected'] ) {
			$pictogram = Icons::render( $icon['icon_selected'], array( 'color' => Css::color( $icon['icon_color'] ) ) );
		}
		if ( ! $portable && $pictogram ) {
			Assets::styles( 'button-icon' );
			if ( Context::legacy() ) {
				$base .= trim( wp_strip_all_tags( $data['text'] ) ) === '' ? ' sow-button-icon-only' : ' sow-button-with-icon';
			}
		}
		$label  = Html::tag(
			'span',
			array(),
			$pictogram . Html::inline( $data['text'] )
		);
		$props  = array( 'style' => $style ) + ( $data['_sow_link_props'] ?? array() );
		$url    = Html::buttonUrl( $data['url'] );
		$action = $portable ? array() : ClickAction::attributes( ClickAction::source( (array) ( $data['attributes'] ?? array() ) ) );
		$props  = $action + $props;
		if ( $url ) {
			$link = Html::link( $url, $label, false, $props );
		} else {
			// Classic themes often style the anchor even on labels without
			// a destination. Never turn an unresolved URL into a page link.
			$anchor = ! $portable && Values::yes( apply_filters( 'siteorigin_widgets_button_always_add_anchor', Context::legacy() ) );
			if ( $action ) {
				$anchor = true;
				$props  = array(
					'role'     => 'button',
					'tabindex' => '0',
				) + $props;
			}
			unset( $props['download'], $props['target'], $props['rel'], $props['hreflang'] );
			$link = Html::tag( $anchor ? 'a' : 'span', $props, $label );
		}
		return Html::wrap(
			$base,
			$link,
			array(
				'--sow-align'        => $align,
				'--sow-mobile-align' => $mobile,
			),
			array( 'data-theme' => $theme )
		);
	}

	private static function child( array $values, bool $portable ): string {
		return Catalog::widget( 'button' )->html( $values, array(), $portable );
	}

	public static function buttons( array $data, bool $portable ): string {
		$grid = Context::active();
		$vars = ButtonStyles::variables( $data );
		$html = '';
		foreach ( $data['buttons'] as $item ) {
			$button = $item['widget'];
			if ( $grid instanceof \SiteOrigin_Widget_Button_Grid_Widget ) {
				$button['_sow_in_grid'] = true;
				$button['design']       = $grid->child_design( $button['design'] ?? array(), $vars );
			}
			$html .= self::child( $button, $portable );
		}
		$style = array();
		foreach ( array(
			'desktop' => '',
			'mobile'  => 'mobile-',
		) as $device => $prefix ) {
			$style[ '--sow-' . $prefix . 'cols' ]  = (int) Values::number( $vars[ $device . '_columns' ], 1, 24, 3 );
			$style[ '--sow-' . $prefix . 'gap' ]   = Css::length( $vars[ $device . '_gap' ], 2 );
			$style[ '--sow-' . $prefix . 'align' ] = Css::align( $vars[ $device . '_alignment' ] );
		}
		$class = 'sow-buttons-grid' . ButtonStyles::responsive( $vars, 'grid' );
		return Html::wrap( $class . ( Context::legacy() ? ' sow-buttons-classic' : '' ), $html, $style );
	}

	public static function action( array $data, bool $portable ): string {
		$vars  = ButtonStyles::variables( $data );
		$fonts = $data['design']['fonts'];
		$text  = '';
		foreach ( array(
			'title'     => 'title_color',
			'sub_title' => 'subtitle_color',
		) as $key => $color ) {
			if ( $data[ $key ] !== '' ) {
				$prefix = str_replace( '_', '', $key ) . '_font';
				$style  = ButtonStyles::font( $vars, $prefix, '_family' ) + array(
					'font-size' => Css::length( $vars[ $prefix . '_size' ] ?? '' ),
					'color'     => Css::color( $vars[ $color ] ),
				);
				$text  .= Html::tag(
					Html::heading( $fonts[ $key . '_tag' ] ),
					array(
						'class' => $key === 'title' ? 'sow-cta-title' : 'sow-cta-subtitle',
						'style' => $style,
					),
					wp_kses_post( $data[ $key ] )
				);
			}
		}
		$button = self::child( $data['button'], $portable );
		$body   = Html::wrap( 'sow-cta-text', $text ) . $button;
		$extra  = apply_filters( 'siteorigin_widgets_cta_base', '', $data );
		$attrs  = array(
			'data-align'  => $vars['button_align'],
			'data-mobile' => $vars['mobile_button_align'],
		);
		if ( is_string( $extra ) && $extra !== '' ) {
			foreach ( wp_kses_hair( $extra, wp_allowed_protocols() ) as $key => $setting ) {
				if ( preg_match( '/^(?:id|role|title|data-[a-z0-9_-]+|aria-[a-z0-9_-]+)$/D', $key ) ) {
					$attrs[ $key ] = $setting['value'];
				}
			}
		}
		$contents  = Html::action( 'siteorigin_widgets_cta_before_wrapper', $data );
		$contents .= Html::wrap( 'sow-cta-wrapper', $body );
		$contents .= Html::action( 'siteorigin_widgets_cta_after_wrapper', $data );
		$classes   = 'sow-cta-base' . ButtonStyles::responsive( $vars, 'cta' );
		$border    = Css::color( $vars['border_color'] );
		if ( Context::legacy() ) {
			$classes .= ' sow-cta-classic' . ( $border ? ' sow-cta-bordered' : '' );
		}
		return Html::wrap(
			$classes,
			$contents,
			array(
				'background-color' => Css::color( $vars['background_color'] ),
				'border-color'     => $border,
			),
			$attrs
		);
	}

	public static function icon( array $data, bool $portable = false ): string {
		$symbol = Icons::render(
			$data['icon'],
			array(
				'color'     => Css::color( $data['color'] ),
				'font-size' => Css::length( $data['size'] ),
			),
			$data['title']
		);
		$text   = $data['title'] ?: __( 'Open link', 'so-widgets-bundle' );
		if ( $portable ) {
			$symbol = esc_html( $data['title'] ?: ( $data['url'] ? $text : '' ) );
		}
		$link = Html::link( $data['url'], $symbol, $data['new_window'], array( 'aria-label' => $text ) );
		return Html::wrap( 'sow-icon-container', Html::wrap( 'sow-icon', $link ), array( 'text-align' => Css::align( $data['alignment'] ) ) );
	}

	public static function social( array $data, array $args, bool $portable = false ): string {
		$design  = $data['design'];
		$vars    = ButtonStyles::variables( $data );
		$classic = Context::legacy();
		$plain   = $classic && ! empty( $data['_sow_social_plain'] );
		$theme   = Values::choices( $design['theme'], array( 'atom', 'flat', 'wire' ), 'atom' );
		$labels  = Catalog::schema( 'social-media-buttons' )['networks']['fields']['name']['options'];
		$site    = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );
		$links   = '';
		foreach ( $data['networks'] as $index => $network ) {
			if ( ! is_array( $network ) ) {
				continue;
			}
			$name  = sanitize_key( Values::text( $network['name'] ?? '' ) );
			$icon  = Values::text( $network['icon_name'] ?? '' ) ?: \SiteOrigin_Widget_SocialMediaButtons_Widget::network_icon( $name );
			$label = Values::text( $network['icon_title'] ?? '' );
			if ( $label === '' ) {
				$label = $labels[ $name ] ?? ucwords( str_replace( '-', ' ', $name ) );
				if ( $site !== '' ) {
					$label = $name === 'phone' ?
						/* translators: %s is the site title. */
						sprintf( __( 'Phone %s', 'so-widgets-bundle' ), $site ) :
						/* translators: 1 is the site title, 2 is the network name. */
						sprintf( __( '%1$s on %2$s', 'so-widgets-bundle' ), $site, $label );
				}
			}
			$url = trim( Values::text( $network['url'] ?? '' ) );
			if ( $name === 'phone' && preg_match( '/^\+?[\d\s().-]+$/D', $url ) ) {
				$url = 'tel:' . preg_replace( '/[^\d+]/', '', $url );
			} elseif ( $name === 'envelope' && is_email( $url ) ) {
				$url = 'mailto:' . $url;
			}
			$glyph  = $portable ? esc_html( $label ) : ( Icons::render( $icon, array(), $label ) ?: esc_html( $label ) );
			$styles = array(
				'--sow-bg'            => Css::color( $network['button_color'] ?? '' ),
				'--sow-active-bg'     => Css::color( $network['button_color_hover'] ?? '' ),
				'--sow-text'          => Css::color( $network['icon_color'] ?? '' ),
				'--sow-active-text'   => Css::color( $network['icon_color_hover'] ?? '' ),
				'--sow-border'        => Css::color( $network['border_color'] ?? '' ),
				'--sow-active-border' => Css::color( $network['border_hover_color'] ?? '' ),
				'border-radius'       => Css::length( $vars['rounding'], 4 ),
				'margin'              => Css::length( $vars['margin'], 4 ),
				'padding'             => Css::length( $vars['padding'], 4 ),
				'font-size'           => Css::length( $vars['icon_size'] ),
			);
			if ( $classic ) {
				$styles = $plain ? array() : ButtonStyles::social( $styles, $theme );
				if ( $plain ) {
					$glyph .= ' ';
				} elseif ( '' !== $links ) {
					$links .= ' ';
				}
			}
			$class = 'sow-social-media-button sow-social-media-button-' . sanitize_html_class( $network['css_class_name'] ?? $name . '-' . $index );
			$attrs = array(
				'class'      => $class . ( $design['hover'] ? ' ow-button-hover' : '' ),
				'aria-label' => $label,
				'title'      => $label,
				'style'      => $styles,
			);
			if ( ! empty( $network['is_custom'] ) && preg_match( '/^[a-z0-9_-]+$/D', $name ) ) {
				$attrs['data-sow-custom-network'] = $name;
				if ( ! $portable ) {
					// Premium 1.x replaces this icon only, keeping its link and accessible name.
					$glyph = '<!-- premium-' . $name . ' -->' . $glyph . '<!-- endpremium -->';
				}
			}
			$links .= Html::url( $url ) === '' ? Html::tag( 'span', $attrs, $glyph ) : Html::link( $url, $glyph, $name !== 'phone' && $design['new_window'], $attrs );
		}
		return Html::title( $data['title'], $args ) . Html::wrap(
			'social-media-button-container' . ( $classic ? ' sow-social-classic' : '' ) . ( $plain ? ' sow-social-inline' : '' ) . ButtonStyles::responsive( $vars, 'social' ),
			$links,
			array(
				'--sow-align'        => $plain ? '' : Css::align( $vars['align'] ),
				'--sow-mobile-align' => $plain ? '' : Css::align( $vars['mobile_align'] ),
			),
			array( 'data-theme' => $theme )
		);
	}
}
