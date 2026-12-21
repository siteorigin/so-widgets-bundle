<?php
/** Public per-frame sizing and link declarations used by slider extensions. */
use SiteOrigin\Widgets\Catalog;
defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( int $attachment, callable $check ) {
	$slider = Catalog::widget( 'slider' );
	$input  = array(
		'frames'   => array(
			array(
				'background_image' => $attachment,
				'url'              => '/bay/',
				'link_attributes'  => array( 'class' => 'obsolete-link' ),
			),
			array(
				'foreground_image' => $attachment,
				'url'              => '/headland/',
				'new_window'       => true,
				'custom_height'    => '18px',
			),
		),
		'controls' => array( 'autoplay' => false ),
	);
	$size   = wp_get_attachment_image_src( $attachment, 'full' );
	$design = array(
		'height'            => '1200px',
		'height_responsive' => '64px',
	);
	$raw    = $slider->get_template_variables( $input, array() );
	$check( 0 === $raw['frames'][0]['custom_height'] && 0 === $raw['frames'][1]['custom_height'], 'No custom height produces a zero on every frame.' );
	$check(
		array() === $raw['frames'][0]['link_attributes'] && array(
			'target' => '_blank',
			'rel'    => 'noopener noreferrer',
		) === $raw['frames'][1]['link_attributes'],
		'Link metadata is rebuilt from the public form values.'
	);
	$input['design'] = array( 'height' => 258 );
	$check( 258 === $slider->get_template_variables( $input, array() )['frames'][0]['custom_height'], 'A plain number retains its type for extensions.' );
	$input['design'] = $design;
	$alter           = static function ( $vars, $instance ) use ( $check, $design ) {
		$check( $design['height'] === $vars['frames'][0]['custom_height'] && $design['height'] === $vars['frames'][1]['custom_height'], 'The template exposes the shared desktop height, independently of mobile.' );
		$check( '18px' === $instance['frames'][1]['custom_height'], 'The template projection does not overwrite values in the instance passed to filters.' );
		$vars['frames'][0]['custom_height']            = '8.75rem';
		$vars['frames'][1]['custom_height']            = '74px';
		$vars['frames'][0]['link_attributes']          = array(
			'target'     => '_self',
			'data-trip'  => 'Bay',
			'aria-label' => 'Walk the bay',
		);
		$vars['frames'][1]['link_attributes']['rel']   = 'external';
		$vars['frames'][1]['link_attributes']['class'] = 'gallery-link';
		return $vars;
	};
	foreach ( array( 'legacy', 'modern' ) as $mode ) {
		$style = static function () use ( $mode ) {
			return $mode;
		};
		add_filter( 'siteorigin_css_mode', $style, 999 );
		add_filter( 'siteorigin_widgets_template_variables_sow-slider', $alter, 999, 2 );
		try {
			foreach ( array( false, true ) as $portable ) {
				$html   = $slider->html( $input, array(), $portable );
				$tags   = new WP_HTML_Tag_Processor( $html );
				$items  = array();
				$styles = array();
				while ( $tags->next_tag() ) {
					if ( 'A' === $tags->get_tag() ) {
						$attrs = array();
						foreach ( array( 'target', 'data-trip', 'aria-label', 'class', 'rel' ) as $attr ) {
							$attrs[ $attr ] = $tags->get_attribute( $attr );
						}
						$items[ $tags->get_attribute( 'href' ) ] = $attrs;
					} elseif ( 'IMG' === $tags->get_tag() ) {
						$styles[] = $tags->get_attribute( 'style' );
					}
				}
				$bay      = $items['/bay/'] ?? array();
				$headland = $items['/headland/'] ?? array();
				$check( '_self' === ( $bay['target'] ?? '' ) && 'Walk the bay' === $bay['aria-label'], 'A gallery extension can assign a descriptive label to the slide link.' );
				$check( ( $portable ? null : 'Bay' ) === $bay['data-trip'], 'Extension data attributes belong to live galleries and stay out of public HTML copies.' );
				$check( '_blank' === ( $headland['target'] ?? '' ) && 'noopener noreferrer external' === $headland['rel'], 'An extension can retain its relationship tokens when opening a new window.' );
				$check( false !== strpos( $headland['class'], 'gallery-link' ) && ( $portable || false !== strpos( $headland['class'], 'sow-slider-link' ) ), 'The extension and live navigation class coexist.' );
				$check( 2 === count( $styles ) && false !== strpos( $styles[0], 'height:8.75rem' ) && false !== strpos( $styles[1], 'height:74px' ), 'Each slide uses its independently filtered size.' );
				$bounded = false !== strpos( $styles[1], 'max-height:' . $size[2] . 'px' );
				$check( $bounded === ( ! $portable && 'legacy' === $mode ), 'Only Classic limits the foreground image to its natural height.' );
			}
		} finally {
			remove_filter( 'siteorigin_widgets_template_variables_sow-slider', $alter, 999 );
			remove_filter( 'siteorigin_css_mode', $style, 999 );
		}
	}
};
