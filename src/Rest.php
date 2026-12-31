<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Rest {
	public static function readTypes( $response, $post ) {
		$data = $response instanceof \WP_REST_Response ? $response->get_data() : null;
		if ( is_array( $data ) && is_array( $data['content'] ?? null ) && is_string( $data['content']['raw'] ?? null ) && is_string( $post->post_content ?? null ) ) {
			$data['content']['raw'] = BlockContent::restore( $data['content']['raw'], $post->post_content );

			// Gutenberg may load a pattern in either view or edit context.
			// Only its editors receive this decision, never the underlying rules.
			if ( 'wp_block' === ( $post->post_type ?? null ) && IndexPatterns::possible( $data['content']['raw'] ) &&
				current_user_can( 'edit_post', $post->ID ) && WidgetDocuments::contains( $data['content']['raw'] ) ) {
				$data['siteoriginCanDetachWidgets'] = 'publish' === $post->post_status &&
					'' === $post->post_password && ! Audience::document( $post->ID );
			}
			$response->set_data( $data );
		}
		return $response;
	}

	public static function writeTypes( $prepared, $request ) {
		if ( isset( $prepared->post_content ) && is_string( $prepared->post_content ) && $request instanceof \WP_REST_Request ) {
			$source = $request->get_param( 'content' );
			if ( is_array( $source ) ) {
				$source = $source['raw'] ?? null;
			}
			if ( is_string( $source ) ) {
				$prepared->post_content = BlockContent::restore( $prepared->post_content, $source );
			}
		}
		return $prepared;
	}

	/** Reject oversized post IDs before the REST server casts strings to integers. */
	public static function pageArgument(): array {
		return array(
			'type'              => 'integer',
			'minimum'           => 0,
			'maximum'           => PHP_INT_MAX,
			'default'           => 0,
			'validate_callback' => static function ( $value ) {
				return 0 === $value || '0' === $value || Values::id( $value ) > 0;
			},
		);
	}

	public static function routes() {
		add_filter( 'rest_request_after_callbacks', array( TemplateTypes::class, 'response' ), 20, 3 );
		add_filter( 'rest_request_after_callbacks', array( SharedDescriptions::class, 'head' ), PHP_INT_MAX, 3 );
		foreach ( get_post_types( array( 'show_in_rest' => true ) ) as $type ) {
			add_filter( 'rest_prepare_' . $type, array( self::class, 'readTypes' ), 20, 2 );
			add_filter( 'rest_prepare_' . $type, array( SharedDescriptions::class, 'response' ), PHP_INT_MAX, 3 );
			add_filter( 'rest_pre_insert_' . $type, array( self::class, 'writeTypes' ), 20, 2 );
		}
		PostSelector::routes();
		register_rest_route(
			'sowb/v2',
			'/fonts',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( self::class, 'edit' ),
				'callback'            => array( Fonts::class, 'search' ),
				'args'                => array(
					'query'  => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 128,
					),
					'postId' => self::pageArgument(),
				),
			)
		);
		register_rest_route(
			'sowb/v2',
			'/links',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( self::class, 'edit' ),
				'callback'            => array( self::class, 'links' ),
				'args'                => array(
					'query'         => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 256,
					),
					'postTypes'     => array(
						'type'      => 'string',
						'maxLength' => 512,
						'default'   => '',
					),
					'publishedOnly' => array(
						'type'    => 'boolean',
						'default' => false,
					),
					'selected'      => array(
						'type'      => 'string',
						'default'   => '',
						'pattern'   => '^[0-9]*$',
						'maxLength' => 32,
					),
					'postId'        => self::pageArgument(),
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
					'postId'      => self::pageArgument(),
				),
			)
		);
	}

	public static function links( $request ) {
		$language = Languages::page( Values::id( $request['postId'] ) );
		$results  = array();
		$types    = Values::text( $request['postTypes'] );
		$allowed  = $types ? array_intersect( get_post_types( array( 'public' => true ) ), array_map( 'sanitize_key', explode( ',', $types ) ) ) : array();
		$selected = Values::text( $request['selected'] );
		$id       = Values::id( $selected );
		if ( ( $types && ! $allowed ) || ( '' !== $selected && ! $id ) ) {
			return rest_ensure_response( array() );
		}
		$published = Values::yes( $request['publishedOnly'] );
		$matches   = \SiteOrigin_Widgets_Bundle_Actions::postResults( $id ? '' : $request['query'], implode( ',', $allowed ), $language, $id ? array( $id ) : array(), $published );
		foreach ( $matches as $row ) {
			if ( is_array( $row ) && isset( $row['label'], $row['value'] ) ) {
				$match = Values::id( $row['value'] );
				if ( ! $match || ( $id && $match !== $id ) ) {
					continue;
				}
				// Extensions can add suggestions. Enforce the field's restriction
				// after that filter as well as in the native query.
				if ( $types || $published || $id ) {
					$post = get_post( $match );
					if ( ! $post || ! current_user_can( 'read_post', $match ) ||
						( $allowed && ! in_array( $post->post_type, $allowed, true ) ) ||
						( $published && ( 'publish' !== $post->post_status || '' !== $post->post_password || ! is_post_publicly_viewable( $post ) ) ) ) {
						continue;
					}
				}
				$results[] = array(
					'id'    => $match,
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
		$id = Values::id( $request['postId'] );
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
				$data                              = $widget->update_without_saving( (array) $request['widgetData'] );
				$restricted                        = Audience::document( Values::id( $request['postId'] ) ) || array_filter( (array) $request['audiences'], array( Audience::class, 'conditional' ) );
				list( $output, $media )            = Responsive::preview(
					static function () use ( $widget, $data ) {
						return Fonts::preview(
							static function () use ( $widget, $data ) {
								return self::safePreview( $widget->html( $data, array( 'sow_block' => true ) ) );
							}
						);
					}
				);
				list( $html, $fonts, $suppressed ) = $output;
				return rest_ensure_response(
					array(
						'html'             => $html,
						'media'            => $media,
						'fonts'            => $fonts,
						'unavailableFonts' => $suppressed,
						'fallback'         => $restricted ? '' : $widget->html( $data, array(), true ),
					)
				);
			},
			Values::id( $request['postId'] )
		);
	}
}
