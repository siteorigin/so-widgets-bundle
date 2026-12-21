<?php
/** Verify both public image hooks against a real upload and an external source. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( int $id, callable $expect ) {
	$image      = Catalog::widget( 'image' );
	$input      = array(
		'image'      => $id,
		'size'       => 'medium',
		'title'      => 'Coastal path',
		'alt'        => 'Sea & shore',
		'url'        => '/trip/',
		'new_window' => true,
		'rel'        => 'nofollow noopener',
	);
	$external   = array(
		'image'                => 0,
		'image_fallback'       => '/path.png?view=1&day=two',
		'size_external'        => 'custom_size',
		'size_external_width'  => 550,
		'size_external_height' => 276,
	) + $input;
	$selected   = wp_get_attachment_image_src( $id, 'medium' );
	$raw        = $image->get_template_variables( $input, array() );
	$properties = $raw['attributes'];
	$expect( $selected[0] === $properties['src'] && $selected[1] === $properties['width'] && $selected[2] === $properties['height'], 'The template describes the selected WordPress crop.' );
	$expect( wp_get_attachment_image_srcset( $id, 'medium' ) === $properties['srcset'] && wp_get_attachment_image_sizes( $id, 'medium' ) === $properties['sizes'], 'Responsive candidates come from the current image metadata.' );
	$expect( 'nofollow noopener' === $properties['rel'] && '_blank' === $raw['link_attributes']['target'] && 'noopener noreferrer' === $raw['link_attributes']['rel'], 'The public template keeps image relations and new-window protections distinct.' );
	$raw = $image->get_template_variables( $external, array() );
	$expect( $external['image_fallback'] === $raw['attributes']['src'] && 550 === $raw['attributes']['width'] && 276 === $raw['attributes']['height'], 'External sources expose authored dimensions.' );
	$expect( false === $raw['attributes']['srcset'] && false === $raw['attributes']['sizes'], 'An external image has no Media Library candidates.' );
	$missing = array( 'image' => PHP_INT_MAX ) + $external;
	$raw     = $image->get_template_variables( $missing, array() );
	$expect( $external['image_fallback'] === $raw['attributes']['src'], 'An imported ID absent from this library keeps its own URL.' );
	$sequence = array();
	$loading  = 0;
	$early    = static function ( $attrs, $instance, $widget ) use ( $image, $expect, &$sequence ) {
		$expect( $widget === $image && is_array( $instance ), 'The early image hook receives both the widget and instance.' );
		$expect( isset( $attrs['src'], $attrs['width'], $attrs['height'], $attrs['srcset'], $attrs['sizes'] ) && ! array_key_exists( 'alt', $attrs ), 'Source metadata reaches the early hook before labels.' );
		$attrs['data-source'] = 'mountain';
		$sequence[]           = 'source';
		return $attrs;
	};
	$late     = static function ( $vars, $instance, $widget ) use ( $image, $expect, &$sequence ) {
		$expect( $widget === $image && $instance['title'] === $vars['attributes']['title'] && 'mountain' === $vars['attributes']['data-source'], 'Template arguments receive the saved title and earlier changes.' );
		$vars['attributes']['src']              = '/filtered.png';
		$vars['attributes']['srcset']           = '/filtered.png 1x, /filtered-large.png 2x';
		$vars['attributes']['sizes']            = '307px';
		$vars['attributes']['width']            = 307;
		$vars['attributes']['height']           = 211;
		$vars['attributes']['alt']              = 'Harbour & &quot;Hill&quot;';
		$vars['link_attributes']['data-target'] = 'trip';
		$sequence[]                             = 'arguments';
		return $vars;
	};
	$decision = static function ( $attrs, $tag, $inputs, $context ) use ( &$loading ) {
		if ( 'img' === $tag && 'wp_get_attachment_image' === $context ) {
			++$loading;
		}
		return $attrs;
	};
	add_filter( 'siteorigin_widgets_image_attr', $early, 999, 3 );
	add_filter( 'siteorigin_widgets_image_args', $late, 999, 3 );
	add_filter( 'wp_get_loading_optimization_attributes', $decision, 999, 4 );
	try {
		foreach ( array( $input, $external ) as $data ) {
			$sequence = array();
			$loading  = 0;
			$html     = $image->html( $data );
			$expect( 1 === $loading && array( 'source', 'arguments' ) === $sequence, 'One core loading decision and one pass through each image filter.' );
			$nodes = new WP_HTML_Tag_Processor( $html );
			$expect( $nodes->next_tag( 'A' ) && 'trip' === $nodes->get_attribute( 'data-target' ) && '_blank' === $nodes->get_attribute( 'target' ), 'Extensions can annotate a protected new-window link.' );
			$tokens = explode( ' ', $nodes->get_attribute( 'rel' ) );
			sort( $tokens );
			$expect( array( 'nofollow', 'noopener', 'noreferrer' ) === $tokens, 'Authored relationships and link protections occur only once.' );
			$expect( $nodes->next_tag( 'IMG' ) && '/filtered.png' === $nodes->get_attribute( 'src' ) && 'mountain' === $nodes->get_attribute( 'data-source' ), 'Both early and late overrides reach the real image.' );
			$expect( 307 === (int) $nodes->get_attribute( 'width' ) && 211 === (int) $nodes->get_attribute( 'height' ), 'The filter controls both dimensions.' );
			$expect( 1 === preg_match( '/<img\b[^>]+>/i', $html, $tag ) && 1 === substr_count( $tag[0], ' width="' ) && 1 === substr_count( $tag[0], ' height="' ), 'WordPress emits only one dimension pair.' );
			$expect( '/filtered.png 1x, /filtered-large.png 2x' === $nodes->get_attribute( 'srcset' ) && false !== strpos( $nodes->get_attribute( 'sizes' ), '307px' ), 'A replacement candidate list remains paired with its source.' );
			$expect( 'Harbour & "Hill"' === $nodes->get_attribute( 'alt' ), 'Alt text remains a single decoded label.' );
		}
	} finally {
		remove_filter( 'siteorigin_widgets_image_attr', $early, 999 );
		remove_filter( 'siteorigin_widgets_image_args', $late, 999 );
		remove_filter( 'wp_get_loading_optimization_attributes', $decision, 999 );
	}
	$classic = static function () {
		return 'legacy';
	};
	add_filter( 'siteorigin_css_mode', $classic, 999 );
	try {
		$empty = $image->get_template_variables( array( 'size' => array( '', '' ) ) + $input, array() );
		$expect( wp_get_attachment_image_url( $id, 'full' ) === $empty['attributes']['src'], 'An empty direct size pair uses the full source.' );
		$pair = $image->get_template_variables( array( 'size' => array( 640, 420 ) ) + $input, array( 'sow_block' => true ) );
		$expect( wp_get_attachment_image_url( $id, 'thumbnail' ) === $pair['attributes']['src'], 'An imported block pair exposes its historical thumbnail crop to templates.' );
	} finally {
		remove_filter( 'siteorigin_css_mode', $classic, 999 );
	}
	$current = static function ( $vars ) {
		$vars['new_window'] = false;
		return $vars;
	};
	add_filter( 'siteorigin_widgets_template_variables_sow-image', $current, 999 );
	try {
		$tags = new WP_HTML_Tag_Processor( $image->html( $input ) );
		$expect( $tags->next_tag( 'a' ) && null === $tags->get_attribute( 'target' ), 'A late switch to the same window clears the original target.' );
	} finally {
		remove_filter( 'siteorigin_widgets_template_variables_sow-image', $current, 999 );
	}
};
