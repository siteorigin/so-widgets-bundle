<?php

use SiteOrigin\Widgets\Admin;
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Public management entry points retained for classic integrations. */
trait SiteOrigin_Widgets_Bundle_Admin {
	private function register_admin_actions() {
		add_action( 'admin_init', array( $this, 'admin_activate_widget' ) );
		foreach ( array(
			'so_widgets_bundle_manage'     => 'admin_ajax_manage_handler',
			'so_widgets_setting_form'      => 'admin_ajax_settings_form',
			'so_widgets_setting_save'      => 'admin_ajax_settings_save',
			'sow_get_javascript_variables' => 'admin_ajax_get_javascript_variables',
		) as $command => $method ) {
			add_action( 'wp_ajax_' . $command, array( $this, $method ) );
		}
	}

	public function set_plugin_textdomain() {
		return load_plugin_textdomain( 'so-widgets-bundle', false, dirname( plugin_basename( SOW_BUNDLE_BASE_FILE ) ) . '/languages' );
	}

	public function handle_update( $old_version, $new_version ) {
		if ( $old_version !== $new_version ) {
			$this->check_for_new_widgets();
			wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
		}
	}

	public function check_for_new_widgets() {
		$known = get_option( 'siteorigin_widgets_old_widgets', '' );
		$slugs = array_values( wp_list_pluck( $this->get_widgets_list(), 'ID' ) );
		$added = $known ? array_values( array_diff( $slugs, explode( ',', $known ) ) ) : array();
		if ( $added ) {
			update_option( 'siteorigin_widgets_new_widgets', $added );
		}
		update_option( 'siteorigin_widgets_old_widgets', implode( ',', $slugs ) );
		return $added;
	}

	public function admin_enqueue_scripts( $prefix ) {
		Admin::assets( $prefix );
	}

	public function admin_register_scripts() {
		if ( ! wp_script_is( 'sowb-editor', 'registered' ) ) {
			Assets::register();
		}
	}

	public function admin_activate_widget() {
		$action = sanitize_key( wp_unslash( Values::text( $_GET['widget_action'] ?? '' ) ) );
		if ( ! in_array( $action, array( 'activate', 'deactivate' ), true ) || ( $_GET['page'] ?? '' ) !== Admin::PAGE ) {
			return;
		}
		siteorigin_verify_request_permissions( Admin::permission(), '_wpnonce', 'siteorigin_widget_action' );
		$id      = sanitize_key( wp_unslash( Values::text( $_GET['widget'] ?? '' ) ) );
		$success = ( $action === 'activate' ) ? $this->activate_widget( $id ) : $this->deactivate_widget( $id );
		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => Admin::PAGE,
					'saved' => (int) $success,
				),
				admin_url( 'plugins.php' )
			)
		);
		exit;
	}

	public function admin_ajax_manage_handler() {
		siteorigin_verify_request_permissions( Admin::permission(), '_wpnonce', 'manage_so_widget' );
		$id       = sanitize_key( wp_unslash( Values::text( $_POST['widget'] ?? '' ) ) );
		$activate = Values::yes( $_POST['active'] ?? '' );
		$success  = $activate ? $this->activate_widget( $id ) : $this->deactivate_widget( $id );
		wp_send_json( array( 'done' => $success ), $success ? 200 : 400 );
	}

	/** Match an identifier to a trusted registration, without opening a submitted file. */
	public function widget_for_settings( $id ) {
		$id = ltrim( wp_normalize_path( Values::text( $id ) ), '/' );
		foreach ( $this->get_widgets_list() as $item ) {
			$slug   = $item['ID'];
			$legacy = dirname( plugin_basename( SOW_BUNDLE_BASE_FILE ) ) . '/widgets/' . $slug . '/' . $slug . '.php';
			if ( in_array( $id, array( $slug, $legacy, plugin_basename( $item['File'] ) ), true ) ) {
				return Catalog::widget( $slug ) ?: Catalog::widget( SiteOrigin_Widgets_Widget_Manager::single()->get_class_from_path( $item['File'] ) );
			}
		}
		return null;
	}

	private function check_settings_request( $nonce ) {
		siteorigin_verify_request_permissions( Admin::permission(), '_wpnonce', $nonce );
		$widget = $this->widget_for_settings( SiteOrigin_Widgets_Bundle_Actions::request( 'id' ) );
		if ( ! $widget || ! $widget->has_form( 'settings' ) ) {
			wp_die( esc_html__( 'Settings could not be loaded.', 'so-widgets-bundle' ), '', array( 'response' => 404 ) );
		}
		return $widget;
	}

	public function admin_ajax_settings_form() {
		$widget = $this->check_settings_request( 'display-widget-form' );
		$url    = add_query_arg(
			array(
				'action' => 'so_widgets_setting_save',
				'id'     => rawurlencode( SiteOrigin_Widgets_Bundle_Actions::request( 'id' ) ),
			),
			admin_url( 'admin-ajax.php' )
		);
		echo '<form method="post" action="' . esc_url( $url ) . '">';
		wp_nonce_field( 'save-widget-settings' );
		Admin::settings( $widget );
		submit_button();
		echo '</form>';
		wp_die();
	}

	public function admin_ajax_settings_save() {
		$widget   = $this->check_settings_request( 'save-widget-settings' );
		$settings = wp_unslash( $_POST['settings'] ?? null );
		if ( is_string( $settings ) ) {
			$settings = json_decode( $settings, true, 64 );
		}
		if ( ! is_array( $settings ) ) {
			$keys     = (array) wp_unslash( $_POST[ 'widget-' . $widget->id_base ] ?? array() );
			$settings = reset( $keys );
		}
		if ( ! is_array( $settings ) ) {
			wp_send_json_error( array(), 400 );
		}
		$widget->save_global_settings( $settings );
		wp_send_json_success();
	}

	public function admin_menu_init() {
		Admin::menu();
	}

	public function admin_page() {
		Admin::page();
	}

	public function admin_ajax_get_javascript_variables() {
		siteorigin_verify_request_permissions();
		$widget = Catalog::widget( SiteOrigin_Widgets_Bundle_Actions::request( 'widget' ) );
		if ( ! $widget ) {
			wp_send_json_error( array(), 400 );
		}
		wp_send_json( $widget->get_javascript_variables() );
	}

	public function widget_uasort( $widget_a, $widget_b ) {
		return strnatcasecmp( Values::text( $widget_a['Name'] ?? '' ), Values::text( $widget_b['Name'] ?? '' ) );
	}

	public function register_general_scripts() {
		$this->admin_register_scripts();
	}

	public function enqueue_active_widgets_scripts() {
		$this->enqueue_registered_widgets_scripts( true, is_admin() );
	}

	public function enqueue_registered_widgets_scripts( $front_end = true, $admin = true ) {
		if ( $front_end ) {
			wp_enqueue_style( 'sowb-canvas' );
		}
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			if ( ! $widget instanceof SiteOrigin_Widget ) {
				continue;
			}
			if ( $front_end ) {
				$widget->enqueue_frontend_scripts( array() );
			}
			if ( $admin && is_admin() ) {
				$widget->enqueue_scripts();
			}
		}
	}

	public function include_widgets_css_in_autoptimize( $excluded, $content ) {
		// Shared styles are registered as normal WordPress handles in v2.
		return $excluded;
	}
}
