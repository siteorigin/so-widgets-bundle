<?php
/** Serve the temporary installation only on its own loopback address. */
if ( PHP_SAPI !== 'cli-server' || ( $_SERVER['HTTP_HOST'] ?? '' ) !== '127.0.0.1:' . $_SERVER['SERVER_PORT'] ) {
	http_response_code( 403 );
	exit;
}
$root = realpath( $_SERVER['DOCUMENT_ROOT'] );
$path = rawurldecode( (string) parse_url( $_SERVER['REQUEST_URI'], PHP_URL_PATH ) );
if ( ! $root || strpos( $path, "\0" ) !== false || preg_match( '~(?:^|/)\.~', $path ) ) {
	http_response_code( 404 );
	exit;
}
$file = realpath( $root . $path );
if ( $file && strpos( $file, $root . DIRECTORY_SEPARATOR ) === 0 ) {
	if ( is_file( $file ) ) {
		if ( preg_match( '/\.(?:php\d*|phar|phtml)$/iD', $file ) && ! preg_match( '~^/(?:wp-admin/[^/]+|index|wp-login|wp-comments-post|wp-includes/js/tinymce/wp-tinymce)\.php$~D', $path ) ) {
			http_response_code( 404 );
			exit;
		}
		return false;
	}
	if ( $path === '/wp-admin/' || $path === '/wp-admin' ) {
		return false;
	}
}
require $root . '/index.php';
