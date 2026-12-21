<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Attach to the builder shell separately from its preview iframe. */
final class Builders {
	public static function register() {
		add_action( 'elementor/editor/before_enqueue_scripts', array( self::class, 'editor' ), 25 );
		add_action( 'elementor/preview/enqueue_styles', array( self::class, 'preview' ) );
		add_action( 'fl_builder_ui_enqueue_scripts', array( self::class, 'editor' ), 50 );
		add_action( 'wp_enqueue_scripts', array( self::class, 'beaver' ), 100 );
	}

	private static function canEdit(): bool {
		$id = get_queried_object_id();
		return ( $id && current_user_can( 'edit_post', $id ) ) || current_user_can( 'edit_posts' ) || current_user_can( 'edit_pages' ) || current_user_can( 'edit_theme_options' );
	}

	public static function editor() {
		if ( ! self::canEdit() ) {
			return;
		}
		add_filter( 'siteorigin_widgets_is_preview', '__return_true' );
		add_filter( 'siteorigin_widgets_form_show_preview_button', '__return_false' );
		Assets::editor();
	}

	public static function preview() {
		if ( ! self::canEdit() ) {
			return;
		}
		add_filter( 'siteorigin_widgets_is_preview', '__return_true' );
		// Modules inserted on an empty canvas still need the interactive runtime.
		wp_enqueue_style( 'sowb-front' );
		wp_enqueue_script( 'sowb-front' );
	}

	public static function beaver() {
		if ( ! class_exists( 'FLBuilderModel', false ) || ! is_callable( array( 'FLBuilderModel', 'is_builder_active' ) ) || ! \FLBuilderModel::is_builder_active() ) {
			return;
		}
		self::preview();
		// The classic interface uses one document for the controls and preview.
		if ( ! is_callable( array( 'FLBuilderUIIFrame', 'is_enabled' ) ) || ! \FLBuilderUIIFrame::is_enabled() ) {
			self::editor();
		}
	}
}
