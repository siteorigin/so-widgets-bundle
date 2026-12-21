<?php
/** Paired Classic and Modern checks use identical, unsaved widget settings. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return ( static function ( int $media ) {
	$page   = '';
	$add    = static function ( string $slug, string $name, array $values ) use ( &$page ) {
		$class = get_class( Catalog::widget( $slug ) );
		$attrs = array(
			'widgetClass' => $class,
			'widgetData'  => $values,
			'anchor'      => 'appearance-' . $name,
		);
		$page .= get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' ) . "\n\n";
	};
	$button = array(
		'text' => 'Walk the trail',
		'url'  => '/walk/',
	);
	$add( 'button', 'sparse', $button );
	$designs = array(
		'flat'  => array(
			'theme'          => 'flat',
			'hover'          => true,
			'align'          => 'center',
			'font_size'      => '1em',
			'font_size_unit' => 'px',
			'padding'        => '1em',
		),
		'light' => array(
			'theme'        => 'atom',
			'align'        => 'right',
			'mobile_align' => 'center',
			'button_color' => '#184962',
			'text_color'   => '#f0f3e6',
			'padding'      => '12px',
			'font_size'    => '19px',
			'rounding'     => '6px 4px 2px 0px',
			'hover'        => true,
		),
		'wire'  => array(
			'theme'                  => 'wire',
			'align'                  => 'justify',
			'mobile_align'           => 'right',
			'button_color'           => '#184962',
			'hover_background_color' => '#e9eef3',
			'hover_text_color'       => '#345677',
			'hover'                  => true,
		),
	);
	foreach ( $designs as $key => $design ) {
		$add( 'button', $key, $button + array( 'design' => $design ) );
	}
	$add(
		'button',
		'camera',
		array(
			'url'         => '/photographs/',
			'design'      => array(
				'theme'     => 'flat',
				'icon_size' => '2em',
				'font_size' => '18px',
				'padding'   => '1em',
			),
			'button_icon' => array(
				'icon_selected'  => 'fontawesome-sow-fas-camera',
				'icon_placement' => 'left',
			),
		)
	);

	return $page;
} )( $media );
