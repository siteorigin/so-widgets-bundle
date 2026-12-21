<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Shared editor and preview resources for external WordPress widget controls. */
final class Builders {
	private static $loaded = array();

	public static function providers(): array {
		return array(
			'Beaver Builder'  => array( 'FLBuilderModel', __DIR__ . '/BeaverBuilder.php' ),
			'Elementor'       => array( 'Elementor\Plugin', __DIR__ . '/Elementor.php' ),
			'Visual Composer' => array( 'Vc_Manager', __DIR__ . '/WPBakery.php' ),
		);
	}

	public static function register() {
		if ( class_exists( 'Elementor\Plugin', false ) ) {
			require_once __DIR__ . '/Elementor.php';
			\SiteOrigin_Widgets_Bundle_Elementor::single();
		}
		if ( class_exists( 'FLBuilderModel', false ) ) {
			require_once __DIR__ . '/BeaverBuilder.php';
			\SiteOrigin_Widgets_Bundle_Beaver_Builder::single();
		}
	}

	public static function canEdit(): bool {
		if ( ! is_user_logged_in() ) {
			return false;
		}
		$target = get_queried_object();
		if ( $target instanceof \WP_Post ) {
			return current_user_can( 'edit_post', $target->ID ) || current_user_can( 'edit_theme_options' );
		}
		return current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' );
	}

	/** A frontend canvas can request these from more than one action. */
	private static function load( string $method ) {
		if ( ! self::canEdit() ) {
			return;
		}
		$active = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			if ( ! $widget instanceof \SiteOrigin_Widget ) {
				continue;
			}
			$slug = Catalog::slug( get_class( $widget ) );
			$key  = $method . ':' . spl_object_hash( $widget );
			if ( isset( self::$loaded[ $key ] ) || ( $slug && empty( $active[ $slug ] ) ) ) {
				continue;
			}
			self::$loaded[ $key ] = true;
			if ( $method === 'editor' ) {
				$widget->enqueue_scripts();
			} elseif ( $method === 'preview' ) {
				$widget->enqueue_frontend_scripts( array() );
			} elseif ( $method === 'footer' ) {
				$widget->footer_admin_templates();
			}
		}
	}

	public static function editor() {
		if ( ! self::canEdit() ) {
			return;
		}
		add_filter( 'siteorigin_widgets_is_preview', '__return_true' );
		add_filter( 'siteorigin_widgets_form_show_preview_button', '__return_false' );
		self::load( 'editor' );
	}

	public static function preview() {
		if ( self::canEdit() ) {
			add_filter( 'siteorigin_widgets_is_preview', '__return_true' );
			wp_enqueue_style( 'sowb-canvas' );
			self::load( 'preview' );
		}
	}

	public static function footer() {
		if ( wp_script_is( 'sowb-editor', 'enqueued' ) ) {
			self::load( 'footer' );
		}
	}
}
