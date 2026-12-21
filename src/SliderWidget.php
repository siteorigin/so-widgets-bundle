<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Slides;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Slider extensions can override the background descriptor and emit foreground
 * content. Both APIs share the same renderer as the block and classic previews.
 */
abstract class SiteOrigin_Widget_Base_Slider extends SiteOrigin_Bundled_Widget {
	public function register_cycle_swipe() {
		Assets::frontend( 'slider' );
	}

	public function control_form_fields() {
		return Catalog::schema( 'slider' )['controls']['fields'];
	}

	public function video_form_fields() {
		return Catalog::schema( 'slider' )['frames']['fields']['background_videos']['fields'];
	}

	public function get_settings_form() {
		return Catalog::schema( 'slider', 'settings' );
	}

	public function slider_settings( $controls ) {
		$defaults = $this->add_defaults( $this->control_form_fields(), $controls );
		return array(
			'pagination'              => ! isset( $defaults['pagination'] ) || Values::yes( $defaults['pagination'] ),
			'speed'                   => (int) Values::number( $defaults['speed'], 0, 60000, 400 ),
			'timeout'                 => (int) Values::number( $defaults['timeout'], 0, 3600000, 8000 ),
			'paused'                  => ! Values::yes( $defaults['autoplay'] ),
			'pause_on_hover'          => Values::yes( $defaults['autoplay_hover'] ),
			'swipe'                   => Values::yes( $defaults['swipe'] ),
			'nav_always_show_desktop' => $defaults['nav_always_show_desktop'],
			'nav_always_show_mobile'  => $defaults['nav_always_show_mobile'],
			'breakpoint'              => Css::length( $this->get_global_settings( 'responsive_breakpoint' ) ) ?: '780px',
			'unmute'                  => Values::yes( $defaults['unmute'] ),
			'anchor'                  => $defaults['anchor'] ?? null,
		);
	}

	public function widget_form( $form_options ) {
		return (array) $form_options + array( 'controls' => Catalog::schema( 'slider' )['controls'] );
	}

	public function render_template( $controls, $frames, $layout = array() ) {
		$this->render_template_part( 'all', $controls, $frames, $layout );
	}

	public function render_template_part( $part, $controls, $frames, $layout = array() ) {
		$slug = $this->slug ?: 'slider';
		$data = $this->add_defaults(
			Catalog::schema( $slug ),
			array(
				'frames'   => $frames,
				'controls' => $controls,
				'layout'   => $layout,
			)
		);
		echo Slides::slider( $slug, $data, false, $this, $part );
	}

	public function get_frame_background( $i, $frame ) {
		return Slides::background( (array) $frame );
	}

	public function render_frame( $i, $frame, $controls ) {
		echo Slides::frame( $this->slug ?: 'slider', $frame, $controls, $i, false, $this );
	}

	abstract public function render_frame_contents( $i, $frame );

	public function video_code( $videos, $classes = array(), $controls = array() ) {
		echo Slides::videos( array( 'videos' => $videos ) + (array) $controls, (array) $classes );
	}

	public function add_default_measurement_unit( $val ) {
		return is_numeric( $val ) ? $val . 'px' : $val;
	}

	public function get_less_variables( $instance ) {
		$controls = $instance['controls'] ?? array();
		$desktop  = $instance['layout']['desktop'] ?? ( $instance['design'] ?? array() );
		$mobile   = $instance['layout']['mobile'] ?? ( $instance['design'] ?? array() );
		$vars     = array(
			'nav_color_hex'           => $controls['nav_color_hex'] ?? '',
			'nav_size'                => $controls['nav_size'] ?? '',
			'nav_align'               => $controls['nav_align'] ?? 'right',
			'slide_height'            => $desktop['height'] ?? '',
			'slide_height_responsive' => $mobile['height_responsive'] ?? '',
			'responsive_breakpoint'   => $this->slider_settings( $controls )['breakpoint'],
		);
		foreach ( array( 'padding', 'padding_extra_top', 'padding_sides', 'width' ) as $key ) {
			if ( isset( $desktop[ $key ] ) ) {
				$vars[ 'slide_' . $key ] = $this->add_default_measurement_unit( $desktop[ $key ] );
			}
			if ( isset( $mobile[ $key ] ) ) {
				$vars[ 'slide_' . $key . '_responsive' ] = $this->add_default_measurement_unit( $mobile[ $key ] );
			}
		}
		$vars                    += (array) ( $instance['design'] ?? array() );
		$vars['vertically_align'] = ! empty( $instance['layout']['vertically_align'] ) ? 'true' : 'false';
		return $this->add_less_variables( $vars, $instance, $this );
	}

