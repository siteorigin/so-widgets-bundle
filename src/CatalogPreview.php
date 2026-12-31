<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** WooCommerce can borrow the Shop excerpt and image for otherwise unrelated catalog cards. */
final class CatalogPreview {
	/** A search can name the Shop page as its queried object. Keep individual products independent. */
	private static function source( $context ) {
		$search = is_search() && is_post_type_archive( 'product' );
		$term   = $context instanceof \WP_Term && in_array( $context->taxonomy, array( 'product_cat', 'product_tag', 'product_brand' ), true );
		if ( $search ) {
			// WooCommerce supplies the selected object, or null if it is
			// outside the three kinds accepted by the catalog tag filter.
			$selected = get_queried_object();
			if ( ! $selected instanceof \WP_Post && ! $selected instanceof \WP_Post_Type && ! $selected instanceof \WP_Term ) {
				$selected = null;
			}
			if ( $selected !== $context ) {
				return null;
			}
		} elseif ( ! $term || is_search() || ! is_tax( $context->taxonomy ) || get_queried_object_id() !== $context->term_id ) {
			return null;
		}
		$id = wc_get_page_id( 'shop' );
		if ( $id <= 0 ) {
			return null;
		}
		$page = get_post( $id );
		return $page && 'publish' === $page->post_status && '' === $page->post_password && WidgetDocuments::contains( $page->post_content ) ? $page : null;
	}

	private static function description( string $text ): string {
		$text  = wp_strip_all_tags( strip_shortcodes( $text ) );
		$plain = trim( preg_replace( '/\s+/u', ' ', $text ) ?? $text );
		return function_exists( 'wc_trim_string' ) ? wc_trim_string( $plain ) : $plain;
	}

	private static function hiddenImage( \WP_Post $page, $term, bool $closed ): string {
		$chosen = $term ? Values::id( get_term_meta( $term->term_id, 'thumbnail_id', true ) ) : 0;
		$image  = $chosen ? wp_get_attachment_image_url( $chosen, 'full' ) : '';
		if ( $image ) {
			// A shop rule cannot revoke a category's independent choice.
			// A visibility rule on the attachment itself still applies.
			return Audience::document( $chosen ) ? $image : '';
		}
		$photo = get_post_thumbnail_id( $page );
		return $photo && ( $closed || PortableMedia::restricted( $photo ) ) ? (string) wp_get_attachment_image_url( $photo, 'full' ) : '';
	}

	/**
	 * The provider groups image details with their root tag. Match only
	 * values that actually came from the restricted source. An explicit
	 * category selection takes priority even when it matches the Shop.
	 */
	public static function tags( array $groups, $context ): array {
		$page = self::source( $context );
		if ( ! $page ) {
			return $groups;
		}
		$term        = ! is_search() && $context instanceof \WP_Term ? $context : null;
		$closed      = ! WidgetDocuments::available( $page, true );
		$own         = $term ? self::description( $term->description ) : '';
		$description = '';
		if ( '' !== $own ) {
			if ( SharedDescriptions::conditionalSummary( $term->description ) ) {
				$description = $own;
			}
		} elseif ( '' !== trim( $page->post_excerpt ) && ( $closed || SharedDescriptions::conditionalSummary( $page->post_excerpt ) ) ) {
			$description = self::description( $page->post_excerpt );
		}
		$image = self::hiddenImage( $page, $term, $closed );
		if ( '' === $description && '' === $image ) {
			return $groups;
		}
		$removed = false;
		$other   = false;
		foreach ( $groups as $key => $group ) {
			if ( ! is_array( $group ) || ! $group ) {
				continue;
			}
			$root = array_keys( $group )[0];
			if ( 'og:description' === $root && '' !== $description && $group[ $root ] === $description ) {
				unset( $groups[ $key ] );
			}
			if ( in_array( $root, array( 'og:image', 'og:image:url' ), true ) && ! empty( $group[ $root ] ) ) {
				if ( $group[ $root ] === $image ) {
					unset( $groups[ $key ] );
					$removed = true;
				} else {
					$other = true;
				}
			}
		}
		if ( $removed && ! $other ) {
			foreach ( $groups as $key => $group ) {
				if ( is_array( $group ) && 'summary_large_image' === ( $group['twitter:card'] ?? '' ) ) {
					$groups[ $key ]['twitter:card'] = 'summary';
				}
			}
		}
		return $groups;
	}
}
