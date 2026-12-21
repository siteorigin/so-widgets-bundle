<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Limit lookups to the document's language without changing the admin locale. */
final class Languages {
	public static function page( int $id ): string {
		if ( $id > 0 && function_exists( 'pll_get_post_language' ) ) {
			return sanitize_key( Values::text( pll_get_post_language( $id ) ) );
		}
		$details = $id ? apply_filters( 'wpml_post_language_details', null, $id ) : null;
		$code    = is_array( $details ) ? ( $details['language_code'] ?? '' ) : '';
		if ( ! $code ) {
			$code = apply_filters( 'wpml_current_language', null );
		}
		return sanitize_key( Values::text( $code ) );
	}

	public static function query( string $language, callable $action ) {
		$language = sanitize_key( $language );
		if ( ! $language || $language === 'all' || function_exists( 'pll_get_post_language' ) || ! has_action( 'wpml_switch_language' ) ) {
			return $action();
		}
		$active = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		if ( is_array( $active ) && $active && ! isset( $active[ $language ] ) ) {
			return $action();
		}
		do_action( 'wpml_switch_language', $language );
		try {
			return $action();
		} finally {
			// WPML pairs each language scope with exactly one null restore.
			do_action( 'wpml_switch_language', null );
		}
	}
}
