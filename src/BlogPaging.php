<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Address independent Blog widgets without changing the site's main loop. */
final class BlogPaging {
	private static $instances = array();
	private static $bookmarks = array();

	private static function identifier( $value ): string {
		$key = Values::text( $value );
		return preg_match( '/^[a-zA-Z0-9_-]{1,96}$/D', $key ) ? $key : '';
	}

	/**
	 * Apply only while rendering. A page key depends on where the editor placed
	 * this instance and must not be written back to the settings.
	 */
	public static function identify( array $instance, array $args, \SiteOrigin_Widget $widget, array $fields, bool $portable ): array {
		if ( self::identifier( $instance['paged_id'] ?? '' ) || $portable ) {
			return $instance;
		}
		$data     = $widget->add_defaults( $fields, $instance );
		$old      = self::identifier( $widget->get_style_hash( $data ) );
		$identity = array(
			$instance['title'] ?? '',
			$instance['posts'] ?? '',
			$instance['template'] ?? '',
			$args['anchor'] ?? '',
			$args['widget_id'] ?? '',
			$instance['panels_info']['id'] ?? '',
		);
		$base     = substr( md5( wp_json_encode( $identity ) ), 0, 10 );
		$base     = $old ? $old . '-' . $base : $base;
		if ( ! Context::isPreview() && ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) &&
			empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) && empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) ) {
			$count                    = ( self::$instances[ $base ] ?? 0 ) + 1;
			self::$instances[ $base ] = $count;
			if ( $count > 1 ) {
				$base .= '-' . $count;
			}
		}
		// Original URLs used the style before form defaults. An old key may
		// select this page, but subsequent links must still be independent.
		unset( self::$bookmarks[ $base ] );
		if ( ! isset( $_GET[ 'sow-' . $old ] ) && ! isset( $_GET[ 'sow-' . $base ] ) ) {
			$prior = self::bookmark( $widget, $instance, ! empty( $args['sow_block'] ) );
			if ( '' !== $prior ) {
				self::$bookmarks[ $base ] = $prior;
			}
		}
		$instance['paged_id'] = $base;
		return $instance;
	}

	private static function bookmark( \SiteOrigin_Widget $widget, array $source, bool $block ): string {
		// Do not run style filters an extra time on ordinary requests.
		if ( ! preg_grep( '/^sow-[0-9a-f]{12}$/D', array_keys( $_GET ) ) ) {
			return '';
		}
		if ( $block ) {
			$source = BlogStyle::block( $source );
		}
		$is_portfolio = ( $source['template'] ?? '' ) === 'portfolio';
		if ( $is_portfolio && ! isset( $source['settings']['featured_image_size'] ) ) {
			$source['settings']['featured_image_size'] = 'sow-blog-portfolio';
		}
		$key = 'sow-' . self::identifier( $widget->get_style_hash( $source ) );
		if ( isset( $_GET[ $key ] ) ) {
			return $key;
		}
		if ( $is_portfolio && 'sow-blog-portfolio' === $source['settings']['featured_image_size'] ) {
			// An inactive Blog still renders saved blocks but no longer adds
			// upload sizes. Imported pages can also predate a theme crop change.
			$width = Blog::CROPS['portfolio'][0];
			if ( ( wp_get_additional_image_sizes()['sow-blog-portfolio']['width'] ?? null ) !== $width ) {
				$source['settings']['featured_image_size'] = $width . 'px';
				$key                                       = 'sow-' . self::identifier( $widget->get_style_hash( $source ) );
				if ( isset( $_GET[ $key ] ) ) {
					return $key;
				}
			}
		}
		return '';
	}

	private static function key( array $data ): string {
		$id = self::identifier( $data['paged_id'] ?? '' );
		if ( $id === '' ) {
			return '';
		}
		// A legacy URL contains only the 12-character style identifier.
		$keys = array( 'sow-' . $id );
		if ( preg_match( '/^([0-9a-f]{12})-[0-9a-f]{10}(?:-\d+)?$/D', $id, $parts ) ) {
			$keys[] = 'sow-' . $parts[1];
		}
		if ( isset( self::$bookmarks[ $id ] ) ) {
			$keys[] = self::$bookmarks[ $id ];
		}
		foreach ( $keys as $key ) {
			if ( isset( $_GET[ $key ] ) && is_scalar( $_GET[ $key ] ) && preg_match( '/^\d+$/D', (string) $_GET[ $key ] ) ) {
				return $key;
			}
		}
		return '';
	}

	private static function page( array $data, array $args ): int {
		$explicit = $data['paged'] ?? $args['paged'] ?? 0;
		if ( ! empty( $explicit ) && is_numeric( $explicit ) ) {
			return (int) Values::number( $explicit, 1, 100000, 1 );
		}
		$key = self::key( $data );
		return $key === '' ? 1 : (int) Values::number( wp_unslash( $_GET[ $key ] ), 1, 100000, 1 );
	}

	/** Filter before a query is created, so extensions get the final page and offset. */
	public static function args( array $data ): array {
		$document      = BlogClient::request() ? absint( $data['_sow_blog_document'] ?? 0 ) : 0;
		$vars          = Queries::args( $data['posts'] ?? array(), true, $document );
		$vars['paged'] = self::page( $data, $vars );
		$data['paged'] = $vars['paged'];
		if ( isset( $vars['offset'] ) && ( $vars['posts_per_page'] ?? 0 ) > 0 ) {
			// Core uses an explicit offset instead of its own page calculation.
			$vars['offset'] = max( 0, (int) $vars['offset'] ) + ( $vars['paged'] - 1 ) * $vars['posts_per_page'];
		}
		$vars = self::portfolio( $vars, $data );
		return (array) apply_filters( 'siteorigin_widgets_blog_query', $vars, $data );
	}

	public static function portfolio( array $vars, array $data ): array {
		// A fallback provider needs posts without thumbnails in the original, paginated result.
		if ( ( $data['template'] ?? '' ) === 'portfolio' && ! empty( $data['settings']['featured_image_empty'] ) && empty( $data['settings']['featured_image_fallback'] ) ) {
			$thumbnail          = array(
				'key'     => '_thumbnail_id',
				'compare' => 'EXISTS',
			);
			$vars['meta_query'] = empty( $vars['meta_query'] ) ?
				array( $thumbnail ) : array(
					'relation' => 'AND',
					$vars['meta_query'],
					$thumbnail,
				);
		}
		return $vars;
	}

	public static function scroll( array $data, $widget ): array {
		if ( ! $widget instanceof \SiteOrigin_Widget_Blog_Widget || ! Values::yes( $widget->get_global_settings( 'scrollto' ) ) || Context::isPreview() || is_admin() ) {
			return array();
		}
		$key = self::key( $data );
		if ( $key === '' ) {
			return array();
		}
		$distance = apply_filters( 'siteorigin_widgets_blog_scrollto_offset', 90 );
		return array(
			'data-sow-blog-scroll' => $key,
			'data-sow-blog-offset' => (int) Values::number( $distance, -2000, 2000, 90 ),
		);
	}

	public static function total( $posts ): int {
		if ( ! $posts instanceof \WP_Query ) {
			return 0;
		}
		$size   = (int) $posts->get( 'posts_per_page' );
		$page   = max( 1, (int) $posts->get( 'paged' ) );
		$offset = (int) $posts->get( 'offset' ) - ( $page - 1 ) * $size;
		if ( $offset > 0 && $size > 0 && $posts->found_posts ) {
			return (int) ceil( max( 0, $posts->found_posts - $offset ) / $size );
		}
		return max( 0, (int) $posts->max_num_pages );
	}

	private static function links( int $page, int $total, string $id, bool $numbered ): string {
		if ( $total < 2 || $id === '' ) {
			return '';
		}
		$base  = get_pagenum_link( 1, false );
		$query = wp_parse_url( $base, PHP_URL_QUERY );
		if ( is_string( $query ) ) {
			wp_parse_str( $query, $vars );
			foreach ( array_keys( $vars ) as $key ) {
				if ( strpos( $key, 'sow-' ) === 0 && self::identifier( substr( $key, 4 ) ) ) {
					$base = remove_query_arg( $key, $base );
				}
			}
		}
		if ( $numbered && $total <= BlogClient::LINK_LIMIT ) {
			$items = array();
			for ( $number = 1; $number <= $total; ++$number ) {
				$url     = $number === 1 ? $base : add_query_arg( 'sow-' . $id, $number, $base );
				$items[] = Html::link( $url, (string) $number, false, array( 'class' => 'page-numbers' ) );
			}
			return implode( ' ', $items );
		}
		$url               = add_query_arg( 'sow-' . $id, '999999999', $base );
		$strip_other_pages = static function ( $link ) use ( $id ) {
			// Core reattaches request arguments in paginate_links().
			foreach ( array_keys( $_GET ) as $key ) {
				if ( $key !== 'sow-' . $id && strpos( $key, 'sow-' ) === 0 && self::identifier( substr( $key, 4 ) ) ) {
					$link = remove_query_arg( $key, $link );
				}
			}
			return $link;
		};
		add_filter( 'paginate_links', $strip_other_pages );
		try {
			return (string) paginate_links(
				array(
					'base'      => str_replace( 'sow-' . $id . '=999999999', 'sow-' . $id . '=%#%', $url ),
					'format'    => '',
					'current'   => $page,
					'total'     => $total,
					'prev_text' => '<span class="screen-reader-text">' . esc_html__( 'Previous page', 'so-widgets-bundle' ) . '</span>&larr;',
					'next_text' => '<span class="screen-reader-text">' . esc_html__( 'Next page', 'so-widgets-bundle' ) . '</span>&rarr;',
					'mid_size'  => 2,
					'end_size'  => 1,
				)
			);
		} finally {
			remove_filter( 'paginate_links', $strip_other_pages );
		}
	}

	private static function style( array $options, bool $classic ): array {
		$styles = array();
		foreach ( Css::font( $options['font'] ?? '' ) as $property => $value ) {
			$styles[ $classic ? '--sow-page-' . $property : $property ] = $value;
		}
		foreach ( array( 'width', 'height', 'border_radius', 'font_size', 'top_margin', 'link_margin', 'link_margin_offset' ) as $name ) {
			$styles[ '--sow-page-' . strtr( $name, '_', '-' ) ] = Css::length( $options[ $name ] ?? '' );
		}
		foreach ( array( 'background', 'background_hover', 'border_color', 'border_color_hover', 'link_color', 'link_color_hover', 'dots_color' ) as $name ) {
			$styles[ '--sow-page-' . strtr( $name, '_', '-' ) ] = Css::color( $options[ $name ] ?? '' );
		}
		return $styles;
	}

	public static function navigation( array $settings, $posts, array $instance, bool $legacy_ajax = false ): string {
		if ( ! $posts instanceof \WP_Query || ! apply_filters( 'siteorigin_widgets_blog_pagination_enabled', ( $settings['pagination'] ?? '' ) !== 'disabled', $settings, $posts, $instance ) ) {
			return '';
		}
		$mode   = Values::choices( $settings['pagination'] ?? '', array( 'standard', 'links', 'load', 'infinite', 'disabled' ), 'standard' );
		$custom = apply_filters( 'siteorigin_widgets_blog_pagination_markup', false, $settings, $posts, $instance );
		$links  = is_string( $custom ) ? $custom : '';
		if ( $links === '' ) {
			$id    = self::identifier( $instance['paged_id'] ?? '' );
			$page  = max( 1, (int) $posts->get( 'paged' ) );
			$links = self::links( $page, self::total( $posts ), $id, $legacy_ajax && $mode === 'standard' );
		}
		if ( trim( $links ) === '' ) {
			return '';
		}
		$classic = 'standard' === $mode && Context::legacy();
		$styles  = self::style( (array) ( $instance['design']['pagination'] ?? array() ), $classic );
		$classes = 'sow-blog-pagination sow-post-navigation';
		if ( $classic ) {
			$classes .= ' sow-page-classic';
			if ( $styles['--sow-page-link-color'] ) {
				$classes .= ' sow-page-color';
			}
			if ( $styles['--sow-page-link-color-hover'] ) {
				$classes .= ' sow-page-highlight';
			}
			if ( $styles['--sow-page-border-color'] ) {
				$styles['--sow-page-border-style'] = 'solid';
			}
			if ( $styles['--sow-page-border-color-hover'] ) {
				$styles['--sow-page-hover-style'] = 'solid';
			}
		}
		$label = __( 'Pagination', 'so-widgets-bundle' );
		$title = Html::tag( 'h3', array( 'class' => 'screen-reader-text' ), esc_html( $label ) );
		return Html::tag(
			'nav',
			array(
				'class'      => $classes,
				'aria-label' => $label,
				'style'      => $styles,
			),
			$title . Html::wrap( 'sow-nav-links sow-post-pagination-' . $mode, $links )
		);
	}
}
