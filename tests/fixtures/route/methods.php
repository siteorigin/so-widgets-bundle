<?php
/** Third-party widget with method rendering and short-lived settings. */
defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Test_Timetable extends SiteOrigin_Widget {
	public function __construct() {
		parent::__construct( 'sow-test-timetable', 'Timetable', array( 'instance_storage' => true ) );
	}

	public function get_widget_form() {
		return array(
			'station' => array(
				'type'    => 'text',
				'default' => 'West',
			),
			'color'   => array(
				'type'    => 'color',
				'default' => '#246810',
			),
		);
	}

	public function modify_stored_instance( $instance ) {
		unset( $instance['color'] );
		$instance['prepared'] = true;
		return $instance;
	}

	public function get_less_variables( $instance ) {
		return array( 'ink' => $instance['color'] );
	}

	protected function get_less_content( $instance ) {
		return '.sowb-stop { color: @ink; }';
	}

	protected function get_html_content( $instance, $args, $template_vars, $css_name ) {
		return sprintf(
			'<span class="sowb-stop" data-handle="%s" data-selector="%s">%s</span>',
			esc_attr( $template_vars['storage_hash'] ),
			esc_attr( $css_name ),
			esc_html( $instance['station'] )
		);
	}
}
