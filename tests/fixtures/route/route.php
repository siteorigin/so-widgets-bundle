<?php
/**
 * Widget Name: Trail route
 * Description: Test third-party field registration and template variables.
 */

defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Test_Route extends SiteOrigin_Widget {
	public function __construct() {
		parent::__construct( 'sow-test-route', 'Trail route', array(), array(), array(), __DIR__ );
	}

	public function get_widget_form() {
		return array(
			'route'   => array( 'type' => 'route-id' ),
			'station' => array(
				'type'     => 'text',
				'sanitize' => 'strtoupper',
			),
			'code'    => array(
				'type'     => 'text',
				'sanitize' => static function ( $new, $old ) {
					return $old . ':' . $new;
				},
			),
			'count'   => array(
				'type'     => 'number',
				'sanitize' => 'intval',
			),
		);
	}

	public function get_template_variables( $instance, $args ) {
		return array( 'destination' => $instance['station'] );
	}
}

siteorigin_widget_register( 'sow-test-route', __FILE__, 'SOWB_Test_Route' );
