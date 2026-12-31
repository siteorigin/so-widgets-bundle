<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** The Unwind Image template moves the first raw image above the post. */
final class Unwind {
	/**
	 * The template removes one tag from get_the_content() before do_blocks
	 * replaces a saved copy with the live widget. Let Unwind choose the
	 * same native image as it would with a self-closing widget block.
	 */
	public static function pages( $pages, $post ) {
		if ( ! $post instanceof \WP_Post || 'post' !== $post->post_type || false === strpos( $post->post_content, 'wp:sowb/' ) ||
			is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			false === has_filter( 'the_content', 'do_blocks' ) || 'siteorigin-unwind' !== get_template() || 'image' !== get_post_format( $post ) ) {
			return $pages;
		}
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
				$result .= substr( $page, $offset, $start - $offset ) . preg_replace( '/<img\b[^>]*>/i', '', $body );
				$offset  = $end;
			}
			if ( $offset ) {
				$pages[ $index ] = $result . substr( $page, $offset );
			}
		}
		return $pages;
	}
}
