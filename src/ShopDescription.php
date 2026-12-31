<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Only intervene in the selected shop page on the first product archive. */
final class ShopDescription {
	private static $rendering = false;

	public static function archive(): bool {
		// Before a permalink refresh WooCommerce can still resolve the shop as a page.
		return is_post_type_archive( 'product' ) || ( function_exists( 'is_shop' ) && is_shop() );
	}

	private static function source( $raw ) {
		if ( self::$rendering || ! function_exists( 'wc_get_page_id' ) ||
			( null !== $raw && ( ! is_string( $raw ) || ! IndexPatterns::possible( $raw ) ) ) ||
			! self::archive() || self::unrelatedArchive() ) {
			return null;
		}
		$id   = wc_get_page_id( 'shop' );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( ! $page || ! IndexPatterns::possible( $page->post_content ) ) {
			return null;
		}

		// Product cards use these filters too. The archive callback passes
		// a KSES-cleaned version with a few extra tags allowed for its form.
		if ( null !== $raw && $page->post_content !== $raw &&
			( ! doing_action( 'woocommerce_archive_description' ) || wp_kses_post( $raw ) !== wp_kses_post( $page->post_content ) ) ) {
			return null;
		}
		return $page;
	}

	private static function readable( \WP_Post $page ): bool {
		return 'publish' === $page->post_status && WidgetDocuments::available( $page );
	}

	private static function unrelatedArchive(): bool {
		// A product search or later results page can still name the shop as its queried object.
		return is_search() || is_paged() || Values::id( get_query_var( 'paged' ) ) > 1 ||
			( isset( $_GET['product-page'] ) && 1 !== Values::id( $_GET['product-page'] ) );
	}

	/** A public, written summary can be shared independently of a dynamic body. */
	private static function privateCard( $page ): bool {
		if ( ! $page instanceof \WP_Post || ! WidgetDocuments::contains( $page->post_content ) ) {
			return false;
		}
		if ( ! WidgetDocuments::available( $page, true ) || PortableMedia::restricted( get_post_thumbnail_id( $page ) ) ) {
			return true;
		}
		return '' === trim( $page->post_excerpt ) ?
			SharedDescriptions::restricted( false, $page, $page->post_content ) : SharedDescriptions::conditionalSummary( $page->post_excerpt );
	}

	/** WooCommerce 11.4 builds the social description and image before wp_head. */
	public static function openGraph( $enabled ) {
		if ( ! $enabled || ! function_exists( 'is_shop' ) || ! is_shop() || self::unrelatedArchive() ) {
			return $enabled;
		}
		$source = self::source( null );
		return self::privateCard( $source ) ? false : $enabled;
	}

	/** Keep independent product and term metadata owned by WooCommerce. */
	public static function graphTags( $tags, $context = null ) {
		if ( ! $tags || ! is_array( $tags ) || ! function_exists( 'wc_get_page_id' ) ) {
			return $tags;
		}
		if ( is_search() || $context instanceof \WP_Term ) {
			return CatalogPreview::tags( $tags, $context );
		}
		if ( ! $context instanceof \WP_Post || self::unrelatedArchive() || 'page' !== $context->post_type || wc_get_page_id( 'shop' ) !== $context->ID ) {
			return $tags;
		}
		$current = get_post( $context->ID );
		if ( self::privateCard( $current ) ) {
			return array();
		}
		// A provider may still be finishing a preview of the previous source.
		$changed = $current && ( $current->post_content !== $context->post_content || $current->post_excerpt !== $context->post_excerpt );
		return $changed && self::privateCard( $context ) ? array() : $tags;
	}

	/** WooCommerce runs do_blocks before woocommerce_format_content. */
	public static function beforeBlocks( $raw ) {
		$page = self::source( $raw );
		return $page && ! self::readable( $page ) && WidgetDocuments::contains( $page->post_content ) ? '' : $raw;
	}

	public static function format( $content, $raw ) {
		$page = self::source( $raw );
		if ( ! $page ) {
			return $content;
		}
		$visible = self::readable( $page );
		if ( $visible && null !== $raw && is_string( $content ) && (
			false !== strpos( $content, 'so-widget-sow-' ) ||
			( doing_filter( 'woocommerce_format_content' ) && false !== has_filter( 'woocommerce_short_description', 'do_blocks' ) && ! IndexPatterns::possible( $content ) )
		) ) {
			// Preserve successful native rendering, including an intentionally empty result.
			return $content;
		}
		if ( ! WidgetDocuments::contains( $page->post_content, $visible ) ) {
			return $content;
		}
		if ( ! $visible ) {
			return '';
		}
		self::$rendering = true;
		$previous        = $GLOBALS['post'] ?? null;
		$had_post        = array_key_exists( 'post', $GLOBALS );
		$GLOBALS['post'] = $page;
		try {
			return do_blocks( $page->post_content );
		} finally {
			if ( $had_post ) {
				$GLOBALS['post'] = $previous;
			} else {
				unset( $GLOBALS['post'] );
			}
			self::$rendering = false;
		}
	}
}
