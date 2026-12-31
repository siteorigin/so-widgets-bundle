<?php
/** A standalone autocomplete is a text input even when it accepts several selections. */

use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\LegacyDocument;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$definition = array(
		'type'       => 'autocomplete',
		'label'      => 'Choose source pages',
		'post_types' => array( 'page', 'page' ),
		'ajax_data'  => array(
			'scope'          => 'A &amp; B',
			'tier'           => 2,
			'action'         => 'should-not-send',
			'_widgets_nonce' => 'not-a-real-nonce',
			'postTypes'      => 'attachment',
			'query'          => 'forced',
			'deep'           => array( 'flag' ),
			'list[]'         => 'unwanted',
		),
	);
	$rows       = array(
		'one'    => array( 'multiple' => false ) + $definition,
		'choose' => array( 'multiple' => true ) + $definition,
		'topics' => array( 'source' => 'terms' ) + $definition,
	);
	$fields     = Assets::publicFields( $rows );
	$check( false === $fields['one']['multiple'] && true === $fields['topics']['multiple'], 'A single selection is optional and the default allows several.' );
	$check( 'posts' === $fields['choose']['source'] && array( 'page' ) === $fields['choose']['post_types'], 'A custom autocomplete can limit the default post source.' );
	$check( 'terms' === $fields['topics']['source'], 'Terms use the separate taxonomy lookup.' );
	$check(
		array(
			'scope' => 'A &amp; B',
			'tier'  => 2,
		) === $fields['one']['ajax_data'],
		'A provider contributes scalar options while WordPress owns the action, query and credentials.'
	);
	$check( '' === Assets::autocomplete( array( 'source' => 'unsupported' ) )['source'], 'An unrecognized source cannot name an arbitrary AJAX action.' );
	$values = array(
		'one'    => '35',
		'choose' => '35,42,79',
		'topics' => 'category:coast,post_tag:%e6%b0%b4',
	);
	$check( $values === Values::defaults( $rows, $values ), 'Multiple selections keep the stored comma-separated value while opening.' );
	$check( $values === Values::clean( $rows, $values ), 'Both single and multi-value submissions use strings and preserve non-Latin slugs.' );
	$check( '0,9,7' === Values::field( array( 0, '9', '', '7' ), $rows['choose'] ), 'Restore intermediate array submissions without losing an explicit zero.' );
	$check( '12,32' === Values::field( '12,<strong>32</strong>', $rows['choose'] ), 'Autocomplete text never saves markup.' );

	$field = new SiteOrigin_Widget_Field_Autocomplete( 'routes', 'form-routes', 'form[routes]', $definition );
	$check( true === $field->multiple && 'posts' === $field->source, 'Direct consumers can read the original option defaults.' );
	$check( '35,42,79' === $field->sanitize( $values['choose'] ), 'The standalone field adapter stores the same text.' );
	ob_start();
	try {
		$field->render( $values['choose'] );
		$html = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	$tags = new WP_HTML_Tag_Processor( $html );
	$check( $tags->next_tag( array( 'class_name' => 'siteorigin-widget-field-routes' ) ) && $tags->has_class( 'siteorigin-widget-field-type-autocomplete' ) && 'autocomplete' === $tags->get_attribute( 'data-sow-type' ), 'Site-specific jQuery handlers can locate a named autocomplete.' );
	$settings = json_decode( $tags->get_attribute( 'data-search-settings' ), true );
	$check( $settings === Assets::autocomplete( $definition ), 'Standalone fields receive the same options and intact entities.' );
	$check( $tags->next_tag( 'input' ) && $tags->has_class( 'siteorigin-widget-autocomplete-input' ) && $tags->has_class( 'sowb-value' ) && 'form[routes]' === $tags->get_attribute( 'name' ) && '35,42,79' === $tags->get_attribute( 'value' ), 'The submitted PHP element retains its historic name, selector and value.' );
	$check( ! $tags->next_tag( 'input' ), 'A second form control cannot overwrite the current selections.' );

	$custom = array(
		'custom_layouts_importer' => array( 'ajax_data' => array( 'so_premium_custom_layouts' => 1 ) ) + $definition,
	);
	$check( ! LegacyDocument::importer( Catalog::widget( 'button' ), $custom ), 'A similar extension field in another widget never opts into the older Premium metabox.' );
	$check( false === strpos( $html, 'sowb-layout-importer' ), 'A plain autocomplete has no layout importer wrapper.' );
} )( $check );
