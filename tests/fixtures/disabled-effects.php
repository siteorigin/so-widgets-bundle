<?php
/** Preserve explicit opt-outs from template imports when the effect provider is not loaded. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$features = Catalog::widget( 'features' )->update( array( 'title_tag' => 'h5' ), array() );
	$check( 'h5' === $features['fonts']['title_options']['tag'], 'An imported Features heading keeps the selected level in its typography group.' );
	$carousel = Catalog::widget( 'post-carousel' )->update( array( 'loop_posts' => 'on' ), array() );
	$check( true === $carousel['carousel_settings']['loop'], 'A historical loop choice survives as a Carousel control.' );
	$desktop = array( 'extra_top_padding' => '0px' );
	$hero    = Catalog::widget( 'hero' )->update( array( 'layout' => array( 'desktop' => $desktop ) ), array() );
	$check( '0px' === $hero['layout']['desktop']['padding_extra_top'], 'An imported zero Hero offset is preserved in the renamed field.' );

	$off     = array(
		'is_enabled'               => 'disabled',
		'theme'                    => 'global',
		'so_field_container_state' => 'closed',
	);
	$missing = static function ( $fields ) {
		unset( $fields['tooltip'], $fields['overlay'] );
		return $fields;
	};
	foreach ( array( 'image', 'image-grid', 'simple-masonry', 'button', 'icon', 'features', 'price-table', 'editor' ) as $slug ) {
		$widget = Catalog::widget( $slug );
		$hook   = 'siteorigin_widgets_form_options_' . $widget->id_base;
		add_filter( $hook, $missing, PHP_INT_MAX );
		try {
			$values   = array(
				'overlay' => $off,
				'tooltip' => $off,
			);
			$imported = $widget->update( $values, array() );
			$check( ( 'editor' !== $slug ? $off : null ) === ( $imported['tooltip'] ?? null ), 'A new import retains an explicit tooltip opt-out only on supported widgets.' );
			$check( ( in_array( $slug, array( 'image', 'image-grid', 'simple-masonry' ), true ) ? $off : null ) === ( $imported['overlay'] ?? null ), 'Only an Image, Image Grid or Simple Masonry can opt out of a global overlay.' );
			$again = $widget->update( $imported, $imported );
			$check( ( $again['tooltip'] ?? null ) === ( $imported['tooltip'] ?? null ) && ( $again['overlay'] ?? null ) === ( $imported['overlay'] ?? null ), 'No-op edits retain a disabled effect.' );
			$invalid = $widget->update(
				array(
					'overlay' => array( 'is_enabled' => 'enabled' ),
					'tooltip' => array(
						'is_enabled'               => 'disabled',
						'theme'                    => 'unknown',
						'tooltip_text'             => '[third_party]',
						'so_field_container_state' => array( 'open' ),
					),
				),
				array()
			);
			$check( ! isset( $invalid['overlay'] ) && ( 'editor' !== $slug ? array( 'is_enabled' => 'disabled' ) : null ) === ( $invalid['tooltip'] ?? null ), 'An import cannot turn on an unavailable provider or store unrecognized options.' );
		} finally {
			remove_filter( $hook, $missing, PHP_INT_MAX );
		}
	}
	$provider = static function ( $fields ) {
		$fields['overlay'] = array(
			'type'   => 'section',
			'fields' => array(
				'is_enabled' => array(
					'type'     => 'text',
					'sanitize' => 'strtoupper',
				),
			),
		);
		return $fields;
	};
	add_filter( 'siteorigin_widgets_form_options_sow-image', $provider, PHP_INT_MAX );
	try {
		$image  = Catalog::widget( 'image' );
		$result = $image->update( array( 'overlay' => $off ), array() );
		$check( 'DISABLED' === $result['overlay']['is_enabled'] && ! isset( $result['overlay']['theme'] ), 'A declared provider still owns validation and can remove keys.' );
	} finally {
		remove_filter( 'siteorigin_widgets_form_options_sow-image', $provider, PHP_INT_MAX );
	}
	$form = Catalog::widget( 'contact' );
	$hide = static function ( $fields ) {
		unset( $fields['auto_responder'], $fields['use_auto_responder'], $fields['fields']['fields']['datetime_options'] );
		return $fields;
	};
	add_filter( 'siteorigin_widgets_form_options_sow-contact-form', $hide, PHP_INT_MAX );
	try {
		$input  = array(
			'use_auto_responder' => false,
			'auto_responder'     => array(
				'message' => 'A saved draft.',
				'subject' => 'Walk',
			),
			'fields'             => array(
				array(
					'type'             => 'text',
					'label'            => 'Route',
					'datetime_options' => array( 'first_day' => 'monday' ),
				),
			),
		);
		$import = $form->update( $input, array() );
		$check( ! array_key_exists( 'use_auto_responder', $import ) && ! isset( $import['auto_responder'] ) && ! isset( $import['fields'][0]['datetime_options'] ), 'A fresh import cannot supply unregistered mail or date settings.' );
		$edit = $form->update( array( 'title' => 'Edited' ) + $input, $input );
		$check( $input['auto_responder'] === $edit['auto_responder'] && false === $edit['use_auto_responder'] && $input['fields'][0]['datetime_options'] === $edit['fields'][0]['datetime_options'], 'A title edit preserves previously stored dormant mail and date settings.' );
	} finally {
		remove_filter( 'siteorigin_widgets_form_options_sow-contact-form', $hide, PHP_INT_MAX );
	}
} )( $check );
