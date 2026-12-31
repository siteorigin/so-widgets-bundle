<?php

use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\PasswordFields;
use SiteOrigin\Widgets\SettingsPasswords;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

function siteorigin_widgets_load_meta_box_manager() {
	if ( ! ( ( $GLOBALS['sow_meta_box_manager'] ?? null ) instanceof SiteOrigin_Widget_Meta_Box_Manager ) ) {
		$GLOBALS['sow_meta_box_manager'] = SiteOrigin_Widget_Meta_Box_Manager::single();
	}
}

/** Per-post settings contributed by several widgets share one editor panel. */
class SiteOrigin_Widget_Meta_Box_Manager extends SiteOrigin_Widget {
	const POST_META_KEY = 'siteorigin-widgets-post-meta';
	private $sections   = array();

	public static function single() {
		static $manager;
		if ( ! $manager ) {
			$manager = new self();
		}
		return $manager;
	}

	public function __construct() {
		parent::__construct( 'sow-meta-box-manager', __( 'SiteOrigin Widget Settings', 'so-widgets-bundle' ), array( 'has_preview' => false ) );
	}

	public function initialize() {
		$this->_set( 1 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_boxes' ) );
		add_action( 'save_post', array( $this, 'save_widget_post_meta' ) );
	}

	public function append_to_form( $widget_id, $fields, $post_types = 'all' ) {
		if ( is_string( $widget_id ) && $widget_id !== '' && $fields && is_array( $fields ) && $post_types ) {
			$this->sections[] = array( $widget_id, $fields, (array) $post_types );
		}
	}

	private function fields_for( $post_type ) {
		$result = array();
		foreach ( $this->sections as $section ) {
			list( $id, $fields, $types ) = $section;
			if ( in_array( 'all', $types, true ) || in_array( $post_type, $types, true ) ) {
				foreach ( $fields as $name => $field ) {
					$result[ $id . '_' . $name ] = $field;
				}
			}
		}
		return $result;
	}

	public function add_meta_boxes( $post_type ) {
		if ( ! $this->fields_for( $post_type ) ) {
			return;
		}
		Assets::editor();
		add_meta_box(
			'siteorigin-widgets-meta-box',
			$this->name,
			array( $this, 'render_widgets_meta_box' ),
			$post_type,
			'normal',
			'default',
			array( '__block_editor_compatible_meta_box' => true )
		);
	}

	public function render_widgets_meta_box( $post ) {
		$fields = $this->fields_for( $post->post_type );
		if ( ! $fields || ! current_user_can( 'edit_post', $post->ID ) ) {
			return;
		}
		$values = Values::data( get_post_meta( $post->ID, self::POST_META_KEY, true ) );
		$schema = SettingsPasswords::describe( Assets::publicFields( $fields ) );
		$values = array_intersect_key( $values, $fields );
		$values = SettingsPasswords::display( PasswordFields::paths( $schema ), $values, $values, self::POST_META_KEY . '/' . $post->ID );
		wp_nonce_field( 'widget_post_meta_save', '_widget_post_meta_nonce' );
		echo '<div class="sowb-mount" data-sow-schema="' . esc_attr( wp_json_encode( $schema, JSON_HEX_AMP ) ) . '">';
		echo '<input type="hidden" id="widget_post_meta" name="widget_post_meta" class="sowb-value" value="' . esc_attr( wp_json_encode( $values, JSON_HEX_AMP ) ) . '">';
		echo '<div class="sowb-fields-root"></div></div>';
	}

	public function save_widget_post_meta( $post_id ) {
		$nonce = wp_unslash( Values::text( $_POST['_widget_post_meta_nonce'] ?? '' ) );
		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'widget_post_meta_save' ) || ! current_user_can( 'edit_post', $post_id ) ||
			wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}
		$fields = $this->fields_for( get_post_type( $post_id ) );
		$values = json_decode( wp_unslash( Values::text( $_POST['widget_post_meta'] ?? '' ) ), true, 64 );
		if ( ! $fields || ! is_array( $values ) ) {
			return;
		}
		$stored = Values::data( get_post_meta( $post_id, self::POST_META_KEY, true ) );
		$paths  = PasswordFields::paths( $fields, $this );
		$clean  = Values::clean( $fields, $values, $stored, 0, $this, $paths );
		$clean  = SettingsPasswords::keep( $paths, $stored, $values, $clean, self::POST_META_KEY . '/' . $post_id );
		update_post_meta( $post_id, self::POST_META_KEY, wp_slash( $clean + array_diff_key( $stored, $fields ) ) );
	}

	public function get_widget_post_meta( $post_id, $widget_id, $meta_key ) {
		$stored = get_post_meta( $post_id, self::POST_META_KEY, true );
		return $stored[ $widget_id . '_' . $meta_key ] ?? '';
	}
}
