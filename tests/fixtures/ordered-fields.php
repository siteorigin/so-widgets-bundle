<?php
/** Older PHP fields and the block editor need to submit the same ordering and date ranges. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$widget = Catalog::widget( 'headline' );
	$raw    = array(
		'headline'     => array( 'text' => 'Main title' ),
		'sub_headline' => array( 'text' => 'Subtitle' ),
		'order'        => ' sub_headline ,divider,headline',
	);
	$order  = array( 'sub_headline', 'divider', 'headline' );
	$saved  = $widget->update( $raw, array() );
	$check( $order === $saved['order'], 'A Headline form accepts the comma-separated order used in existing forms.' );
	foreach ( array( $raw, $saved, array( 'order' => wp_json_encode( $order ) ) + $raw ) as $entry ) {
		$html = $widget->html( $entry );
		$check( false !== strpos( $html, 'Subtitle' ) && strpos( $html, 'Subtitle' ) < strpos( $html, 'Main title' ), 'Headline displays the saved subtitle first using old, current or JSON order data.' );
	}
	$definition = $widget->form_options()['order'];
	$schema     = SiteOrigin_Widgets_Widget_Describer::single()->translate_field( $definition );
	$check( 'array' === $schema['type'] && $definition['default'] === $schema['default'] && in_array( 'sub_headline', $schema['items']['enum'], true ), 'The published schema documents an ordered list of allowed names.' );
	$control = new SiteOrigin_Widget_Field_Order( 'parts', 'id-parts', 'demo[parts]', $definition );
	$check(
		array(
			'divider',
			2 => 'headline',
		) === $control->sanitize( 'divider,unknown,headline' ),
		'Names removed by a filter leave numeric positions intact.'
	);
	$check( array( 'sub_headline' ) === $control->sanitize( 'sub_headline' ), 'A saved subset does not reactivate unselected items.' );
	$check( '' === $control->sanitize( '' ), 'Clearing the order preserves the legacy blank.' );
	$check( 2 === substr_count( $widget->html( array( 'order' => 'headline,headline,divider' ) + $raw ), 'Main title' ), 'Repeated headline entries each render once.' );
	$fixed    = array(
		'type'      => 'date-range',
		'date_type' => 'specific',
		'label'     => 'Dates',
	);
	$relative = array(
		'type'      => 'date-range',
		'date_type' => 'relative',
		'label'     => 'Offset',
	);
	$dates    = new SiteOrigin_Widget_Field_Date_Range( 'dates', 'id-dates', 'demo[dates]', $fixed );
	$offset   = new SiteOrigin_Widget_Field_Date_Range( 'offset', 'id-offset', 'demo[offset]', $relative );
	$range    = '{"after":"2024-02-29","before":"2024-08-07"}';
	$recent   = '{"from":{"value":4,"unit":"weeks"},"to":{"value":0,"unit":"days"}}';
	$check( $range === $dates->sanitize( '{"after":"2024-2-29","before":"2024-8-7"}' ), 'Dates in older JSON strings are consistently padded.' );
	$check(
		array(
			'after'  => '',
			'before' => '2024-02-29',
		) === $dates->sanitize(
			array(
				'from' => '2023-02-29',
				'to'   => '2024-02-29',
			)
		),
		'A typed date array accepts the earlier aliases and excludes impossible dates.'
	);
	$check( $recent === $offset->sanitize( '{"from":{"value":"4","unit":"weeks"}}' ), 'A missing end defaults to zero days.' );
	$check( $recent === $offset->sanitize( '{"from":{"value":4,"unit":"weeks"},"to":{"value":-2,"unit":"typo"}}' ), 'Each relative bound has a valid unit and a nonnegative amount.' );
	$check( '' === $offset->sanitize( '' ) && '' === $dates->sanitize( 'not json' ), 'An empty or unusable JSON range is left blank.' );
	$values = array(
		'specific' => $range,
		'relative' => $recent,
	);
	$fields = array(
		'specific' => $fixed,
		'relative' => $relative,
	);
	$check( $values === Values::defaults( $fields, $values ) && $values === Values::clean( $fields, $values ), 'Reading and editing preserve the typed date strings.' );

	foreach ( array(
		array( $control, 'parts', $order, implode( ',', $order ), '' ),
		array( $dates, 'dates', $range, $range, 'specific' ),
		array( $offset, 'offset', $recent, $recent, 'relative' ),
	) as list( $field, $name, $value, $expected, $mode ) ) {
		ob_start();
		try {
			$field->render( $value );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		$check( $tags->next_tag( array( 'class_name' => 'sowb-mount' ) ) && 'control' === $tags->get_attribute( 'data-sow-type' ), 'The direct PHP field mounts the same controls as a widget.' );
		$settings = json_decode( $tags->get_attribute( 'data-sow-schema' ), true )['selection'];
		$check( $mode === ( $settings['date_type'] ?? '' ) && ( $mode || isset( $settings['options']['headline'] ) ), 'Standalone fields retain their mode or list of choices.' );
		$check( $tags->next_tag( 'input' ) && 'demo[' . $name . ']' === $tags->get_attribute( 'name' ) && $expected === $tags->get_attribute( 'value' ) && ! $tags->next_tag( 'input' ), 'One named input submits the original field format.' );
	}
} )( $check );
