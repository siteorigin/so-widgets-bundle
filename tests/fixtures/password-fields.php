<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $expect, $create, $actions ) {
	$entry    = array(
		'title'  => array(
			'type'    => 'text',
			'default' => 'North',
		),
		'origin' => array(
			'type'    => 'password',
			'default' => 'sowb-synthetic-entry',
		),
	);
	$defaults = array(
		'title'  => 'Harbour',
		'origin' => 'sowb-synthetic-group',
	);
	$button   = Catalog::widget( 'button' );
	$class    = get_class( $button );
	$fields   = array();
	foreach ( array( 'section', 'toggle', 'tabs', 'widget', 'repeater' ) as $kind ) {
		$fields[ $kind ] = array(
			'type'    => $kind,
			'fields'  => $entry,
			'default' => 'repeater' === $kind ? array( 3 => $defaults ) : $defaults,
		);
	}
	$fields['widget']['class']                     = $class;
	$fields['section']['fields']['local']          = array(
		'type'    => 'presets',
		'presets' => array( 'trail' => $defaults ),
		'values'  => array( 'pier' => $defaults ),
		'options' => array( 'remark' => array( 'values' => array( 'tabs' => $defaults ) ) ),
	);
	$fields['tabs']['fields']['outside']           = array(
		'type'         => 'presets',
		'preset_scope' => 'widget',
		'presets'      => array( 'route' => array( 'widget' => $defaults ) ),
	);
	$fields['hidden_default']                      = array(
		'type'    => 'section',
		'fields'  => $entry,
		'default' => (object) $defaults,
	);
	$fields['encoded']                             = array(
		'type'    => 'section',
		'fields'  => $entry,
		'default' => wp_json_encode( $defaults ),
	);
	$fields['section']['fields']['object_choices'] = array(
		'type'    => 'presets',
		'values'  => (object) array( 'harbour' => (object) $defaults ),
		'presets' => array( 'route' => (object) array( 'tabs' => (object) $defaults ) ),
		'options' => (object) array(
			'route' => (object) array(
				'label'  => 'Take the boat',
				'values' => (object) array( 'tabs' => (object) $defaults ),
			),
		),
	);
	$fields['section']['fields']['empty_option']   = array(
		'type'    => 'presets',
		'values'  => array( 'walk' => $defaults ),
		'options' => array( 'walk' => array( 'values' => false ) ),
	);
	$original                                      = wp_json_encode( $fields );
	$visible                                       = Assets::publicFields( $fields );
	$expect( false === strpos( wp_json_encode( $visible ), 'sowb-synthetic-' ), 'Omit declared passwords at every depth, including aggregate defaults, sparse rows and presets.' );
	$expect( 'Harbour' === $visible['repeater']['default'][3]['title'] && 'Harbour' === $visible['tabs']['fields']['outside']['presets']['route']['widget']['title'], 'Regular defaults, sparse keys and preset targets survived.' );
	$expect( 'password' === $visible['section']['fields']['origin']['type'] && $original === wp_json_encode( $fields ), 'Keep the editable input and do not alter the extension declaration.' );
	$options = $visible['section']['fields']['object_choices'];
	$expect( is_object( $options['values'] ) && 'Harbour' === $options['values']->harbour->title && 'Harbour' === $options['options']->route->values->tabs->title, 'Preserve public values and object shape for widget-wide and local presets.' );
	$description = SiteOrigin_Widgets_Widget_Describer::single()->translate_form( $fields );
	$expect( false === strpos( wp_json_encode( $description ), 'sowb-synthetic-' ), 'The native ability schema omits private defaults too.' );

	// Exercise live registry filters on a temporary draft, with no actual service.
	if ( ! in_array( $class, array_column( SiteOrigin_Widgets_Abilities::single()->get_active_widgets(), 'class' ), true ) ) {
		return;
	}
	$extend = static function ( $schema ) use ( $entry ) {
		$schema['sample'] = array(
			'type'   => 'repeater',
			'fields' => $entry,
		);
		return $schema;
	};
	add_filter( 'siteorigin_widgets_form_options_sow-button', $extend );
	try {
		$data  = array(
			'text'   => 'Place',
			'sample' => array(
				array(
					'title'  => 'Quay',
					'origin' => 'sowb-synthetic-stored',
				),
			),
		);
		$block = get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $data,
			),
			''
		);
		$id    = $create( 'Local extension test', $block );
		$get   = $actions->widget_get( array( 'post_id' => $id ) );
		$expect( false === strpos( wp_json_encode( $get ), 'sowb-synthetic-stored' ) && 'Quay' === $get['widgets'][0]['widget_data']['sample'][0]['title'], 'Widget reads honor password controls with arbitrary field names.' );
		$update = static function ( $values ) use ( $actions, $id ) {
			return $actions->widget_update(
				array(
					'post_id'     => $id,
					'widget_data' => $values,
				)
			);
		};
		$denied = $update( array( 'sample' => array( array( 'origin' => 'sowb-synthetic-new' ) ) ) );
		$expect( 'unsupported' === $denied['status'], 'Structured updates never accept a replacement for a password control.' );
		$changed = $update( array( 'text' => 'Another place' ) );
		$expect( 'ok' === $changed['status'] && false === strpos( wp_json_encode( $changed ), 'sowb-synthetic-stored' ), 'An adjacent update returns public values only.' );
		$expect( false !== strpos( get_post_field( 'post_content', $id, 'raw' ), 'sowb-synthetic-stored' ), 'The unedited private value stays in the original editor source.' );
	} finally {
		remove_filter( 'siteorigin_widgets_form_options_sow-button', $extend );
	}
};
