<?php
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\DocumentScope;
use SiteOrigin\Widgets\PasswordFields;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** WordPress Abilities API, registered only when WordPress initializes it. */
class SiteOrigin_Widgets_Abilities {
	const CATEGORY = 'so-widgets-bundle';

	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		add_action( 'wp_abilities_api_categories_init', array( $this, 'register_ability_category' ) );
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	public function register_ability_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) || wp_has_ability_category( self::CATEGORY ) ) {
			return;
		}
		wp_register_ability_category(
			self::CATEGORY,
			array(
				'label'       => __( 'SiteOrigin Widgets Bundle', 'so-widgets-bundle' ),
				'description' => __( 'Discover active SiteOrigin widgets and work with saved widget blocks.', 'so-widgets-bundle' ),
			)
		);
	}

	public static function register( string $name, string $label, string $description, array $input, array $output, $permission, $execute, bool $read = true ) {
		if ( ! function_exists( 'wp_register_ability' ) || wp_has_ability( 'sowb/' . $name ) ) {
			return;
		}
		wp_register_ability(
			'sowb/' . $name,
			array(
				'label'               => $label,
				'description'         => $description,
				'category'            => self::CATEGORY,
				'input_schema'        => $input,
				'output_schema'       => $output,
				'permission_callback' => $permission,
				'execute_callback'    => $execute,
				'meta'                => array(
					'show_in_rest' => true,
					'annotations'  => array(
						'readonly'    => $read,
						'destructive' => ! $read,
						'idempotent'  => $read,
					),
					'mcp'          => array( 'public' => true ),
				),
			)
		);
	}

	public function register_abilities() {
		$fields = array_fill_keys( array( 'id', 'class', 'name', 'description', 'block_name' ), array( 'type' => 'string' ) );
		$list   = array(
			'type'       => 'object',
			'properties' => $fields,
			'required'   => array_keys( $fields ),
		);
		self::register(
			'widget-list',
			__( 'List SiteOrigin widgets', 'so-widgets-bundle' ),
			__( 'List the widgets currently active on this site and their block names.', 'so-widgets-bundle' ),
			array(
				'type'                 => 'object',
				'additionalProperties' => false,
				'default'              => array(),
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'widgets' => array(
						'type'  => 'array',
						'items' => $list,
					),
				),
				'required'   => array( 'widgets' ),
			),
			array( $this, 'can_read_widgets' ),
			array( $this, 'widget_list' )
		);
		$fields['schema'] = array( 'type' => 'object' );
		self::register(
			'widget-describe',
			__( 'Describe a SiteOrigin widget', 'so-widgets-bundle' ),
			__( 'Return the form schema for an active widget identified by slug, class or block name.', 'so-widgets-bundle' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'widget' => array(
						'type'      => 'string',
						'minLength' => 1,
					),
				),
				'required'             => array( 'widget' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => $fields,
				'required'   => array_keys( $fields ),
			),
			array( $this, 'can_read_widgets' ),
			array( $this, 'widget_describe' )
		);
	}

	public function can_read_widgets() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		return new WP_Error( 'sowb_cannot_read_widgets', __( 'You cannot view widget definitions.', 'so-widgets-bundle' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function get_active_widgets(): array {
		$items = array();
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			if ( ! $widget instanceof SiteOrigin_Widget ) {
				continue;
			}
			$class   = get_class( $widget );
			$slug    = Catalog::slug( $class );
			$name    = preg_replace( '/^SiteOrigin\s+/i', '', wp_strip_all_tags( $widget->name ) );
			$items[] = array(
				'id'          => $slug ?: $widget->id_base,
				'class'       => $class,
				'name'        => $name,
				'description' => wp_strip_all_tags( $widget->widget_options['description'] ?? '' ),
				'block_name'  => Catalog::block( $class ),
			);
		}
		usort(
			$items,
			static function ( $first, $second ) {
				return strnatcasecmp( $first['name'], $second['name'] );
			}
		);
		return $items;
	}

	public function widget_list( $input = array() ) {
		$permission = $this->can_read_widgets();
		return is_wp_error( $permission ) ? $permission : array( 'widgets' => $this->get_active_widgets() );
	}

	public function widget_describe( $input ) {
		$permission = $this->can_read_widgets();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$selector = trim( Values::text( $input['widget'] ?? '' ) );
		foreach ( $this->get_active_widgets() as $entry ) {
			if ( $selector === $entry['id'] || $selector === $entry['block_name'] || ! strcasecmp( $selector, $entry['class'] ) ) {
				$widget = SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $entry['class'] );
				if ( $widget ) {
					return $entry + array( 'schema' => SiteOrigin_Widgets_Widget_Describer::single()->get_schema( $widget ) );
				}
			}
		}
		return new WP_Error( 'sowb_widget_unavailable', __( 'Choose a widget returned by the active widget list.', 'so-widgets-bundle' ), array( 'status' => 404 ) );
	}
}

/**
 * Traverse parsed content, including nested groups. Referenced templates and
 * synced patterns belong to other posts and are never updated by this walker.
 */
