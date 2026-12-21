<?php

use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Media;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Publish the historical presentation data for themes, without executing LESS. */
class SiteOrigin_Widget_Button_Widget extends SiteOrigin_Bundled_Widget {
	public function get_less_variables( $instance ) {
		$design = (array) ( $instance['design'] ?? array() );
		$icon   = (array) ( $instance['button_icon'] ?? array() );
		$font   = siteorigin_widget_get_font( $design['font'] ?? '' );
		$base   = Css::color( $design['button_color'] ?? '' );
		$text   = Css::color( $design['text_color'] ?? '' );
		$vars   = array(
			'button_width'           => Css::length( $design['width'] ?? '' ),
			'button_color'           => $base,
			'text_color'             => $text,
			'icon_size'              => Css::length( $design['icon_size'] ?? '1.3em' ),
			'hover_text_color'       => Css::color( $design['hover_text_color'] ?? '' ) ?: $text,
			'hover_background_color' => Css::color( $design['hover_background_color'] ?? '' ) ?: $base,
			'font_size'              => Css::length( $design['font_size'] ?? '1em' ),
			'rounding'               => Css::length( $design['rounding'] ?? '0.25em', 4 ),
			'padding'                => Css::length( $design['padding'] ?? '1em' ),
			'has_text'               => strlen( Values::text( $instance['text'] ?? '' ) ) ? 'true' : 'false',
			'responsive_breakpoint'  => $this->get_global_settings( 'responsive_breakpoint' ),
			'align'                  => $design['align'] ?? 'center',
			'mobile_align'           => $design['mobile_align'] ?? $design['align'] ?? 'center',
			'has_button_icon'        => ! empty( $icon['icon_selected'] ) || ! empty( $icon['icon'] ) ? 'true' : 'false',
			'button_font'            => $font['family'] ?? 'default',
		);
		if ( ! empty( $font['weight_raw'] ) ) {
			$vars['button_font_weight'] = $font['weight_raw'];
		}
		if ( ! empty( $font['style'] ) ) {
			$vars['button_font_style'] = $font['style'];
		}
		return $vars;
	}

	public function get_template_variables( $instance, $args ) {
		$details = (array) ( $instance['attributes'] ?? array() );
		$icon    = (array) ( $instance['button_icon'] ?? array() );
		$design  = (array) ( $instance['design'] ?? array() );
		$place   = Values::choices( $icon['icon_placement'] ?? '', array( 'left', 'right', 'top', 'bottom' ), 'left' );
		$classes = trim( Values::text( $details['classes'] ?? '' ) . ' sowb-button ow-icon-placement-' . $place );
		$attrs   = array( 'class' => $classes . ( ! empty( $design['hover'] ) ? ' ow-button-hover' : '' ) );
		if ( ! empty( $instance['new_window'] ) ) {
			$attrs['target'] = '_blank';
			$attrs['rel']    = 'noopener noreferrer';
		}
		if ( ! empty( $details['rel'] ) ) {
			$attrs['rel'] = trim( ( $attrs['rel'] ?? '' ) . ' ' . Values::text( $details['rel'] ) );
		}
		if ( ! empty( $instance['download'] ) ) {
			$attrs['download'] = null;
		}
		foreach ( array( 'id', 'title' ) as $key ) {
			if ( isset( $details[ $key ] ) && $details[ $key ] !== '' ) {
				$attrs[ $key ] = Values::text( $details[ $key ] );
			}
		}
		$destination = Values::text( $instance['url'] ?? '' );
		return array(
			'button_attributes' => (array) apply_filters( 'siteorigin_widgets_button_attributes', $attrs, $instance ),
			'href'              => Values::shortcodeLink( $destination ) ? $destination : Html::url( $destination ),
			// Retain the public key. Inline event handlers are not a content field.
			'on_click'          => '',
			'align'             => $design['align'] ?? 'center',
			'icon_image_url'    => Media::source( $icon['icon'] ?? '', $icon['icon_fallback'] ?? '' ),
			'icon'              => $icon['icon_selected'] ?? '',
			'icon_color'        => $icon['icon_color'] ?? '',
			'text'              => $instance['text'] ?? '',
		);
	}
}

class SiteOrigin_Widget_Button_Grid_Widget extends SiteOrigin_Bundled_Widget {
	private $alignments = array();

