<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Resolve a PHP extension's resource against real plugin and theme locations. */
final class ExtensionFiles {
	/**
	 * Only called for choices made by PHP code. Stored widget properties
	 * supply validated identifiers, never an arbitrary filename or directory.
	 */
	public static function resolve( $file, array $extensions, array $extra = array() ): string {
		if ( ! is_string( $file ) || $file === '' || strpos( $file, "\0" ) !== false || wp_is_stream( $file ) ) {
			return '';
		}
		$path = realpath( $file );
		if ( ! $path || ! in_array( pathinfo( $path, PATHINFO_EXTENSION ), $extensions, true ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$roots = array_merge(
			$extra,
			array( SOW_BUNDLE_DIR, WP_PLUGIN_DIR, WPMU_PLUGIN_DIR, get_template_directory(), get_stylesheet_directory() ),
			// WordPress records the physical path of each linked plugin here.
			array_values( $GLOBALS['wp_plugin_paths'] ?? array() )
		);
		foreach ( $roots as $root ) {
			if ( ! is_string( $root ) || ! $root || wp_is_stream( $root ) || strpos( $root, "\0" ) !== false ) {
				continue;
			}
			$folder = realpath( $root );
			if ( $folder && strpos( $path, $folder . DIRECTORY_SEPARATOR ) === 0 ) {
				return $path;
			}
		}
		return '';
	}
}
