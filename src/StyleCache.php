<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Bridge legacy stylesheet events to the public APIs of installed caches. */
final class StyleCache {
	public static function post( string $file, bool $written = false ) {
		if ( $written && StyleFiles::rebuilt( $file ) ) {
			return;
		}
		$id = StyleFiles::id( wp_basename( $file ) );
		if ( ! $id || ! get_post_status( $id ) ) {
			return;
		}
		clean_post_cache( $id );
		self::notify( $id );
	}

	public static function all(): bool {
		return self::notify( 0 );
	}

	public static function modeChanged() {
		wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
		// A mode change can invalidate every page without removing any files.
		do_action( 'siteorigin_widgets_stylesheet_cleared', array() );
	}

	private static function notify( int $id ): bool {
		$complete  = false;
		$arguments = $id ? array( $id ) : array();
		if ( defined( 'LSCWP_V' ) || function_exists( 'run_litespeed_cache' ) ) {
			do_action( $id ? 'litespeed_purge_post' : 'litespeed_purge_all', ...$arguments );
		}
		if ( class_exists( 'Hummingbird\WP_Hummingbird' ) ) {
			do_action( 'wphb_clear_page_cache', ...$arguments );
		}
		$handlers = array(
			$id ? 'w3tc_flush_post' : 'w3tc_flush_all',
			array( 'Swift_Performance_Cache', $id ? 'clear_post_cache' : 'clear_all_cache' ),
		);
		if ( class_exists( 'WP_Optimize' ) && is_callable( array( 'WPO_Page_Cache', 'instance' ) ) ) {
			$cache = \WPO_Page_Cache::instance();
			if ( is_object( $cache ) ) {
				$handlers[] = array( $cache, $id ? 'delete_single_post_cache' : 'purge' );
			}
		}
		if ( $id ) {
			$handlers[] = 'rocket_clean_post';
			if ( function_exists( 'breeze_varnish_purge_cache' ) ) {
				$url = get_permalink( $id );
				if ( $url ) {
					breeze_varnish_purge_cache( $url );
				}
			}
		} else {
			if ( is_callable( array( 'Breeze_PurgeCache', 'breeze_cache_flush' ) ) ) {
				// Breeze 2.6 keeps cached HTML unless the third flag is supplied.
				\Breeze_PurgeCache::breeze_cache_flush( true, true, true );
			}
			$handlers[] = 'rocket_clean_domain';
			if ( function_exists( 'rocket_clean_minify' ) ) {
				rocket_clean_minify( 'css' );
			}
		}
		foreach ( $handlers as $handler ) {
			if ( is_callable( $handler ) ) {
				$result = $handler( ...$arguments );
				if ( 'rocket_clean_domain' === $handler ) {
					// A true result covers every cached URL, even if an
					// individual file was already gone.
					$complete = true === $result;
				}
			}
		}
		return $complete;
	}
}
