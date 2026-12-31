<?php

use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Measurement;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Field objects serve PHP extensions. The editor receives the same definitions
 * as plain data so dynamic and nested fields use the same validation rules.
 */
abstract class SiteOrigin_Widget_Field_Base {
	protected $base_name;
	protected $element_id;
	protected $element_name;
	protected $field_options;
	protected $for_widget;
	protected $parent_container;
	protected $old_value;
	protected $type                 = 'text';
	protected $javascript_variables = array();
	protected $label                = '';
	protected $description          = '';
	protected $default              = '';
	protected $required             = false;
	protected $optional             = false;
	protected $sanitize;
	protected $is_container          = false;
	protected $input_css_classes     = array();
	protected $state_emitter         = array();
	protected $state_handler         = array();
	protected $state_handler_initial = array();

	public function __construct( $base_name, $element_id, $element_name, $field_options, $for_widget = null, $parent_container = array() ) {
		$this->base_name        = $base_name;
		$this->element_id       = $element_id;
		$this->element_name     = $element_name;
		$this->for_widget       = $for_widget;
		$this->parent_container = $parent_container;
		$this->field_options    = (array) $field_options + (array) $this->get_default_options();
		foreach ( $this->field_options as $name => $value ) {
			if ( ! is_string( $name ) || ! property_exists( $this, $name ) ||
				in_array( $name, array( 'for_widget', 'parent_container', 'base_name', 'element_id', 'element_name', 'old_value', 'field_options' ), true ) ) {
				continue;
			}
			$property = new ReflectionProperty( $this, $name );
			if ( ! $property->isPrivate() && ! $property->isStatic() ) {
				$this->{$name} = $value;
			}
		}
		$this->initialize();
	}

	public function __get( $name ) {
		return $this->{$name} ?? $this->field_options[ $name ] ?? null;
	}

	public function __isset( $name ) {
		return isset( $this->{$name} ) || isset( $this->field_options[ $name ] );
	}

	protected function initialize() {}

	protected function get_default_options() {
		return array();
	}

	protected function get_label_classes( $value, $instance ) {
		return array( 'siteorigin-widget-field-label' );
	}

	protected function get_description_classes() {
		return array( 'description' );
	}

	public function render( $value, $instance = array() ) {
		$value = $value ?? $this->default;
		$this->render_before_field( $value, $instance );
		$this->render_field_label( $value, $instance );
		$this->render_field( $value, $instance );
		$this->render_field_description();
		$this->render_after_field( $value, $instance );
	}

	protected function render_before_field( $value, $instance ) {
		echo '<div class="siteorigin-widget-field siteorigin-widget-field-' . esc_attr( sanitize_html_class( $this->type ) ) . '">';
	}

	protected function render_after_field( $value, $instance ) {
		echo '</div>';
	}

	protected function render_field_label( $value, $instance ) {
		if ( $this->label ) {
			echo Html::tag(
				'label',
				array(
					'for'   => $this->element_id,
					'class' => $this->get_label_classes( $value, $instance ),
				),
				wp_kses_post( $this->label )
			);
		}
	}

	protected function render_field_description() {
		if ( $this->description ) {
			echo Html::tag( 'p', array( 'class' => $this->get_description_classes() ), wp_kses_post( $this->description ) );
		}
	}

	protected function render_CSS_classes( $CSS_classes ) {
		echo trim( Html::attrs( array( 'class' => (array) $CSS_classes ) ) );
	}

