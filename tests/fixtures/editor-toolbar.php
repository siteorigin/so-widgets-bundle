<?php
/**
 * Test fixture for a local mu-plugins directory. Adds toolbar rows or
 * switches off the visual editor according to a short-lived test option.
 */
defined( 'ABSPATH' ) || exit;
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	return;
}
define( 'SOWB_TEST_TOOLBAR_LOADED', true );
$toolbar_mode = get_option( '_sowb_test_editor_mode' );
if ( $toolbar_mode === 'drafts-off' ) {
	add_filter( 'siteorigin_widgets_backup', '__return_false' );
}
if ( $toolbar_mode === 'source' ) {
	add_filter( 'user_can_richedit', '__return_false' );
}
if ( $toolbar_mode === 'additional' || $toolbar_mode === 'toggle' ) {
	add_filter(
		'tiny_mce_before_init',
		static function ( $options, $id ) use ( $toolbar_mode ) {
			if ( strpos( $id, 'widget-sow-editor-' ) === 0 ) {
				$options['toolbar1']             = $toolbar_mode === 'toggle' ? 'bold,italic,wp_adv' : 'bold,italic';
				$options['toolbar2']             = 'bullist,numlist';
				$options['toolbar3']             = 'blockquote';
				$options['wordpress_adv_hidden'] = false;
			}
			return $options;
		},
		20,
		2
	);
}
if ( $toolbar_mode === 'language' ) {
	add_action(
		'init',
		static function () {
			load_textdomain( 'so-widgets-bundle', __DIR__ . '/locale/so-widgets-bundle-fr_FR.mo', determine_locale() );
		},
		0
	);
	add_filter(
		'load_script_translation_file',
		static function ( $file, $handle, $domain ) {
			if ( $handle === 'sowb-editor' && $domain === 'so-widgets-bundle' ) {
				return __DIR__ . '/locale/so-widgets-bundle-fr_FR-0c21b4b25ca12689564c836bc3749ac9.json';
			}
			return $file;
		},
		10,
		3
	);
}
add_filter(
	'siteorigin_widgets_icon_families',
	static function ( $fonts ) {
		$fonts['shore'] = array(
			'name'   => 'Shore',
			'icons'  => array(
				'north-star' => array(
					'unicode' => '&#x2605;',
					'styles'  => array( 'night' ),
				),
			),
			'styles' => array( 'night' => 'Dark sky' ),
		);
		return $fonts;
	},
	30
);
if ( $toolbar_mode === 'restricted' ) {
	add_filter(
		'siteorigin_widgets_form_options_sow-editor',
		static function ( $fields ) {
			$fields['text']['media_buttons']     = false;
			$fields['text']['mce_buttons']       = array( 'bold', 'fullscreen' );
			$fields['text']['quicktags_buttons'] = array( 'strong', 'code', 'dfw' );
			return $fields;
		}
	);
}
if ( $toolbar_mode === 'extension' ) {
	add_filter(
		'mce_external_plugins',
		static function ( $plugins, $id ) {
			if ( strpos( $id, 'widget-sow-editor-' ) === 0 ) {
				$plugins['shore-extension'] = plugins_url( 'shore/toolbar.js' );
			}
			return $plugins;
		},
		10,
		2
	);
	add_filter(
		'mce_buttons',
		static function ( $buttons, $id ) {
			if ( strpos( $id, 'widget-sow-editor-' ) === 0 ) {
				$buttons[] = 'shore-button';
			}
			return $buttons;
		},
		10,
		2
	);
}
