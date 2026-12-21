<?php
/**
 * 2c68311d and 6dba5c36 allow URL-producing shortcodes in Button links.
 * Only the live link needs a result. Neither editor nor copy runs a provider.
 */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( callable $check ) {
	$button   = Catalog::widget( 'button' );
	$schema   = $button->form_options();
	$control  = $schema['url'];
	$plain    = array( 'type' => 'link' );
	$marker   = '[sowb_test_walk place="Harbour path"]';
	$expected = 'https://example.test/Harbour%20path?access=free&distance=4';
	$input    = array(
		'url'  => $marker,
		'text' => 'Route information',
	);
	$check( true === $control['allow_shortcode'] && true === Assets::linkControl( $control )['allow_shortcode'], 'A Button opts into dynamic destinations.' );
	$check( $marker === Values::field( $marker, $control ) && $marker !== Values::field( $marker, $plain ), 'The opt-in keeps quotes and spaces without a protocol.' );
	foreach ( array( 'https://example.test/?tags[walk]=1', '/?filters[location][country]=za&tags[]=walks', 'https://[fe80::1234]/?tags[walk][]=1', 'http://[::1]/', 'https://example.test/日本', 'example.test' ) as $address ) {
		$check( sow_esc_url_raw( $address ) === Values::field( $address, $control ), 'Literal paths, array parameters and hosts retain native URL handling.' );
	}
	$href  = static function ( $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		return $tags->next_tag( 'a' ) ? $tags->get_attribute( 'href' ) : null;
	};
	$calls = 0;
	add_shortcode(
		'sowb_test_walk',
		static function ( $args ) use ( &$calls ) {
			++$calls;
			$part = rawurlencode( $args['place'] ?? 'Map' );
			if ( isset( $args['path'] ) ) {
				return $part;
			}
			if ( isset( $args['formatted'] ) ) {
				return '<span>Map</span>';
			}
			return 'https://example.test/' . $part . '?access=free&distance=4';
		}
	);
	try {
		$saved = $button->update( $input, array() );
		$check( $saved['url'] === $marker && $button->get_template_variables( $input, array() )['href'] === $marker && ! $calls, 'Saving and preparing template variables leave the expression intact.' );
		$copy = $button->html( $saved, array(), true );
		$check( false !== strpos( $copy, 'Route information' ) && null === $href( $copy ) && false === strpos( $copy, 'sowb_test_walk' ), 'A public copy includes the label without a dynamic destination.' );
		$preview = Context::preview(
			static function () use ( $button, $saved ) {
				return $button->html( $saved );
			}
		);
		$check( null === $href( $preview ) && false !== strpos( $preview, 'Route information' ), 'An editor preview shows the label without executing the destination.' );
		foreach ( array( 'SITEORIGIN_PANELS_CACHE_RENDER', 'SITEORIGIN_PANELS_POST_CONTENT_RENDER', 'SITEORIGIN_PANELS_PREVIEW_RENDER' ) as $flag ) {
			$known = array_key_exists( $flag, $GLOBALS );
			$value = $GLOBALS[ $flag ] ?? null;
			try {
				$GLOBALS[ $flag ] = true;
				$check( null === $href( $button->html( $saved ) ), 'A Page Builder preview or cache does not receive a dynamic link.' );
			} finally {
				if ( $known ) {
					$GLOBALS[ $flag ] = $value;
				} else {
					unset( $GLOBALS[ $flag ] );
				}
			}
		}
		$class  = get_class( $button );
		$markup = get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $input,
			),
			''
		);
		$record = Blocks::rewrite( $markup );
		$block  = parse_blocks( $record )[0];
		$check( $marker === $block['attrs']['widgetData']['url'] && false === strpos( $block['innerHTML'], 'sowb_test_walk' ) && ! $calls, 'Block storage preserves the editable link and never invokes it to make a copy.' );
		$check( $expected === $href( do_blocks( $record ) ) && 1 === $calls, 'The live native block calls the destination provider exactly once.' );
		foreach ( array( $marker, esc_attr( $marker ), '[sowb_test_walk place=&#039;Harbour path&#039;]' ) as $value ) {
			$saved['url'] = $value;
			$check( $expected === $href( $button->html( $saved ) ), 'Both current and previously encoded quotation marks preserve all words of the destination.' );
		}
		$saved['url'] = 'https://example.test/trips/[sowb_test_walk path=1 place="North shore"]';
		$check( 'https://example.test/trips/North%20shore' === $href( $button->html( $button->update( $saved, array() ) ) ), 'A destination may use a provider for a path segment only.' );
		$saved['url'] = '[sowb_test_walk formatted=1]';
		$check( null === $href( $button->html( $saved ) ) && 6 === $calls, 'Formatted content does not become a destination.' );
		$disabled = static function ( $fields ) {
			$fields['url']['allow_shortcode'] = false;
			return $fields;
		};
		add_filter( 'siteorigin_widgets_form_options_sow-button', $disabled );
		try {
			$check( null === $href( $button->html( $input ) ) && 6 === $calls, 'The field opt-out also applies to saved links.' );
		} finally {
			remove_filter( 'siteorigin_widgets_form_options_sow-button', $disabled );
		}
	} finally {
		remove_shortcode( 'sowb_test_walk' );
	}
	$check( null === $href( $button->html( $input ) ), 'Without its provider the original shortcode is not interpreted as a hostname.' );
};