	public function get_style_name( $instance ) {
		return 'default';
	}

	public function get_widget_form() {
		$form = parent::get_widget_form();
		$form['buttons']['fields']['widget']['form_filter'] = array( $this, 'filter_buttons_widget_form' );
		return $form;
	}

	public function filter_buttons_widget_form( $form_fields ) {
		foreach ( array( 'align', 'mobile_align' ) as $field ) {
			if ( isset( $form_fields['design']['fields'][ $field ] ) ) {
				$form_fields['design']['fields'][ $field ]['default']            = 'default';
				$form_fields['design']['fields'][ $field ]['options']['default'] = __( 'Default', 'so-widgets-bundle' );
			}
		}
		return $form_fields;
	}

	public function get_less_variables( $instance ) {
		$layout = $instance['layout'] ?? array();
		$vars   = array( 'responsive_breakpoint' => $this->get_global_settings( 'responsive_breakpoint' ) );
		foreach ( array( 'desktop', 'mobile' ) as $device ) {
			$vars[ $device . '_gap' ] = Css::length( $layout[ $device ]['gap'] ?? '20px 20px', 2 );
		}
		foreach ( array( 'desktop', 'mobile' ) as $device ) {
			$vars[ $device . '_columns' ]   = (int) Values::number( $layout[ $device ]['columns'] ?? 3, 1, 24, 3 );
			$vars[ $device . '_alignment' ] = Css::align( $layout[ $device ]['alignment'] ?? '', 'center' );
		}
		return $vars;
	}

	/** Resolve one child at a time. Never expose the grid's overrides to a sibling widget. */
	public function child_design( array $design, array $grid ): array {
		$previous         = $this->alignments;
		$this->alignments = array(
			'align'        => Css::align( $design['align'] ?? '' ) ?: Css::align( $grid['desktop_alignment'] ?? '', 'center' ),
			'mobile_align' => Css::align( $design['mobile_align'] ?? '' ) ?: Css::align( $grid['mobile_alignment'] ?? '', 'center' ),
		);
		if ( \SiteOrigin\Widgets\Context::legacy() ) {
			// The original grid assigned the desktop class to each button.
			// Its phone rule applied only when the child selector matched.
			$desktop                   = Css::align( $grid['desktop_alignment'] ?? '', 'center' );
			$selected                  = $design['align'] ?? 'default';
			$phone                     = $design['mobile_align'] ?? 'default';
			$this->alignments['align'] = $desktop;
			if ( $selected !== 'default' && ( $selected !== $desktop || $phone === '' ) ) {
				$this->alignments['mobile_align'] = $desktop;
			}
		}
		try {
			return $this->override_button_less_variables( $design, array( 'design' => $design ), $this );
		} finally {
			$this->alignments = $previous;
		}
	}

	public function override_button_less_variables( $vars, $instance, $widget ) {
		return $this->alignments + (array) $vars;
	}

	public function override_button_variables( $vars ) {
		$vars['align'] = $this->alignments['align'] ?? 'center';
		return $vars;
	}

	public function remove_hooks() {
		remove_filter( 'siteorigin_widgets_less_variables_sow-button', array( $this, 'override_button_less_variables' ) );
		remove_filter( 'siteorigin_widgets_template_variables_sow-button', array( $this, 'override_button_variables' ) );
		remove_action( 'siteorigin_widgets_after_widget_sow-button-grid', array( $this, 'remove_hooks' ) );
	}
}
class SiteOrigin_Widget_Cta_Widget extends SiteOrigin_Bundled_Widget {
	public function initialize() {
		add_filter( 'siteorigin_widgets_google_font_fields_sow-cta', array( $this, 'add_google_font_fields' ), 10, 3 );
	}

	public function get_style_name( $instance ) {
		return 'default';
	}

	public function add_google_font_fields( $fields, $instance, $widget ) {
		foreach ( array( 'title', 'subtitle' ) as $part ) {
			$font = Values::text( $instance['design']['fonts'][ $part . '_font_family' ] ?? '' );
			if ( $font !== '' && $font !== 'default' && ! in_array( $font, $fields, true ) ) {
				$fields[] = $font;
			}
		}
		return $fields;
	}

