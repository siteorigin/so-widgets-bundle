<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public static function routes() {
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

	public static function edit( $request ) {
		$id = (int) $request['postId'];
		return $id ? current_user_can( 'edit_post', $id ) :
			( current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' ) );
	}

	private static function safePreview( string $html ): string {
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
		$before = $GLOBALS['post'] ?? null;
		$id     = (int) $request['postId'];
		if ( $id ) {
			$GLOBALS['post'] = get_post( $id );
		}
		add_filter( 'siteorigin_widgets_is_preview', '__return_true' );
		try {
			$data = $widget->update_without_saving( (array) $request['widgetData'] );
			return rest_ensure_response(
				array(
					'html'     => self::safePreview( $widget->html( $data ) ),
					'fallback' => $widget->html( $data, array(), true ),
				)
			);
		} finally {
			remove_filter( 'siteorigin_widgets_is_preview', '__return_true' );
			$GLOBALS['post'] = $before;
		}
	}
}