	public function add_less_variables( $less_variables, $instance, $widget ) {
		if ( $widget instanceof self && ! empty( $instance['controls']['unmute'] ) ) {
			$less_variables['unmute_position'] = $instance['controls']['unmute_position'] ?? 'top_right';
		}
		return $less_variables;
	}

	/** The responsive unmute styles now live in the shared front-end sheet. */
	public function add_unmute_less( $less, $vars, $instance, $widget ) {
		if ( $widget instanceof self && ! empty( $instance['controls']['unmute'] ) ) {
			Assets::frontend( 'slider' );
		}
		return $less;
	}
}

class SiteOrigin_Widget_Slider_Widget extends SiteOrigin_Widget_Base_Slider {
	public function render_frame_contents( $i, $frame ) {
		echo Slides::foreground( $frame, $i );
	}
}

class SiteOrigin_Widget_Hero_Widget extends SiteOrigin_Widget_Base_Slider {
	public function get_widget_form() {
		$form = parent::get_widget_form();
		$form['frames']['fields']['buttons']['fields']['button']['form_filter'] = array( $this, 'filter_button_widget_form' );
		return $form;
	}

	public function filter_button_widget_form( $form_fields ) {
		unset( $form_fields['design']['fields']['align'], $form_fields['design']['fields']['mobile_align'] );
		return $form_fields;
	}

	public function render_frame_contents( $i, $frame ) {
		echo $this->process_content( $frame['content'] ?? '', $frame );
	}

	public function process_content( $content, $frame ) {
		$frame['content'] = $content;
		return Slides::hero( $frame, false );
	}

	protected function wrapper_defaults( $instance ) {
		return array(
			'classes' => $this->wrapper_class_filter( array(), $instance ),
			'data'    => $this->wrapper_data_filter( array(), $instance ),
		);
	}

	public function wrapper_class_filter( $classes, $instance ) {
		if ( ! empty( $instance['design']['fittext'] ) ) {
			$classes[] = 'so-widget-fittext-wrapper';
		}
		return $classes;
	}

	public function wrapper_data_filter( $data, $instance ) {
		if ( ! empty( $instance['design']['fittext'] ) ) {
			$data['fit-text-compressor'] = Values::number( $instance['design']['fittext_compressor'] ?? '', 0.1, 5, 0.85 );
		}
		return $data;
	}

	public function enqueue_widget_scripts( $instance ) {
		Assets::frontend( 'hero' );
	}
}

class SiteOrigin_Widget_LayoutSlider_Widget extends SiteOrigin_Widget_Base_Slider {
	public function register_shortcode_script() {
		Assets::frontend( 'layout-slider' );
	}

	public function add_shortcode( $atts ) {
		$atts  = shortcode_atts(
			array(
				'slide' => 'next',
				'label' => '',
			),
			$atts,
			'slide_control'
		);
		$slide = sanitize_key( $atts['slide'] );
		if ( ! in_array( $slide, array( 'prev', 'previous', 'next' ), true ) && ! ctype_digit( $slide ) ) {
			$slide = 'next';
		}
		$label = $atts['label'];
		if ( $label === '' ) {
			if ( ctype_digit( $slide ) ) {
				/* translators: %d is a slide number. */
				$label = sprintf( __( 'Show slide %d', 'so-widgets-bundle' ), (int) $slide );
			} else {
				$label = $slide === 'next' ? __( 'Next slide', 'so-widgets-bundle' ) : __( 'Previous slide', 'so-widgets-bundle' );
			}
		}
		return Html::tag(
			'a',
			array(
				'class' => 'sow-slide-control',
				'href'  => '#' . $slide,
				'role'  => 'button',
			),
			esc_html( $label )
		);
	}

	public function render_frame_contents( $i, $frame ) {
		echo $this->process_content( $frame['content'] ?? array(), $frame );
	}

	/** Only register the shortcode while rendering a layout slider, including nested layouts. */
	public function process_content( $content, $frame ) {
		global $shortcode_tags;
		$previous = $shortcode_tags['slide_control'] ?? null;
		add_shortcode( 'slide_control', array( $this, 'add_shortcode' ) );
		try {
			return Slides::nested( $content, false );
		} finally {
			if ( $previous !== null ) {
				add_shortcode( 'slide_control', $previous );
			} else {
				remove_shortcode( 'slide_control' );
			}
		}
	}
}