	protected function render_field( $value, $instance ) {
		$options = $this->field_options;
		$type    = $this->type;
		$attrs   = array(
			'id'       => $this->element_id,
			'name'     => $this->element_name,
			'required' => (bool) $this->required,
			'class'    => (array) $this->input_css_classes,
		);
		if ( $type === 'checkbox' || $type === 'toggle' ) {
			echo '<input' . Html::attrs(
				array(
					'type'    => 'checkbox',
					'checked' => Values::yes( $value ),
					'value'   => '1',
				) + $attrs
			) . '>';
		} elseif ( isset( $options['options'] ) ) {
			if ( $this instanceof SiteOrigin_Widget_Field_Select || in_array( $type, array( 'select', 'multi-select' ), true ) ) {
				$attrs['class'] = array_unique(
					array_merge( array( 'siteorigin-widget-input', 'siteorigin-widget-input-select' ), Assets::selectClasses( array( 'input_css_classes' => $this->input_css_classes ) + $options ) )
				);
			}
			$multiple = ! empty( $options['multiple'] ) || in_array( $type, array( 'checkboxes', 'multi-select', 'order' ), true );
			if ( $multiple ) {
				$attrs['name']    .= '[]';
				$attrs['multiple'] = true;
			}
			$values  = array_map( array( Values::class, 'text' ), (array) $value );
			$choices = '';
			foreach ( (array) $options['options'] as $id => $label ) {
				$choices .= '<option value="' . esc_attr( $id ) . '" ' . selected( in_array( (string) $id, $values, true ), true, false ) . '>' . esc_html( Values::text( $label ) ) . '</option>';
			}
			echo Html::tag( 'select', $attrs, $choices );
		} else {
			$text = is_array( $value ) ? wp_json_encode( $value, JSON_HEX_AMP ) : Values::text( $value );
			echo '<input type="text" value="' . esc_attr( $text ) . '"' . Html::attrs( $attrs ) . '>';
		}
	}

	public function sanitize( $value, $instance = array(), $old_value = null ) {
		$outer           = $this->old_value;
		$this->old_value = $old_value;
		try {
			$clean = $this->sanitize_field_input( $value, $instance );
			return SiteOrigin_Widget_Field_Factory::filter_value( $clean, $this->sanitize, $old_value );
		} finally {
			$this->old_value = $outer;
		}
	}

	protected function sanitize_field_input( $value, $instance ) {
		$options = $this->field_options;
		unset( $options['sanitize'] );
		return Values::field( $value, $options, $this->old_value );
	}

	public function recursive_sanitize( $value ) {
		return Values::safeTree( $value );
	}

	public function sanitize_instance( $instance ) {
		return $instance;
	}

	public function get_related_instance_keys() {
		return array();
	}

	public function get_javascript_variables() {
		return $this->javascript_variables;
	}

	public function enqueue_scripts() {
		Assets::editor();
	}

	protected function local_name( $path ) {
		$segments = explode( '][', trim( $path, '[]' ) );
		return end( $segments );
	}
}

abstract class SiteOrigin_Widget_Field_Text_Input_Base extends SiteOrigin_Widget_Field_Base {
	protected function get_input_classes() {
		return array_merge( array( 'widefat' ), (array) $this->input_css_classes );
	}

	protected function get_input_data_attributes() {
		return array();
	}

	protected function get_input_attributes() {
		return array_intersect_key( $this->field_options, array_flip( array( 'placeholder', 'min', 'max', 'step', 'maxlength', 'rows', 'autocomplete' ) ) );
	}

	protected function render_data_attributes( $data_attributes ) {
		foreach ( (array) $data_attributes as $name => $value ) {
			echo Html::attrs( array( 'data-' . sanitize_key( $name ) => $value ) );
		}
	}

	protected function render_attributes( $attributes ) {
		echo Html::attrs( (array) $attributes );
	}

	protected function render_field( $value, $instance ) {
		$tag = in_array( $this->type, array( 'textarea', 'code', 'tinymce' ), true ) ? 'textarea' : 'input';
		echo '<' . $tag;
		$this->render_attributes(
			array(
				'id'       => $this->element_id,
				'name'     => $this->element_name,
				'class'    => $this->get_input_classes(),
				'required' => (bool) $this->required,
			) + $this->get_input_attributes()
		);
		$this->render_data_attributes( $this->get_input_data_attributes() );
		if ( $tag === 'textarea' ) {
			echo '>' . esc_textarea( Values::text( $value ) ) . '</textarea>';
		} else {
			$type = $this->type === 'number' ? 'number' : 'text';
			echo ' type="' . esc_attr( $type ) . '" value="' . esc_attr( Values::text( $value ) ) . '">';
		}
	}
}

abstract class SiteOrigin_Widget_Field_Container_Base extends SiteOrigin_Widget_Field_Base {
	protected $is_container = true;
	protected $fields       = array();

