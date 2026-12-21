<?php
/** An extension loaded by the public contact field registry. */
defined( 'WP_CLI' ) && WP_CLI || exit;

class Coastal_Contact_Field_Arrival_Time extends SiteOrigin_Widget_ContactForm_Field_Base {
	protected function initialize( $options ) {
		$this->type = 'time';
	}

	protected function render_field( $options ) {
		echo '<input type="' . esc_attr( $this->type ) . '" name="' . esc_attr( $this->options['field_name'] ) . '" id="' . esc_attr( $options['field_id'] ) . '" ';
		self::add_custom_attrs( 'arrival-time', $options );
		echo '>';
	}
}
