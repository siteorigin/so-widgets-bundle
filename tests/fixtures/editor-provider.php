<?php
/** Verify the optional PHP extension contract in a real builder installation. */
defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Editor_Provider_Widget extends SiteOrigin_Widget {
	public $calls = array();
	public function __construct() {
		parent::__construct( 'sowb-provider-probe', 'Editor controls' );
	}
	public function enqueue_admin_scripts() {
		$this->calls[] = 'controls';
	}
	public function enqueue_frontend_scripts( $instance ) {
		$this->calls[] = 'preview';
	}
	public function footer_admin_templates() {
		$this->calls[] = 'footer';
	}
}

( static function () use ( $compat, $provider, $expect ) {
	$identity = $compat->get_active_builder();
	$expect( $identity === $compat->get_active_builder() && ! empty( $identity['file_path'] ) && is_file( $identity['file_path'] ), 'Read the active builder and its loadable adapter more than once.' );
	$expect( $compat->is_builder_active( $identity ), 'The same builder metadata is accepted as input.' );
	$class = $provider === 'elementor' ? 'SiteOrigin_Widgets_Bundle_Elementor' : 'SiteOrigin_Widgets_Bundle_Beaver_Builder';
	$expect( class_exists( $class, false ), 'Load the builder-specific public interface.' );
	$service = $class::single();
	$expect( $service === $class::single(), 'Reuse the adapter on a second request.' );
	$expect( is_callable( array( $service, 'print_footer_templates' ) ), 'Custom extension footer callback exists.' );
	if ( $provider === 'elementor' ) {
		$expect( $service->is_elementor_preview( true ), 'Respect an existing preview signal.' );
		$expect( has_action( 'wp_ajax_elementor_editor_get_wp_widget_form', array( $service, 'ajax_render_widget_form' ) ) !== false, 'The provider owns the settings endpoint.' );
		$service->ajax_render_widget_form();
		$expect( ! apply_filters( 'siteorigin_widgets_form_show_preview_button', true ), 'The live builder supplies the preview.' );
	}
	$probe = new SOWB_Editor_Provider_Widget();
	$key   = get_class( $probe );
	$GLOBALS['wp_widget_factory']->widgets[ $key ] = $probe;
	try {
		$account = get_current_user_id();
		try {
			wp_set_current_user( 0 );
			$service->enqueue_active_widgets_scripts();
			SiteOrigin\Widgets\Builders::preview();
			$service->print_footer_templates();
			$expect( $probe->calls === array(), 'A visitor cannot request the editor or preload extension controls.' );
		} finally {
			wp_set_current_user( $account );
		}
		for ( $i = 0; $i < 2; ++$i ) {
			$service->enqueue_active_widgets_scripts();
			if ( $provider === 'elementor' ) {
				$service->enqueue_frontend_scripts();
			} else {
				SiteOrigin\Widgets\Builders::preview();
			}
			$service->print_footer_templates();
		}
		$expect( $probe->calls === array( 'controls', 'preview', 'footer' ), 'Load widget-specific assets once in each context.' );
		$expect( wp_script_is( 'sowb-editor', 'enqueued' ) && wp_style_is( 'sowb-front', 'enqueued' ), 'Both the form and canvas have their required resources.' );
	} finally {
		unset( $GLOBALS['wp_widget_factory']->widgets[ $key ] );
	}
} )();
