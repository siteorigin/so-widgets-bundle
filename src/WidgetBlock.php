<?php

use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\BlockIcon;
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Rest;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Bridge the historical PHP block API to the shared editor and save handlers. */
class SiteOrigin_Widgets_Bundle_Widget_Block {
	public $widgetAnchor        = '';
	public $widgetBlocks        = array();
	public $hasMigrationConsent = false;

	public static function single() {
		static $blocks;
		if ( ! $blocks ) {
			$blocks = new self();
		}
		return $blocks;
	}

	public function refresh_consent() {
		if ( is_multisite() && 'switch_blog' === current_action() && ! SiteOrigin\Shared\NetworkSites::ready() ) {
			$this->hasMigrationConsent = false;
			return;
		}
		$this->hasMigrationConsent = (bool) get_option( 'sowb_block_migration', false );
	}

	public function __construct() {
		$this->refresh_consent();
		add_action( 'switch_blog', array( $this, 'refresh_consent' ) );
		add_action( 'add_option_sowb_block_migration', array( $this, 'refresh_consent' ) );
		add_action( 'update_option_sowb_block_migration', array( $this, 'refresh_consent' ) );
		add_action( 'delete_option_sowb_block_migration', array( $this, 'refresh_consent' ) );
		add_action( 'wp_ajax_so_widgets_block_migration_notice_consent', array( $this, 'block_migration_consent' ) );
		add_filter( 'siteorigin_panels_filter_content_enabled', array( $this, 'disable_panels_content_for_widget_blocks' ), 10, 2 );
	}

	public function setup_rest_validation() {
		// One save callback covers REST, classic editing and programmatic inserts.
		add_filter( 'wp_insert_post_data', array( Blocks::class, 'save' ), 18, 3 );
	}

	public function add_rest_validation_for_registered_post_type( $post_type, $post_type_object ) {
		if ( ! empty( $post_type_object->show_in_rest ) ) {
			$this->setup_rest_validation();
		}
	}

	public function disable_panels_content_for_widget_blocks( $enabled, $post = null ) {
		// Page Builder 3 explicitly chooses the document that owns rendering.
		if ( is_admin() || ( defined( 'SITEORIGIN_PANELS_VERSION' ) && version_compare( SITEORIGIN_PANELS_VERSION, '3.0.0', '>=' ) ) ) {
			return $enabled;
		}
		$post = $post ?: get_post();
		if ( ! $enabled || ! $post || empty( $post->post_content ) || strpos( $post->post_content, 'wp:sowb/' ) === false ) {
			return $enabled;
		}
		if ( BlockContent::mentions( $post->post_content, 'siteorigin-panels/layout-block' ) ) {
			return $enabled;
		}
		foreach ( parse_blocks( $post->post_content ) as $item ) {
			if ( SiteOrigin_Widgets_Bundle_Compatibility::single()->find_sowb_block( $item ) ) {
				return false;
			}
		}
		return $enabled;
	}

	/**
	 * WB doesn't own panels_data, and a widget inside a reusable template need
	 * not indicate the author intended to detach their whole layout.
	 */
	public function clear_panels_data_for_widget_blocks( $post, $request, $creating ) {
		if ( ! $creating && ! $this->disable_panels_content_for_widget_blocks( true, $post ) ) {
			do_action( 'siteorigin_widgets_blocks_saved', $post, $request );
		}
	}

	public function register_widget_block() {
		Blocks::register();
	}

	public function setup_block_category( $categories ) {
		return Blocks::categories( $categories );
	}

	public static function get_widget_icon( $widget_file ) {
		return BlockIcon::read( $widget_file );
	}

	public function enqueue_widget_block_editor_assets() {
		Assets::editor();
	}

	public function add_widget_id( $id, $instance, $widget ) {
		return $this->widgetAnchor ?: $id;
	}

	public function legacy_render_widget_block( $block_content, $block, $instance ) {
		return $this->render_widget_block( $block_content, $block, $instance );
	}

	public function render_widget_block( $block_content, $block, $instance ) {
		$name = $instance->name ?? $instance->parsed_block['blockName'] ?? Blocks::LEGACY;
		return Blocks::render( (array) $block_content, Values::text( $block ), (object) array( 'name' => $name ) );
	}

	public function server_side_validation( $prepared_post, $request ) {
		if ( is_wp_error( $prepared_post ) || empty( $prepared_post->post_content ) ) {
			return $prepared_post;
		}
		$previous                    = ! empty( $prepared_post->ID ) ? get_post( $prepared_post->ID ) : null;
		$prepared_post->post_content = Blocks::rewrite(
			$prepared_post->post_content,
			$previous->post_content ?? '',
			(int) ( $prepared_post->post_author ?? 0 )
		);
		return $prepared_post;
	}

