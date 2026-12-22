<?php
/**
 * Exercise downgrade preparation in an isolated, local WordPress installation.
 * The test temporarily adds a block widget to an otherwise unrelated option.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Rollback;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Run as a site administrator on a local disposable install.' );
}
$existing = get_option( 'widget_block', null );
if ( get_option( Rollback::AREA ) || ( null !== $existing && ( ! is_array( $existing ) || strpos( wp_json_encode( $existing, JSON_UNESCAPED_SLASHES ), 'wp:sowb/' ) !== false ) ) ) {
	WP_CLI::error( 'Use a fresh site without existing SiteOrigin block widgets or widget-area snapshots.' );
}

$count  = 0;
$check  = static function ( $value, $label ) use ( &$count ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}
	++$count;
};
$error  = static function ( $value, $code ) use ( $check ) {
	$check( is_wp_error( $value ) && $value->get_error_code() === $code, $code );
};
$author = get_current_user_id();
$class  = Catalog::all()['button'][0];
$attrs  = array(
	'widgetClass' => $class,
	'widgetData'  => array(
		'text' => 'Côte d’Or & "East" / 海',
		'url'  => '/trail/?x=1&y=2',
	),
	'anchor'      => 'coast',
	'className'   => 'west coast',
);
$name   = Catalog::block( $class );
$button = get_comment_delimited_block_content( $name, $attrs, '' );
$legacy = get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' );
$native = "<!-- wp:paragraph -->\n<p>Leave this paragraph untouched.</p>\n<!-- /wp:paragraph -->";
$prefix = "<!-- wp:group -->\n<div class=\"wp-block-group\">\n" . $native . "\n\n";
$suffix = "\n</div>\n<!-- /wp:group -->\n<!-- wp:example/third-party {\"data\":\"C:\\\\trail\"} /-->\n";
$source = $prefix . $button . "\n\n" . $legacy . $suffix;
$read   = static function ( $id ) {
	return get_post_field( 'post_content', $id, 'raw' );
};
$id     = 0;
$areas  = false;
try {
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Rollback data contracts',
				'post_content' => $source,
			)
		)
	);
	$check( $id > 0, 'Create a test document' );
	$original = $read( $id );
	$check( substr_count( $original, 'sowFallbackHash' ) === 2, 'Portable bodies carry individual version markers' );
	$check( is_protected_meta( Rollback::META, 'post' ) && ! current_user_can( 'edit_post_meta', $id, Rollback::META ), 'No generic custom-field editing for snapshots' );
	$check( in_array( $id, array_map( 'intval', Rollback::candidates( $id - 1, 1 ) ), true ), 'Scan picks up a matching page' );
	$check( Rollback::prepare( $source ) === $source, 'No changes to self-closing v1 blocks' );
	$unmarked = preg_replace( '/,"sowFallbackHash":"[a-f0-9]{64}"/', '', $original );
	$check( $unmarked !== $original && Rollback::inspect( $unmarked, $id, $author )['changed'] === 2, 'Verified unmarked development bodies can be prepared' );
	$prepared = Rollback::prepare( $original );
	$check( strpos( $prepared, $prefix ) === 0 && substr( $prepared, -strlen( $suffix ) ) === $suffix, 'Preserve parent markup, escaping and unrelated siblings exactly' );
	$check( strpos( $prepared, '<!-- /wp:sowb/' ) === false && substr_count( $prepared, '"anchor":"coast"' ) === 2, 'Keep the original attributes and alias' );
	$check( Rollback::prepare( $prepared ) === $prepared, 'Preparing twice is harmless' );
	$edited = str_replace( '<!-- /wp:sowb/', 'Hand edited<!-- /wp:sowb/', $original );
	$check( Rollback::inspect( $edited )['skipped'] === 2 && Rollback::prepare( $edited ) === $edited, 'Preserve a custom body' );
	$unrelated = str_replace( 'sowb/', 'third-party/', $original );
	$check( Rollback::prepare( $unrelated ) === $unrelated, 'Preserve a third-party block' );
	$mismatch = str_replace( $class, 'SiteOrigin_Widget_Image_Widget', $original );
	$check( Rollback::inspect( $mismatch )['skipped'] === 1, 'Named block with a different class is left alone' );
	$fragment = substr( $original, 0, strpos( $original, '<!-- /wp:sowb/' ) );
	$check( Rollback::prepare( $fragment ) === $fragment, 'Preserve an unfinished block' );
	$preview = Rollback::result( $id );
	$check( $preview['changed'] === 2 && ! $preview['applied'] && ! get_post_meta( $id, Rollback::META, true ) && $read( $id ) === $original, 'Preview writes nothing' );
	wp_set_current_user( 0 );
	$error( Rollback::result( $id, false, true ), 'sowb_rollback_permission' );
	$error( Rollback::result( 'widgets', false, true ), 'sowb_rollback_permission' );
	wp_set_current_user( $author );
	$check( $id === Rollback::targetId( (string) $id ) && PHP_INT_MAX === Rollback::targetId( (string) PHP_INT_MAX ), 'Accept canonical decimal document IDs up to the platform limit.' );
	foreach ( array( array( $id ), true, (float) $id, -$id, 0, '0' . $id, $id . 'x', (string) PHP_INT_MAX . '0' ) as $invalid ) {
		$error( Rollback::result( $invalid, false, true ), 'sowb_rollback_permission' );
	}
	$error( Rollback::result( $id, false, true, hash( 'sha256', 'stale' ) ), 'sowb_rollback_stale' );
	$error( Rollback::result( $id, true, true ), 'sowb_rollback_missing' );
	$check( $read( $id ) === $original, 'Rejected requests leave the source intact' );
	$done = Rollback::result( $id, false, true, $preview['check'] );
	$check( ! is_wp_error( $done ) && $done['applied'] && $read( $id ) === $prepared, 'Approved preparation writes only what was previewed' );
	$check( get_post_meta( $id, Rollback::META, true )['original'] === $original, 'The private backup holds every byte' );
	$check( in_array( $id, array_map( 'intval', Rollback::candidates( $id - 1, 1, true ) ), true ), 'Restore lists only a recorded snapshot' );
	$check( Rollback::result( $id, true )['changed'] === 2 && $read( $id ) === $prepared, 'Restore preview is also read only' );
	$check( ! Rollback::result( $id, false, true )['applied'], 'Repeat requests do not overwrite the snapshot' );
	if ( wp_revisions_enabled( get_post( $id ) ) ) {
		$versions = wp_get_post_revisions( $id );
		$check( in_array( $prepared, wp_list_pluck( $versions, 'post_content' ), true ), 'Revisions record the prepared document as stored' );
		$error( Rollback::result( reset( $versions )->ID, false, true ), 'sowb_rollback_permission' );
	}
	$check( Rollback::result( $id, true, true )['applied'] && $read( $id ) === $original, 'Restore exactly and refresh post cache' );
	$check( ! get_post_meta( $id, Rollback::META, true ), 'A completed restore consumes its snapshot' );
	$check( Rollback::result( $id, false, true )['applied'], 'A new downgrade can be prepared after a restore' );
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $id,
				'post_content' => $prepared . $native,
			)
		)
	);
	$newer = $read( $id );
	$error( Rollback::result( $id, true, true ), 'sowb_rollback_edited' );
	$error( Rollback::result( $id, false, true ), 'sowb_rollback_exists' );
	$check( $read( $id ) === $newer && get_post_meta( $id, Rollback::META, true )['original'] === $original, 'Neither a newer edit nor the prior backup is lost' );

	$areas                 = true;
	$items                 = (array) $existing;
	$items[]               = array( 'content' => $legacy );
	$items[]               = array( 'content' => $native );
	$items['_multiwidget'] = 1;
	update_option( 'widget_block', $items );
	$area_content = get_option( 'widget_block' );
	$area_plan    = Rollback::result( 'widgets' );
	$check( $area_plan['changed'] === 1 && ! get_option( Rollback::AREA ), 'Widget area preview is read only' );
	$check( Rollback::result( 'widgets', false, true, $area_plan['check'] )['applied'], 'One matching block widget prepared' );
	$area_prepared = get_option( 'widget_block' );
	$check( $area_prepared !== $area_content && $area_prepared['_multiwidget'] === 1 && in_array( array( 'content' => $native ), $area_prepared, true ), 'Unrelated block area data survives' );
	$check( ! isset( wp_load_alloptions()[ Rollback::AREA ] ), 'Rollback snapshot is not autoloaded' );
	$check( Rollback::result( 'widgets', true, true )['applied'] && get_option( 'widget_block' ) === $area_content, 'Restore exact block area values' );
	$check( ! get_option( Rollback::AREA ), 'Widget-area snapshot is consumed after restoration' );
} finally {
	wp_set_current_user( $author );
	if ( $areas ) {
		delete_option( Rollback::AREA );
		if ( null === $existing ) {
			delete_option( 'widget_block' );
		} else {
			update_option( 'widget_block', $existing );
		}
	}
	if ( $id ) {
		wp_delete_post( $id, true );
	}
}
WP_CLI::success( $count . ' downgrade and restore checks passed.' );
