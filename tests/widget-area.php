<?php
/** Disposable fixtures for the native WordPress widget editors on a classic theme. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'edit_theme_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a disposable loopback WordPress installation.' );
}
list( $mode, $session, $sidebar ) = $args;
if ( ! preg_match( '/^[0-9a-f]{16}$/D', $session ) || ! is_registered_sidebar( $sidebar ) || ! wp_use_widgets_block_editor() ) {
	WP_CLI::error( 'Choose a registered sidebar with the block-based widget editor enabled.' );
}
$key     = '_sowb_widget_area_test_' . $session;
$areas   = wp_get_sidebars_widgets();
$widgets = get_option( 'widget_block', array() );
$before  = get_option( $key );
if ( 'seed' === $mode ) {
	$index  = 1 + max( array_merge( array( 1 ), array_map( 'intval', array_keys( $widgets ) ) ) );
	$before = array(
		'index'   => $index,
		'areas'   => $areas,
		'widgets' => $widgets,
	);
	if ( ! add_option( $key, $before, '', false ) ) {
		WP_CLI::error( 'A previous widget test has the same identifier.' );
	}
	$class                   = get_class( Catalog::widget( 'editor' ) );
	$entry                   = get_comment_delimited_block_content(
		Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => array(
				'title'                => 'Bay trail ' . $session,
				'text'                 => '<p>Check the tide ' . $session . '</p>',
				'text_selected_editor' => 'html',
			),
		),
		''
	);
	$widgets[ $index ]       = array( 'content' => $entry );
	$widgets['_multiwidget'] = 1;
	$areas[ $sidebar ][]     = 'block-' . $index;
	remove_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18 );
	update_option( 'widget_block', $widgets );
	wp_set_sidebars_widgets( $areas );
	echo wp_json_encode(
		array(
			'index' => $index,
			'raw'   => $entry,
		)
	);
	return;
}
if ( ! $before ) {
	WP_CLI::error( 'No matching temporary widget.' );
}
if ( 'cleanup' === $mode ) {
	remove_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18 );
	update_option( 'widget_block', $before['widgets'] );
	wp_set_sidebars_widgets( $before['areas'] );
	delete_option( $key );
	return;
}
$found = array();
foreach ( $areas[ $sidebar ] as $reference ) {
	if ( ! preg_match( '/^block-([0-9]+)$/D', $reference, $matches ) ) {
		continue;
	}
	$raw = $widgets[ $matches[1] ]['content'] ?? '';
	if ( false === strpos( $raw, $session ) ) {
		continue;
	}
	$parsed = parse_blocks( $raw )[0];
	$area   = new WP_Widget_Block();
	ob_start();
	$area->widget(
		array(
			'widget_id'     => $reference,
			'before_widget' => '',
			'after_widget'  => '',
			'before_title'  => '<h2>',
			'after_title'   => '</h2>',
		),
		array( 'content' => $raw )
	);
	$shown   = ob_get_clean();
	$found[] = array(
		'raw'    => $raw,
		'attrs'  => $parsed['attrs'],
		'copy'   => $parsed['innerHTML'],
		'active' => $shown,
		'post'   => do_blocks( $raw ),
	);
}
echo wp_json_encode( $found );
