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
	 * Leave the browser to derive a missing external axis. For attachments
	 * both attributes must be consistent because WordPress lazy image sizes
	 * can use their ratio before or after the media file finishes loading.
	 */
	public static function proportional( $id, array $request, bool $fit = false ): array {
		list( $width, $height ) = Values::imageSize( $request );
		$media                  = is_numeric( $id ) && absint( $id ) > 0 ? wp_get_attachment_metadata( absint( $id ) ) : false;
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