	public function get_less_variables( $instance ) {
		$design = $instance['design'] ?? array();
		$colors = $design['colors'] ?? array();
		$fonts  = $design['fonts'] ?? array();
		$vars   = array(
			'border_color'          => Css::color( $colors['border_color'] ?? '#e3e3e3' ),
			'background_color'      => Css::color( $colors['background_color'] ?? '#f8f8f8' ),
			'title_color'           => Css::color( $colors['title_color'] ?? '' ),
			'subtitle_color'        => Css::color( $colors['subtitle_color'] ?? '' ),
			'button_align'          => $design['layout']['desktop'] ?? 'right',
			'mobile_button_align'   => $design['layout']['mobile'] ?? 'right',
			'responsive_breakpoint' => $this->get_global_settings( 'responsive_breakpoint' ),
		);
		foreach ( array( 'title', 'subtitle' ) as $part ) {
			$font = siteorigin_widget_get_font( $fonts[ $part . '_font_family' ] ?? '' );
			if ( ( $font['family'] ?? 'default' ) !== 'default' ) {
				$vars[ $part . '_font_family' ] = $font['family'];
				if ( ! empty( $font['weight'] ) ) {
					$vars[ $part . '_font_weight' ] = $font['weight'];
				}
			}
			$size = Css::length( $fonts[ $part . '_font_size' ] ?? '' );
			if ( $size !== '' ) {
				$vars[ $part . '_font_size' ] = $size;
			}
		}
		return $vars;
	}

	public function get_template_variables( $instance, $args ) {
		return array(
			'title'         => $instance['title'] ?? '',
			'sub_title'     => $instance['sub_title'] ?? '',
			'button'        => $instance['button'] ?? null,
			'title_tag'     => Html::heading( $instance['design']['fonts']['title_tag'] ?? '', 'h4' ),
			'sub_title_tag' => Html::heading( $instance['design']['fonts']['sub_title_tag'] ?? '', 'h5' ),
		);
	}
}
class SiteOrigin_Widget_SocialMediaButtons_Widget extends SiteOrigin_Bundled_Widget {
	public static function network_defaults() {
		static $defaults;
		if ( $defaults === null ) {
			$defaults = json_decode( file_get_contents( SOW_BUNDLE_DIR . 'widgets/social-media-buttons/data/defaults.json' ), true );
		}
		$names    = SiteOrigin\Widgets\Catalog::schema( 'social-media-buttons' )['networks']['fields']['name']['options'];
		$networks = array();
		foreach ( $names as $slug => $label ) {
			if ( isset( $defaults[ $slug ] ) ) {
				$networks[ $slug ] = array( 'label' => $label ) + $defaults[ $slug ];
			}
		}
		$networks['rss']['base_url'] = get_feed_link( 'rss' );
		return $networks;
	}

	public function get_javascript_variables() {
		return array( 'networks' => self::network_defaults() );
	}

	public function get_widget_form() {
		$form    = parent::get_widget_form();
		$choices = array();
		foreach ( $this->get_javascript_variables()['networks'] as $id => $info ) {
			$choices[ $id ] = array(
				'url'          => $info['base_url'],
				'icon_color'   => $info['icon_color'],
				'button_color' => $info['button_color'],
			);
		}
		$form['networks']['fields']['name']['presets']         = $choices;
		$form['networks']['fields']['name']['preserve_custom'] = true;
		return (array) apply_filters( 'sow_social_media_buttons_form_options', $form );
	}

	public function get_style_name( $instance ) {
		return Values::choices( $instance['design']['theme'] ?? '', array( 'atom', 'flat', 'wire' ), 'atom' );
	}

	public function modify_instance( $instance ) {
		$instance = SiteOrigin\Widgets\Legacy::upgrade( 'social-media-buttons', (array) $instance );
		foreach ( $instance['networks'] ?? array() as $i => $item ) {
			$name = sanitize_key( Values::text( $item['name'] ?? '' ) );
			if ( $name !== '' ) {
				$instance['networks'][ $i ]['icon_name'] = self::network_icon( $name );
			}
		}
		return $instance;
	}

