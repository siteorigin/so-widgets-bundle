<?php
/** One disposable theme setting for Corp's footer or Unwind's masthead. */
defined( 'WP_CLI' ) && WP_CLI || exit;

list( $mode, $session ) = $args;
if ( ! preg_match( '/^[a-f0-9]{16}$/D', $session ) || ! current_user_can( 'edit_theme_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use a disposable loopback WordPress installation.' );
}

$keys = array(
	'siteorigin-corp'   => 'theme_settings_footer_social_widget',
	'siteorigin-unwind' => 'theme_settings_masthead_social_widget',
);
$name = $keys[ get_template() ] ?? '';
if ( ! $name || ! class_exists( 'SiteOrigin_Widget_SocialMediaButtons_Widget' ) ) {
	WP_CLI::error( 'Activate Corp or Unwind and the Social Media Buttons widget.' );
}

$title  = 'Walks ' . $session;
$value  = get_theme_mod( $name, null );
$marker = 'https://example.org/' . $session . '/';
if ( 'seed' === $mode ) {
	if ( array_key_exists( $name, (array) get_theme_mods() ) ) {
		WP_CLI::error( 'The test requires an unused Social Media Buttons theme setting.' );
	}
	$value = array(
		'title'      => $title,
		'networks'   => array(
			array(
				'name'       => 'facebook',
				'url'        => $marker . 'headland',
				'icon_color' => '#ff9966',
				'badge'      => 'trail',
			),
			array(
				'name'      => 'instagram',
				'icon_name' => 'fontawesome-sow-fab-instagram',
				'url'       => $marker . 'dunes',
			),
		),
		'design'     => array( 'align' => 'right' ),
		'legacy_tag' => array(
			0 => 'lead',
			7 => 'last',
		),
	);
	set_theme_mod( $name, $value );
}
if ( 'cleanup' === $mode ) {
	if ( false !== strpos( (string) wp_json_encode( $value ), $session ) ) {
		remove_theme_mod( $name );
	}
	foreach ( array_slice( $args, 2 ) as $uuid ) {
		if ( ! wp_is_uuid( $uuid ) ) {
			continue;
		}
		$changeset = get_page_by_path( $uuid, OBJECT, 'customize_changeset' );
		if ( $changeset && 'customize_changeset' === $changeset->post_type && get_current_user_id() === (int) $changeset->post_author && false !== strpos( $changeset->post_content, $session ) ) {
			wp_delete_post( $changeset->ID, true );
		}
	}
	return;
}

if ( $title !== ( $value['title'] ?? null ) ) {
	WP_CLI::error( 'The saved widget lost its title or is no longer in the expected format.' );
}
echo wp_json_encode(
	array(
		'key'   => $name,
		'value' => $value,
	)
);
