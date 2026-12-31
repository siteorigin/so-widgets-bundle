<?php
/** Direct PHP controls store a string. Native widget instances also support structured queries. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$definition = array(
		'type'        => 'posts',
		'post_types'  => array( 'page', 'revision', 'page', 'not_registered' ),
		'label'       => 'Select pages',
		'show_count'  => false,
		'posts_limit' => true,
		'fields'      => array(
			'order'  => array( 'label' => 'Sort pages' ),
			'author' => array( 'remove' => true ),
		),
	);
	$published  = Assets::publicFields( array( 'pages' => $definition ) )['pages'];
	$check( array( 'page' ) === $published['post_types'], 'An extension can limit the editor to public Pages.' );
	$definition['post_types'] = array( '_all', 'page' );
	$check( array( '_all', 'page' ) === Assets::publicFields( array( 'pages' => $definition ) )['pages']['post_types'], 'The All choice is explicitly available when requested.' );
	$definition['post_types'] = array( 'retired' );
	$check( array() === Assets::publicFields( array( 'pages' => $definition ) )['pages']['post_types'], 'An unavailable provider leaves an empty list of supported types.' );
	$definition['post_types'] = array( 'page' );
	$widget                   = Catalog::widget( 'headline' );
	$control                  = new SiteOrigin_Widget_Field_Posts( 'pages', 'id-pages', 'demo[pages]', $definition, $widget );
	$check( ! $control->show_count && $control->posts_limit && array( 'page' ) === $control->post_types, 'A direct control observes the original field properties.' );
	$query    = array(
		'post_type'      => array( 'page' ),
		'posts_per_page' => '4',
		'additional'     => 'meta_key=trail&orderby=title',
		'post__in'       => array( '1', '2', '3' ),
		'order'          => 'DESC',
		'posts_limit'    => 10,
	);
	$expected = 'post_type=page&posts_per_page=4&additional=meta_key%3Dtrail%26orderby%3Dtitle&post__in=1,2,3&order=DESC&posts_limit=10';
	$saved    = $control->sanitize( $query );
	$check( $expected === $saved && $saved === $control->sanitize( $saved ), 'An array submission becomes one query string and a second save is byte-identical.' );
	$encoded = array( 'additional' => rawurlencode( $query['additional'] ) ) + $query;
	$check( $expected === $control->sanitize( array_replace( $query, $encoded ) ), 'Arguments encoded by a previous editor remain encoded exactly once.' );
	$native = Values::clean( array( 'pages' => $definition ), array( 'pages' => $query ) )['pages'];
	$check( $query === $native, 'A structured query keeps its own data types and ampersand separators.' );
	foreach ( array( $native, $saved, wp_json_encode( $query ) ) as $input ) {
		$args = Queries::args( $input, false );
		$check( 'page' === $args['post_type'] && 'title' === $args['orderby'] && 'trail' === $args['meta_key'] && array( 1, 2, 3 ) === $args['post__in'], 'Structured, classic and JSON query fields retain every additional parameter.' );
	}
	$nested = 'post_type=post,page&additional=meta_value%3DCape%2520Town%26order%3DASC&vendor_rules[key]=0';
	$check( $nested === $control->sanitize( $nested ), 'Opening a saved selection preserves unavailable types, encoded values and vendor controls.' );
	ob_start();
	try {
		$control->render( $query );
		$html = ob_get_contents();
	} finally {
		ob_end_clean();}
	$tags = new WP_HTML_Tag_Processor( $html );
	$check( $tags->next_tag( array( 'class_name' => 'sowb-mount' ) ) && 'control' === $tags->get_attribute( 'data-sow-type' ), 'A direct field mounts the native posts editor, including the chooser and lookup controls.' );
	$schema = json_decode( $tags->get_attribute( 'data-sow-schema' ), true )['selection'];
	$check( $published === $schema && $schema['query_fields']['author']['remove'] && 'Sort pages' === $schema['query_fields']['order']['label'], 'Overrides also reach the standalone form.' );
	$check( $tags->next_tag( 'input' ) && 'demo[pages]' === $tags->get_attribute( 'name' ) && $expected === $tags->get_attribute( 'value' ) && ! $tags->next_tag( 'input' ), 'The submitted field uses its assigned name and original PHP query representation.' );
} )( $check );
