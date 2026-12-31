<?php
/** A multiple selection stores attachment IDs unless the field targets a sibling repeater. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$gallery   = Catalog::widget( 'image-grid' );
	$describer = SiteOrigin_Widgets_Widget_Describer::single();
	$patcher   = SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::class;
	$ids       = array( 23, 14, 23 );
	$records   = array( '23, 014,23', $ids, array( '23', '14', '23' ), wp_json_encode( $ids ) );
	foreach ( Values::MULTIPLE_MEDIA as $type ) {
		$field  = array(
			'type'                 => $type,
			'label'                => 'Landscape gallery',
			'choose'               => 'Choose landscapes',
			'update'               => 'Use landscapes',
			'description'          => '<b>Paths</b> in order',
			'thumbnail_dimensions' => array( 58, 36 ),
			'title'                => false,
			'default'              => '14,23',
		);
		$add    = array(
			'type'     => $type,
			'repeater' => array(
				'field'   => 'images',
				'setting' => 'image',
			),
			'label'    => 'Add images',
		);
		$fields = array(
			'paths'     => $field,
			'add_paths' => $add,
		);
		$schema = $describer->translate_form( $fields )['properties'];
		$check( 'array' === $schema['paths']['type'] && 'integer' === $schema['paths']['items']['type'] && $type === $schema['paths']['x-sowb-field-type'], 'Both names describe a list of attachment identifiers.' );
		$check( 'Paths in order' === $schema['paths']['description'] && array( 14, 23 ) === $schema['paths']['default'] && ! isset( $schema['add_paths'] ), 'A repeater command is not a second copy of the selection.' );
		$direct = new SiteOrigin_Widget_Field_Multiple_Media( 'paths', 'guide-list', 'guide[paths]', $field );
		foreach ( $records as $value ) {
			$check( $ids === $direct->sanitize( $value ) && $ids === Values::defaults( $fields, array( 'paths' => $value ) )['paths'], 'Repeated files keep their order in direct and structured forms.' );
			$check(
				array( 'paths' => $ids ) === Values::clean(
					$fields,
					array(
						'paths'     => $value,
						'add_paths' => '42',
					)
				),
				'Only the value field stores an attachment selection.'
			);
		}
		$check( '' === $direct->sanitize( '' ) && array() === $direct->sanitize( array() ), 'A cleared classic form and an empty native selection retain their old shapes.' );
		$check( array( 14 ) === $direct->sanitize( array( '1234567890123456789012345', '123abc', false, 0, '-1', array( 5 ), '14' ) ), 'Malformed values never resolve to another attachment.' );
		ob_start();
		try {
			$direct->render( $ids );
			$html = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		$tags = new WP_HTML_Tag_Processor( $html );
		$check( $tags->next_tag( array( 'class_name' => 'sowb-mount' ) ) && 'control' === $tags->get_attribute( 'data-sow-type' ), 'The standalone control uses the shared media picker.' );
		$view = json_decode( $tags->get_attribute( 'data-sow-schema' ), true )['selection'];
		$check( 'Choose landscapes' === $view['choose'] && 'Use landscapes' === $view['update'] && false === $view['title'] && array( 58, 36 ) === $view['thumbnail_dimensions'], 'Labels, preview dimensions and title visibility reach the control.' );
		$check( $tags->next_tag( 'input' ) && 'guide[paths]' === $tags->get_attribute( 'name' ) && '23,14,23' === $tags->get_attribute( 'value' ) && ! $tags->next_tag( 'input' ), 'A standalone field submits CSV once with its original name.' );
		$display = Assets::publicFields(
			array(
				'bad'    => array( 'thumbnail_dimensions' => array( 'x', 20 ) ) + $field,
				'action' => $add,
			)
		);
		$check( SiteOrigin_Widget_Field_Multiple_Media::$default_thumbnail_dimensions === $display['bad']['thumbnail_dimensions'] && ! isset( $display['action']['choose'] ), 'Malformed dimensions fall back, and a repeater keeps its label.' );
		$add_fields = static function ( $form ) use ( $fields ) {
			return $fields + $form;
		};
		add_filter( 'siteorigin_widgets_form_options_sow-image-grid', $add_fields );
		try {
			$data    = array(
				'paths'  => $ids,
				'images' => array( array( 'image' => 42 ) ),
			);
			$attrs   = array(
				'widgetClass' => get_class( $gallery ),
				'widgetData'  => $data,
			);
			$changed = $patcher::patch( $attrs, array( 'paths' => array( 1 => '11' ) ) );
			$check( ! is_wp_error( $changed ) && array( 23, 11, 23 ) === $changed['widgetData']['paths'] && $data['images'] === $changed['widgetData']['images'], 'A partial draft edit changes only the specified attachment.' );
			$removed = $patcher::patch( $attrs, array( 'paths' => array() ) );
			$check( ! is_wp_error( $removed ) && array() === $removed['widgetData']['paths'], 'An explicit empty list clears a draft selection.' );
			foreach ( array( array( 'add_paths' => array( 5 ) ), array( 'paths' => '5,6' ), array( 'paths' => array( 'foo' => 4 ) ), array( 'paths' => array( -5 ) ), array( 'paths' => array( 'file:5' ) ) ) as $invalid ) {
				$check( is_wp_error( $patcher::patch( $attrs, $invalid ) ), 'Draft operations accept only numeric positions with positive integer IDs.' );
			}
		} finally {
			remove_filter( 'siteorigin_widgets_form_options_sow-image-grid', $add_fields );
		}
	}
	$schema = $describer->translate_field(
		array(
			'type'    => 'image-radio',
			'options' => array( 'sea' => 'Sea' ),
		)
	);
	$check( array( 'sea' ) === $schema['enum'], 'Image radios publish the values their selector supports.' );
	$check( 'Attachment ID.' === $describer->translate_field( array( 'type' => 'media' ) )['description'], 'The single-file field still describes an attachment identifier.' );
} )( $check );
