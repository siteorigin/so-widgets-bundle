<?php
/** Gutenberg validates the HTML after a browser has parsed it. No block elements can be inside a paragraph. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Slides;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $expect ) {
	$frame    = array(
		'content' => '<h2>Walks</h2><p id="route" class="trail" style="text-align: center;"> [buttons] </p>',
		'buttons' => array(
			array(
				'button' => array(
					'text' => 'Start the walk',
					'url'  => '/walk/',
				),
			),
		),
	);
	$hero     = Catalog::widget( 'hero' );
	$saved    = array( 'frames' => array( $frame ) );
	$class    = get_class( $hero );
	$block    = get_comment_delimited_block_content(
		Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => $saved,
		),
		''
	);
	$document = Blocks::rewrite( $block );
	$parsed   = parse_blocks( $document )[0];
	$expect( $frame['content'] === $parsed['attrs']['widgetData']['frames'][0]['content'], 'The original alignment and placeholder stay editable.' );
	$expect( $document === Blocks::rewrite( $document, $document ), 'A second save keeps the same block bytes.' );
	foreach ( array( $hero->html( $saved ), $hero->html( $saved, array(), true ), $parsed['innerHTML'] ) as $html ) {
		$tags = new WP_HTML_Tag_Processor( $html );
		$expect( $tags->next_tag( array( 'class_name' => 'sow-hero-buttons' ) ) && 'DIV' === $tags->get_tag(), 'The button line replaces the paragraph.' );
		$expect( $tags->has_class( 'trail' ) && 'route' === $tags->get_attribute( 'id' ) && false !== strpos( $tags->get_attribute( 'style' ), 'text-align: center' ), 'The line keeps the assigned class, identifier and alignment.' );
		$expect( ! preg_match( '~<p\b[^>]*>\s*<div\b~i', $html ) && 1 === substr_count( $html, 'href="/walk/"' ), 'The browser receives a valid button line with one correct destination.' );
	}
	$sentence = '<p><a href="/before/">From here</a> <strong>[buttons]</strong> <a href="/after/">Next</a></p>';
	$examples = '<p><a href="/directions/" title="[buttons]">Directions</a> <code>[buttons]</code></p>';
	foreach ( array( true, false ) as $portable ) {
		$render = static function ( $content ) use ( $frame, $portable ) {
			return Slides::hero( array( 'content' => $content ) + $frame, $portable );
		};
		$text   = $render( $sentence );
		$expect( false === strpos( $text, '<div' ) && preg_match( '~href="/before/".+sow-hero-buttons.+href="/walk/".+href="/after/"~s', $text ), 'Inline groups stay inside the sentence with their surrounding links intact.' );
		$expect( $examples === $render( $examples ), 'Attributes and literal examples cannot receive button markup.' );
		$expect( $render( '[buttons]' ) === $render( '<p>[buttons]</p>' ), 'Bare and automatically wrapped placeholders still agree.' );
		$expect( 2 === substr_count( $render( '<h3 class="lead">[buttons]</h3><p>[buttons]</p>' ), 'sow-hero-buttons' ), 'Each placeholder is expanded exactly once.' );
	}
} )( $expect );
