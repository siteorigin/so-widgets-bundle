<?php
/** A disposable user without upload rights on the same isolated site as the seeded media. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! isset( $prefix, $session, $action ) || ! current_user_can( 'manage_options' ) ) {
	return;
}
if ( is_multisite() ) {
	if ( 'contributor' === $action ) {
		WP_CLI::error( 'This test requires a disposable single-site installation.' ); }
	return;
}
$login = $prefix . 'author';
if ( 'cleanup' === $action ) {
	$person = get_user_by( 'login', $login );
	if ( $person && get_user_meta( $person->ID, '_sowb_browser_test', true ) === $session ) {
		$id = (int) get_user_meta( $person->ID, '_sowb_fixture_draft', true );
		if ( $id && get_post_meta( $id, '_sowb_browser_test', true ) === $session && (int) get_post_field( 'post_author', $id ) === (int) $person->ID ) {
			wp_delete_post( $id, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $person->ID, get_current_user_id() );
	}
	return;
}
$media = get_page_by_path( $prefix . 'media', OBJECT, 'attachment' );
if ( 'contributor' !== $action || ! $media || get_post_meta( $media->ID, '_sowb_browser_test', true ) !== $session || username_exists( $login ) ) {
	WP_CLI::error( 'Seed a unique local media fixture first.' );
}
$password = wp_generate_password( 32, false );
$user_id  = wp_insert_user(
	array(
		'user_login' => $login,
		'user_pass'  => $password,
		'role'       => 'contributor',
		'meta_input' => array( '_sowb_browser_test' => $session ),
	)
);
if ( is_wp_error( $user_id ) || user_can( $user_id, 'upload_files' ) || ! user_can( $user_id, 'edit_posts' ) ) {
	WP_CLI::error( 'This check requires the standard WordPress Contributor role.' );
}
$source = '';
foreach ( array(
	'image'      => array(
		'image' => $media->ID,
		'alt'   => 'Original trail marker',
	),
	'editor'     => array( 'text' => 'Continue past the marker.' ),
	'image-grid' => array( 'images' => array( array( 'image' => $media->ID ) ) ),
) as $slug => $values ) {
	$class   = get_class( Catalog::widget( $slug ) );
	$source .= get_comment_delimited_block_content(
		Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => $values,
		),
		''
	) . "\n";
}
$draft = wp_insert_post(
	wp_slash(
		array(
			'post_type'    => 'post',
			'post_title'   => 'Contributor walk',
			'post_status'  => 'draft',
			'post_author'  => $user_id,
			'post_content' => $source,
			'meta_input'   => array( '_sowb_browser_test' => $session ),
		)
	),
	true
);
if ( is_wp_error( $draft ) ) {
	WP_CLI::error( 'Could not create the Contributor draft.' );
}
update_user_meta( $user_id, '_sowb_fixture_draft', $draft );
// The 6.6 editor also receives these forbidden reads on a plain paragraph
// with all plugins disabled. Keep the exception tied to this role and site.
$denied = array();
if ( preg_match( '/^6\.6(?:\.|$)/', get_bloginfo( 'version' ) ) ) {
	$denied[] = '/wp/v2/settings';
	$denied[] = '/wp/v2/global-styles/themes/' . get_stylesheet();
	$styles   = WP_Theme_JSON_Resolver::get_user_data_from_wp_global_styles( wp_get_theme(), false );
	if ( ! empty( $styles['ID'] ) ) {
		$denied[] = '/wp/v2/global-styles/' . $styles['ID'];
	}
}
echo wp_json_encode(
	array(
		'id'           => $draft,
		'user'         => $login,
		'password'     => $password,
		'denied_reads' => $denied,
	)
);
