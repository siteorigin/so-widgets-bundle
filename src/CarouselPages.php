<?php

namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Public carousel requests carry a pointer to the server-issued query. Page
 * numbers are the only query value the visitor can choose.
 */
final class CarouselPages {
	public static function limit( \WP_Query $query, int $page ): \WP_Query {
		$size   = max( 1, absint( $query->get( 'posts_per_page' ) ) );
		$page   = max( 1, $page );
		$prior  = ( $page - 1 ) * $size;
		$offset = max( 0, (int) $query->get( 'offset' ) - $prior );
		$total  = max( 0, (int) $query->found_posts - $offset );
		$limit  = $query->get( 'posts_limit' );
		$custom = apply_filters( 'siteorigin_widgets_post_carousel_post_limit', false, $query );
		foreach ( array( $limit, $custom ) as $maximum ) {
			if ( is_numeric( $maximum ) && $maximum > 0 ) {
				$total = min( $total, (int) $maximum );
			}
		}
		$query->found_posts   = $total;
		$query->max_num_pages = (int) ceil( $total / $size );
		$query->posts         = array_slice( $query->posts, 0, max( 0, min( $size, $total - $prior ) ) );
		$query->post_count    = count( $query->posts );
		return $query;
	}

	public static function query( array $args, int $page = 1 ): \WP_Query {
		$page                  = max( 1, min( 100000, $page ) );
		$args['paged']         = $page;
		$args['no_found_rows'] = false;
		// A saved 'all posts' setting can load in bounded batches on long archives.
		$count                  = $args['posts_per_page'] ?? 5;
		$args['posts_per_page'] = Values::text( $count ) === '-1' ? 100 : (int) Values::number( $count, 1, 100, 5 );
		if ( isset( $args['offset'] ) ) {
			$args['offset'] = max( 0, (int) $args['offset'] ) + ( $page - 1 ) * $args['posts_per_page'];
		}
		return self::limit( new \WP_Query( $args ), $page );
	}

	public static function source( array $data, array $args, \WP_Query $query ): string {
		if ( $query->max_num_pages <= 1 || Context::isPreview() || is_admin() || wp_doing_ajax() ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ! empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) ||
			! empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) ) {
			return '';
		}
		$widget            = Catalog::widget( 'post-carousel' );
		$instance          = array_intersect_key( $data, array_flip( array( 'design', 'responsive', 'carousel_settings', 'default_thumbnail', 'default_thumbnail_fallback', 'image_size', 'link_target' ) ) );
		$instance['posts'] = $args;
		$language          = $args['lang'] ?? Languages::page( (int) get_the_ID() );
		if ( is_string( $language ) && $language !== '' && $language !== 'all' ) {
			$instance['_sow_language'] = sanitize_key( $language );
		}
		if ( ( $data['_sow_carousel_theme'] ?? null ) instanceof CarouselTheme ) {
			$instance['_sow_theme_options'] = $data['_sow_carousel_theme']->stored();
		}
		$instance = $widget->modify_stored_instance( $instance );
		$key      = is_array( $instance ) ? InstanceStore::write( $widget, $instance, 2 * DAY_IN_SECONDS ) : '';
		if ( ! $key ) {
			return '';
		}
		return add_query_arg(
			array(
				'action'         => 'sow_carousel_load',
				'instance_hash'  => $key,
				'_widgets_nonce' => wp_create_nonce( 'widgets_action' ),
			),
			admin_url( 'admin-ajax.php' )
		);
	}

	public static function page( string $key, int $page ) {
		if ( ! preg_match( '/^[a-zA-Z0-9_-]{1,96}$/D', $key ) || $page < 1 || $page > 100000 ) {
			return null;
		}
		$widget = Catalog::widget( 'post-carousel' );
		$stored = $widget->get_stored_instance( $key );
		if ( ! is_array( $stored ) ) {
			$alternate = apply_filters( 'siteorigin_widgets_post_carousel_ajax_widget_instance', $key );
			$stored    = is_array( $alternate ) ? ( $alternate['instance'] ?? null ) : null;
		}
		if ( ! is_array( $stored ) || empty( $stored['posts'] ) ) {
			return null;
		}
		$language = sanitize_key( Values::text( $stored['_sow_language'] ?? $stored['posts']['lang'] ?? '' ) );
		return Languages::query(
			$language,
			static function () use ( $widget, $stored, $page, $language ) {
				return self::batch( $widget, $stored, $page, $language );
			}
		);
	}

	private static function batch( $widget, array $stored, int $page, string $language ): array {
		$data = $widget->add_defaults( $widget->form_options(), $stored );
		$args = Queries::args( $stored['posts'], false );
		if ( $language !== '' && function_exists( 'pll_get_post_language' ) ) {
			$args['lang'] = $language;
		}
		$query    = self::query( $args, $page );
		$settings = Values::data( $stored['_sow_theme_options'] ?? array() ) + array(
			'theme'             => \SiteOrigin_Widget_PostCarousel_Widget::get_theme( $data ),
			'image_size'        => $data['image_size'],
			'default_thumbnail' => $data['default_thumbnail'] ?: false,
			'link_target'       => $data['link_target'] ?: 'same',
			'item_title_tag'    => Html::heading( $data['design']['item_title']['tag'] ),
		);
		$theme    = CarouselTheme::from( $settings, true, $data );
		if ( $theme ) {
			list( $markup ) = $theme->render( $query, $data, array(), true, $widget );
		} else {
			$markup = CarouselTheme::postItems( $query, $data, true );
		}
		return array(
			'html' => wp_kses_post( $markup ),
			'page' => $page,
			'more' => $page < $query->max_num_pages,
		);
	}
}
