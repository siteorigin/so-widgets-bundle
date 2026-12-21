<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public static function routes() {
		PostSelector::routes();
		register_rest_route(
			'sowb/v2',
			'/links',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( self::class, 'edit' ),
				'callback'            => array( self::class, 'links' ),
				'args'                => array(
					'query'  => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 256,
					),
					'postId' => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
		register_rest_route(
			'sowb/v2',
			'/preview',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => array( self::class, 'edit' ),
				'callback'            => array( self::class, 'preview' ),
				'args'                => array(
					'widgetClass' => array(
						'type'     => 'string',
						'required' => true,
					),
					'audiences'   => array(
						'type'    => 'array',
						'items'   => array( 'type' => 'object' ),
						'default' => array(),
					),
					'widgetData'  => array(
						'type'     => 'object',
						'required' => true,
					),
					'postId'      => array(
						'type'    => 'integer',
						'minimum' => 0,
						'default' => 0,
					),
				),
			)
		);
	}

	public static function links( $request ) {
		$language = Languages::page( (int) $request['postId'] );
		$results  = array();
		foreach ( \SiteOrigin_Widgets_Bundle_Actions::postResults( $request['query'], '', $language ) as $row ) {
			if ( is_array( $row ) && isset( $row['label'], $row['value'] ) ) {
				$results[] = array(
					'id'    => (int) $row['value'],
					'title' => wp_strip_all_tags( $row['label'] ),
				);
			}
			if ( count( $results ) === 8 ) {
				break;
			}
		}
		return rest_ensure_response( $results );
	}

	public static function edit( $request ) {
		$id = (int) $request['postId'];
		return $id ? current_user_can( 'edit_post', $id ) :
			( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' ) );
	}

	public static function safePreview( string $html ): string {
		$allowed = wp_kses_allowed_html( 'post' );
		$fields  = array_fill_keys( array( 'class', 'role', 'type', 'style', 'placeholder', 'title', 'aria-label', 'aria-hidden', 'disabled', 'checked', 'required', 'selected', 'rows', 'data-*' ), true );
		foreach ( array( 'button', 'label', 'fieldset', 'legend', 'textarea', 'input', 'select', 'option' ) as $tag ) {
			$allowed[ $tag ] = $fields;
		}
		return wp_kses( $html, $allowed );
	}

	public static function preview( $request ) {
		$widget = Catalog::widget( $request['widgetClass'] );
		if ( ! $widget ) {
			return new \WP_Error( 'sowb_widget_unavailable', __( 'This widget is unavailable.', 'so-widgets-bundle' ), array( 'status' => 404 ) );
		}
		return Context::preview(
			static function () use ( $widget, $request ) {
				$data       = $widget->update_without_saving( (array) $request['widgetData'] );
				$restricted = Audience::document( (int) $request['postId'] ) || array_filter( (array) $request['audiences'], array( Audience::class, 'conditional' ) );
				return rest_ensure_response(
					array(
						'html'     => self::safePreview( $widget->html( $data ) ),
						'fallback' => $restricted ? '' : $widget->html( $data, array(), true ),
					)
				);
			},
			(int) $request['postId']
		);
	}
}
