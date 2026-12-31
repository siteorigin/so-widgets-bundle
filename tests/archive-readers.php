<?php
/** Compare each WordPress ZIP reader with the files installed by the offline fixture. */
defined( 'WP_CLI' ) && WP_CLI || exit;

require_once ABSPATH . 'wp-admin/includes/class-pclzip.php';

$archive = $args[0] ?? '';
$pcl     = new PclZip( $archive );
$entries = $pcl->extract( PCLZIP_OPT_EXTRACT_AS_STRING, PCLZIP_OPT_TEMP_FILE_OFF );
if ( ! is_array( $entries ) || ! $entries ) {
	throw new RuntimeException( 'WordPress could not read this release with PclZip.' );
}
$native = null;
if ( class_exists( 'ZipArchive' ) ) {
	$native = new ZipArchive();
	if ( true !== $native->open( $archive, ZipArchive::CHECKCONS ) || $native->numFiles !== count( $entries ) ) {
		throw new RuntimeException( 'ZipArchive did not find the same catalog as PclZip.' );
	}
}

$root   = trailingslashit( realpath( SOW_BUNDLE_DIR ) );
$prefix = 'so-widgets-bundle/';
foreach ( $entries as $entry ) {
	$file = $entry['stored_filename'];
	$path = realpath( $root . substr( $file, strlen( $prefix ) ) );
	if ( 'ok' !== $entry['status'] || 0 !== strpos( $file, $prefix ) || ! $path || 0 !== strpos( $path, $root ) ) {
		throw new RuntimeException( 'Unexpected WordPress archive entry.' );
	}
	$installed = file_get_contents( $path );
	if ( $installed !== $entry['content'] || ( $native && $installed !== $native->getFromName( $file ) ) ) {
		throw new RuntimeException( 'WordPress archive read mismatch on ' . $file );
	}
}
if ( $native ) {
	$native->close();
}
WP_CLI::success( count( $entries ) . ' installed files match PclZip' . ( $native ? ' and ZipArchive' : '' ) . '.' );
