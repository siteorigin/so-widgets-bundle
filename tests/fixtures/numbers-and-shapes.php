<?php
/** Compare direct PHP controls with stored instances and generated style data. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$definition = array(
		'type' => 'number',
		'unit' => 'km',
		'step' => '0.25',
	);
	$make       = static function ( $options ) use ( $definition ) {
		return new SiteOrigin_Widget_Field_Number( 'height', 'number-height', 'demo[height]', $options + $definition );
	};
	foreach ( array( 0, 0.0, '0', '0.0' ) as $zero ) {
		$lower = $make(
			array(
				'min' => $zero,
				'max' => '',
			)
		);
		$upper = $make(
			array(
				'min' => '',
				'max' => $zero,
			)
		);
		$check( 0.0 === $lower->sanitize( -0.75 ) && 0.0 === $upper->sanitize( 0.75 ), 'A zero limit constrains only the disallowed side of the range.' );
		$check( 1.25 === $lower->sanitize( '1.25' ) && -1.25 === $upper->sanitize( '-1.25' ), 'Blank bounds do not clear valid measurements.' );
		$check( 0.0 === $lower->sanitize( $zero ) && 0.0 === $upper->sanitize( $zero ), 'Existing zero values keep the floating point field contract.' );
	}
	$signed = array(
		'abs' => true,
		'min' => -5,
	);
	$check( 5.0 === $make( $signed )->sanitize( -9 ) && 5 === Values::field( -9, $signed + $definition ), 'Apply absolute value after the signed bounds, in direct and widget submissions.' );
	$check(
		2.0 === $make(
			array(
				'abs' => true,
				'max' => -2,
			)
		)->sanitize( 3 ),
		'An entirely negative interval can be displayed in absolute units.'
	);
	$field = $make(
		array(
			'min' => 0,
			'max' => 7,
		)
	);
	foreach ( array( false, 'wrong', array( 4 ), INF, '1e900' ) as $invalid ) {
		$check( false === $field->sanitize( $invalid ), 'The direct field reports invalid values including non-finite numbers.' );
	}
	$check( '' === $field->sanitize( null ) && '' === $field->sanitize( '' ), 'Blank numeric controls can still inherit a default.' );
	ob_start();
	try {
		$field->render( 0 );
		$html = ob_get_contents();
	} finally {
		ob_end_clean();}
	$tags = new WP_HTML_Tag_Processor( $html );
	$check( $tags->next_tag( 'input' ) && $tags->has_class( 'siteorigin-widget-input-number' ) && '0' === $tags->get_attribute( 'min' ) && '0.25' === $tags->get_attribute( 'step' ) && '0' === $tags->get_attribute( 'value' ), 'The PHP control and browser expose the same zero, step and minimum.' );
	$check( $tags->next_tag( array( 'class_name' => 'siteorigin-widget-input-number-unit' ) ) && false !== strpos( $html, '>km<' ), 'The field displays the configured units.' );
	$image     = Catalog::widget( 'image' );
	$options   = array( 'type' => 'image_shape' );
	$shape     = new SiteOrigin_Widget_Field_Image_Shape( 'shape', 'image-shape', 'demo[shape]', $options );
	$decorated = new SiteOrigin_Widget_Field_Image_Shape( 'shape', 'image-shape', 'demo[shape]', array( 'sanitize' => 'strtoupper' ) + $options );
	$check( 'CIRCLE' === $decorated->sanitize( '' ), 'Apply a custom sanitizer after the field supplies its default.' );
	foreach ( array( null, '', '0', 'retired-shape', 'hexagon' ) as $choice ) {
		$sample    = array(
			'image_shape' => array(
				'enable' => true,
				'shape'  => $choice,
			),
		);
		$canonical = 'hexagon' === $choice ? 'hexagon' : 'circle';
		$check( $canonical === $shape->sanitize( $choice ) && $canonical === $image->update( $sample, array() )['image_shape']['shape'], 'New submissions use a registered shape or the default circle.' );
		$style = $image->get_less_variables( $sample );
		if ( 'retired-shape' === $choice || '0' === $choice ) {
			$check( ! array_key_exists( 'image_shape', $style ) && ! array_key_exists( 'image_shape_size', $style ), 'Unknown names in previously saved data do not create a mask.' );
		} else {
			$check( false !== strpos( $style['image_shape'], '/' . $canonical . '.svg' ) && 'contain' === $style['image_shape_size'] && 'no-repeat' === $style['image_shape_repeat'] && 'center' === $style['image_shape_position'], 'Blank mask choices use the same circle and display defaults as the picker.' );
		}
	}
	$registry = SiteOrigin_Widget_Image_Shapes::single();
	$custom   = static function ( $items ) {
		$items['fixture-shape'] = 'Shoreline';
		return $items;
	};
	add_filter( 'siteorigin_widgets_image_shapes', $custom );
	try {
		$registry->setup_shapes();
		$stored = $image->update(
			array(
				'image_shape' => array(
					'enable' => true,
					'shape'  => 'fixture-shape',
				),
			),
			array()
		);
		$check( 'fixture-shape' === $stored['image_shape']['shape'], 'A registered extension choice is accepted.' );
		ob_start();
		try {
			$shape->render( 'fixture-shape' );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();}
		$tags = new WP_HTML_Tag_Processor( $html );
		$check( $tags->next_tag( 'select' ) && $tags->has_class( 'siteorigin-widget-shape' ) && 'demo[shape]' === $tags->get_attribute( 'name' ) && false !== strpos( $html, 'Shoreline' ), 'The direct form exposes extension shapes under the original input name.' );
	} finally {
		remove_filter( 'siteorigin_widgets_image_shapes', $custom );
		$registry->setup_shapes();
	}
	$edited = $image->update( array( 'title' => 'Revised view' ) + $stored, $stored );
	$check( 'fixture-shape' === $edited['image_shape']['shape'] && ! isset( $image->get_less_variables( $edited )['image_shape'] ), 'An unrelated edit retains a dormant extension choice without loading it.' );
} )( $check );
