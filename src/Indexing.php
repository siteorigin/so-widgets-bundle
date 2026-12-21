<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A read-only view for search and sitemap providers. Old self-closing blocks
 * do not have a readable inner fragment. Use only the installed widget and
 * its visitor-facing fallback. Never use the stored editor HTML.
 */
final class Indexing {
	private static $running = false;

	public static function register() {
		foreach ( array(
			'wpseo_pre_analysis_post_content',
			'wpseo_sitemap_content_before_parse_html_images',
			'rank_math/sitemap/content_before_parse_html_images',
			'aioseo_analysis_content',
		) as $filter ) {
			add_filter( $filter, array( self::class, 'content' ), 20, 2 );
		}
		add_filter( 'seopress_sitemaps_single_img', array( self::class, 'xmlImages' ), 20, 2 );
		add_filter( 'aioseo_sitemap_images', array( self::class, 'images' ), 20, 2 );
	}

	public static function content( $source, $post = null ) {
		if ( self::$running || ! is_string( $source ) || strpos( $source, 'wp:sowb/' ) === false ) {
			return $source;
		}
		$page          = $post instanceof \WP_Post ? $post : ( is_numeric( $post ) && $post > 0 ? get_post( $post ) : null );
		$restricted    = ( $page && $page->post_password !== '' ) || Audience::document( $page ? (int) $page->ID : 0 );
		self::$running = true;
		try {
			return Context::preview(
				static function () use ( $source, $page, $restricted ) {
					$result   = '';
					$position = 0;
					foreach ( BlockContent::tokens( $source ) as $token ) {
						if ( $restricted || $token['conditional'] || Audience::restricted( $token['attrs'] ) ) {
							$result  .= substr( $source, $position, $token['start'] - $position );
							$position = $token['start'] + $token['length'];
							continue;
						}
						if ( ! Catalog::slug( $token['class'] ) ) {
							continue;
						}
						$widget = Catalog::widget( $token['class'] );
						if ( ! $widget ) {
							continue;
						}
						$args = Blocks::wrapper( $token['attrs'] );
						if ( $page ) {
							$args['sow_author'] = (int) $page->post_author;
						}
						$result  .= substr( $source, $position, $token['start'] - $position );
						$result  .= $widget->html( $token['attrs']['widgetData'], $args, true );
						$position = $token['start'] + $token['length'];
					}
					return $result . substr( $source, $position );
				},
				$page ? (int) $page->ID : 0
			);
		} finally {
			self::$running = false;
		}
	}

	/** SEOPress passes the accumulated XML up to the current closing URL tag. */
	public static function xmlImages( $xml, $id ) {
		if ( ! is_string( $xml ) || ( ! is_numeric( $id ) && ! $id instanceof \WP_Post ) ) {
			return $xml;
		}
		$page = get_post( $id );
		if ( ! $page || strpos( $page->post_content, 'wp:sowb/' ) === false ) {
			return $xml;
		}
		$start   = strrpos( $xml, '<url>' );
		$current = $start === false ? $xml : substr( $xml, $start );
		foreach ( self::images( array(), $page ) as $image ) {
			$url = esc_url_raw( apply_filters( 'seopress_sitemaps_single_img_url', $image ), array( 'https', 'http' ) );
			if ( ! $url || ! wp_parse_url( $url, PHP_URL_HOST ) || strpos( $current, esc_xml( $url ) ) !== false ) {
				continue;
			}
			$xml .= '<image:image><image:loc>' . esc_xml( $url ) . '</image:loc></image:image>';
		}
		return $xml;
	}

	public static function images( $images, $page ) {
		if ( ! is_array( $images ) || ! $page instanceof \WP_Post || $page->post_password !== '' ||
			! is_post_publicly_viewable( $page ) || Audience::document( (int) $page->ID ) || strpos( $page->post_content, 'wp:sowb/' ) === false ) {
			return $images;
		}
		$seen = array();
		foreach ( $images as $image ) {
			$url = is_numeric( $image ) ? wp_get_attachment_url( (int) $image ) : Values::text( $image );
			if ( $url ) {
				$seen[ $url ] = true;
			}
		}
		// Inspect only the widget fragments. Other plugins own their own images.
		foreach ( BlockContent::tokens( $page->post_content ) as $token ) {
			if ( $token['conditional'] || Audience::restricted( $token['attrs'] ) || ! Catalog::slug( $token['class'] ) ) {
				continue;
			}
			$source = substr( $page->post_content, $token['start'], $token['length'] );
			$tags   = new \WP_HTML_Tag_Processor( self::content( $source, $page ) );
			while ( $tags->next_tag( 'IMG' ) ) {
				$url = esc_url_raw( Values::text( $tags->get_attribute( 'src' ) ), array( 'http', 'https' ) );
				if ( $url && ! isset( $seen[ $url ] ) ) {
					$seen[ $url ] = true;
					$images[]     = $url;
				}
			}
		}
		return $images;
	}
}