class SiteOrigin_Widgets_Bundle_AI_Exposure {
	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route(
			'sowb/v1',
			'/posts/(?P<id>\d+)/widgets',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'rest_get_widgets' ),
				'permission_callback' => array( $this, 'rest_get_widgets_permission' ),
				'args'                => array(
					'id' => array(
						'type'              => 'integer',
						'minimum'           => 1,
						'validate_callback' => array( $this, 'validate_post_id' ),
					),
				),
			)
		);
	}

	public function validate_post_id( $value ) {
		$id = Values::id( $value );
		return $id > 0 && (string) $id === (string) $value;
	}

	private function forbidden() {
		return new WP_Error( 'sowb_cannot_read_widgets', __( 'You cannot read these widget settings.', 'so-widgets-bundle' ), array( 'status' => rest_authorization_required_code() ) );
	}

	public function rest_get_widgets_permission( $request ) {
		$id    = $request['id'] ?? 0;
		$scope = new DocumentScope();
		try {
			return $this->validate_post_id( $id ) && current_user_can( 'edit_post', (int) $id ) && $scope->current()
				? true : $this->forbidden();
		} finally {
			$scope->restore();
		}
	}

	public function rest_get_widgets( $request ) {
		return rest_ensure_response( $this->read_for_editor( $request['id'] ?? 0 ) );
	}

	/** The block parser and widget catalogue can involve other plugins. */
	public function read_for_editor( $post_id ) {
		$request = array( 'id' => $post_id );
		$scope   = new DocumentScope();
		try {
			$permission = $this->rest_get_widgets_permission( $request );
			if ( is_wp_error( $permission ) ) {
				return $permission;
			}
			$read = $this->read_widgets( $post_id );
			if ( ! $scope->current() ) {
				return $this->forbidden();
			}
			$again = $this->rest_get_widgets_permission( $request );
			return is_wp_error( $again ) ? $again : $read;
		} finally {
			$scope->restore();
		}
	}

	public function read_widgets( $post_id ) {
		$post = $this->validate_post_id( $post_id ) ? get_post( $post_id ) : null;
		if ( ! $post ) {
			return new WP_Error( 'sowb_widgets_post_not_found', __( 'Post unavailable.', 'so-widgets-bundle' ), array( 'status' => 404 ) );
		}
		$library = array_column( SiteOrigin_Widgets_Abilities::single()->get_active_widgets(), 'name', 'class' );
		$widgets = array();
		$hidden  = array();
		foreach ( $this->get_qualifying_widget_blocks( $post ) as $block ) {
			$class                = $block['widget_class'];
			$block['widget_name'] = $library[ $class ] ?? null;
			$block['active']      = isset( $library[ $class ] );
			if ( $block['active'] && ! isset( $hidden[ $class ] ) ) {
				$widget           = Catalog::widget( $class );
				$hidden[ $class ] = $widget ? PasswordFields::paths( $widget->form_options(), $widget ) : array();
			}
			$values               = PasswordFields::omit( $block['widget_data'], $hidden[ $class ] ?? array() );
			$block['widget_data'] = SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::redact( $values ) ?: new stdClass();
			unset( $block['path'] );
			$widgets[] = $block;
		}
		return array(
			'post_id'        => (int) $post_id,
			'widget_count'   => count( $widgets ),
			'unscanned_refs' => $this->post_has_unscanned_refs( $post ),
			'widgets'        => $widgets,
		);
	}

	private function collect( array $blocks, array $parents, array &$entries ) {
		if ( count( $parents ) > 64 ) {
			return;
		}
		foreach ( $blocks as $index => $block ) {
			$path  = array_merge( $parents, array( $index ) );
			$name  = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? array();
			if ( strpos( $name, 'sowb/' ) === 0 && is_array( $attrs ) ) {
				$class     = SiteOrigin\Widgets\Blocks::resolve( $name, $attrs ) ?: Values::text( $attrs['widgetClass'] ?? '' );
				$entries[] = array(
					'widget_index' => count( $entries ),
					'path'         => $path,
					'block_name'   => $name,
					'widget_class' => $class ?: null,
					'widget_data'  => Values::data( $attrs['widgetData'] ?? array() ),
					'anchor'       => Values::text( $attrs['anchor'] ?? '' ) ?: null,
					'class_name'   => Values::text( $attrs['className'] ?? '' ) ?: null,
				);
			}
			if ( ! empty( $block['innerBlocks'] ) ) {
				$this->collect( $block['innerBlocks'], $path, $entries );
			}
		}
	}

	public function get_qualifying_widget_blocks( $post ) {
		$matches = array();
		$this->collect( parse_blocks( $post->post_content ), array(), $matches );
		return $matches;
	}

	public function post_has_unscanned_refs( $post ) {
		foreach ( array( 'core/block', 'core/template-part', 'core/pattern' ) as $type ) {
			if ( BlockContent::mentions( $post->post_content, $type ) ) {
				return true;
			}
		}
		return false;
	}
}