	public static function icon_font_style_uri( $handle, $families ) {
		if ( is_string( $handle ) && preg_match( '/^siteorigin-widget-icon-font-([a-zA-Z0-9_-]+)$/D', $handle, $match ) ) {
			$url = $families[ $match[1] ]['style_uri'] ?? '';
			if ( is_string( $url ) && $url !== '' ) {
				return $url;
			}
		}
		return null;
	}

	public function sanitize_blocks( $block, $lenient = false ) {
		if ( ! is_array( $block ) ) {
			return $block;
		}
		if ( strpos( Values::text( $block['blockName'] ?? '' ), 'sowb/' ) === 0 ) {
			return $lenient ? $this->sanitize_block_leniently( $block ) : $this->sanitize_block( $block );
		}
		foreach ( (array) ( $block['innerBlocks'] ?? array() ) as $index => $nested ) {
			$verified = $this->sanitize_blocks( $nested, $lenient );
			if ( is_wp_error( $verified ) ) {
				return $verified;
			}
			$block['innerBlocks'][ $index ] = $verified;
		}
		return $block;
	}

	public function sanitize_block( $block ) {
		$attrs = Values::data( $block['attrs'] ?? array() );
		$class = $this->resolve_widget_class( $attrs, $block['blockName'] ?? Blocks::LEGACY );
		if ( ! $class && ! isset( $attrs['widgetClass'] ) ) {
			return $block;
		}
		$attrs['widgetClass'] = $class;
		$preview              = $this->get_widget_preview( $attrs, false );
		if ( is_wp_error( $preview ) ) {
			return $preview;
		}
		$block['attrs'] = $preview + Blocks::wrapper( $attrs );
		return $block;
	}

	public function sanitize_block_leniently( $block ) {
		$attrs = Values::data( $block['attrs'] ?? array() );
		$saved = $this->sanitize_block( $block );
		unset( $attrs['widgetMarkup'], $attrs['widgetIcons'], $attrs['html'], $attrs['anchor'], $attrs['className'], $attrs['align'] );
		$clean          = is_wp_error( $saved ) || ! isset( $saved['attrs']['html'] ) ?
			array(
				'widgetMarkup' => '',
				'widgetIcons'  => array(),
			) : $saved['attrs'];
		$block['attrs'] = $clean + Blocks::wrapper( Values::data( $block['attrs'] ?? array() ) ) + $attrs;
		return $block;
	}

	public function get_editor_preview( $block ) {
		return $this->get_widget_preview( $block );
	}

	public function get_widget_preview( $block, $just_html = true ) {
		$attrs  = $block instanceof WP_REST_Request ? $block->get_params() : (array) $block;
		$widget = Catalog::widget( $attrs['widgetClass'] ?? '' );
		if ( ! $widget ) {
			return new WP_Error( 'sowb_widget_unavailable', __( 'This widget is unavailable.', 'so-widgets-bundle' ), array( 'status' => 400 ) );
		}
		$data = $attrs['widgetData'] ?? array();
		if ( ! is_array( $data ) && $data !== '' ) {
			return new WP_Error( 'rest_invalid_param', __( 'Invalid widget data.', 'so-widgets-bundle' ), array( 'status' => 400 ) );
		}
		return Context::preview(
			static function () use ( $widget, $data, $attrs, $just_html ) {
				$clean  = $data ? $widget->update_without_saving( $data ) : array();
				$html   = Rest::safePreview( $widget->html( $clean, Blocks::wrapper( $attrs ) ) );
				$result = array(
					'html'        => $html,
					'widgetIcons' => array(),
				);
				if ( ! $just_html ) {
					$result['widgetClass']  = get_class( $widget );
					$result['widgetData']   = $clean;
					$result['widgetMarkup'] = '';
				}
				return $result;
			}
		);
	}

	public static function floor_string( $text ) {
		$value = wp_kses_post( Values::text( $text ) );
		return SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::neutralize_shortcodes( $value );
	}

	public function sanitize_widget_block_untrusted( array $attrs, $patch ) {
		return SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::patch( $attrs, $patch );
	}

	public function resolve_widget_class( $attrs, $block_name ) {
		$name       = Values::text( $block_name );
		$attributes = Values::data( $attrs );
		return Blocks::resolve( $name ?: Blocks::LEGACY, $attributes ) ?: null;
	}

	public function block_migration_consent() {
		siteorigin_verify_request_permissions( 'manage_options', 'nonce', 'so_block_migration_consent' );
		update_option( 'sowb_block_migration', get_current_user_id(), false );
		wp_send_json_success();
	}

	public function load_editor_scripts() {
		Assets::editor();
		if ( function_exists( 'wp_enqueue_editor' ) ) {
			wp_enqueue_editor();
		}
	}
}
