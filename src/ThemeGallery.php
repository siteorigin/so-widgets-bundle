<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Keep the theme's Gallery format reader out of serialized widget settings. */
final class ThemeGallery {
	public static function supported(): bool {
		return Unwind::supported() && function_exists( str_replace( '-', '_', get_template() ) . '_strip_gallery' );
	}

	private static function owns( $post ): bool {
		return $post instanceof \WP_Post && 'post' === $post->post_type && false !== strpos( $post->post_content, 'wp:sowb/' ) &&
			'gallery' === get_post_format( $post ) && self::supported();
	}

	/**
	 * Keep a theme or core gallery scan out of the JSON, including after
	 * deactivation. Encode only the opening bracket in a shortcode name.
	 * Leave portable HTML, similar shortcode names and other blocks alone.
	 */
	public static function settings( string $block ): string {
		$end = strpos( $block, '-->' );
		if ( false === $end || false === strpos( $block, 'gallery' ) ) {
			return $block;
		}
		$opening = substr( $block, 0, $end );
		$escaped = preg_replace( '~\[(?=/?gallery(?![\w-]))~', '\u005B', $opening );
		return null !== $escaped && $escaped !== $opening ? $escaped . substr( $block, $end ) : $block;
	}

	/** Only the opening comment belongs to the widget. Preserve authored HTML. */
	private static function comments( string $source ): \Generator {
		foreach ( BlockContent::tokens( $source, true ) as $token ) {
			$start  = $token['start'];
			$length = $token['opening'] ?? $token['length'];
			if ( false !== strpos( substr( $source, $start, $length ), '[gallery' ) ) {
				yield array( $start, $length );
			}
		}
	}

	/**
	 * Core collects shortcode galleries in document order, then appends any
	 * native gallery blocks. Keep the original array positions so a companion
	 * can independently remove its own entries. Never run a second shortcode.
	 */
	public static function galleries( $items, $post ) {
		if ( ! is_array( $items ) || ! $items || ! self::owns( $post ) ) {
			return $items;
		}
		if ( WidgetDocuments::withheld( $post ) ) {
			return array();
		}
		$source = $post->post_content;
		if ( false === strpos( $source, '[gallery' ) || ! shortcode_exists( 'gallery' ) ) {
			return $items;
		}
		$comments = self::comments( $source );
		if ( ! $comments->valid() || ! preg_match_all( '/' . get_shortcode_regex() . '/s', $source, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
			return $items;
		}
		$position = 0;
		foreach ( $matches as $tag ) {
			if ( 'gallery' !== $tag[2][0] ) {
				continue;
			}
			$offset = $tag[0][1];
			while ( $comments->valid() ) {
				list( $start, $length ) = $comments->current();
				if ( $offset < $start + $length ) {
					if ( $offset >= $start ) {
						unset( $items[ $position ] );
					}
					break;
				}
				$comments->next();
			}
			++$position;
		}
		return $items;
	}

	/**
	 * The template strips a shortcode from get_the_content() before do_blocks.
	 * An equivalent JSON escape keeps the gallery inside the live Editor widget
	 * and leaves native shortcodes outside the widget available to the theme.
	 */
	public static function pages( $pages, $post ) {
		if ( ! is_array( $pages ) || ! self::owns( $post ) || is_admin() || is_feed() ||
			doing_filter( 'get_the_excerpt' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false === has_filter( 'the_content', 'do_blocks' ) ) {
			return $pages;
		}
		if ( WidgetDocuments::withheld( $post ) ) {
			return array_fill_keys( array_keys( $pages ), '' );
		}
		foreach ( $pages as $index => $page ) {
			if ( ! is_string( $page ) || false === strpos( $page, '[gallery' ) ) {
				continue;
			}
			$result = '';
			$offset = 0;
			foreach ( self::comments( $page ) as list( $start, $length ) ) {
				$comment = substr( $page, $start, $length );
				$result .= substr( $page, $offset, $start - $offset );
				$result .= self::settings( $comment );
				$offset  = $start + $length;
			}
			if ( $offset ) {
				$pages[ $index ] = $result . substr( $page, $offset );
			}
		}
		return $pages;
	}
}
