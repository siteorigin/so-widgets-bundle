<?php
use SiteOrigin\Widgets\RichEditor;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** WordPress and shortcode-plugin button adapters for classic editor hosts. */
trait SiteOrigin_Widget_Editor_Hooks {
	private function local_editor_script( $plugins, $name, array $paths, $version = null ) {
		$plugins = (array) $plugins;
		if ( isset( $plugins[ $name ] ) ) {
			return $plugins;
		}
		foreach ( $paths as $path ) {
			if ( is_readable( WP_PLUGIN_DIR . '/' . $path ) ) {
				$url              = plugins_url( $path );
				$plugins[ $name ] = $version ? add_query_arg( 'ver', $version, $url ) : $url;
				break;
			}
		}
		return $plugins;
	}

	public function add_wc_shortcodes_plugin( $plugins ) {
		$paths = array( 'woocommerce-shortcodes/assets/js/editor.min.js', 'woocommerce-shortcodes/assets/js/editor.js' );
		return $this->local_editor_script( $plugins, 'woocommerce_shortcodes', defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG ? array_reverse( $paths ) : $paths );
	}

	public function register_wc_shortcodes_button( $buttons ) {
		$buttons = (array) $buttons;
		if ( ! in_array( 'woocommerce_shortcodes', $buttons, true ) ) {
			$buttons[] = '|';
			$buttons[] = 'woocommerce_shortcodes';
		}
		return $buttons;
	}

	public function add_wpc_shortcodes_plugin( $plugins ) {
		$version   = defined( 'WC_SHORTCODES_VERSION' ) ? WC_SHORTCODES_VERSION : null;
		$directory = 'wc-shortcodes/includes/mce/js/';
		$plugins   = $this->local_editor_script( $plugins, 'wpc_shortcodes', array( $directory . 'shortcodes-tinymce-4.js' ), $version );
		return $this->local_editor_script( $plugins, 'wpc_font_awesome', array( $directory . 'font-awesome-tinymce-4.js' ), $version );
	}

	public function register_wpc_shortcodes_button( $buttons ) {
		$buttons = (array) $buttons;
		foreach ( array( 'wpc_shortcodes_button', 'wpcfontAwesomeGlyphSelect' ) as $name ) {
			if ( ! in_array( $name, $buttons, true ) ) {
				$buttons[] = $name;
			}
		}
		return $buttons;
	}

	public function __call( $name, $arguments ) {
		return RichEditor::filter( $name, $this->field_options, $arguments[0] ?? array(), Values::text( $arguments[1] ?? $this->element_id ) );
	}

	public function mce_buttons_filter( $buttons, $editor_id ) {
		return array_diff( (array) $buttons, array( 'fullscreen' ) );
	}

	public function quicktags_settings( $settings, $editor_id ) {
		$settings            = (array) $settings;
		$settings['buttons'] = implode( ',', RichEditor::tags( $settings['buttons'] ?? '' ) );
		return $settings;
	}
}
