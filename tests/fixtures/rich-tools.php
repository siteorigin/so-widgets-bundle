<?php
/** Produce a local plugin's form using the real admin hooks for the browser test. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\RichEditor;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! is_admin() || ! current_user_can( 'upload_files' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '::1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use --context=admin on a disposable local site.' );
}

$buttons = array();
$views   = array();
add_filter( 'user_can_richedit', '__return_true' );
add_filter(
	'mce_css',
	static function ( $list ) {
		return $list . ',' . content_url( '/sowb-sample-text.css' );
	}
);
add_action(
	'media_buttons',
	static function ( $id ) use ( &$buttons ) {
		$buttons[] = $id;
		echo '<button class="button sowb-route" data-editor="' . esc_attr( $id ) . '"><span>Add route</span></button>';
	}
);
add_filter(
	'the_editor_content',
	static function ( $value, $mode ) use ( &$views ) {
		$views[] = $mode;
		return 'Display ' . $value;
	},
	11,
	2
);
$definition = array(
	'type'  => 'tinymce',
	'label' => 'Overview',
);
$schema     = Assets::publicFields( array( 'overview' => $definition ) );
$control    = new SiteOrigin_Widget_Field_TinyMCE( 'text', 'widget-overview-2', 'widget-overview[2][text]', $definition );
ob_start();
$control->render( 'source & details', array( 'text_selected_editor' => 'html' ) );
$direct  = ob_get_clean();
$blocked = RichEditor::media( 'widget-sow-1-omitted', array( 'media_buttons' => false ) );
$deny    = static function ( $capabilities ) {
	unset( $capabilities['upload_files'] );
	return $capabilities;
};
add_filter( 'user_has_cap', $deny );
try {
	$restricted = RichEditor::media( 'widget-sow-1-restricted', $definition );
} finally {
	remove_filter( 'user_has_cap', $deny );
}
if ( array( 'media_buttons' => false ) !== $blocked || $restricted !== $blocked || array( 'widget-sow-1-overview', 'widget-overview-2' ) !== $buttons || array( 'html' ) !== $views ) {
	WP_CLI::error( 'Unexpected media controls, duplicate invocation or editor mode.' );
}

echo wp_json_encode(
	array(
		'field'  => $schema['overview'],
		'markup' => $direct,
	)
) . PHP_EOL;
