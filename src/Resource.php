<?php

use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'ABSPATH' ) || exit;

/** Keep the original public editor API available to integrations using WP REST. */
class SiteOrigin_Widgets_Rest_Routes {
	public static function single() {
		static $routes;
		if ( ! $routes ) {
			$routes = new self();
		}
		return $routes;
	}

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );
	}

	public function register_rest_routes() {
		$resource = new SiteOrigin_Widgets_Resource();
		$resource->register_routes();
	}
}

class SiteOrigin_Widgets_Resource extends WP_REST_Controller {
	public $widgetAnchor = '';

	public function register_routes() {
		$fields   = array(
			'widgetClass' => array(
				'type'              => 'string',
				'required'          => true,
				'validate_callback' => array( $this, 'validate_widget_class' ),
			),
			'widgetData'  => array(
				'validate_callback' => array( $this, 'validate_widget_data' ),
				'default'           => array(),
			),
		);
		$handlers = array(
			'forms'      => 'get_widget_form',
			'previews'   => 'get_widget_preview',
			'permission' => 'can_user_migrate_widgets',
		);
		foreach ( $handlers as $action => $handler ) {
			register_rest_route(
				'sowb/v1',
				'/widgets/' . $action,
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => array( $this, 'permissions_check' ),
					'callback'            => array( $this, $handler ),
					'args'                => $action === 'permission' ? array() : $fields,
				)
			);
		}
	}

	public function permissions_check( $request ) {
		if ( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'You cannot edit widgets.', 'so-widgets-bundle' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function validate_widget_class( $param, $request, $key ) {
		return is_string( $param ) && preg_match( '/^[a-zA-Z0-9_\\\\-]+$/D', str_replace( '&#92;', '\\', $param ) ) === 1;
	}

	public function validate_widget_data( $param, $request, $key ) {
		return is_array( $param ) || $param === null || $param === '';
	}

	public function get_widget_form( $request ) {
		$widget = Catalog::widget( $request['widgetClass'] ?? '' );
		if ( ! $widget ) {
			return new WP_Error( 'sowb_widget_unavailable', __( 'This widget is unavailable.', 'so-widgets-bundle' ), array( 'status' => 404 ) );
		}
		return Context::preview(
			static function () use ( $widget, $request ) {
				$input  = $request['widgetData'] ?? array();
				$values = $input ? $widget->update_without_saving( $input ) : array();
				ob_start();
				try {
					$widget->form( $values );
					return rest_ensure_response( ob_get_contents() );
				} finally {
					ob_end_clean();
				}
			}
		);
	}

	public function add_widget_id( $id, $instance, $widget ) {
		return $this->widgetAnchor ?: $id;
	}

	public function get_widget_preview( $request ) {
		return rest_ensure_response( SiteOrigin_Widgets_Bundle_Widget_Block::single()->get_editor_preview( $request ) );
	}

	public function can_user_migrate_widgets(): bool {
		return current_user_can( 'manage_options' );
	}
}
