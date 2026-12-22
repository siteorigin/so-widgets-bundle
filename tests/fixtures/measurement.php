<?php
/** Measurement fields in third-party PHP forms and widget arrays. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$widget  = Catalog::widget( 'button' );
	$base    = array(
		'type'    => 'measurement',
		'label'   => 'Space',
		'default' => '38px',
	);
	$groups  = array(
		array(
			'name' => 'items',
			'type' => 'repeater',
		),
	);
	$measure = new SiteOrigin_Widget_Field_Measurement( 'space', 'space-id', 'test[space]', $base, $widget, $groups );
	$cases   = array(
		array( '5em', null, '5em' ),
		array( '5em', 'px', '5px' ),
		array( '5em', '', '5em' ),
		array( '5em', 'unavailable', '5em' ),
		array( '.5rem', null, '0.5rem' ),
		array( '-.5', '%', '-0.5%' ),
		array( '0', 'vh', '0vh' ),
		array( '2.25', 'pt', '2.25pt' ),
		array( '', 'em', '' ),
		array( '2px 6px', null, '' ),
	);
	foreach ( $cases as list( $value, $unit, $expected ) ) {
		$input = array( 'space' => $value );
		if ( null !== $unit ) {
			$input['space_unit'] = $unit;
		}
		$check( $measure->sanitize( $value, $input ) === $expected, 'The classic field distinguishes an explicit selector from a stored length.' );
	}
	ob_start();
	$measure->render( '3.5em', array( 'space_unit' => 'px' ) );
	$html = ob_get_clean();
	$tags = new WP_HTML_Tag_Processor( $html );
	$check( $tags->next_tag( 'INPUT' ) && '3.5' === $tags->get_attribute( 'value' ), 'The older numeric input has no duplicate suffix.' );
	$check( $tags->next_tag( 'SELECT' ) && $widget->so_get_field_name( 'space_unit', $groups ) === $tags->get_attribute( 'name' ), 'The companion unit name follows section and repeater naming.' );
	$options = array();
	$chosen  = array();
	while ( $tags->next_tag( 'OPTION' ) ) {
		$value     = $tags->get_attribute( 'value' );
		$options[] = $value;
		if ( null !== $tags->get_attribute( 'selected' ) ) {
			$chosen[] = $value;
		}
	}
	$check( $options === siteorigin_widgets_get_measurements_list() && array( 'em' ) === $chosen, 'Existing lengths control the selected unit before the field is submitted.' );
	$check( in_array( 'vmin', $options, true ) && in_array( 'vmax', $options, true ), 'Legacy viewport dimensions remain available.' );
	$list = static function () {
		return array( 'em', 'px', 'rem' );
	};
	add_filter( 'siteorigin_widgets_get_measurements_list', $list );
	try {
		$custom  = array(
			'type'         => 'measurement',
			'default_unit' => 'rem',
		);
		$options = Assets::publicFields( array( 'space' => $custom ) )['space'];
		$check( $options['units'] === $list() && 'rem' === $options['default_unit'], 'The editor receives the public provider list and explicit default unit.' );
		$check( '7rem' === Values::field( '7', $custom ), 'A custom field can set a unit without a default length.' );
		$check( '7em' === Values::field( '7', $custom + array( 'default' => '4em' ) ), 'A default with a unit sets the primary choice.' );
	} finally {
		remove_filter( 'siteorigin_widgets_get_measurements_list', $list );
	}
	$fields   = array(
		'rows' => array(
			'type'   => 'repeater',
			'fields' => array( 'space' => $base ),
		),
	);
	$input    = array(
		'rows' => array(
			array(
				'space'      => '1.25',
				'space_unit' => 'rem',
			),
			array(
				'space'      => '1em',
				'space_unit' => 'px',
			),
			array(
				'space'      => '0',
				'space_unit' => '%',
			),
			array( 'space' => '5em' ),
			array(
				'space'      => '',
				'space_unit' => 'rem',
			),
		),
	);
	$expected = array( '1.25rem', '1em', '0%', '5em', '' );
	$stored   = Values::clean( $fields, $input );
	$check( $expected === wp_list_pluck( $stored['rows'], 'space' ), 'Repeater measurements fold split pairs and retain complete lengths.' );
	$check( $expected === wp_list_pluck( Values::defaults( $fields, $input )['rows'], 'space' ), 'Displaying the same raw values resolves the same units.' );
	$check( $stored === Values::clean( $fields, $stored, $stored ), 'A second save with no selector retains every unit.' );
} )();
