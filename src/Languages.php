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

	/**
	 * REST, SEO and background renders can run outside Polylang's frontend
	 * language setup. The widget's query still belongs to the edited page.
	 */
	public static function listing( array $args, int $document = 0 ): array {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$language = self::page( $document ?: (int) get_the_ID() );
			if ( $language !== '' ) {
				$args['lang'] = $language;
			}
		}
		return $args;
	}

	/** A preview inside a translated layout should reuse its enclosing language. */
	public static function render( int $post_id, callable $action ) {
		if ( $post_id < 1 || function_exists( 'pll_get_post_language' ) || ! has_action( 'wpml_switch_language' ) ) {
			return $action();
		}
		$language = self::page( $post_id );
		$active   = sanitize_key( Values::text( apply_filters( 'wpml_current_language', null ) ) );
		return $active === $language ? $action() : self::query( $language, $action );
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
