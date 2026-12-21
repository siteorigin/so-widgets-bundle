<?php
/**
 * These short query keys were produced by the released widget on a Vantage
 * site using a 780px breakpoint and the standard WordPress crop sizes.
 */
use SiteOrigin\Widgets\BlogPaging;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

$profiles         = array(
	// Before editing, after the preset in Pages, after the preset in blocks.
	'standard'  => array( '97a5ba1a97b9', 'fdef1a9f67e7', 'e7b75eb0c17c' ),
	'grid'      => array( '97a5ba1a97b9', 'f7f2d6019ecc', '2846946f00b8' ),
	'alternate' => array( '97a5ba1a97b9', '02b491a17ec3', 'fad78c310d23' ),
	'offset'    => array( 'a43c8a1f4a71', '9fa9e0d44dfb', '4f7a9b48b6a4' ),
	'masonry'   => array( '2ab63fac13a4', 'b976052390e3', '6b353c98a619' ),
	'portfolio' => array( 'ab1082a8ebe4', '843e511fc930', '3a9934c10aef' ),
);
$fields           = $blog_widget->form_options();
$presets          = Catalog::schema( 'blog' )['template']['presets'];
$original_request = $_GET;
$selection        = static function ( $document, $args ) use ( $fields, $blog_widget ) {
	return Context::preview(
		static function () use ( $document, $args, $fields, $blog_widget ) {
			return BlogPaging::identify( $document, $args, $blog_widget, $fields, false );
		}
	);
};
try {
	foreach ( $profiles as $layout => $previous ) {
		foreach ( array( false, true ) as $block ) {
			foreach ( array( false, true ) as $configured ) {
				$label     = $layout . ( $block ? ' native' : ' direct' ) . ( $configured ? ' preset' : ' sparse' );
				$document  = array(
					'template' => $layout,
					'posts'    => 'post_type=post&posts_per_page=1',
				);
				$document += $configured ? $presets[ $layout ] : array( 'settings' => array() );
				$args      = array(
					'sow_block' => $block,
					'widget_id' => 'one',
				);
				$prior     = $previous[ $configured ? ( $block ? 2 : 1 ) : 0 ];
				$_GET      = array( 'sow-' . $prior => '2' );
				$selected  = $selection( $document, $args );
				$check( BlogPaging::args( $selected )['paged'] === 2, '1.77.1 page link for ' . $label );
				$_GET = array( 'sow-' . $selected['paged_id'] => '3' );
				$next = $selection( $document, $args );
				$check( BlogPaging::args( $next )['paged'] === 3, 'A follow-up link works without the old key for ' . $label );
				$args['widget_id'] = 'two';
				$neighbor          = $selection( $document, $args );
				$check( BlogPaging::args( $neighbor )['paged'] === 1, 'Another listing with the same appearance remains independent for ' . $label );
			}
		}
	}
} finally {
	$_GET = $original_request;
}
