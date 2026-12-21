<?php

use SiteOrigin\Widgets\Builders;

defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Bundle_Beaver_Builder {
	public static function single() {
		static $bridge;
		if ( ! $bridge ) {
			$bridge = new self();
		}
		return $bridge;
	}

	public function __construct() {
		add_action( 'wp', array( $this, 'init' ), 9 );
		add_action( 'fl_builder_ui_enqueue_scripts', array( $this, 'enqueue_active_widgets_scripts' ), 50 );
	}

	public function init() {
		if ( ! is_callable( array( 'FLBuilderModel', 'is_builder_active' ) ) || ! FLBuilderModel::is_builder_active() || ! Builders::canEdit() ) {
			return;
		}
		add_filter( 'siteorigin_widgets_form_show_preview_button', '__return_false' );
		add_action( 'wp_enqueue_scripts', array( Builders::class, 'preview' ), 100 );
		// The classic editor shares the document with its preview.
		if ( ! is_callable( array( 'FLBuilderUIIFrame', 'is_enabled' ) ) || ! FLBuilderUIIFrame::is_enabled() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_active_widgets_scripts' ), 100 );
		}
	}

	public function enqueue_active_widgets_scripts() {
		Builders::editor();
		add_action( 'wp_print_footer_scripts', array( $this, 'print_footer_templates' ), 2 );
	}

	public function print_footer_templates() {
		Builders::footer();
	}
}
