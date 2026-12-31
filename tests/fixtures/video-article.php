<?php
/** One disposable Unwind article for Gutenberg and a separate plugin-free read. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
$action = $args[0] ?? '';
$token  = $args[1] ?? '';
if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_posts' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! preg_match( '/^[a-f0-9]{16}$/D', $token ) || 'siteorigin-unwind' !== get_template() ) {
	WP_CLI::error( 'Use a local Unwind test site and an administrator.' );
}

$title = 'sowb-video-' . $token;
$old   = get_page_by_path( $title, OBJECT, 'post' );
if ( $old && ( get_post_meta( $old->ID, '_sowb_browser_test', true ) !== $token || (int) $old->post_author !== get_current_user_id() ) ) {
	WP_CLI::error( 'Unexpected test article.' );
}
add_filter(
	'pre_http_request',
	static function () {
		return new WP_Error( 'local_video_fixture' );
	}
);
add_filter( 'pre_wp_mail', '__return_false' );

if ( 'cleanup' === $action ) {
	if ( $old ) {
		$added = get_post_meta( $old->ID, '_sowb_video_term', true );
		wp_delete_post( $old->ID, true );
		$term = get_term_by( 'slug', 'post-format-video', 'post_format' );
		if ( $added && $term && ! $term->count ) {
			wp_delete_term( $term->term_id, 'post_format' );
		}
	}
	return;
}
if ( 'read' === $action ) {
	if ( defined( 'SOW_BUNDLE_DIR' ) || ! $old || ! function_exists( 'siteorigin_unwind_render_video_format_content' ) ) {
		WP_CLI::error( 'Read the local article without the widget provider.' );
	}
	wp_set_current_user( 0 );
	$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $old->ID ) );
	$GLOBALS['wp_query']->the_post();
	if ( get_the_ID() !== (int) $old->ID || 'video' !== get_post_format() ) {
		WP_CLI::error( 'Missing Video article.' );
	}
	ob_start();
	siteorigin_unwind_render_video_format_content();
	$body = ob_get_clean();
	echo wp_json_encode(
		array(
			'body' => $body,
			'raw'  => $old->post_content,
		)
	);
	return;
}
if ( 'seed' !== $action || $old || ! Catalog::widget( 'button' ) || ! Catalog::widget( 'image' ) || ! Catalog::widget( 'video' ) ) {
	WP_CLI::error( 'Enable Button, Image and Video Player on an isolated installation.' );
}
$link   = home_url( '/walk-' . $token . '/?path=hill&day=2' );
$photo  = home_url( '/sowb-test-wide.svg' );
$movie  = home_url( '/sowb-test-frame.webm' );
$source = '';
foreach ( array(
	'button' => array(
		'text' => 'Walking map',
		'url'  => $link,
	),
	'image'  => array(
		'image_fallback' => $photo,
		'alt'            => 'The headland',
		'url'            => $link,
	),
	'video'  => array(
		'host_type' => 'self',
		'video'     => array( 'self_sources' => array( array( 'self_video_fallback' => $movie ) ) ),
	),
) as $slug => $settings ) {
	$class   = get_class( Catalog::widget( $slug ) );
	$source .= get_comment_delimited_block_content(
		'button' === $slug ? Blocks::LEGACY : Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => $settings,
		),
		''
	);
}
$source .= get_comment_delimited_block_content( 'core/paragraph', array(), '<p>First day</p>' );
$id      = wp_insert_post(
	array(
		'post_title'     => $title,
		'post_status'    => 'publish',
		'comment_status' => 'closed',
		'meta_input'     => array(
			'_sowb_browser_test' => $token,
			'_sowb_video_term'   => ! get_term_by( 'slug', 'post-format-video', 'post_format' ),
		),
	)
);
if ( ! $id || is_wp_error( set_post_format( $id, 'video' ) ) || $id !== wp_update_post(
	wp_slash(
		array(
			'ID'           => $id,
			'post_content' => $source,
		)
	)
) ) {
	WP_CLI::error( 'Could not prepare the test article.' );
}
echo wp_json_encode( compact( 'id', 'photo', 'movie', 'link' ) );