	protected function create_and_render_sub_fields( $values, $parent_container = null, $is_template = false ) {
		if ( ! $this->for_widget ) {
			return;
		}
		$parent   = $parent_container ?? $this->parent_container;
		$parent[] = array(
			'name' => $this->base_name,
			'type' => $this->type,
		);
		$factory  = SiteOrigin_Widget_Field_Factory::single();
		foreach ( Values::children( $this->field_options, $this->for_widget ) as $key => $definition ) {
			$control = $factory->create_field( $key, $definition, $this->for_widget, $parent, $is_template );
			$control->render( $values[ $key ] ?? null, $values );
		}
	}

	protected function render_field( $value, $instance ) {
		if ( $this->type === 'repeater' ) {
			foreach ( Values::data( $value ) as $row ) {
				$this->create_and_render_sub_fields( Values::data( $row ) );
			}
		} else {
			$this->create_and_render_sub_fields( Values::data( $value ) );
		}
	}

	protected function sanitize_field_input( $value, $instance ) {
		$options = $this->field_options;
		unset( $options['sanitize'] );
		$clean = Values::clean( array( 'group' => $options ), array( 'group' => $value ), array( 'group' => $this->old_value ) );
		return $clean['group'] ?? array();
	}
}

class SiteOrigin_Widget_Field_Autocomplete extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected function get_default_options() {
		return array(
			'type'     => 'autocomplete',
			'source'   => 'posts',
			'multiple' => true,
		) + parent::get_default_options();
	}

	protected function get_input_classes() {
		return array_merge( parent::get_input_classes(), array( 'siteorigin-widget-input', 'siteorigin-widget-autocomplete-input', 'sowb-value' ) );
	}

	protected function render_field( $value, $instance ) {
		$options = Assets::autocomplete( $this->field_options );
		echo '<div' . Html::attrs(
			array(
				'class'                => 'sowb-mount siteorigin-widget-field-type-autocomplete siteorigin-widget-field-' . sanitize_html_class( $this->base_name ),
				'data-sow-type'        => 'autocomplete',
				'data-search-settings' => wp_json_encode( $options, JSON_HEX_AMP ),
			)
		) . '>';
		parent::render_field( Values::selection( $value ), $instance );
		echo '<div class="sowb-fields-root sowb-fields"></div></div>';
	}
}
class SiteOrigin_Widget_Field_Builder extends SiteOrigin_Widget_Field_Base {
	protected function sanitize_field_input( $value, $instance ) {
		return \SiteOrigin\Widgets\BuilderField::sanitize( $value, $this->old_value );
	}
}
class SiteOrigin_Widget_Field_Checkbox extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Checkboxes extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Code extends SiteOrigin_Widget_Field_Text_Input_Base {}
class SiteOrigin_Widget_Field_Color extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected $palettes;
	protected $alpha;

	protected function get_input_classes() {
		return array_merge( parent::get_input_classes(), array( 'siteorigin-widget-input', 'siteorigin-widget-input-color' ) );
	}

	protected function get_input_data_attributes() {
		$data   = array( 'default-color' => SiteOrigin\Widgets\Css::color( $this->default ) );
		$colors = Assets::palette( $this->palettes );
		if ( $colors === false || $colors ) {
			$data['palettes'] = wp_json_encode( $colors, JSON_HEX_AMP );
		}
		if ( $this->alpha ) {
			$data['alpha-enabled']    = 'true';
			$data['alpha-color-type'] = 'hex';
		}
		return $data;
	}
}
class SiteOrigin_Widget_Field_Date_Range extends SiteOrigin_Widget_Field_Base {
	use SiteOrigin\Widgets\CompoundInput;

	protected $type = 'date-range';
}
class SiteOrigin_Widget_Field_Error extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Font extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Html extends SiteOrigin_Widget_Field_Base {
	protected $markup = '';

	protected function render_field( $value, $instance ) {
		echo Assets::instructions( $this->markup );
	}

	protected function sanitize_field_input( $value, $instance ) {
		return '';
	}
}
class SiteOrigin_Widget_Field_Icon extends SiteOrigin_Widget_Field_Base {
	public static function get_icon_families() {
		return (array) apply_filters( 'siteorigin_widgets_icon_families', array() );
	}

	public static function get_icon_families_styles( $widget_icon_families ) {
		$styles = array();
		foreach ( (array) $widget_icon_families as $key => $font ) {
			if ( ! empty( $font['styles'] ) && is_array( $font['styles'] ) ) {
				$styles[ $key ] = $font['styles'];
			}
		}
		return $styles;
	}

