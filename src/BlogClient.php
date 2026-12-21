<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Legacy Premium owns its AJAX handler. Give it an opaque handle for a
 * published query, and a small view of the settings its script reads.
 * Current Premium stores its own paging context and does not use this path.
 */
final class BlogClient {
	const LINK_LIMIT = 200;

	private static function legacy(): bool {
		return has_action( 'wp_ajax_nopriv_sow_blog_load_posts', 'SiteOrigin_premium_blog_addon_ajax' ) !== false;
	}

	public static function request(): bool {
		return self::legacy() && ( doing_action( 'wp_ajax_nopriv_sow_blog_load_posts' ) || doing_action( 'wp_ajax_sow_blog_load_posts' ) );
	}

	/** Always re-check access when another batch is requested. */
	public static function valid( $settings ): bool {
		if ( ! is_array( $settings ) || ! in_array( $settings['template'] ?? '', Blog::LAYOUTS, true ) ) {
			return false;
		}
		if ( empty( $settings['_sow_blog_document'] ) ) {
			// Existing archives and pre-upgrade records have no singular document.
			return true;
		}
		$post = get_post( absint( $settings['_sow_blog_document'] ) );
		return Queries::visible( $post, true ) && $post->post_modified_gmt === ( $settings['_sow_blog_modified'] ?? '' );
	}

	private static function remember( array $data ): string {
		$widget = Context::active();
		if ( ! $widget instanceof \SiteOrigin_Widget_Blog_Widget || Context::isPreview() || is_admin() || wp_doing_ajax() ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) ||
			! empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) || ! in_array( $data['template'], Blog::LAYOUTS, true ) ) {
			return '';
		}
		$fields = array( 'title', 'template', 'settings', 'posts', 'paged_id', 'design' );
		$source = $widget->modify_stored_instance( array_intersect_key( $data, array_flip( $fields ) ) );
		if ( ! is_array( $source ) ) {
			return '';
		}
		if ( is_singular() ) {
			$document = get_post( get_queried_object_id() );
			if ( ! $document ) {
				return '';
			}
			$source['_sow_blog_document'] = $document->ID;
			$source['_sow_blog_modified'] = $document->post_modified_gmt;
		}
		if ( ! self::valid( $source ) ) {
			return '';
		}
		$json = wp_json_encode( $source );
		if ( ! $json || strlen( $json ) > 262144 ) {
			return '';
		}
		$key   = wp_hash( $json );
		$cache = 'sow_inst[' . $widget->id_base . '][' . $key . ']';
		if ( get_transient( $cache ) === false && ! set_transient( $cache, $source, 2 * DAY_IN_SECONDS ) ) {
			return '';
		}
		return $key;
	}

	public static function attributes( array $data, \WP_Query $posts ): array {
		$settings  = $data['settings'];
		$pages     = BlogPaging::total( $posts );
		$mode      = Values::choices( $settings['pagination'] ?? '', array( 'standard', 'links', 'load', 'infinite', 'disabled' ), 'standard' );
		$requested = ( $settings['pagination_reload'] ?? '' ) === 'ajax' || in_array( $mode, array( 'load', 'infinite' ), true );
		$view      = array(
			'template'          => $data['template'],
			'pagination'        => $mode,
			'pagination_reload' => 'page',
		);
		$key       = '';
		if ( self::legacy() ) {
			if ( ! empty( $settings['animation']['type'] ) ) {
				$view['animation'] = array_intersect_key( $settings['animation'], array_flip( array( 'type', 'delay', 'duration', 'offset', 'disable_mobile', 'breakpoint', 'animation_hide' ) ) );
			}
			// The old script indexes every page by its position in the link list.
			// Large archives and unsupported layouts retain server navigation.
			$available = $mode !== 'standard' || $pages <= self::LINK_LIMIT;
			if ( $data['template'] === 'portfolio' && ! wp_script_is( 'jquery-isotope', 'registered' ) ) {
				$available = false;
			}
			if ( $requested && $mode !== 'disabled' && $available && $pages > 1 ) {
				$key = self::remember( $data );
			}
			if ( $key !== '' ) {
				$view['pagination_reload'] = 'ajax';
				if ( $data['template'] === 'masonry' ) {
					wp_enqueue_script( 'jquery-masonry' );
				}
				if ( $data['template'] === 'portfolio' ) {
					wp_enqueue_script( 'jquery-isotope' );
				}
			} elseif ( in_array( $mode, array( 'load', 'infinite' ), true ) ) {
				$view['pagination'] = 'links';
			}
		}
		return array(
			'data-template'    => $data['template'],
			'data-paged'       => max( 1, (int) $posts->get( 'paged' ) ),
			'data-paging-id'   => $data['paged_id'] ?? '',
			'data-total-pages' => $pages,
			'data-settings'    => wp_json_encode( $view, JSON_HEX_AMP ),
			'data-hash'        => $key,
		);
	}
}
