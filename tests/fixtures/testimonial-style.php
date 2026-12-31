<?php
/** Alignment is independent of user position. An unset alignment preserves theme CSS. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $reviews, $old_profile, $expect ) {
	$schema  = SiteOrigin_Widgets_Widget_Describer::single()->get_schema( $reviews );
	$design  = $reviews->form_options()['design']['fields'];
	$choices = array( 'default', 'left', 'center', 'right' );
	$report  = $schema['properties']['design']['properties']['text_alignment'];
	$expect( $choices === $report['enum'] && 'default' === $report['default'], 'The public schema exposes the testimonial text alignment choices.' );
	$expect( $choices === array_keys( $design['text_alignment']['options'] ) && ! isset( $design['text_alignment']['description'] ), 'The inspector offers the same choices without extra help text.' );
	$expect( array_search( 'text_alignment', array_keys( $design ), true ) + 1 === array_search( 'user_position', array_keys( $design ), true ), 'Place text alignment directly before user position.' );
	$base = $reviews->get_less_variables( $old_profile );
	$expect( ! isset( $base['text_alignment'] ), 'No alignment key in the default 1.x style hash.' );
	$probe = $old_profile;
	foreach ( array( '', 'default', false, 'middle', 'justify', array( 'center' ) ) as $value ) {
		$probe['design']['text_alignment'] = $value;
		$expect( $base === $reviews->get_less_variables( $probe ), 'Unrecognized choices produce no style override.' );
		$expect( false === strpos( $reviews->html( $probe ), '--sow-quote-align:' ), 'An unconfigured card leaves alignment to its theme.' );
	}
	foreach ( array_slice( $choices, 1 ) as $alignment ) {
		$probe['design']['text_alignment'] = $alignment;
		$saved                             = $reviews->update( $probe, $old_profile );
		$expect( $saved['design']['text_alignment'] === $alignment && 'middle' === $saved['design']['user_position'], 'Keep both independent alignments on save.' );
		$expect( $base + array( 'text_alignment' => $alignment ) === $reviews->get_less_variables( $probe ), 'The new setting adds just its own style variable.' );
		$expect( false !== strpos( $reviews->html( $saved ), '--sow-quote-align:' . $alignment ), 'A saved alignment reaches the live testimonial.' );
	}
	$aligned = static function ( $variables ) {
		$variables['text_alignment'] = 'left';
		return $variables;
	};
	add_filter( 'siteorigin_widgets_less_variables_sow-testimonials', $aligned );
	try {
		$expect( false !== strpos( $reviews->html( $old_profile ), '--sow-quote-align:left' ), 'An existing style hook can set text alignment.' );
	} finally {
		remove_filter( 'siteorigin_widgets_less_variables_sow-testimonials', $aligned );
	}
} )();
