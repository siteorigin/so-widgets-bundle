<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** The Unwind Image template moves the first raw image above the post. */
final class Unwind {
	const PICTURE = '<!--sowb-unwind-picture-';

	/** One placeholder per distinct tag in each post, even when the theme reads it twice. */
	private static $pictures = array();

	/**
	 * The template removes one tag from get_the_content() before do_blocks
	 * replaces a saved copy with the live widget. Let Unwind choose the
	 * same native image as it would with a self-closing widget block.
	 */
	public static function pages( $pages, $post ) {
		if ( ! is_array( $pages ) || ! $post instanceof \WP_Post || 'post' !== $post->post_type || false === strpos( $post->post_content, 'wp:sowb/' ) ||
			is_admin() || is_feed() || doing_filter( 'get_the_excerpt' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			false === has_filter( 'the_content', 'do_blocks' ) || 'siteorigin-unwind' !== get_template() || 'image' !== get_post_format( $post ) ) {
			return $pages;
		}
		$scope = get_current_blog_id() . ':' . $post->ID;
		foreach ( $pages as $index => $page ) {
			if ( ! is_string( $page ) || false === strpos( $page, 'wp:sowb/' ) || false === stripos( $page, '<img' ) ) {
				continue;
			}
			$offset = 0;
			$result = '';
			foreach ( BlockContent::tokens( $page, true ) as $token ) {
				if ( empty( $token['opening'] ) ) {
					continue;
				}
				$start = $token['start'] + $token['opening'];
				$end   = $token['start'] + $token['length'] - $token['closing'];
				$body  = substr( $page, $start, $end - $start );
				if ( false === stripos( $body, '<img' ) ) {
					continue;
				}
				// A missing provider, or a block whose callback was replaced by
				// another extension, may rely on the saved image for display.
				$type = \WP_Block_Type_Registry::get_instance()->get_registered( $token['name'] );
				if ( ! $type || array( Blocks::class, 'render' ) !== $type->render_callback || ! Catalog::widget( $token['class'] ) ) {
					continue;
				}
				$result .= substr( $page, $offset, $start - $offset ) . self::hide( $body, $scope );
				$offset  = $end;
			}
			if ( $offset ) {
				$pages[ $index ] = $result . substr( $page, $offset );
			}
		}
		return $pages;
	}

	private static function hide( $body, $scope ) {
		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $tag ) use ( $scope ) {
				if ( ! isset( self::$pictures[ $scope ][ $tag[0] ] ) ) {
					self::$pictures[ $scope ][ $tag[0] ] = self::PICTURE . wp_generate_uuid4() . '-->';
				}
				return self::$pictures[ $scope ][ $tag[0] ];
			},
			$body
		) ?? $body;
	}

	/** Restore the original fallback before any later decision to use it. */
	public static function restore( $content ) {
		if ( is_string( $content ) && false !== strpos( $content, self::PICTURE ) ) {
			$scope = get_current_blog_id() . ':' . get_the_ID();
			if ( isset( self::$pictures[ $scope ] ) ) {
				return strtr( $content, array_flip( self::$pictures[ $scope ] ) );
			}
		}
		return $content;
	}
}
