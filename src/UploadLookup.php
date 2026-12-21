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

	/** File ownership is valid only for the copy currently being prepared. */
	private static $scope;
	private static $revision = 0;

	/**
	 * Prepare Media Library records only if a public copy actually emits a
	 * local upload. Do not prefetch source URLs, save results between renders,
	 * or retain an editor's visibility decision. The same callback can nest.
	 */
	public static function withAttachments( array $ids, callable $render ) {
		$ids = array_filter(
			array_unique( array_map( 'intval', $ids ) ),
			static function ( $id ) {
				return $id > 0;
			}
		);
		if ( count( $ids ) < 2 ) {
			return $render();
		}
		$previous = self::$scope;
		$blog     = get_current_blog_id();
		if ( $previous && $previous->blog === $blog && ! array_diff( $ids, $previous->ids ) ) {
			return $render();
		}
		self::$scope = (object) array(
			'blog'     => $blog,
			'ids'      => array_values( $ids ),
			'revision' => -1,
			'busy'     => false,
		);
		if ( ! $previous ) {
			$changed = static function ( $meta, $object, $key ) {
				if ( in_array( $key, array( '_wp_attached_file', '_wp_attachment_metadata' ), true ) ) {
					++self::$revision;
				}
			};
			$reset   = static function () {
				++self::$revision;
			};
			foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
				add_action( $hook, $changed, 0, 3 );
			}
			add_action( 'switch_blog', $reset, 0, 0 );
			add_action( 'clean_post_cache', $reset, 0, 0 );
		}
		try {
			return $render();
		} finally {
			self::$scope = $previous;
			if ( ! $previous ) {
				foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
					remove_action( $hook, $changed, 0 );
				}
				remove_action( 'switch_blog', $reset, 0 );
				remove_action( 'clean_post_cache', $reset, 0 );
			}
		}
	}

	/**
	 * Query exact files and their potential parent images together. Intermediate
	 * sizes can also be independently uploaded files, so their exact names
	 * need the same duplicate-owner check as a full resolution image.
	 */
	private static function owners( array $files ): array {
		$candidates = array();
		foreach ( $files as $file => $unused ) {
			foreach ( self::candidates( (string) $file ) as $candidate ) {
				$candidates[ $candidate ] = true;
			}
		}
		global $wpdb;
		$exact = array();
		$sizes = array();
		foreach ( array_chunk( array_keys( $candidates ), 512 ) as $chunk ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN (" . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')',
					$chunk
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
		foreach ( $files as $file => $unused ) {
			$found[ $file ] = $exact[ $file ] ?? $sizes[ $file ] ?? array();
		}
		return $found;
	}

	/** Keep prepared scopes small even for galleries with many registered crops. */
	private static function resolve( array $files ): array {
		$scope = self::$scope;
		if ( ! $scope || $scope->busy || get_current_blog_id() !== $scope->blog ) {
			return self::owners( $files );
		}
		$scope->busy = true;
		try {
			if ( $scope->revision !== self::$revision ) {
				$scope->revision = self::$revision;
				$scope->owners   = array();
				$scope->offset   = 0;
			}
			$missing = array_diff_key( $files, $scope->owners );
			if ( ! $missing ) {
				return $scope->owners;
			}
			$batch = array_slice( $scope->ids, $scope->offset, 128 );
			if ( $batch ) {
				$scope->offset += count( $batch );
				_prime_post_caches( $batch, false, true );
				foreach ( $batch as $id ) {
					$file = get_post_meta( $id, '_wp_attached_file', true );
					if ( ! is_string( $file ) || '' === $file || strlen( $file ) > 4096 ) {
						continue;
					}
					$missing[ $file ] = true;
					foreach ( self::sizes( $id, $file ) as $size ) {
						$missing[ $size ] = true;
					}
				}
			}
			$scope->owners += self::owners( $missing );
			if ( $scope->revision !== self::$revision ) {
				// A metadata filter or multisite callback changed the context.
				return self::owners( $files );
			}
			return $scope->owners;
		} finally {
			$scope->busy = false;
		}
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
		$prefix = trailingslashit( rawurldecode( $base['path'] ) );
		$paths  = array();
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
		}
		if ( ! $paths ) {
			return array();
		}
		$owners = self::resolve( array_fill_keys( $paths, true ) );
		$found  = array();
		foreach ( $paths as $url => $file ) {
			$ids = $owners[ $file ] ?? array();
			if ( $ids ) {
				$found[ $url ] = $ids;
			}
		}
		return $found;
	}
}
