<?php
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\DocumentScope;
use SiteOrigin\Widgets\DocumentDrift;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Block_Abilities {
	/**
	 * A widget update validates its proposed values before acquiring the final
	 * write check. Recognize only that exact proposal during wp_update_post().
	 */
	private static $prepared;

	public static function prepared_for( int $id, string $previous, string $content ): bool {
		$write = self::$prepared;
		return $write && $write['post'] === $id && $write['blog'] === get_current_blog_id() &&
			$write['user'] === get_current_user_id() && $write['previous'] === $previous && $write['content'] === $content;
	}

	private static function commit( DocumentScope $scope, WP_Post $current, string $content ) {
		$before         = self::$prepared;
		self::$prepared = array(
			'blog'     => get_current_blog_id(),
			'user'     => get_current_user_id(),
			'post'     => (int) $current->ID,
			'previous' => $current->post_content,
			'content'  => $content,
		);
		try {
			return $scope->store(
				'pre_post_update',
				static function ( $id ) use ( $current ) {
					return (int) $id === $current->ID;
				},
				static function () use ( $current, $content ) {
					return wp_update_post(
						wp_slash(
							array(
								'ID'            => $current->ID,
								'post_content'  => $content,
								// A theme or WooCommerce can expose a virtual archive
								// template that must not change the saved selection.
								'page_template' => '',
							)
						),
						true
					);
				},
				false,
				static function () use ( $current ) {
					if ( ! current_user_can( 'edit_post', $current->ID ) || wp_check_post_lock( $current->ID ) ) {
						return false;
					}
					$latest = get_post( $current->ID );
					return $latest && $latest->post_status === $current->post_status &&
						$latest->post_content === $current->post_content && $latest->post_modified_gmt === $current->post_modified_gmt;
				}
			);
		} finally {
			self::$prepared = $before;
		}
	}

	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		add_action( 'wp_abilities_api_init', array( $this, 'register_abilities' ) );
	}

	public function register_abilities() {
		$id      = array(
			'type'    => 'integer',
			'minimum' => 1,
		);
		$number  = array( 'type' => 'integer' );
		$string  = array( 'type' => 'string' );
		$text    = array( 'type' => array( 'string', 'null' ) );
		$boolean = array( 'type' => 'boolean' );
		$object  = array( 'type' => 'object' );
		$index   = array(
			'type'    => 'integer',
			'minimum' => 0,
		);
		$entry   = array(
			'widget_index' => $number,
			'block_name'   => $string,
			'widget_class' => $text,
			'widget_name'  => $text,
			'active'       => $boolean,
			'anchor'       => $text,
			'class_name'   => $text,
			'widget_data'  => $object,
		);
		SiteOrigin_Widgets_Abilities::register(
			'widget-get',
			__( 'Read SiteOrigin widget blocks', 'so-widgets-bundle' ),
			__( 'List the widgets in a post you can edit, in document order.', 'so-widgets-bundle' ),
			array(
				'type'                 => 'object',
				'properties'           => array( 'post_id' => $id ),
				'required'             => array( 'post_id' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'post_id'        => $number,
					'widget_count'   => $number,
					'unscanned_refs' => $boolean,
					'widgets'        => array(
						'type'  => 'array',
						'items' => array(
							'type'       => 'object',
							'properties' => $entry,
						),
					),
				),
			),
			array( $this, 'widget_get_permission' ),
			array( $this, 'widget_get' )
		);
		SiteOrigin_Widgets_Abilities::register(
			'widget-update',
			__( 'Update a SiteOrigin widget block', 'so-widgets-bundle' ),
			__( 'Change selected settings of one widget in an unlocked draft or pending post. Supply widget_index when there is more than one widget.', 'so-widgets-bundle' ),
			array(
				'type'                 => 'object',
				'properties'           => array(
					'post_id'      => $id,
					'widget_data'  => $object,
					'widget_index' => $index,
					'widget_class' => $string,
				),
				'required'             => array( 'post_id', 'widget_data' ),
				'additionalProperties' => false,
			),
			array(
				'type'       => 'object',
				'properties' => array(
					'post_id'      => $number,
					'updated'      => $boolean,
					'widget_index' => array( 'type' => array( 'integer', 'null' ) ),
					'status'       => array(
						'type' => 'string',
						'enum' => array( 'ok', 'widget-ambiguous', 'unsupported', 'not-found', 'widget-unavailable', 'post-status-not-allowed', 'post-locked', 'post-changed', 'readback-failed' ),
					),
					'message'      => $string,
					'widget_data'  => $object,
				),
			),
			array( $this, 'widget_update_permission' ),
			array( $this, 'widget_update' ),
			false
		);
	}

	public function widget_get_permission( $input ) {
		return SiteOrigin_Widgets_Bundle_AI_Exposure::single()->rest_get_widgets_permission( array( 'id' => $input['post_id'] ?? 0 ) );
	}

	public function widget_get( $input ) {
		return SiteOrigin_Widgets_Bundle_AI_Exposure::single()->read_for_editor( $input['post_id'] ?? 0 );
	}

	public function widget_update_permission( $input ) {
		return $this->widget_get_permission( $input );
	}

	private function result( int $id, $index, string $status, string $message, array $data = array() ): array {
		return array(
			'post_id'      => $id,
			'widget_index' => $index,
			'updated'      => in_array( $status, array( 'ok', 'readback-failed' ), true ),
			'status'       => $status,
			'message'      => $message,
			'widget_data'  => SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::redact( $data ) ?: new stdClass(),
		);
	}

	private function writable( WP_Post $post, $index ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return $this->result( $post->ID, $index, 'unsupported', __( 'Select a draft, not a revision.', 'so-widgets-bundle' ) );
		}
		if ( ! in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return $this->result( $post->ID, $index, 'post-status-not-allowed', __( 'Only drafts and pending posts are editable here.', 'so-widgets-bundle' ) );
		}
		if ( ! function_exists( 'wp_check_post_lock' ) ) {
			require_once ABSPATH . 'wp-admin/includes/post.php';
		}
		if ( wp_check_post_lock( $post->ID ) ) {
			return $this->result( $post->ID, $index, 'post-locked', __( 'A different editor has this post open.', 'so-widgets-bundle' ) );
		}
		return null;
	}

	public function widget_update( $input ) {
		$scope = new DocumentScope();
		try {
			$result = $this->apply_change( $input, $scope );
			if ( is_array( $result ) && ! empty( $result['updated'] ) && ( ! $scope->current() || ! current_user_can( 'edit_post', $result['post_id'] ) || ! $scope->current() ) ) {
				if ( 'readback-failed' === $result['status'] ) {
					return $result;
				}
				return $this->unconfirmed( $result['post_id'], $result['widget_index'] );
			}
			$scope->check();
			return $result;
		} catch ( DocumentDrift $changed ) {
			return new WP_Error( 'sowb_widget_context_changed', __( 'Reload the post before applying this edit.', 'so-widgets-bundle' ), array( 'status' => 409 ) );
		} finally {
			$scope->restore();
		}
	}

	private function unconfirmed( $id, $index ) {
		return $this->result( $id, $index, 'readback-failed', __( 'Review the saved post to confirm the changes.', 'so-widgets-bundle' ) );
	}

	private function apply_change( $input, DocumentScope $scope ) {
		$permission = $this->widget_update_permission( $input );
		$scope->check();
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$id    = (int) $input['post_id'];
		$index = isset( $input['widget_index'] ) && is_int( $input['widget_index'] ) ? $input['widget_index'] : null;
		$post  = get_post( $id );
		if ( ! $post ) {
			return $this->result( $id, $index, 'not-found', __( 'Post unavailable.', 'so-widgets-bundle' ) );
		}
		$reason = $this->writable( $post, $index );
		$scope->check();
		if ( $reason ) {
			return $reason;
		}
		$reader = SiteOrigin_Widgets_Bundle_AI_Exposure::single();
		$blocks = $reader->get_qualifying_widget_blocks( $post );
		$scope->check();
		if ( ! $blocks ) {
			return $this->result( $id, $index, 'unsupported', __( 'No SiteOrigin widget blocks were found in this post.', 'so-widgets-bundle' ) );
		}
		if ( $index === null && ! isset( $input['widget_index'] ) && count( $blocks ) === 1 ) {
			$index = 0;
		}
		if ( $index === null || ! isset( $blocks[ $index ] ) ) {
			return $this->result( $id, $index, 'widget-ambiguous', __( 'Choose an index from the list of widgets in this post.', 'so-widgets-bundle' ) );
		}
		$entry = $blocks[ $index ];
		$class = $entry['widget_class'];
		if ( ! $class || ( isset( $input['widget_class'] ) && strcasecmp( $class, Values::text( $input['widget_class'] ) ) !== 0 ) ) {
			return $this->result( $id, $index, 'unsupported', __( 'The selected block does not match this widget.', 'so-widgets-bundle' ) );
		}
		$instance = SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $class );
		$scope->check();
		if ( ! $instance instanceof SiteOrigin_Widget ) {
			return $this->result( $id, $index, 'widget-unavailable', __( 'Activate the widget before updating it.', 'so-widgets-bundle' ) );
		}
		$target     = null;
		$occurrence = 0;
		foreach ( array_slice( $blocks, 0, $index ) as $other ) {
			if ( $other['block_name'] === $entry['block_name'] && $other['widget_class'] === $class ) {
				++$occurrence;
			}
		}
		foreach ( BlockContent::tokens( $post->post_content ) as $token ) {
			if ( $token['class'] === $class && $token['name'] === $entry['block_name'] && $occurrence-- === 0 ) {
				$target = $token;
				break;
			}
		}
		if ( ! $target || $target['attrs']['widgetData'] !== $entry['widget_data'] ) {
			return $this->result( $id, $index, 'unsupported', __( 'The selected block could not be isolated.', 'so-widgets-bundle' ) );
		}
		$attrs = SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::patch( array( 'widgetClass' => $class ) + $target['attrs'], $input['widget_data'] ?? array() );
		$scope->check();
		if ( is_wp_error( $attrs ) ) {
			return $this->result( $id, $index, 'unsupported', $attrs->get_error_message() );
		}
		$new     = BlockContent::serialize( $post->post_content, $target, $attrs, '' );
		$content = substr_replace( $post->post_content, $new, $target['start'], $target['length'] );
		$current = get_post( $id );
		if ( ! $current || $current->post_content !== $post->post_content || $current->post_modified_gmt !== $post->post_modified_gmt ) {
			return $this->result( $id, $index, 'post-changed', __( 'Reload the post before applying this edit.', 'so-widgets-bundle' ) );
		}
		$reason = $this->writable( $current, $index );
		if ( $reason ) {
			return $reason;
		}
		$scope->check();
		$permission = $this->widget_update_permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$scope->check();
		$stored = self::commit( $scope, $current, $content );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$post  = $scope->current() && current_user_can( 'edit_post', $id ) && $scope->current() ? get_post( $stored ) : null;
		$fresh = $post ? $reader->get_qualifying_widget_blocks( $post ) : array();
		if ( ! isset( $fresh[ $index ] ) || $fresh[ $index ]['widget_class'] !== $class ) {
			return $this->unconfirmed( $id, $index );
		}
		$paths = SiteOrigin\Widgets\PasswordFields::paths( $instance->form_options(), $instance );
		$scope->check();
		return $this->result( $id, $index, 'ok', '', SiteOrigin\Widgets\PasswordFields::omit( $fresh[ $index ]['widget_data'], $paths ) );
	}
}
