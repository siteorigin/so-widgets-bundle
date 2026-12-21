<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Optional storage for a widget whose subsequent requests need the original query or settings. */
final class InstanceStore {
	public static function extension( \SiteOrigin_Widget $widget, array $instance ): string {
		if ( empty( $widget->widget_options['instance_storage'] ) || Context::isPreview() || $widget->is_preview( $instance ) ||
			is_admin() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) ||
			! empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) ) {
			return '';
		}
		$stored = $widget->modify_stored_instance( $instance );
		if ( ! is_array( $stored ) ) {
			return '';
		}
		unset( $stored['panels_info'] );
		return self::write( $widget, $stored, WEEK_IN_SECONDS );
	}

	public static function write( \SiteOrigin_Widget $widget, array $stored, int $lifetime ): string {
		$payload = wp_json_encode( $stored );
		if ( ! $stored || ! $payload || strlen( $payload ) > 262144 ) {
			return '';
		}
		$key   = wp_hash( $payload );
		$cache = 'sow_inst[' . $widget->id_base . '][' . $key . ']';
		if ( get_transient( $cache ) === false && ! set_transient( $cache, $stored, $lifetime ) ) {
			return '';
		}
		return $key;
	}
}
