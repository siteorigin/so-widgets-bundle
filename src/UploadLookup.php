<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Resolve only current-site uploads while preparing a public copy. */
final class UploadLookup {
	/** Root-relative paths are local. Absolute URLs must have a matching site host and port. */
	private static function local( array $parts, array $base ): bool {
		if ( ! isset( $parts['host'] ) ) {
			return ! isset( $parts['scheme'] ) && '/' === substr( $parts['path'] ?? '', 0, 1 );
		}
		return in_array( strtolower( $parts['scheme'] ?? 'https' ), array( 'http', 'https' ), true ) &&
			0 === strcasecmp( $parts['host'], $base['host'] ?? '' ) &&
			( $parts['port'] ?? 0 ) === ( $base['port'] ?? 0 );
	}

	/**
	 * A size suffix only locates a possible parent. The attachment's own
	 * metadata must list that exact filename, in the same directory.
	 */
	private static function candidates( string $file ): array {
		if ( ! preg_match( '~^(.+)(\.(?:jpe?g|png|gif|webp|avif|heic))$~iD', $file, $parts ) ) {
			return array( $file );
		}
		$stem = preg_replace( '/-\d+x\d+$/D', '', $parts[1] );
		return array( $file, $stem . $parts[2], $stem . '-scaled' . $parts[2], $stem . '-rotated' . $parts[2] );
	}

	private static function sizes( int $attachment, string $file ): array {
		$meta = wp_get_attachment_metadata( $attachment, true );
		if ( ! is_array( $meta ) || $file !== ( $meta['file'] ?? null ) ) {
			return array();
		}
		$directory = dirname( $file );
		$prefix    = '.' === $directory ? '' : $directory . '/';
		$files     = array();
		$names     = array( $meta['original_image'] ?? '' );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $size ) {
			$names[] = $size['file'] ?? '';
		}
		foreach ( $names as $name ) {
			if ( is_string( $name ) && '' !== $name && false === strpos( $name, '/' ) ) {
				$files[] = $prefix . $name;
			}
		}
		return $files;
	}

	/** Return original URL => confirmed IDs, preserving exact files over derived sizes. */
	public static function identify( array $urls ): array {
		if ( ! $urls ) {
			return array();
		}
		$base = wp_parse_url( wp_get_upload_dir()['baseurl'] ?? '' );
		if ( ! $base || empty( $base['path'] ) || ! self::local( $base, (array) wp_parse_url( home_url( '/' ) ) ) ) {
			return array();
		}
		$prefix     = trailingslashit( rawurldecode( $base['path'] ) );
		$paths      = array();
		$candidates = array();
		foreach ( $urls as $url ) {
			$parts = is_string( $url ) ? wp_parse_url( $url ) : false;
			if ( ! $parts || empty( $parts['path'] ) || ! self::local( $parts, $base ) ) {
				continue;
			}
			$path = rawurldecode( $parts['path'] );
			if ( 0 !== strpos( $path, $prefix ) || strlen( $path ) > 4096 ) {
				continue;
			}
			$file = substr( $path, strlen( $prefix ) );
			if ( '' === $file || preg_match( '~(?:^|/)\.\.?(?:/|$)|[\x00-\x1f]~', $file ) ) {
				continue;
			}
			$paths[ $url ] = $file;
			foreach ( self::candidates( $file ) as $candidate ) {
				$candidates[ $candidate ] = true;
			}
		}
		if ( ! $paths ) {
			return array();
		}

		global $wpdb;
		$exact = array();
		$sizes = array();
		foreach ( array_chunk( array_keys( $candidates ), 200 ) as $files ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (" . implode( ',', array_fill( 0, count( $files ), '%s' ) ) . ')',
					$files
				)
			);
			if ( ! $rows ) {
				continue;
			}
			_prime_post_caches( array_map( 'intval', wp_list_pluck( $rows, 'post_id' ) ), false, true );
			foreach ( $rows as $row ) {
				$file = $row->meta_value;
				$id   = (int) $row->post_id;
				// Database collation alone is not a case-sensitive file match.
				if ( ! isset( $candidates[ $file ] ) || 'attachment' !== get_post_type( $id ) ) {
					continue;
				}
				$exact[ $file ][] = $id;
				foreach ( self::sizes( $id, $file ) as $size ) {
					$sizes[ $size ][] = $id;
				}
			}
		}
		$found = array();
		foreach ( $paths as $url => $file ) {
			$ids = $exact[ $file ] ?? $sizes[ $file ] ?? array();
			if ( $ids ) {
				$found[ $url ] = $ids;
			}
		}
		return $found;
	}
}