	public static function get_value_parts( $value, $icon_families_styles = null ) {
		return SiteOrigin\Widgets\Icons::parts( Values::text( $value ), (array) $icon_families_styles );
	}
}
class SiteOrigin_Widget_Field_Image_Radio extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Image_Shape extends SiteOrigin_Widget_Field_Base {
	protected function get_default_options() {
		return array(
			'type'    => 'image_shape',
			'default' => 'circle',
		) + parent::get_default_options();
	}

	protected function render_field( $value, $instance ) {
		$selection = Values::text( $value );
		$shapes    = SiteOrigin_Widget_Image_Shapes::single()->get_shapes();
		if ( '' === $selection ) {
			$selection = 'circle';
		} elseif ( ! isset( $shapes[ $selection ] ) && preg_match( '/^[a-zA-Z0-9_-]+$/D', $selection ) ) {
			// Keep the currently stored option visible until it is explicitly replaced.
			$shapes[ $selection ] = $selection;
		}
		$options = $this->field_options;
		$classes = $this->input_css_classes;
		try {
			$this->field_options['options'] = $shapes;
			$this->input_css_classes        = array_merge( (array) $classes, array( 'siteorigin-widget-input', 'siteorigin-widget-shape' ) );
			parent::render_field( $selection, $instance );
		} finally {
			$this->field_options     = $options;
			$this->input_css_classes = $classes;
		}
	}
}
class SiteOrigin_Widget_Field_Link extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected function get_input_classes() {
		return array_merge( parent::get_input_classes(), array( 'sowb-value' ) );
	}

	protected function get_input_attributes() {
		return parent::get_input_attributes() + array( 'readonly' => Values::yes( $this->field_options['readonly'] ?? false ) );
	}

	protected function render_field( $value, $instance ) {
		$options = Assets::linkControl( $this->field_options );
		echo '<div' . Html::attrs(
			array(
				'class'              => 'sowb-mount',
				'data-sow-type'      => 'link',
				'data-link-settings' => wp_json_encode( $options, JSON_HEX_AMP ),
			)
		) . '>';
		parent::render_field( $value, $instance );
		echo '<div class="sowb-fields-root sowb-fields"></div></div>';
	}
}
class SiteOrigin_Widget_Field_Multi_Measurement extends SiteOrigin_Widget_Field_Text_Input_Base {}
class SiteOrigin_Widget_Field_Multiple_Media extends SiteOrigin_Widget_Field_Base {
	use SiteOrigin\Widgets\CompoundInput;

	protected $type                             = 'multiple_media';
	public static $default_thumbnail_dimensions = array( 64, 64 );

	protected function get_default_options() {
		return array(
			'type'    => $this->type,
			'library' => 'image',
		) + self::presentation( array() ) + parent::get_default_options();
	}

	/** Share only presentation options with the browser, independently of any PHP callbacks. */
	public static function presentation( array $field ) {
		$size   = $field['thumbnail_dimensions'] ?? null;
		$width  = is_array( $size ) ? Values::id( $size[0] ?? null ) : 0;
		$height = is_array( $size ) ? Values::id( $size[1] ?? null ) : 0;
		$result = array(
			'thumbnail_dimensions' => $width && $height ? array( $width, $height ) : self::$default_thumbnail_dimensions,
			'title'                => ! isset( $field['title'] ) || Values::yes( $field['title'] ),
		);
		if ( empty( $field['repeater'] ) || ! empty( $field['choose'] ) ) {
			$result['choose'] = wp_strip_all_tags( Values::text( $field['choose'] ?? __( 'Add Media', 'so-widgets-bundle' ) ) );
		}
		if ( empty( $field['repeater'] ) || ! empty( $field['update'] ) ) {
			$result['update'] = wp_strip_all_tags( Values::text( $field['update'] ?? __( 'Set Media', 'so-widgets-bundle' ) ) );
		}
		return $result;
	}

