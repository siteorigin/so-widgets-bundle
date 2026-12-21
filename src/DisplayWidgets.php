<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Collections;
use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Map;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

trait SiteOrigin_Widget_Panel_Content {
	public function get_widget_form() {
		$fields = parent::get_widget_form();
		// Saved side-specific widths can outlive the add-on that edited them.
		foreach ( $fields['design']['fields'] as $part => $fieldset ) {
			foreach ( array( 'border_width', 'border_hover_width' ) as $width ) {
				if ( isset( $fieldset['fields'][ $width ] ) ) {
					$fields['design']['fields'][ $part ]['fields'][ $width ]['max_lengths'] = 4;
				}
			}
		}
		return $fields;
	}

	public function enqueue_widget_scripts() {
		Assets::frontend( $this->slug );
	}

	public function render_panel_content( $panel, $instance ) {
		echo Collections::panel( $this->slug, (array) $panel, (array) $instance, SiteOrigin\Widgets\Context::portable() );
	}
}

class SiteOrigin_Widget_Accordion_Widget extends SiteOrigin_Bundled_Widget {
	use SiteOrigin_Widget_Panel_Content;

	public function modify_instance( $instance ) {
		// Previous versions of Premium look up an icon slot on every panel,
		// including widgets created before the placement control was added.
		if ( empty( $instance['design']['heading']['title_icon_location'] ) && has_filter( 'siteorigin_widgets_template_variables_sow-accordion' ) ) {
			$instance['design']['heading']['title_icon_location'] = 'left';
		}
		return $instance;
	}
}

class SiteOrigin_Widget_Tabs_Widget extends SiteOrigin_Bundled_Widget {
	use SiteOrigin_Widget_Panel_Content;
}

class SiteOrigin_Widget_Features_Widget extends SiteOrigin_Bundled_Widget {
	public function get_feature_flex_direction( $position, $more_text_bottom_align = false ) {
		if ( $position === 'top' || ( $position === 'bottom' && $more_text_bottom_align ) ) {
			return 'column';
		}
		if ( $position === 'bottom' ) {
			return 'column-reverse';
		}
		return $position === 'right' ? 'row' : 'row-reverse';
	}

	public function calculate_feature_width( $instance ) {
		$count   = (int) Values::number( $instance['per_row'] ?? 3, 1, 24, 3 );
		$spacing = Css::length( $instance['feature_spacing'] ?? '', 2 ) ?: '25px';
		$gaps    = explode( ' ', $spacing );
		return 'calc(' . round( 100 / $count, 3 ) . '% - ' . end( $gaps ) . ')';
	}
}

class SiteOrigin_Widget_Headline_Widget extends SiteOrigin_Bundled_Widget {
	public function get_widget_form() {
		$fields = parent::get_widget_form();
		foreach ( array( 'headline', 'sub_headline', 'divider' ) as $part ) {
			$fields[ $part ]['fields']['margin']['max_lengths'] = 4;
		}
		return $fields;
	}

	public function wrapper_class_filter( $classes, $instance ) {
		$classes = (array) $classes;
		if ( Values::yes( $instance['fittext'] ?? false ) && ! in_array( 'so-widget-fittext-wrapper', $classes, true ) ) {
			$classes[] = 'so-widget-fittext-wrapper';
		}
		return $classes;
	}

	public function wrapper_data_filter( $data, $instance ) {
		if ( Values::yes( $instance['fittext'] ?? false ) ) {
			$data['fit-text-compressor'] = $instance['fittext_compressor'] ?? null;
		}
		return $data;
	}

	protected function wrapper_defaults( $instance ) {
		$instance['fittext_compressor'] = Values::number( $instance['fittext_compressor'] ?? '', 0.1, 5, 0.85 );
		return array(
			'classes' => $this->wrapper_class_filter( array(), $instance ),
			'data'    => $this->wrapper_data_filter( array(), $instance ),
		);
	}

	public function enqueue_widget_scripts( $instance ) {
		Assets::frontend( $this->slug );
	}
}

class SiteOrigin_Widget_PriceTable_Widget extends SiteOrigin_Bundled_Widget {
	public function modify_instance( $instance ) {
		return SiteOrigin\Widgets\Legacy::upgrade( 'price-table', (array) $instance );
	}

	public function get_less_variables( $instance ) {
		return SiteOrigin\Widgets\PriceStyle::values( (array) $instance );
	}

	public function get_column_classes( $column, $i, $columns ) {
		return Collections::columnClasses( (array) $column, (int) $i, count( (array) $columns ) );
	}

	public function column_image( $column ) {
		echo Collections::columnImage( (array) $column );
	}
}

class SiteOrigin_Widgets_Testimonials_Widget extends SiteOrigin_Bundled_Widget {
	public function testimonial_user_image( $image_id, $design, $image_fallback = false ) {
		$portrait = SiteOrigin\Widgets\Testimonials::image( $image_id, (array) $design, $image_id ? '' : $image_fallback );
		return $portrait ?: null;
	}

	public function testimonial_wrapper_class( $design ) {
		return Collections::testimonialClasses( (array) $design );
	}
}

class SiteOrigin_Widget_GoogleMap_Widget extends SiteOrigin_Bundled_Widget {
	public function add_location_field_path( $class_paths ) {
		$paths   = (array) $class_paths;
		$paths[] = SOW_BUNDLE_DIR . 'src/fields/';
		return array_values( array_unique( $paths ) );
	}

	public function get_template_variables( $instance, $args ) {
		$portable = ! empty( $args['sow_portable'] ) || SiteOrigin\Widgets\Context::portable();
		$input    = isset( $args['instance'] ) ? (array) $instance : $this->add_defaults( $this->form_options(), $instance );
		return SiteOrigin\Widgets\MapTemplate::export( $input, $this->get_global_settings(), $portable );
	}

	public static function script_map_data( $map_data ) {
		$map = (array) $map_data;
		if ( isset( $map['address'] ) ) {
			$map['address'] = Map::plain( $map['address'] );
		}
		foreach ( (array) ( $map['markerPositions'] ?? array() ) as $i => $marker ) {
			if ( isset( $marker['place'] ) ) {
				$map['markerPositions'][ $i ]['place'] = Map::plain( $marker['place'] );
			}
		}
		foreach ( array( 'origin', 'destination' ) as $property ) {
			if ( isset( $map['directions'][ $property ] ) ) {
				$map['directions'][ $property ] = Map::plain( $map['directions'][ $property ] );
			}
		}
		foreach ( (array) ( $map['directions']['waypoints'] ?? array() ) as $i => $stop ) {
			if ( isset( $stop['location'] ) ) {
				$map['directions']['waypoints'][ $i ]['location'] = Map::plain( $stop['location'] );
			}
		}
		return $map;
	}

	public function get_map_type( $instance ) {
		return ( $instance['settings']['map_type'] ?? '' ) === 'static' ? 'static' : 'interactive';
	}

	public function enqueue_widget_scripts( $instance ) {
		Assets::frontend( $this->slug );
	}

	public static function get_api_key( $instance ) {
		$widget = Catalog::widget( 'google-map' );
		return $widget ? Values::text( $widget->get_global_settings( 'api_key' ) ) : '';
	}
}
