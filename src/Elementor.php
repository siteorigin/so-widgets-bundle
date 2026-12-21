<?php

use SiteOrigin\Widgets\Builders;

defined( 'ABSPATH' ) || exit;

/** Public bridge for a WordPress Widget embedded in an Elementor document. */
class SiteOrigin_Widgets_Bundle_Elementor {
	public static function single() {
		static $bridge;
		if ( ! $bridge ) {
			$bridge = new self();
		}
		return $bridge;
	}

	public function __construct() {
		add_filter( 'siteorigin_widgets_is_preview', array( $this, 'is_elementor_preview' ) );
		add_action( 'wp_ajax_elementor_editor_get_wp_widget_form', array( $this, 'ajax_render_widget_form' ), 1 );
		add_action( 'elementor/editor/before_enqueue_scripts', array( $this, 'enqueue_active_widgets_scripts' ), 25 );
		add_action( 'elementor/preview/enqueue_styles', array( $this, 'enqueue_frontend_scripts' ) );
		add_action( 'template_redirect', array( $this, 'init_preview' ) );
	}

	public function init_preview() {
		if ( $this->is_elementor_preview() ) {
			add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_scripts' ) );
		}
	}

	public function enqueue_frontend_scripts() {
		Builders::preview();
	}

	public function enqueue_active_widgets_scripts() {
		Builders::editor();
		add_action( 'wp_print_footer_scripts', array( $this, 'print_footer_templates' ), 2 );
	}

	public function print_footer_templates() {
		Builders::footer();
	}

	public function is_elementor_preview( $is_preview = false ): bool {
		if ( $is_preview ) {
			return true;
		}
		if ( ! Builders::canEdit() || ! is_callable( array( 'Elementor\Plugin', 'instance' ) ) ) {
			return false;
		}
		if ( doing_action( 'wp_ajax_elementor_ajax' ) ) {
			return true;
		}
		$provider = \Elementor\Plugin::instance();
		foreach ( array(
			'editor'  => 'is_edit_mode',
			'preview' => 'is_preview_mode',
		) as $component => $method ) {
			if ( isset( $provider->$component ) && is_callable( array( $provider->$component, $method ) ) && $provider->$component->$method() ) {
				return true;
			}
		}
		return false;
	}

	/** Elementor owns authentication and the response, we only adjust presentation. */
	public function ajax_render_widget_form() {
		if ( Builders::canEdit() ) {
			add_filter( 'siteorigin_widgets_form_show_preview_button', '__return_false' );
		}
	}
}