	protected function initialize() {
		$this->field_options = self::presentation( $this->field_options ) + $this->field_options;
	}
}
class SiteOrigin_Widget_Field_Number extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected function get_default_options() {
		return array(
			'type'       => 'number',
			'input_type' => 'number',
		) + parent::get_default_options();
	}

	protected function get_input_classes() {
		return array_merge( parent::get_input_classes(), array( 'siteorigin-widget-input', 'siteorigin-widget-input-number' ) );
	}

	protected function sanitize_field_input( $value, $instance ) {
		$clean = Values::fieldNumber( $value, $this->field_options );
		return is_numeric( $clean ) ? (float) $clean : $clean;
	}

	protected function render_after_field( $value, $instance ) {
		$unit = Values::text( $this->field_options['unit'] ?? '' );
		if ( '' !== $unit ) {
			echo '<span class="siteorigin-widget-input-number-unit">' . esc_html( $unit ) . '</span>';
		}
		parent::render_after_field( $value, $instance );
	}
}
class SiteOrigin_Widget_Field_Order extends SiteOrigin_Widget_Field_Base {
	use SiteOrigin\Widgets\CompoundInput;

	protected $type = 'order';
}
class SiteOrigin_Widget_Field_Posts extends SiteOrigin_Widget_Field_Container_Base {
	use SiteOrigin\Widgets\CompoundInput;

	protected $type        = 'posts';
	protected $show_count  = true;
	protected $posts_limit = false;
	protected $post_types  = array();

	protected function sanitize_field_input( $value, $instance ) {
		return SiteOrigin\Widgets\PostSelector::formValue( $value );
	}
}
class SiteOrigin_Widget_Field_Presets extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Radio extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Section extends SiteOrigin_Widget_Field_Container_Base {}
class SiteOrigin_Widget_Field_Select extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Slider extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Tabs extends SiteOrigin_Widget_Field_Base {}
class SiteOrigin_Widget_Field_Text extends SiteOrigin_Widget_Field_Text_Input_Base {}
class SiteOrigin_Widget_Field_Textarea extends SiteOrigin_Widget_Field_Text_Input_Base {}
class SiteOrigin_Widget_Field_Toggle extends SiteOrigin_Widget_Field_Container_Base {}
class SiteOrigin_Widget_Field_Widget extends SiteOrigin_Widget_Field_Container_Base {}

class SiteOrigin_Widget_Field_Repeater extends SiteOrigin_Widget_Field_Container_Base {
	public function sanitize_field_input( $value, $instance ) {
		return parent::sanitize_field_input( $value, $instance );
	}
}

class SiteOrigin_Widget_Field_Media extends SiteOrigin_Widget_Field_Base {
	public function get_fallback_field_name( $base_name ) {
		return $this->local_name( $base_name ) . '_fallback';
	}

	public function get_related_instance_keys() {
		return array( $this->get_fallback_field_name( $this->base_name ) );
	}

	public function sanitize_instance( $instance ) {
		$name = $this->get_fallback_field_name( $this->base_name );
		if ( isset( $instance[ $name ] ) ) {
			$instance[ $name ] = esc_url_raw( Values::text( $instance[ $name ] ), array( 'https', 'http' ) );
		}
		return $instance;
	}

	public function image_search_dialog() {
		Assets::editor();
	}
}

class SiteOrigin_Widget_Field_Image_Size extends SiteOrigin_Widget_Field_Select {
	public function get_custom_size_setting_prefix( $base_name ) {
		return $this->local_name( $base_name );
	}

	public function get_related_instance_keys() {
		if ( empty( $this->field_options['custom_size'] ) ) {
			return array();
		}
		$prefix = $this->get_custom_size_setting_prefix( $this->base_name );
		$keys   = array( $prefix . '_height', $prefix . '_width' );
		if ( ! empty( $this->field_options['custom_size_enforce'] ) ) {
			$keys[] = $prefix . '_enforce';
		}
		return $keys;
	}
}

require_once __DIR__ . '/EditorHooks.php';

class SiteOrigin_Widget_Field_TinyMCE extends SiteOrigin_Widget_Field_Text_Input_Base {
	use SiteOrigin_Widget_Editor_Hooks;

	protected $type = 'tinymce';

