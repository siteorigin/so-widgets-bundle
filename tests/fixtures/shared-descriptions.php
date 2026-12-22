<?php
/** Search providers may use a saved source even when the live content filter hid a Group. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\SharedDescriptions;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $image, $path, $insert, $dynamic, $ref, $hidden, &$calls ) {
	$visible   = $image( $path );
	$paragraph = '<!-- wp:paragraph --><p>Footpath</p><!-- /wp:paragraph -->';
	$guarded   = $hidden( $paragraph );
	$reference = $ref( $insert( $guarded . $visible ) );
	$block     = static function ( $policy ) use ( $paragraph ) {
		return get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => $policy ) ), '<div>' . $paragraph . '</div>' );
	};
	$layout    = array( 'widgets' => array( array( 'panels_info' => array( 'style' => array( 'disable_logged_in' => true ) ) ) ) );
	$class     = Catalog::all()['layout-slider'][0];
	$slide     = get_comment_delimited_block_content(
		Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => array( 'frames' => array( array( 'content' => wp_json_encode( $layout ) ) ) ),
		),
		''
	);
	$parent    = get_post( $insert( $dynamic . $visible ) );
	$cases     = array(
		'unguarded widget'             => array( $visible, false ),
		'unrelated content'            => array( $guarded, false ),
		'public Group'                 => array( $visible . $paragraph, false ),
		'disabled Group'               => array( $visible . $guarded, true ),
		'disabled Group before widget' => array( $guarded . $visible, true ),
		'device override'              => array( $block( array( 'mobile' => false ) ) . $visible, false ),
		'string false'                 => array( $block( 'false' ) . $visible, false ),
		'core hidden Group'            => array( $block( false ) . $visible, true ),
		'page shortcode'               => array( '[toggle_visibility]Hours[/toggle_visibility]' . $visible, true ),
		'literal shortcode'            => array( '[[toggle_visibility]]' . $visible, false ),
		'nested builder'               => array( $slide, true ),
		'nested patterns'              => array( $ref( $insert( $reference . $dynamic ) ), true ),
		'manually formatted reference' => array( str_replace( '<!-- wp:block ', "<!--\nwp:core/block\t", $reference ), true ),
	);
	$before    = $calls;
	foreach ( $cases as $label => $case ) {
		list( $source, $expected ) = $case;
		$check( SharedDescriptions::restricted( false, $parent, $source ) === $expected, 'Inspect shared descriptions for ' . $label . '.' );
		$check( true === SharedDescriptions::restricted( true, $parent, $source ), 'Keep prior audience decisions for ' . $label . '.' );
	}
	foreach ( array( 'siteorigin_widgets_shared_source_restricted', 'siteorigin_premium_shared_source_restricted' ) as $filter ) {
		$check( apply_filters( $filter, false, $parent, $slide ), 'Expose nested layout conditions to ' . $filter . '.' );
	}
	$check( $calls === $before, 'Metadata review never calls arbitrary neighboring block callbacks.' );
} )();
