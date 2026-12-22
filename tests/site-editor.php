<?php
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'edit_theme_options' ) || ! wp_is_block_theme() ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! preg_match( '/\A[a-f0-9]{16}\z/', $args[1] ?? '' ) ) {
	WP_CLI::error( 'Run only as an administrator on a disposable local block theme site.' );
}
$slug  = 'sowb-site-' . $args[1];
$type  = 'wp_template_part';
$entry = get_posts(
	array(
		'post_type'      => $type,
		'name'           => $slug,
		'post_status'    => 'any',
		'posts_per_page' => 1,
	)
)[0] ?? null;
if ( $entry ) {
	if ( $entry->post_name !== $slug || $entry->post_type !== $type || $entry->post_title !== 'Widgets fixture ' . $args[1] || (int) $entry->post_author !== get_current_user_id() ) {
		WP_CLI::error( 'Unexpected template part.' );
	}
	if ( 'cleanup' === $args[0] ) {
		wp_delete_post( $entry->ID, true ) || WP_CLI::error( 'Template part cleanup failed.' );
		return;
	}
	if ( 'read' === $args[0] ) {
		echo wp_json_encode( $entry->post_content );
		return;
	}
	WP_CLI::error( 'A fixture already exists.' );
}
if ( 'cleanup' === $args[0] ) {
	return;
}
if ( 'seed' !== $args[0] ) {
	WP_CLI::error( 'Unknown fixture.' );
}
$examples = require __DIR__ . '/examples.php';
$classes  = array();
$blocks   = array( "<!-- wp:paragraph -->\n<p>Opening " . $args[1] . "</p>\n<!-- /wp:paragraph -->" );
foreach ( array( 'button', 'editor', 'icon', 'features', 'image', 'image-grid', 'headline', 'hero', 'blog' ) as $name ) {
	$classes[ $name ]                          = get_class( Catalog::widget( $name ) );
	$block                                     = 'button' === $name ? Blocks::LEGACY : Catalog::block( $classes[ $name ] );
	$attributes                                = array(
		'widgetClass' => $classes[ $name ],
		'widgetData'  => $examples[ 'sow-' . $name ],
	);
	$attributes['widgetData']['vendorPayload'] = (object) array(
		'0' => 'Numeric key',
		'1' => (object) array(),
	);
	$blocks[]                                  = '<!-- wp:' . $block . ' ' . serialize_block_attributes( $attributes ) . ' /-->';
}
$blocks[] = "<!-- wp:paragraph -->\n<p>Closing " . $args[1] . "</p>\n<!-- /wp:paragraph -->";
$request  = new WP_REST_Request( 'POST', '/wp/v2/template-parts' );
$request->set_body_params(
	array(
		'slug'    => $slug,
		'area'    => 'uncategorized',
		'status'  => 'publish',
		'title'   => 'Widgets fixture ' . $args[1],
		'content' => implode( "\n\n", $blocks ),
	)
);
// Persist fields from a temporarily active extension. It will be absent
// throughout the browser session and must not be required during resaves.
$extend = static function ( $instance ) {
	$instance['vendorPayload'] = array( 'Numeric key', array() );
	return $instance;
};
add_filter( 'siteorigin_widgets_sanitize_instance', $extend );
try {
	$response = rest_do_request( $request );
} finally {
	remove_filter( 'siteorigin_widgets_sanitize_instance', $extend );
}
$part = $response->get_data();
if ( 201 !== $response->get_status() || ! isset( $part['wp_id'], $part['id'] ) || get_post_type( $part['wp_id'] ) !== $type ) {
	WP_CLI::error( 'Failed to create a disposable template part.' );
}
echo wp_json_encode(
	array(
		'id'      => $part['id'],
		'link'    => get_edit_post_link( $part['wp_id'], 'raw' ),
		'classes' => $classes,
	)
);
