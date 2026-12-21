<?php
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Block_Abilities {
	public static function single() {
		static $instance;
		return $instance ?: ( $instance = new self() );
	}

	public function __construct() {
		add_action( 'wp_abilities_api_init', [ $this, 'register_abilities' ] );
	}

	public function register_abilities() {
		$id = [ 'type' => 'integer', 'minimum' => 1 ];
		$number = [ 'type' => 'integer' ];
		$string = [ 'type' => 'string' ];
		$text = [ 'type' => [ 'string', 'null' ] ];
		$boolean = [ 'type' => 'boolean' ];
		$object = [ 'type' => 'object' ];
		$index = [ 'type' => 'integer', 'minimum' => 0 ];
		$entry = [
			'widget_index' => $number, 'block_name' => $string, 'widget_class' => $text, 'widget_name' => $text,
			'active' => $boolean, 'anchor' => $text, 'class_name' => $text, 'widget_data' => $object,
		];
		SiteOrigin_Widgets_Abilities::register(
			'widget-get', __( 'Read SiteOrigin widget blocks', 'so-widgets-bundle' ),
			__( 'List the widgets in a post you can edit, in document order.', 'so-widgets-bundle' ),
			[ 'type' => 'object', 'properties' => [ 'post_id' => $id ], 'required' => [ 'post_id' ], 'additionalProperties' => false ],
			[
				'type' => 'object',
				'properties' => [
					'post_id' => $number, 'widget_count' => $number, 'unscanned_refs' => $boolean,
					'widgets' => [ 'type' => 'array', 'items' => [ 'type' => 'object', 'properties' => $entry ] ],
				],
			],
			[ $this, 'widget_get_permission' ], [ $this, 'widget_get' ]
		);
		SiteOrigin_Widgets_Abilities::register(
			'widget-update', __( 'Update a SiteOrigin widget block', 'so-widgets-bundle' ),
			__( 'Change selected settings of one widget in an unlocked draft or pending post. Supply widget_index when there is more than one widget.', 'so-widgets-bundle' ),
			[
				'type' => 'object',
				'properties' => [
					'post_id' => $id, 'widget_data' => $object, 'widget_index' => $index, 'widget_class' => $string,
				],
				'required' => [ 'post_id', 'widget_data' ], 'additionalProperties' => false,
			],
			[
				'type' => 'object',
				'properties' => [
					'post_id' => $number, 'updated' => $boolean, 'widget_index' => [ 'type' => [ 'integer', 'null' ] ],
					'status' => [
						'type' => 'string',
						'enum' => [ 'ok', 'widget-ambiguous', 'unsupported', 'not-found', 'widget-unavailable', 'post-status-not-allowed', 'post-locked', 'post-changed', 'readback-failed' ],
					],
					'message' => $string, 'widget_data' => $object,
				],
			],
			[ $this, 'widget_update_permission' ], [ $this, 'widget_update' ], false
		);
	}

	public function widget_get_permission( $input ) {
		return SiteOrigin_Widgets_Bundle_AI_Exposure::single()->rest_get_widgets_permission( [ 'id' => $input['post_id'] ?? 0 ] );
	}

	public function widget_get( $input ) {
		$permission = $this->widget_get_permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		return SiteOrigin_Widgets_Bundle_AI_Exposure::single()->read_widgets( (int) $input['post_id'] );
	}

	public function widget_update_permission( $input ) {
		return $this->widget_get_permission( $input );
	}

	private function result( int $id, $index, string $status, string $message, array $data = [] ) : array {
		return [
			'post_id' => $id, 'widget_index' => $index,
			'updated' => in_array( $status, [ 'ok', 'readback-failed' ], true ),
			'status' => $status, 'message' => $message,
			'widget_data' => SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::redact( $data ) ?: new stdClass(),
		];
	}

	private function writable( WP_Post $post, $index ) {
		if ( wp_is_post_revision( $post ) || wp_is_post_autosave( $post ) ) {
			return $this->result( $post->ID, $index, 'unsupported', __( 'Select a draft, not a revision.', 'so-widgets-bundle' ) );
		}
		if ( ! in_array( $post->post_status, [ 'draft', 'pending' ], true ) ) {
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
		$permission = $this->widget_update_permission( $input );
		if ( is_wp_error( $permission ) ) {
			return $permission;
		}
		$id = (int) $input['post_id'];
		$index = isset( $input['widget_index'] ) && is_int( $input['widget_index'] ) ? $input['widget_index'] : null;
		$post = get_post( $id );
		if ( ! $post ) {
			return $this->result( $id, $index, 'not-found', __( 'Post unavailable.', 'so-widgets-bundle' ) );
		}
		$reason = $this->writable( $post, $index );
		if ( $reason ) {
			return $reason;
		}
		$reader = SiteOrigin_Widgets_Bundle_AI_Exposure::single();
		$blocks = $reader->get_qualifying_widget_blocks( $post );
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
		if ( ! $instance instanceof SiteOrigin_Widget ) {
			return $this->result( $id, $index, 'widget-unavailable', __( 'Activate the widget before updating it.', 'so-widgets-bundle' ) );
		}
		$target = null;
		$occurrence = 0;
		foreach ( array_slice( $blocks, 0, $index ) as $other ) {
			if ( $other['block_name'] === $entry['block_name'] && $other['widget_class'] === $class ) {
				$occurrence++;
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
		$attrs = SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::patch( [ 'widgetClass' => $class ] + $target['attrs'], $input['widget_data'] ?? [] );
		if ( is_wp_error( $attrs ) ) {
			return $this->result( $id, $index, 'unsupported', $attrs->get_error_message() );
		}
		$new = get_comment_delimited_block_content( $target['name'], $attrs, '' );
		$content = substr_replace( $post->post_content, $new, $target['start'], $target['length'] );
		$current = get_post( $id );
		if ( ! $current || $current->post_content !== $post->post_content || $current->post_modified_gmt !== $post->post_modified_gmt ) {
			return $this->result( $id, $index, 'post-changed', __( 'Reload the post before applying this edit.', 'so-widgets-bundle' ) );
		}
		$reason = $this->writable( $current, $index );
		if ( $reason ) {
			return $reason;
		}
		$stored = wp_update_post( wp_slash( [ 'ID' => $id, 'post_content' => $content ] ), true );
		if ( is_wp_error( $stored ) ) {
			return $stored;
		}
		$fresh = $reader->get_qualifying_widget_blocks( get_post( $stored ) );
		if ( ! isset( $fresh[ $index ] ) || $fresh[ $index ]['widget_class'] !== $class ) {
			return $this->result( $id, $index, 'readback-failed', __( 'Review the saved post to confirm the changes.', 'so-widgets-bundle' ) );
		}
		return $this->result( $id, $index, 'ok', '', $fresh[ $index ]['widget_data'] );
	}
}
