<?php
/** A saved builder can travel through a sidebar, a REST block or another form. */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check, $timetable, $selector, $css, $stop ) {
	$owner    = Catalog::widget( 'layout-slider' );
	$field    = SiteOrigin_Widget_Field_Factory::single()->create_field( 'content', array( 'type' => 'builder' ), $owner );
	$text     = 'Road & quay \ north [harbour]';
	$info     = array(
		'class' => 'SiteOrigin_Widget_Button_Widget',
		'grid'  => 0,
		'cell'  => 0,
		'id'    => 3,
	);
	$item     = array(
		'text'        => $text,
		'panels_info' => $info,
	);
	$layout   = array(
		'widgets'    => array( $item ),
		'grids'      => array( array( 'cells' => 1 ) ),
		'grid_cells' => array(
			array(
				'grid'   => 0,
				'weight' => 1,
			),
		),
	);
	$json     = wp_json_encode( $layout );
	$marker   = $info + array( 'builder' => true );
	$frames   = static function ( $value ) {
		return array( 'frames' => array( array( 'content' => $value ) ) );
	};
	$observed = array();
	$observer = static function ( $variables, $instance ) use ( &$observed ) {
		$observed = $instance['frames'][0]['content'];
		return $variables;
	};
	$hook     = 'siteorigin_widgets_template_variables_sow-layout-slider';
	add_filter( $hook, $observer, 10, 2 );
	try {
		foreach ( array( $layout, $json, json_decode( $json ) ) as $source ) {
			$before  = wp_json_encode( $source );
			$direct  = $field->sanitize( $source );
			$updated = $owner->update_without_saving( $frames( $source ) );
			$check( $direct['widgets'][0]['panels_info'] === $marker, 'Builder field sanitization marks the child without discarding its position.' );
			$check( $direct['widgets'][0]['text'] === $text, 'A child receives plain text without an additional escape pass.' );
			$check( $updated['frames'][0]['content'] === $direct, 'Repeater updates use the same public builder contract.' );
			$owner->html( $frames( $source ) );
			$check( $observed['widgets'][0]['panels_info'] === $marker, 'The widget template receives the builder flag for an imported layout.' );
			$check( $before === wp_json_encode( $source ), 'Rendering a nested object leaves its source intact.' );
		}
		$owner->html( $frames( array( 'panels_data' => $layout ) ) );
		$check( $observed['panels_data']['widgets'][0]['panels_info'] === $marker, 'An embedded panels_data wrapper marks the inner collection.' );
		$check( $field->sanitize( '' ) === '', 'Clearing a nested form leaves an intentional empty string.' );
		$encoded = $field->sanitize( wp_json_encode( $json ) );
		$check( is_string( $encoded ) && json_decode( $encoded, true ) === $layout, 'One extra JSON layer is removed without decoding child text.' );
		foreach ( array( $layout, $json, wp_json_encode( $json ) ) as $source ) {
			$attrs  = array(
				'widgetClass' => get_class( $owner ),
				'widgetData'  => $frames( $source ),
			);
			$before = get_comment_delimited_block_content( Catalog::block( get_class( $owner ) ), $attrs, '' );
			$after  = BlockContent::save( $before, '', get_current_user_id() );
			$value  = parse_blocks( $after )[0]['attrs']['widgetData']['frames'][0]['content'];
			$check( $value === $source, 'A native block preserves the submitted transport, text and exact placement keys.' );
			$check( $observed['widgets'][0]['panels_info'] === $marker, 'The portable rendering sees the nested marker without writing it to the block.' );
		}
	} finally {
		remove_filter( $hook, $observer );
	}
	$previous = $GLOBALS['post'] ?? null;
	try {
		foreach ( array( 307, 4017 ) as $page ) {
			$GLOBALS['post']     = new WP_Post( (object) array( 'ID' => $page ) );
			$stop['panels_info'] = $marker + array( 'post_id' => $page );
			$check( $timetable->generate_and_enqueue_instance_styles( $stop ) === $selector, 'Sidebar widget style identity is independent of page placement.' );
			$check( $timetable->get_instance_css( $stop ) === $css, 'A reused extension style is identical in either post context.' );
		}
	} finally {
		$GLOBALS['post'] = $previous;
	}
} )( $check, $timetable, $selector, $css, $stop );
