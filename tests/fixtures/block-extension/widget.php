<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\BlockIcon;

defined( 'WP_CLI' ) && WP_CLI || exit;

class SOWB_Test_Mountain_Widget extends SiteOrigin_Widget {
	public function __construct() {
		parent::__construct( 'mountain-tracks', 'Mountain tracks' );
	}
}

( static function () use ( $check, $contains ) {
	$host = SiteOrigin_Widgets_Bundle_Widget_Block::single();
	$id   = 'mountain-tracks';
	$check( '' === $host::get_widget_icon( __FILE__ ), 'Only a registered widget path can supply a block icon.' );
	siteorigin_widget_register( $id, __FILE__, SOWB_Test_Mountain_Widget::class );
	$graphic = $host::get_widget_icon( __FILE__ );
	$contains( $graphic, 'viewBox="0 0 24 24"', 'Keep the icon viewport.' );
	$contains( $graphic, '<circle cx="11"', 'Keep round shapes.' );
	$contains( $graphic, '<path d="M2 17 L11 3 L20 17 Z"', 'Keep path geometry.' );
	$contains( $graphic, 'transform="translate(1 1)"', 'Keep translated groups.' );
	$check( false === strpos( $graphic, '<!' ), 'Graphics consist of ordinary static shape elements.' );
	$image = BlockIcon::definition( $id, '' );
	$check( 'data:image/svg+xml;base64,' . base64_encode( $graphic ) === $image['iconImage'], 'The block editor receives an isolated image.' );
	$check( 'screenoptions' === $image['icon'], 'Keep a plain Dashicon fallback.' );

	$changed  = 'dashicons-admin-site';
	$override = static function ( $icon, $path ) use ( &$changed, $check ) {
		if ( __FILE__ !== $path ) {
			return $icon;
		}
		$check( false !== strpos( $icon, '<svg' ), 'The public filter receives the source and the matching widget file.' );
		return $changed;
	};
	add_filter( 'siteorigin_widgets_block_icon', $override, 10, 2 );
	try {
		$check( array( 'icon' => 'admin-site' ) === BlockIcon::definition( $id, '' ), 'A filter can select a Dashicon.' );
		$changed = '<svg viewBox="0 0 24 24" role="img"><rect x="4" y="5" width="12" height="8" style="fill:teal"/></svg>';
		$adapted = $host::get_widget_icon( __FILE__ );
		$contains( $adapted, '<rect x="4" y="5"', 'A filter can supply a static picture.' );
		$check( false === strpos( $adapted, 'role=' ) && false === strpos( $adapted, 'style=' ), 'Do not propagate arbitrary attributes.' );
		foreach ( array( false, array(), '<svg><text>unavailable</text></svg>', 'https://icons.example.org/route.svg', str_repeat( 'x', 65537 ) ) as $changed ) {
			$check( array( 'icon' => 'screenoptions' ) === BlockIcon::definition( $id, '' ), 'Use the default on omitted, unsupported or oversized artwork.' );
		}
	} finally {
		remove_filter( 'siteorigin_widgets_block_icon', $override );
	}

	$calls    = 0;
	$listener = static function () use ( &$calls ) {
		++$calls;
	};
	add_action( 'siteorigin_widgets_footer_admin_templates', $listener );
	try {
		$widget = SiteOrigin_Widgets_Widget_Manager::get_widget_instance( SOWB_Test_Mountain_Widget::class );
		$widget->enqueue_scripts();
		$check( false !== has_action( 'admin_footer', array( Assets::class, 'templates' ) ), 'The admin screen will deliver extension templates.' );
		Assets::templates();
		$widget->footer_admin_templates();
		$widget->footer_admin_templates();
		$check( 1 === $calls, 'A form and a second builder footer share one set of document template IDs.' );
		$configuration = implode( "\n", (array) wp_scripts()->get_data( 'sowb-editor', 'before' ) );
		$contains( $configuration, 'SOWB_Test_Mountain_Widget', 'The custom widget reaches the editor definitions.' );
		$contains( $configuration, base64_encode( $graphic ), 'The custom widget publishes the exact static drawing.' );
	} finally {
		remove_action( 'siteorigin_widgets_footer_admin_templates', $listener );
	}
} )();
