<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Only intervene in the selected shop page on the first product archive. */
final class ShopDescription {
	private static $rendering = false;
	private $seen             = array();
	private $visits           = 0;
	private $bytes            = 0;

	public static function archive(): bool {
		// Before a permalink refresh WooCommerce can still resolve the shop as a page.
		return is_post_type_archive( 'product' ) || ( function_exists( 'is_shop' ) && is_shop() );
	}

	private static function source( $raw ) {
		if ( self::$rendering || ! function_exists( 'wc_get_page_id' ) ||
			( null !== $raw && ( ! is_string( $raw ) || ! IndexPatterns::possible( $raw ) ) ) ||
			! self::archive() || is_search() || absint( get_query_var( 'paged' ) ) > 1 ) {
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
		return 'publish' === $page->post_status && '0' !== $page->post_password && ! post_password_required( $page ) && Audience::available( $page );
	}

	/** Look for a widget without running the pattern's blocks or shortcodes. */
	private function containsWidgets( string $source, int $depth = 0 ): bool {
		if ( false !== strpos( $source, 'wp:sowb/' ) ) {
			$compat = \SiteOrigin_Widgets_Bundle_Compatibility::single();
			foreach ( parse_blocks( $source ) as $block ) {
				if ( $compat->find_sowb_block( $block ) ) {
					return true;
				}
			}
		}
		if ( $depth >= 32 || ! BlockContent::mentions( $source, 'core/block' ) ) {
			return false;
		}
		foreach ( BlockContent::referencesIn( $source ) as $reference ) {
			if ( ++$this->visits > 256 ) {
				return false;
			}
			$id = $reference['attrs']['ref'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || isset( $this->seen[ $id ] ) ||
				( ( $reference['conditional'] || Audience::conditional( $reference['attrs']['siteoriginPremium'] ?? null ) ) && ! has_filter( 'siteorigin_premium_block_visible' ) ) ) {
				continue;
			}
			$this->seen[ $id ] = true;
			$pattern           = get_post( $id );
			if ( ! $pattern || 'wp_block' !== $pattern->post_type || 'publish' !== $pattern->post_status ||
				'' !== $pattern->post_password || ! Audience::available( $pattern ) ) {
				continue;
			}
			$this->bytes += strlen( $pattern->post_content );
			if ( $this->bytes > 16 * MB_IN_BYTES ) {
				return false;
			}
			if ( $this->containsWidgets( $pattern->post_content, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/** WooCommerce runs do_blocks before woocommerce_format_content. */
	public static function beforeBlocks( $raw ) {
		$page = self::source( $raw );
		return $page && ! self::readable( $page ) && ( new self() )->containsWidgets( $page->post_content ) ? '' : $raw;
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
		if ( ! ( new self() )->containsWidgets( $page->post_content ) ) {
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
