<?php
/** Verify the released API map against the real generated XML, independent of its generator. */
defined( 'WP_CLI' ) && WP_CLI || exit;

$doc       = simplexml_load_file( SOW_BUNDLE_DIR . 'wpml-config.xml', 'SimpleXMLElement', LIBXML_NONET );
$contracts = json_decode( file_get_contents( __DIR__ . '/wpml-fields.json' ), true );
$check( $doc instanceof SimpleXMLElement && $contracts, 'The shipped WPML map and released inventory are readable.' );
$read  = static function ( $node, $prefix ) use ( &$read ) {
	$map = array();
	foreach ( $node->key as $child ) {
		$key = $prefix . (string) $child['name'];
		if ( count( $child->key ) ) {
			$map += $read( $child, $key . '.' );
		} else {
			$map[ $key ] = (string) $child['type'] ?: 'text';
		}
	}
	return $map;
};
$found = array();
foreach ( $doc->{'gutenberg-blocks'}->{'gutenberg-block'} as $block ) {
	$check( (string) $block['translate'] === '1', 'Each mapped block is enabled for translation.' );
	$found['blocks'][ (string) $block['type'] ] = $read( $block, '' );
}
foreach ( $doc->{'siteorigin-widgets'}->widget as $classic ) {
	$widget_class = (string) $classic['name'];
	foreach ( $classic->children() as $group ) {
		$prefix = ! empty( $group['items_of'] ) ? (string) $group['items_of'] . '.*.' : '';
		foreach ( $group->field as $field ) {
			$name                                       = strtr( $prefix . (string) $field, '>', '.' );
			$found['widgets'][ $widget_class ][ $name ] = (string) $field['editor_type'] ?: 'LINE';
		}
	}
}
$original_count = 0;
foreach ( $contracts as $format => $names ) {
	foreach ( $names as $name => $fields ) {
		$original_count += count( $fields );
		foreach ( $fields as $path => $type ) {
			$check( ( $found[ $format ][ $name ][ $path ] ?? null ) === $type, 'WPML mapping for ' . $name . ' ' . $path . ' keeps its editor type.' );
		}
	}
}
$check( $original_count === 241, 'The released language inventory includes classic and block fields.' );
$check( $found['widgets']['SiteOrigin_Widget_Button_Grid_Widget']['buttons.*.widget.url'] === 'LINK', 'Button Grid can translate nested links from a classic widget.' );
