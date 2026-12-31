<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Resolve saved image-size controls without requesting external assets. */
final class ImageSize {
	public static function requested( array $data, string $field, string $fallback = 'full' ) {
		$choice = $data[ $field ] ?? '';
		if ( 'custom_size' === $choice ) {
			$choice = array( $data[ $field . '_width' ] ?? '', $data[ $field . '_height' ] ?? '' );
		}
		if ( is_array( $choice ) ) {
			$pair = Values::imageSize( $choice );
			return $pair[0] || $pair[1] ? $pair : $fallback;
		}
		return Values::text( $choice ) ?: $fallback;
	}

	/**
	 * An imported dimension pair selected a WP thumbnail in a classic block
	 * and a native crop for direct widgets. Keep that distinction for both
	 * the public source filter and the actual image.
	 */
	public static function selected( array $data, array $args ): array {
		$classic  = Context::legacy();
		$external = ! Values::id( $data['image'] );
		$prefix   = $external && ( 'custom_size' === $data['size_external'] || is_array( $data['size_external'] ) ) ? 'size_external' : 'size';
		$size     = self::requested( $data, $prefix );
		$pair     = $classic && ! $external && is_array( $data['size'] );
		$native   = $pair && empty( $args['sow_block'] );
		if ( $pair && ! $native ) {
			$size = 'thumbnail';
		}
		$fixed = array();
		if ( is_array( $size ) ) {
			// In 1.x only the explicit custom_size control read its
			// enforcement flag. Older array pairs used the WordPress crop.
			if ( ! $native && ! $external && $size[0] && $size[1] && Values::yes( $data[ $prefix . '_enforce' ] ?? false ) ) {
				$fixed = $size;
			}
			if ( ! $external && ! $native && ( ! $fixed || $classic ) ) {
				// Keep the natural ratio when a fixed desktop box is released on mobile.
				$size = self::proportional( $data['image'], $size );
			}
		}
		return array( $size, $native, $fixed );
	}

	/** Source attributes for PHP template hooks. WordPress chooses loading policy separately. */
	public static function attributes( array $data, array $args ): array {
		list( $size, $native ) = self::selected( $data, $args );
		$id                    = Values::id( $data['image'] );
		if ( $native && is_array( $size ) ) {
			$size = array_map( 'absint', $size );
		}
		$source = $id ? wp_get_attachment_image_src( $id, $size ) : false;
		if ( ! $source ) {
			$url = Media::source( $id ? '' : $data['image'], $data['image_fallback'] ?? '' );
			if ( ! $url ) {
				return array();
			}
			$attrs = array( 'src' => $url );
			if ( is_array( $size ) ) {
				foreach ( array( 'width', 'height' ) as $index => $key ) {
					if ( $size[ $index ] ) {
						$attrs[ $key ] = $size[ $index ];
					}
				}
			}
			return $attrs + array(
				'srcset' => false,
				'sizes'  => false,
			);
		}
		$actual     = array( absint( $source[1] ?? 0 ), absint( $source[2] ?? 0 ) );
		$meta       = wp_get_attachment_metadata( $id );
		$dimensions = is_array( $size ) && ! $native && $size[0] && $size[1] ? $size : $actual;
		return array(
			'src'    => $source[0],
			'width'  => $dimensions[0],
			'height' => $dimensions[1],
			'srcset' => is_array( $meta ) ? wp_calculate_image_srcset( $actual, $source[0], $meta, $id ) : false,
			'sizes'  => is_array( $meta ) ? wp_calculate_image_sizes( $actual, $source[0], $meta, $id ) : false,
		);
	}

	/**
	 * Leave the browser to derive a missing external axis. For attachments
	 * both attributes must be consistent because WordPress lazy image sizes
	 * can use their ratio before or after the media file finishes loading.
	 */
	public static function proportional( $id, array $request, bool $fit = false ): array {
		list( $width, $height ) = Values::imageSize( $request );
		$id                     = Values::id( $id );
		$media                  = $id ? wp_get_attachment_metadata( $id ) : false;
		$w                      = absint( $media['width'] ?? 0 );
		$h                      = absint( $media['height'] ?? 0 );
		if ( $w && $h ) {
			if ( $fit ) {
				return wp_constrain_dimensions( $w, $h, (int) $width, (int) $height );
			}
			if ( $width ) {
				$height = max( 1, min( 65535, (int) round( $width * $h / $w ) ) );
			} elseif ( $height ) {
				$width = max( 1, min( 65535, (int) round( $height * $w / $h ) ) );
			}
		}
		return array( $width, $height );
	}
}
