<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Prime core's post and metadata caches for Media Library records belonging
 * to the current page. The renderer still calls WordPress's normal image
 * functions, including all size, responsive image, translation and URL filters.
 */
final class MediaBatch {
	private static function add( array &$ids, $value ) {
		$id = Values::id( $value );
		if ( $id ) {
			$ids[ $id ] = $id;
		}
	}

	/** Only recognized media fields, never post IDs, attachment-like URLs or arbitrary extension keys. */
	private static function collect( array &$ids, string $slug, array $data ) {
		switch ( $slug ) {
			case 'image':
				self::add( $ids, $data['image'] ?? null );
				break;
			case 'image-grid':
			case 'simple-masonry':
			case 'price-table':
			case 'testimonial':
			case 'features':
				$group = array(
					'image-grid'     => 'images',
					'simple-masonry' => 'items',
					'price-table'    => 'columns',
					'testimonial'    => 'testimonials',
					'features'       => 'features',
				);
				$key   = 'features' === $slug ? 'icon_image' : 'image';
				foreach ( (array) ( $data[ $group[ $slug ] ] ?? array() ) as $item ) {
					if ( is_array( $item ) ) {
						self::add( $ids, $item[ $key ] ?? null );
					}
				}
				break;
			case 'slider':
			case 'hero':
			case 'layout-slider':
				foreach ( (array) ( $data['frames'] ?? array() ) as $frame ) {
					if ( ! is_array( $frame ) ) {
						continue;
					}
					if ( 'slider' === $slug ) {
						self::add( $ids, $frame['background_image'] ?? null );
						self::add( $ids, $frame['foreground_image'] ?? null );
					} else {
						self::add( $ids, $frame['background']['image'] ?? null );
					}
				}
				break;
			case 'google-map':
				self::add( $ids, $data['settings']['fallback_image'] ?? null );
				self::add( $ids, $data['markers']['marker_icon'] ?? null );
				foreach ( (array) ( $data['markers']['marker_positions'] ?? array() ) as $point ) {
					if ( is_array( $point ) ) {
						self::add( $ids, $point['custom_marker_icon'] ?? null );
					}
				}
				break;
		}
	}

	/** Batch ordinary rendering and, for copies, the parents checked for visibility. */
	private static function prime( array $ids, bool $copy ) {
		if ( count( $ids ) < 2 ) {
			return;
		}
		$parents = array();
		foreach ( array_chunk( $ids, 512 ) as $batch ) {
			_prime_post_caches( $batch, false, true );
			if ( $copy ) {
				foreach ( wp_cache_get_multiple( $batch, 'posts' ) as $post ) {
					if ( $post && 'attachment' === ( $post->post_type ?? '' ) ) {
						self::add( $parents, $post->post_parent ?? 0 );
					}
				}
			}
		}
		if ( count( $parents ) > 1 ) {
			self::prime( $parents, false );
		}
	}

	/** Direct widget calls, including sidebars and repeaters inside Page Builder. */
	public static function repeated( $slug, array $instance, bool $copy ) {
		if ( $slug && 'image' !== $slug ) {
			$ids = array();
			self::collect( $ids, $slug, $instance );
			self::prime( $ids, $copy );
		}
	}

	/**
	 * The non-rendering saved-copy report already has a token list. Skip
	 * unsupported, nested and restricted leaves, and unchanged empty copies.
	 */
	public static function tokens( $tokens, bool $only_present = false ): array {
		$ids = array();
		foreach ( $tokens as $item ) {
			if ( ! empty( $item['conditional'] ) || ! empty( $item['restricted'] ) || ! empty( $item['wrapped'] ) ||
				( $only_present && empty( $item['present'] ) ) || ! is_array( $item['attrs']['widgetData'] ?? null ) ||
				! empty( $item['attrs']['widgetNotFound'] ) ||
				Audience::conditional( $item['attrs']['siteoriginPremium'] ?? null ) ) {
				continue;
			}
			$class = $item['class'] ?? Blocks::resolve( $item['name'], $item['attrs'] );
			self::collect( $ids, Catalog::slug( $class ), $item['attrs']['widgetData'] );
		}
		return $ids;
	}

	/** A cheap negative check avoids parsing ordinary pages and text-only blocks. */
	public static function document( $source ): array {
		if ( ! is_string( $source ) || false === strpos( $source, 'wp:sowb/' ) ) {
			return array();
		}
		// A single positive ID cannot benefit from this pass. Find the first
		// two possible controls before spending time on the block parser.
		$pattern = '/"(?:image|icon_image|foreground_image|background_image|marker_icon|custom_marker_icon|fallback_image)"\s*:\s*"?0*[1-9]/';
		if ( ! preg_match( $pattern, $source, $match, PREG_OFFSET_CAPTURE ) ||
			! preg_match( $pattern, $source, $next, 0, $match[0][1] + strlen( $match[0][0] ) ) ) {
			return array();
		}
		return self::tokens( BlockContent::tokens( $source, true ) );
	}

	/** Run immediately before WordPress's do_blocks filter. */
	public static function beforeBlocks( $source ) {
		self::prime( self::document( $source ), false );
		return $source;
	}

	public static function copy( array $ids, callable $render ) {
		$ids = array_unique( array_filter( array_map( array( Values::class, 'id' ), $ids ) ) );
		if ( count( $ids ) < 2 ) {
			return $render();
		}
		self::prime( $ids, true );
		return UploadLookup::withAttachments( $ids, $render );
	}
}
