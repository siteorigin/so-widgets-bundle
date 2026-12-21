<?php

defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Test_Field_Route_Id extends SiteOrigin_Widget_Field_Text {
	protected function sanitize_field_input( $value, $instance ) {
		return sanitize_key( (string) $this->old_value ) . '-' . sanitize_key( $value );
	}

	public function get_related_instance_keys() {
		return array( $this->base_name . '_zone' );
	}

	public function sanitize_instance( $instance ) {
		$key              = $this->base_name . '_zone';
		$instance[ $key ] = absint( $instance[ $key ] ?? 0 );
		return $instance;
	}
}