	public static function network_icon( $name ) {
		$solid   = in_array( $name, array( 'envelope', 'mail', 'rss', 'phone', 'suitcase' ), true );
		$aliases = array(
			'mail'            => 'envelope',
			'skype'           => 'microsoft',
			'twitter-classic' => 'twitter',
			'telegram-plane'  => 'telegram',
			'vimeo-square'    => 'square-vimeo',
		);
		return 'fontawesome-sow-' . ( $solid ? 'fas-' : 'fab-' ) . ( $aliases[ $name ] ?? $name );
	}

	/** A network may appear more than once. Its suffix counts only that network. */
	private function networks( array $instance ): array {
		$items    = (array) apply_filters( 'sow_social_media_buttons_networks', $instance['networks'] ?? array(), $instance );
		$counts   = array();
		$networks = array();
		foreach ( $items as $item ) {
			$name = sanitize_key( Values::text( $item['name'] ?? '' ) );
			if ( $name === '' || ! is_array( $item ) ) {
				continue;
			}
			$index                  = $counts[ $name ] ?? 0;
			$item['css_class_name'] = $name . '-' . $index;
			$counts[ $name ]        = $index + 1;
			$networks[]             = $item;
		}
		return $networks;
	}

	public function get_template_variables( $instance, $args ) {
		return array( 'networks' => $this->networks( (array) $instance ) );
	}

	public function get_less_variables( $instance ) {
		$design = $instance['design'] ?? array();
		$align  = Css::align( $design['align'] ?? '', 'left' );
		$margin = Values::number( $design['margin'] ?? 0.1, 0, 20, 0.1 );
		$space  = $margin . 'em';
		$side   = $align === 'center' ? ( $margin / 2 ) . 'em' : $space;
		$edges  = array( $space, $align === 'right' ? '0' : $side, $space, $align === 'left' ? '0' : $side );
		if ( SiteOrigin\Widgets\Context::legacy() && '' === ( $design['align'] ?? null ) ) {
			$edges = array( $space );
		}
		return array(
			'icon_size'             => Values::number( $design['icon_size'] ?? 1, 0, 20, 1 ) . 'em',
			'rounding'              => Values::number( $design['rounding'] ?? 0.25, 0, 20, 0.25 ) . 'em',
			'padding'               => Values::number( $design['padding'] ?? 1, 0, 20, 1 ) . 'em',
			'align'                 => $align,
			'mobile_align'          => Css::align( $design['mobile_align'] ?? '', $align ),
			'responsive_breakpoint' => $this->get_global_settings( 'responsive_breakpoint' ),
			'margin'                => implode( ' ', $edges ),
		);
	}

	/** Honor subclass selection while checking each emitted token separately. */
	protected function less_check_network( $network ) {
		return (bool) preg_match( '/^[a-z0-9_-]+-\d+$/D', Values::text( $network['css_class_name'] ?? '' ) );
	}

	public function less_generate_calls_to( $instance, $args ) {
		$name = Values::text( $args[0] ?? '' );
		if ( $name !== '' && ! preg_match( '/^[.#]?[a-z_-][a-z0-9_-]*$/iD', $name ) ) {
			return '';
		}
		$lines = array();
		$wire  = $this->get_style_name( $instance ) === 'wire';
		foreach ( $this->networks( (array) $instance ) as $network ) {
			if ( ! $this->less_check_network( $network ) ) {
				continue;
			}
			$parts   = array( '@name:' . sanitize_key( $network['css_class_name'] ) );
			$color   = Css::color( $network['icon_color'] ?? '' );
			$base    = Css::color( $network['button_color'] ?? '' );
			$palette = array(
				'icon_color'         => $color,
				'button_color'       => $base,
				'icon_color_hover'   => Css::color( $network['icon_color_hover'] ?? '' ) ?: $color,
				'button_color_hover' => Css::color( $network['button_color_hover'] ?? '' ) ?: $base,
			);
			if ( $wire ) {
				$palette['border_color']       = Css::color( $network['border_color'] ?? '' );
				$palette['border_hover_color'] = Css::color( $network['border_hover_color'] ?? '' ) ?: $palette['border_color'];
			}
			foreach ( $palette as $key => $value ) {
				if ( $value !== '' ) {
					$parts[] = '@' . $key . ':' . $value;
				}
			}
			$lines[] = $name . '( ' . implode( ', ', $parts ) . ');';
		}
		return implode( "\n", $lines );
	}
}
