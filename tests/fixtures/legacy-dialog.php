<?php
/** Restore the exact previous Related Posts settings after an opt-in editor test. */
defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use an administrator on a disposable local site.' );
}
$token = $args[1] ?? '';
if ( ! preg_match( '/^[a-f0-9]{22}$/D', $token ) ) {
	WP_CLI::error( 'Use a unique local run identifier.' );
}
$key          = 'so_premium_addon_settings[plugin/related-posts]';
$snapshot_key = '_sowb_dialog_test_' . $token;
$operation    = $args[0] ?? '';
if ( $operation === 'start' ) {
	if ( ! add_option( $snapshot_key, array( 'value' => get_option( $key, null ) ), '', false ) ) {
		WP_CLI::error( 'This test identifier has already been used.' );
	}
	return;
}
$snapshot = get_option( $snapshot_key );
if ( ! is_array( $snapshot ) || ! array_key_exists( 'value', $snapshot ) ) {
	WP_CLI::error( 'No record of the original settings.' );
}
if ( $operation === 'verify' ) {
	$settings = get_option( $key );
	if ( ( $settings['widget']['title'] ?? '' ) !== 'Walks ' . $token . ' & routes' || ( $settings['widget']['template'] ?? '' ) !== 'masonry' ) {
		WP_CLI::error( 'The saved title or template does not match the chosen values.' );
	}
	return;
}
if ( $operation === 'restore' ) {
	if ( $snapshot['value'] === null ) {
		delete_option( $key );
	} else {
		update_option( $key, $snapshot['value'] );
	}
	if ( get_option( $key, null ) !== $snapshot['value'] ) {
		WP_CLI::error( 'The original settings could not be restored.' );
	}
	delete_option( $snapshot_key );
}
