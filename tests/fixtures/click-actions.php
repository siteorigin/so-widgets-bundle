<?php
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ClickAction;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $contains ) {
	$script = 'sowb-click-actions';
	$check( wp_script_is( $script, 'registered' ) && ! wp_script_is( $script ), 'Ordinary pages have no click-action bundle.' );
	$recognized = array(
		'PUM.open(314); return false;'                    => array( 'popup', true, 314 ),
		"PUM.open('314');"                                => array( 'popup', false, 314 ),
		"Calendly.initPopupWidget({url: 'https://calendly.com/example/walk'});return false;" => array( 'calendar', true, 'https://calendly.com/example/walk' ),
		'Calendly.initPopupWidget({"url":"https://calendly.com/example"});' => array( 'calendar', false, 'https://calendly.com/example' ),
		"ga('send','event','Walks','click','Guide');"     => array( 'analytics', false, 'Walks', 'click', 'Guide' ),
		"ga( 'send', 'event', 'Walks & paths', 'click' )" => array( 'analytics', false, 'Walks & paths', 'click' ),
		"gtag('event','click',{'event_category':'Walks','event_label':'Guide'});" => array(
			'tag',
			false,
			'click',
			array(
				'event_category' => 'Walks',
				'event_label'    => 'Guide',
			),
		),
		'gtag("event","tour_2")'                          => array( 'tag', false, 'tour_2' ),
		"fbq('track','Lead');"                            => array( 'pixel', false, 'Lead' ),
		"dataLayer.push({'event':'walk'});"               => array( 'layer', false, 'walk' ),
	);
	foreach ( $recognized as $source => $contract ) {
		$check( ClickAction::parse( $source ) === $contract, 'Recognize the literal ' . $contract[0] . ' integration.' );
		$check( '' === siteorigin_widget_onclick( $source ), 'The public event-attribute helper stays inert.' );
	}
	foreach ( array(
		null,
		false,
		314,
		array(),
		'',
		'return false;',
		'PUM.open(314',
		'PUM.open(0)',
		'PUM.open(1000000000)',
		'PUM.open(location)',
		'PUM.open(314); PUM.open(315);',
		'PUM.open(12); return true;',
		'PUM.open(314) return false;',
		'Popup.open(314)',
		"Calendly.initPopupWidget({url:'https://example.org/calendar'})",
		"Calendly.initPopupWidget({url:'https://calendly.com/example/walk?param=1'})",
		"ga('send','pageview','Example')",
		"gtag('event','click',{'event_label':'A','event_label':'B'})",
		"gtag('event','click',{'other':'item'})",
		"fbq('other','Lead')",
		"dataLayer.push({event:'walk',other:'value'})",
		str_repeat( ' ', 1030 ) . 'PUM.open(314)',
	) as $input ) {
		$check( ! ClickAction::parse( $input ), 'Ignore malformed, unrecognized or nonliteral actions in full.' );
	}

	$marker   = static function ( $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		while ( $tags->next_tag() ) {
			$attr = $tags->get_attribute( 'data-sow-action' );
			if ( is_string( $attr ) ) {
				return json_decode( $attr, true );
			}
		}
		return null;
	};
	$original = 'PUM.open(314); return false;';
	$opaque   = "Archive.record( 'Old  name', '%23walk' );";
	$sample   = array(
		'text'   => 'Tour',
		'url'    => '#tour',
		'fields' => array(
			array(
				'type'  => 'email',
				'label' => 'Sender',
			),
		),
	);
	foreach ( array(
		'button'  => 'attributes',
		'contact' => 'settings',
	) as $slug => $group ) {
		$widget  = Catalog::widget( $slug );
		$raw     = $sample + array( $group => array( 'onclick' => $original ) );
		$preview = Context::preview(
			static function () use ( $widget, $raw ) {
				return $widget->html( $raw );
			}
		);
		$check( null === $marker( $preview ) && ! wp_script_is( $script ), 'No active controls or script on editor previews.' );
		$copy = $widget->html( $raw, array(), true );
		$check( null === $marker( $copy ) && ! wp_script_is( $script ) && false === strpos( $copy, 'PUM.open' ), 'No provider calls in public static copies.' );

		$denied = static function ( $list ) use ( $check ) {
			$check( in_array( 'pum.open', $list, true ), 'Retain the historical allowlist key.' );
			return array( 'archive.record' );
		};
		add_filter( 'siteorigin_widgets_onclick_allowlist_functions', $denied );
		try {
			$check( null === $marker( $widget->html( $raw ) ) && ! wp_script_is( $script ), 'A site can disable a supported provider.' );
			$unknown = $sample + array( $group => array( 'on_click' => $opaque ) );
			$html    = $widget->html( $unknown );
			$check( null === $marker( $html ) && ! wp_script_is( $script ) && false === strpos( $html, 'Archive.record' ), 'Adding a name cannot register a new callback.' );
			$check( $opaque === $widget->update( $unknown, array() )[ $group ]['on_click'], 'An imported unsupported action remains editable.' );
			$edited          = $unknown;
			$edited['text']  = 'Changed title';
			$edited['title'] = 'Changed title';
			$check( $opaque === $widget->update( $edited, $unknown )[ $group ]['on_click'], 'A neighboring edit keeps an unsupported value exactly.' );
		} finally {
			remove_filter( 'siteorigin_widgets_onclick_allowlist_functions', $denied );
		}
		foreach ( array( 'onclick', 'on_click' ) as $alias ) {
			$input = $sample + array( $group => array( $alias => $original ) );
			$html  = $widget->html( $input );
			$check( array( 'popup', true, 314 ) === $marker( $html ) && wp_script_is( $script ), 'Use the data adapter once for each historical field.' );
			$check( ! preg_match( '/\bonclick\s*=/i', $html ) && false === strpos( $html, 'PUM.open' ), 'The widget never emits an inline event or raw source.' );
			$check( 1 === substr_count( $html, 'data-sow-action=' ), 'A single action belongs to the control.' );
			$check( $widget->update( $input, array() )[ $group ]['on_click'] === $original, 'Store an imported action under its canonical name.' );
		}
		$dual                       = $raw;
		$dual[ $group ]['on_click'] = 'PUM.open(315);';
		$check( array( 'popup', true, 314 ) === $marker( $widget->html( $dual ) ), 'Use the released priority on older documents with both keys.' );
		$check( $widget->update( $dual, array() )[ $group ]['on_click'] === $original, 'Normalize both keys on import using the original priority.' );
		$changed                       = $dual;
		$changed[ $group ]['on_click'] = "fbq('track','Lead')";
		$saved                         = $widget->update( $changed, $dual );
		$check( ! isset( $saved[ $group ]['onclick'] ) && array( 'pixel', false, 'Lead' ) === $marker( $widget->html( $saved ) ), 'An intentional edit retires the obsolete field.' );
		wp_dequeue_script( $script );
		$changed[ $group ]['on_click'] = '';
		$cleared                       = $widget->update( $changed, $dual );
		$check( ! isset( $cleared[ $group ]['onclick'] ) && '' === $cleared[ $group ]['on_click'] && null === $marker( $widget->html( $cleared ) ) && ! wp_script_is( $script ), 'A clear must not reactivate the older alias on downgrade.' );
	}
	$button      = Catalog::widget( 'button' );
	$button_data = array(
		'text'       => 'Tour',
		'attributes' => array( 'onclick' => $original ),
	);
	$popup       = $button->html( $button_data );
	$contains( $popup, 'role="button"', 'A popup without a URL keeps the classic anchor and button role.' );
	$contains( $popup, 'tabindex="0"', 'The keyboard can reach popup triggers without URLs.' );
	$linked = $button->html( $button_data + array( 'url' => '#tour' ) );
	$contains( $linked, 'href="#tour"', 'A regular link is still available without a provider.' );
	$cta    = Catalog::widget( 'cta' );
	$nested = array(
		'title'  => 'Booking',
		'button' => $button_data,
	);
	$check( array( 'popup', true, 314 ) === $marker( $cta->html( $nested ) ), 'The child Button supports its older spelling in a CTA.' );
	$check( $cta->update( $nested, array() )['button']['attributes']['on_click'] === $original, 'A nested Button retains the canonical field on update.' );
	wp_dequeue_script( $script );
} )();
