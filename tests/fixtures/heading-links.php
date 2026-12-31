<?php
/** A saved Headline should keep the same headings and anchors after HTML parsing. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Html;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $expect ) {
	$widget   = Catalog::widget( 'headline' );
	$source   = array(
		'headline'     => array(
			'text'            => 'From <a href="/departure/"><strong>town</strong></a> to <a href="/arrival/">ridge</a>',
			'tag'             => 'h2',
			'destination_url' => '/outer/',
			'new_window'      => true,
		),
		'sub_headline' => array(
			'text'            => '<p><a href="/guide/">Guide</a> <em>map</em></p>',
			'tag'             => 'p',
			'destination_url' => '/alternative/',
		),
	);
	$raw      = get_comment_delimited_block_content(
		Catalog::block( get_class( $widget ) ),
		array(
			'widgetClass' => get_class( $widget ),
			'widgetData'  => $source,
		),
		''
	);
	$document = Blocks::rewrite( $raw );
	$parsed   = parse_blocks( $document )[0];
	foreach ( array( 'headline', 'sub_headline' ) as $slot ) {
		$stored = $parsed['attrs']['widgetData'][ $slot ];
		$expect( $source[ $slot ]['text'] === $stored['text'] && $source[ $slot ]['destination_url'] === $stored['destination_url'], 'Both the inline links and the separate destination remain editable.' );
	}
	$expect( $document === Blocks::rewrite( $document, $document ), 'A second save retains the same header markup.' );
	foreach ( array( $widget->html( $source ), $widget->html( $source, array(), true ), $parsed['innerHTML'] ) as $html ) {
		$expect( 3 === substr_count( $html, '<a ' ) && 3 === substr_count( $html, '</a>' ) && false === strpos( $html, '/outer/' ) && false === strpos( $html, '/alternative/' ), 'Authored anchors take precedence on both lines.' );
		$expect( false !== strpos( $html, $source['headline']['text'] ) && false !== strpos( $html, '<a href="/guide/">Guide</a> <em>map</em></p>' ), 'Linked heading text, adjacent text and inline formatting stay in order.' );
		$expect( 1 === substr_count( $html, '<p' ) && 1 === substr_count( $html, '</p>' ), 'A paragraph label does not introduce a second paragraph.' );
	}

	$source['headline']['text']     = '<abbr title="Mountain">Mt</abbr> &lt;a&gt;';
	$source['sub_headline']['text'] = '<h3><strong>Trip</strong></h3>';
	$plain                          = $widget->html( $source, array(), true );
	$expect( false !== strpos( $plain, '/outer/' ) && false !== strpos( $plain, 'target="_blank"' ) && false !== strpos( $plain, 'noopener noreferrer' ), 'The assigned destination retains its window and relationship settings on unlinked text.' );
	$expect( false !== strpos( $plain, $source['headline']['text'] ) && false !== strpos( $plain, '<a href="/alternative/"><strong>Trip</strong></a>' ), 'An abbreviation or escaped example does not suppress an outer destination.' );

	$editor = Catalog::widget( 'editor' );
	$item   = array( 'title' => '<h4 class="custom">First <em>walk</em></h4>' );
	$args   = array(
		'before_title' => '<h2 class="theme-label"><span>',
		'after_title'  => '</span></h2>',
	);
	foreach ( array( false, true ) as $portable ) {
		$html = $editor->html( $item, $args, $portable );
		$expect( false !== strpos( $html, $args['before_title'] . 'First <em>walk</em>' . $args['after_title'] ), 'A theme heading keeps its wrappers and a single level.' );
	}
	$expect(
		'<div>' . $item['title'] . '</div>' === Html::title(
			$item['title'],
			array(
				'before_title' => '<div>',
				'after_title'  => '</div>',
			)
		),
		'A theme container that accepts headings keeps the authored level.'
	);
	$expect( false !== strpos( Html::title( '&lt;h4&gt;Example&lt;/h4&gt;' ), '&lt;h4&gt;Example&lt;/h4&gt;' ), 'Escaped headings remain ordinary text.' );
} )( $expect );
