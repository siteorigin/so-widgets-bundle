<?php
namespace SiteOrigin\Widgets;

use SiteOrigin_Widgets_Bundle_Compatibility as Compatibility;

defined( 'ABSPATH' ) || exit;

/** Compatibility for extensions that still create CSS files in the 1.x directory. */
final class StyleFiles {
	private static function directory(): string {
		$uploads = wp_get_upload_dir();
		$base    = $uploads['basedir'] ?? '';
		if ( ! empty( $uploads['error'] ) || ! is_string( $base ) || '' === $base || wp_is_stream( $base ) || ! path_is_absolute( $base ) ) {
			return '';
		}
		$dir = trailingslashit( $base ) . 'siteorigin-widgets';
		return ! is_link( $dir ) && is_dir( $dir ) ? $dir : '';
	}

	/** Only an explicit file purge can retire uploaded styles from an earlier release. */
	public static function clear() {
		$owner   = new DocumentScope();
		$deleted = array();
		try {
			$dir = self::directory();
			if ( ! $owner->current() || ! $dir || ! is_readable( $dir ) ) {
				return;
			}
			try {
				$files = new \DirectoryIterator( $dir );
			} catch ( \UnexpectedValueException $e ) {
				// A second cleanup may already have removed the directory.
				return;
			}
			foreach ( $files as $file ) {
				$name = $file->getFilename();
				if ( '.' === $name[0] || '.css' !== substr( $name, -4 ) || $file->isLink() || ! $file->isFile() ) {
					continue;
				}
				$path = $file->getPathname();
				wp_delete_file_from_directory( $path, $dir );
				if ( ! $owner->current() ) {
					return;
				}
				clearstatcache( true, $path );
				if ( ! file_exists( $path ) && ! is_link( $path ) ) {
					$deleted[] = $name;
				}
			}
			if ( $deleted ) {
				do_action( 'siteorigin_widgets_stylesheet_cleared', $deleted );
			}
		} finally {
			$owner->restore();
		}
	}

	/** A targeted purge may also accept a stylesheet handle without .css. */
	public static function id( string $name ): int {
		return preg_match( '/-([0-9]+)(?:\.css)?\z/', $name, $match ) ? Values::id( $match[1] ) : 0;
	}

	/** Keep only local basenames. Never interpret an option value as a path. */
	private static function name( $file ): string {
		if ( ! is_string( $file ) || '.css' !== substr( $file, -4 ) ) {
			return '';
		}
		$name = wp_basename( $file );
		if ( strlen( $name ) > 255 || preg_match( '/[[:cntrl:]\\\\\/:]/', $name ) ) {
			return '';
		}
		return $name;
	}

	private static function rocketOnly(): bool {
		return function_exists( 'rocket_clean_domain' ) && function_exists( 'rocket_clean_post' ) && function_exists( 'rocket_clean_minify' )
			&& ! defined( 'LSCWP_V' ) && ! function_exists( 'run_litespeed_cache' )
			&& ! function_exists( 'w3tc_flush_post' ) && ! function_exists( 'w3tc_flush_all' )
			&& ! function_exists( 'breeze_varnish_purge_cache' ) && ! class_exists( 'Breeze_PurgeCache' )
			&& ! class_exists( 'WP_Optimize' ) && ! class_exists( 'Hummingbird\WP_Hummingbird' ) && ! class_exists( 'Swift_Performance_Cache' );
	}

	/** A rebuild is read-only. Unknown write results still go through ordinary invalidation. */
	public static function rebuilt( string $file ): bool {
		$name = self::name( $file );
		return '' !== $name && self::rocketOnly() && in_array( $name, (array) get_option( Compatibility::CLEARED_STYLESHEETS_OPTION, array() ), true );
	}

	/** Publish a receipt only for a complete, single-provider domain purge. */
	public static function remember( $files, bool $complete, DocumentScope $owner ) {
		if ( ! $owner->current() ) {
			return;
		}
		$key      = Compatibility::CLEARED_STYLESHEETS_OPTION;
		$previous = get_option( $key, array() );
		if ( ! $complete || ! self::rocketOnly() ) {
			if ( $previous && $owner->current() ) {
				delete_option( $key );
			}
			return;
		}

		$limit = Compatibility::CLEARED_STYLESHEETS_LIMIT;
		$names = array();
		$ids   = array();
		foreach ( is_array( $files ) ? $files : array() as $file ) {
			$name = self::name( $file );
			$id   = self::id( $name );
			if ( $id ) {
				$names[ $name ] = $id;
				$ids[ $id ]     = true;
				if ( count( $names ) === $limit ) {
					break;
				}
			}
		}
		$known = self::posts( array_keys( $ids ), $owner );
		$keep  = array();
		foreach ( $names as $name => $id ) {
			if ( isset( $known[ $id ] ) ) {
				$keep[ $name ] = true;
			}
		}

		// Keep the newest names first. Once an older file is back on disk
		// a future recreation should again follow the ordinary purge path.
		if ( is_array( $previous ) && $previous && count( $keep ) < $limit ) {
			$dir = self::directory();
			foreach ( array_slice( $previous, 0, $limit ) as $file ) {
				$name = self::name( $file );
				if ( ! self::id( $name ) || isset( $names[ $name ] ) || ( $dir && file_exists( $dir . '/' . $name ) ) ) {
					continue;
				}
				$keep[ $name ] = true;
				if ( count( $keep ) === $limit ) {
					break;
				}
			}
		}
		if ( ! $owner->current() ) {
			return;
		}
		if ( $keep ) {
			update_option( $key, array_keys( $keep ), false );
		} elseif ( $previous ) {
			delete_option( $key );
		}
	}

	/** Query IDs alone. Missing posts must never cause a second query per file. */
	private static function posts( array $ids, DocumentScope $owner ): array {
		global $wpdb;
		$known = array();
		foreach ( array_chunk( $ids, 1000 ) as $batch ) {
			if ( ! $owner->current() ) {
				break;
			}
			$found = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_fill( 0, count( $batch ), '%d' ) ) . ')',
					$batch
				)
			);
			foreach ( $found as $id ) {
				$known[ (int) $id ] = true;
			}
		}
		return $known;
	}
}
