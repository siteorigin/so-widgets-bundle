<?php
/**
 * Run separately with each of "alone", "before" and "after" to check global
 * class isolation as another WordPress plugin loads Parsedown.
 */
defined( 'WP_CLI' ) && WP_CLI || exit;
$mode  = $args[0] ?? 'alone';
$other = dirname( __DIR__ ) . '/vendor/erusev/parsedown/Parsedown.php';
if ( $mode === 'before' ) {
	require_once $other;
}
$widget = \SiteOrigin\Widgets\Catalog::widget( 'editor' );
$source = "## The estuary\n\nGo **slowly** on the *path*. [Read on](/routes/).\n\n- Blue\n- Green";
$html   = $widget->parse_markdown( $source );
if ( $mode === 'after' ) {
	require_once $other;
}
if ( ! class_exists( 'SiteOrigin\Widgets\Vendor\Parsedown', false ) ||
	class_exists( 'Parsedown', false ) !== ( $mode !== 'alone' ) ) {
	throw new RuntimeException( 'Markdown class isolation failed.' );
}
if ( $mode !== 'alone' && ( new Parsedown() )->text( 'Separate **instance**' ) !== '<p>Separate <strong>instance</strong></p>' ) {
	throw new RuntimeException( 'Another installed parser should remain usable.' );
}
$rendered = $widget->html(
	array(
		'text'  => $html,
		'autop' => true,
	)
);
foreach ( array( '<h2>The estuary</h2>', '<strong>slowly</strong>', '<em>path</em>', '<a href="/routes/">Read on</a>', '<li>Green</li>' ) as $part ) {
	if ( strpos( $rendered, $part ) === false ) {
		throw new RuntimeException( 'Missing formatted content in the WordPress widget.' );
	}
}
$raw = $widget->parse_markdown( 'Literal <b>example</b> here' );
if ( strpos( $raw, '&lt;b&gt;example&lt;/b&gt;' ) === false ) {
	throw new RuntimeException( 'Raw HTML in Markdown should remain text.' );
}
WP_CLI::success( 'Markdown rendered in the WordPress Editor widget, parser mode ' . $mode . '.' );