	protected function render_field( $value, $instance ) {
		Assets::editor();
		$selected = $this->get_selected_editor( $instance );
		$mode     = substr( $this->element_name, -1 ) === ']' ? substr( $this->element_name, 0, -1 ) . '_selected_editor]' : $this->element_name . '_selected_editor';
		$visual   = \SiteOrigin\Widgets\RichEditor::settings( (string) $this->element_id, $this->field_options );
		$settings = array(
			'selectedEditor' => $selected,
			'tinymce'        => $visual ? $visual + array( 'wp_skip_init' => false ) : false,
			'quicktags'      => array( 'buttons' => implode( ',', \SiteOrigin\Widgets\RichEditor::quicktags( $this->element_id, $this->field_options ) ) ),
			'baseURL'        => includes_url( 'js/tinymce' ),
			'suffix'         => defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? '' : '.min',
		) + \SiteOrigin\Widgets\RichEditor::media( (string) $this->element_id, $this->field_options );

		// Preserve the source submitted by an untouched legacy form. The
		// filtered display value belongs to its mounted editor only.
		$source  = Values::text( $value );
		$display = apply_filters( 'the_editor_content', $source, $selected );
		if ( is_string( $display ) && $display !== $source ) {
			$settings['display'] = $display;
		}
		echo '<div' . Html::attrs(
			array(
				'class'                => 'sowb-mount',
				'data-sow-type'        => 'rich',
				'data-editor-settings' => wp_json_encode( $settings, JSON_HEX_AMP ),
			)
		) . '>';
		echo Html::tag(
			'textarea',
			array(
				'class'      => 'widefat sowb-value',
				'id'         => $this->element_id,
				'name'       => $this->element_name,
				'aria-label' => $this->label,
				'rows'       => max( 2, (int) ( $this->field_options['rows'] ?? 8 ) ),
			),
			esc_textarea( Values::text( $value ) )
		);
		echo '<input' . Html::attrs(
			array(
				'type'  => 'hidden',
				'class' => 'sowb-visual-mode',
				'name'  => $mode,
				'value' => $selected,
			)
		) . '>';
		echo '<div class="sowb-fields-root sowb-fields"></div></div>';
	}

	public function get_selected_editor_field_name( $base_name ) {
		return $this->local_name( $base_name ) . '_selected_editor';
	}

	public function get_related_instance_keys() {
		return array( $this->get_selected_editor_field_name( $this->base_name ) );
	}

	public function get_selected_editor( $instance ) {
		$name = $this->get_selected_editor_field_name( $this->base_name );
		return Values::choices( $instance[ $name ] ?? '', array( 'html', 'tinymce' ), 'tinymce' );
	}

	public function sanitize_instance( $instance ) {
		$name = $this->get_selected_editor_field_name( $this->base_name );
		if ( isset( $instance[ $name ] ) ) {
			$instance[ $name ] = $this->get_selected_editor( $instance );
		}
		return $instance;
	}
}

class SiteOrigin_Widget_Field_Measurement extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected function sanitize_field_input( $value, $instance ) {
		$key = $this->get_unit_field_name( $this->base_name );
		return Measurement::clean( $value, $this->field_options, $instance[ $key ] ?? null, true );
	}

	protected function render_field( $value, $instance ) {
		$key                   = $this->get_unit_field_name( $this->base_name );
		list( $number, $unit ) = Measurement::parts( $value, $this->field_options, $instance[ $key ] ?? null );
		parent::render_field( $number, $instance );
		$units = Measurement::units( $this->field_options );
		if ( ! in_array( $unit, $units, true ) ) {
			$units[] = $unit;
		}
		$choices = '';
		foreach ( $units as $item ) {
			$choices .= Html::tag(
				'option',
				array(
					'value'    => $item,
					'selected' => $unit === $item,
				),
				esc_html( $item )
			);
		}
		$name = is_callable( array( $this->for_widget, 'so_get_field_name' ) )
			? $this->for_widget->so_get_field_name( $key, $this->parent_container )
			: preg_replace( '/[^\[\]]+\]$/', $key . ']', $this->element_name );
		echo Html::tag(
			'select',
			array(
				'name'       => $name === $this->element_name ? $key : $name,
				'class'      => 'siteorigin-widget-measurement-unit',
				/* translators: %s is the name of the measurement field. */
				'aria-label' => sprintf( __( '%s unit', 'so-widgets-bundle' ), $this->label ?: $this->base_name ),
			),
			$choices
		);
	}

	public function get_unit_field_name( $base_name ) {
		return $this->local_name( $base_name ) . '_unit';
	}
}
