<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Content {
	public static function headline( array $data ): string {
		$elements = array();
		foreach ( array( 'headline', 'sub_headline' ) as $name ) {
			$item = $data[ $name ];
			if ( $item['text'] === '' ) {
				continue;
			}
			$label             = Html::link( $item['destination_url'], wp_kses_post( $item['text'] ), $item['new_window'] );
			$styles            = Css::type( $item ) + array(
				'--sow-align'        => Css::align( $item['align'], 'center' ),
				'--sow-mobile-align' => Css::align( $item['mobile_align'] ),
				'line-height'        => is_numeric( $item['line_height'] ) ? $item['line_height'] : Css::length( $item['line_height'] ),
				'margin'             => Css::length( $item['margin'], 4 ),
			);
			$elements[ $name ] = Html::tag(
				Html::heading( $item['tag'] ),
				array(
					'class' => 'sow-' . str_replace( '_', '-', $name ),
					'style' => $styles,
				),
				$label
			);
		}
		$divider = $data['divider'];
		$type    = Css::keyword( $divider['style'], array( 'solid', 'dotted', 'dashed', 'double', 'groove', 'inset', 'outset', 'ridge' ) );
		if ( $type !== '' ) {
			$elements['divider'] = Html::wrap(
				'decoration',
				Html::wrap(
					'decoration-inside',
					'',
					array(
						'border-top-style' => $type,
						'border-top-width' => Values::number( $divider['thickness'], 0, 200, 1 ) . 'px',
						'border-top-color' => Css::color( $divider['color'] ),
						'width'            => Css::length( $divider['width'] ),
						'margin'           => Css::length( $divider['margin'], 4 ),
					)
				),
				array(
					'--sow-align'        => Css::align( $divider['align'], 'center' ),
					'--sow-mobile-align' => Css::align( $divider['mobile_align'] ),
				)
			);
		}
		// A saved empty style is a spacer. An explicit "none" removes it.
		if ( $divider['style'] === '' && isset( $elements['headline'], $elements['sub_headline'] ) ) {
			$elements['divider'] = Html::wrap( 'decoration sow-headline-spacer', '', array( 'margin' => Css::length( $divider['margin'], 4 ) ), array( 'aria-hidden' => 'true' ) );
		}
		$inside = '';
		foreach ( $data['order'] ?: array( 'headline', 'divider', 'sub_headline' ) as $name ) {
			$inside .= $elements[ Values::text( $name ) ] ?? '';
		}
		return Html::wrap(
			'sow-headline-container',
			$inside,
			array(),
			array(
				'data-fit-text-compressor' => $data['fittext'] ? Values::number( $data['fittext_compressor'], 0.1, 5, 0.85 ) : '',
			)
		);
	}

	public static function button( array $data ): string {
		$design   = $data['design'];
		$icon     = $data['button_icon'];
		$attr     = $data['attributes'];
		$base     = 'ow-button-base ow-button-align-' . Css::align( $design['align'], 'center' );
		$position = Values::choices( $icon['icon_placement'], array( 'left', 'top', 'bottom', 'right' ), 'left' );
		$classes  = array( 'sowb-button', 'ow-icon-placement-' . $position );
		if ( $design['hover'] ) {
			$classes[] = 'ow-button-hover';
		}
		$classes   = array_merge( $classes, preg_split( '/\s+/', $attr['classes'] ) );
		$theme     = Values::choices( $design['theme'], array( 'atom', 'flat', 'wire' ), 'flat' );
		$style     = Css::font( $design['font'] ) + array(
			'--sow-bg'          => Css::color( $design['button_color'] ),
			'--sow-text'        => Css::color( $design['text_color'] ),
			'--sow-active-bg'   => Css::color( $design['hover_background_color'] ),
			'--sow-active-text' => Css::color( $design['hover_text_color'] ),
			'--sow-icon-size'   => Css::length( $design['icon_size'] ),
			'font-size'         => Css::length( $design['font_size'] ),
			'border-radius'     => Css::length( $design['rounding'], 4 ),
			'--sow-padding'     => Css::length( $design['padding'] ),
			'width'             => Css::length( $design['width'] ),
		);
		$pictogram = Html::image( $icon['icon'], $icon['icon_fallback'] ?? '', 'thumbnail', array( 'alt' => '' ) );
		if ( ! $pictogram && $icon['icon_selected'] ) {
			$pictogram = Icons::render( $icon['icon_selected'], array( 'color' => Css::color( $icon['icon_color'] ) ) );
		}
		$label = Html::tag(
			'span',
			array(),
			$pictogram . wp_kses(
				$data['text'],
				array(
					'strong' => array(),
					'em'     => array(),
					'br'     => array(),
					'b'      => array(),
					'i'      => array(),
				)
			)
		);
		$props = array(
			'class'    => $classes,
			'id'       => sanitize_html_class( $attr['id'] ),
			'title'    => $attr['title'],
			'rel'      => $attr['rel'],
			'style'    => $style,
			'download' => $data['download'],
		);
		$link  = Html::url( $data['url'] ) ? Html::link( $data['url'], $label, $data['new_window'], $props ) : Html::tag( 'span', $props, $label );
		return Html::wrap(
			$base,
			$link,
			array(
				'--sow-align'        => Css::align( $design['align'] ),
				'--sow-mobile-align' => Css::align( $design['mobile_align'] ),
			),
			array( 'data-theme' => $theme )
		);
	}

	private static function child( array $values, bool $portable ): string {
		return Catalog::widget( 'button' )->html( $values, array(), $portable );
	}

	public static function buttons( array $data, bool $portable ): string {
		$html = '';
		foreach ( $data['buttons'] as $item ) {
			$html .= self::child( $item['widget'], $portable );
		}
		$style = array();
		foreach ( array(
			'desktop' => '',
			'mobile'  => 'mobile-',
		) as $device => $prefix ) {
			$settings                              = $data['layout'][ $device ];
			$style[ '--sow-' . $prefix . 'cols' ]  = (int) Values::number( $settings['columns'], 1, 24, 3 );
			$style[ '--sow-' . $prefix . 'gap' ]   = Css::length( $settings['gap'], 2 );
			$style[ '--sow-' . $prefix . 'align' ] = Css::align( $settings['alignment'] );
		}
		return Html::wrap( 'sow-buttons-grid', $html, $style );
	}

	public static function action( array $data, bool $portable ): string {
		$colors = $data['design']['colors'];
		$fonts  = $data['design']['fonts'];
		$layout = $data['design']['layout'];
		$text   = '';
		foreach ( array(
			'title'     => 'title_color',
			'sub_title' => 'subtitle_color',
		) as $key => $color ) {
			if ( $data[ $key ] !== '' ) {
				$style = Css::font( $fonts[ str_replace( '_', '', $key ) . '_font_family' ] ) + array(
					'font-size' => Css::length( $fonts[ str_replace( '_', '', $key ) . '_font_size' ] ),
					'color'     => Css::color( $colors[ $color ] ),
				);
				$text .= Html::tag(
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
		return Html::wrap(
			'sow-cta-base',
			Html::wrap( 'sow-cta-wrapper', $body ),
			array(
				'background-color' => Css::color( $colors['background_color'] ),
				'border-color'     => Css::color( $colors['border_color'] ),
			),
			array(
				'data-align'  => $layout['desktop'],
				'data-mobile' => $layout['mobile'],
			)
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
		$design = $data['design'];
		$links  = '';
		foreach ( $data['networks'] as $index => $network ) {
			$name   = sanitize_key( $network['name'] );
			$solid  = in_array( $name, array( 'envelope', 'rss', 'phone', 'suitcase' ), true );
			$icon   = 'fontawesome-sow-' . ( $solid ? 'fas-' : 'fab-' ) . ( $name === 'skype' ? 'microsoft' : $name );
			$label  = $network['icon_title'] ?: ucfirst( $name );
			$glyph  = $portable ? esc_html( $label ) : ( Icons::render( $icon, array(), $label ) ?: esc_html( $label ) );
			$styles = array(
				'--sow-bg'            => Css::color( $network['button_color'] ),
				'--sow-active-bg'     => Css::color( $network['button_color_hover'] ),
				'--sow-text'          => Css::color( $network['icon_color'] ),
				'--sow-active-text'   => Css::color( $network['icon_color_hover'] ),
				'--sow-border'        => Css::color( $network['border_color'] ),
				'--sow-active-border' => Css::color( $network['border_hover_color'] ),
			);
			foreach ( array(
				'rounding'  => 'border-radius',
				'margin'    => 'margin',
				'padding'   => 'padding',
				'icon_size' => 'font-size',
			) as $setting => $property ) {
				$raw                 = $design[ $setting ];
				$styles[ $property ] = Css::length( is_numeric( $raw ) ? $raw . 'em' : $raw );
			}
			$class  = 'sow-social-media-button sow-social-media-button-' . $name . '-' . $index;
			$links .= Html::link(
				$network['url'],
				$glyph,
				$design['new_window'],
				array(
					'class'      => $class . ( $design['hover'] ? ' ow-button-hover' : '' ),
					'aria-label' => $label,
					'style'      => $styles,
				)
			);
		}
		return Html::title( $data['title'], $args ) . Html::wrap(
			'social-media-button-container',
			$links,
			array(
				'--sow-align'        => Css::align( $design['align'] ),
				'--sow-mobile-align' => Css::align( $design['mobile_align'] ),
			)
		);
	}
}
