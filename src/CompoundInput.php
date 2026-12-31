<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Render a standalone, multi-control field using the widget form's accessible controls. */
trait CompoundInput {
	protected function get_default_options() {
		return array( 'type' => $this->type ) + parent::get_default_options();
	}

	public function render( $value, $instance = array() ) {
		$value  = $value ?? $this->default;
		$field  = $this->field_options;
		$schema = Assets::publicFields( array( 'selection' => $field ), $this->for_widget );
		if ( 'order' === $this->type ) {
			$input = implode( ',', Values::order( $value, $field ) );
		} elseif ( in_array( $this->type, Values::MULTIPLE_MEDIA, true ) ) {
			$input = implode( ',', Values::mediaList( $value ) );
		} elseif ( 'posts' === $this->type ) {
			$input = PostSelector::formValue( $value );
		} else {
			$date  = DateRange::clean( $value, DateRange::mode( $field ) );
			$input = is_array( $date ) ? wp_json_encode( $date ) : Values::text( $date );
		}
		$this->render_before_field( $value, $instance );
		echo '<div' . Html::attrs(
			array(
				'class'           => 'sowb-mount siteorigin-widget-field-type-' . sanitize_html_class( $this->type ),
				'data-sow-type'   => 'control',
				'data-sow-schema' => wp_json_encode( $schema, JSON_HEX_AMP ),
			)
		) . '><input' . Html::attrs(
			array(
				'type'  => 'hidden',
				'class' => 'sowb-value siteorigin-widget-input',
				'id'    => $this->element_id,
				'name'  => $this->element_name,
				'value' => $input,
			)
		) . '><div class="sowb-fields-root"></div></div>';
		$this->render_after_field( $value, $instance );
	}
}
