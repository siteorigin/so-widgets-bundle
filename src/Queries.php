<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate persisted builder query values without changing the main loop. */
final class Queries {
	private static function ids( $value ): array {
		$items = is_array( $value ) ? $value : explode( ',', Values::text( $value ) );
		return array_values( array_unique( array_filter( array_map( 'absint', array_filter( $items, 'is_numeric' ) ) ) ) );
	}

	/** Classic forms use URL parameters. Blocks can hold a JSON string or an object. */
	private static function decode( $query ): array {
		if ( ! is_string( $query ) || strpos( ltrim( $query ), '{' ) === 0 ) {
			return Values::data( $query );
		}
		return wp_parse_args( ltrim( $query, "?\t\n\r " ) );
	}

	/**
	 * WordPress ignores post__not_in when post__in is present and treats an
	 * empty include list as unrestricted. Resolve all ID predicates here.
	 */
	private static function restrict_posts( array $input, array $args, int $omit ): array {
		$included = null;
		if ( isset( $input['post__in'] ) && ( is_array( $input['post__in'] ) ? $input['post__in'] : trim( Values::text( $input['post__in'] ) ) !== '' ) ) {
			$included = self::ids( $input['post__in'] );
		}
		$omitted = self::ids( $input['post__not_in'] ?? array() );
		if ( $omit > 0 ) {
			$omitted[] = $omit;
		}
		$sticky = $input['sticky'] ?? '';
		if ( $sticky === 'only' || $sticky === 'exclude' ) {
			$pinned = self::ids( get_option( 'sticky_posts', array() ) );
			if ( $sticky === 'only' ) {
				$included = $included === null ? $pinned : array_intersect( $included, $pinned );
			} else {
				$omitted = array_merge( $omitted, $pinned );
			}
		}
		if ( $included !== null || in_array( $sticky, array( 'ignore', 'only', 'exclude' ), true ) || Values::yes( $input['ignore_sticky_posts'] ?? false ) ) {
			$args['ignore_sticky_posts'] = true;
		}
		if ( $included !== null ) {
			$args['post__in'] = array_values( array_diff( $included, $omitted ) ) ?: array( 0 );
		} elseif ( $omitted ) {
			$args['post__not_in'] = array_values( array_unique( $omitted ) );
		}
		return $args;
	}

	public static function relations( array $items, string $type, int $depth = 0 ): array {
		if ( $depth > 8 ) {
			return array();
		}
		$result = array();
		foreach ( $items as $key => $value ) {
			if ( $key === 'relation' ) {
				$result['relation'] = strtoupper( Values::text( $value ) ) === 'OR' ? 'OR' : 'AND';
			} elseif ( is_array( $value ) ) {
				$result[ $key ] = self::relations( $value, $type, $depth + 1 );
			} elseif ( is_scalar( $value ) ) {
				$result[ $key ] = is_string( $value ) ? sanitize_text_field( $value ) : $value;
			}
		}
		return $result;
	}

	public static function args( $value, bool $exclude = true, int $document = 0 ): array {
		$input = self::decode( $value );
		if ( isset( $input['additional'] ) ) {
			$extra = self::decode( $input['additional'] );
			if ( isset( $extra['post__not_in'], $input['post__not_in'] ) ) {
				$extra['post__not_in'] = array_merge( self::ids( $input['post__not_in'] ), self::ids( $extra['post__not_in'] ) );
			}
			$input = $extra + $input;
		}
		$public   = get_post_types( array( 'public' => true ), 'names' );
		$types    = $input['post_type'] ?? 'post';
		$types    = is_array( $types ) ? $types : explode( ',', Values::text( $types ) );
		$selected = in_array( '_all', $types, true ) ? $public : array_unique( array_intersect( array_map( 'trim', array_filter( $types, 'is_string' ) ), $public ) );
		$selected = array_values( $selected ?: array( 'post' ) );
		$count    = $input['posts_per_page'] ?? 10;
		$args     = array(
			'post_type'      => count( $selected ) === 1 ? $selected[0] : $selected,
			'post_status'    => $selected === array( 'attachment' ) ? 'inherit' : 'publish',
			'posts_per_page' => Values::text( $count ) === '-1' ? -1 : (int) Values::number( $count, 1, 500, 10 ),
			'order'          => strtoupper( Values::text( $input['order'] ?? '' ) ) === 'ASC' ? 'ASC' : 'DESC',
			'orderby'        => Values::choices( $input['orderby'] ?? '', array( 'none', 'ID', 'author', 'title', 'name', 'date', 'modified', 'parent', 'rand', 'comment_count', 'menu_order', 'post__in', 'meta_value', 'meta_value_num' ), 'date' ),
		);
		if ( ! empty( $input['posts_limit'] ) && is_numeric( $input['posts_limit'] ) && $input['posts_limit'] > 0 ) {
			$args['posts_limit'] = min( 1000000, (int) $input['posts_limit'] );
		}
		foreach ( array( 'author', 'cat', 'paged', 'offset', 'post_parent', 'p', 'year', 'monthnum', 'day', 'tag_id', 'w' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
				$args[ $key ] = (int) $input[ $key ];
			}
		}
		foreach ( array( 'author_name', 'category_name', 'tag', 's', 'post_mime_type', 'meta_key', 'meta_value', 'name', 'pagename' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) && ( $input[ $key ] !== '' || $key === 'meta_value' && ! empty( $input['meta_key'] ) ) ) {
				$args[ $key ] = sanitize_text_field( $input[ $key ] );
			}
		}
		foreach ( array( 'author', 'cat' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && preg_match( '/^-?\d+(?:\s*,\s*-?\d+)+$/D', $input[ $key ] ) ) {
				$args[ $key ] = implode( ',', array_map( 'intval', explode( ',', $input[ $key ] ) ) );
			}
		}
		foreach ( array( 'author__in', 'author__not_in', 'post_parent__in', 'post_parent__not_in', 'category__in', 'category__not_in', 'category__and', 'tag__in', 'tag__not_in', 'tag__and' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$args[ $key ] = self::ids( $input[ $key ] );
			}
		}
		if ( ! empty( $input['tax_query'] ) && is_string( $input['tax_query'] ) && ! Values::data( $input['tax_query'] ) ) {
			$taxonomy = 'category';
			$clauses  = array( 'relation' => strtoupper( Values::text( $input['tax_query_relation'] ?? '' ) ) === 'AND' ? 'AND' : 'OR' );
			foreach ( explode( ',', $input['tax_query'] ) as $term ) {
				$term = trim( $term );
				if ( strpos( $term, ':' ) !== false ) {
					list( $taxonomy, $term ) = array_map( 'trim', explode( ':', $term, 2 ) );
				}
				if ( $term !== '' && taxonomy_exists( $taxonomy ) ) {
					$clauses[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => sanitize_title( $term ),
					);
				}
			}
			if ( count( $clauses ) > 1 ) {
				$args['tax_query'] = $clauses; }
		}
		foreach ( array( 'date_query', 'tax_query', 'meta_query' ) as $kind ) {
			$rules = Values::data( $input[ $kind ] ?? array() );
			if ( $rules ) {
				$args[ $kind ] = self::relations( $rules, $kind );
			}
		}
		if ( ( $input['date_type'] ?? '' ) === 'relative' ) {
			$range = Values::data( $input['date_query_relative'] ?? array() );
			$now   = current_datetime();
			unset( $args['date_query'] );
			foreach ( array(
				'from' => 'after',
				'to'   => 'before',
			) as $edge => $property ) {
				$entry = $range[ $edge ] ?? array();
				if ( isset( $entry['value'] ) && is_numeric( $entry['value'] ) ) {
					$unit                            = Values::choices( $entry['unit'] ?? '', array( 'days', 'weeks', 'months', 'years', 'hours' ), 'days' );
					$delta                           = (int) Values::number( absint( $entry['value'] ), 0, 9999, 0 );
					$date                            = $now->modify( '-' . $delta . ' ' . $unit );
					$args['date_query'][ $property ] = $date->format( $unit === 'hours' ? 'Y-m-d H:i:s' : 'Y-m-d' );
				}
			}
		}
		if ( ! empty( $args['date_query'] ) ) {
			$args['date_query']['inclusive'] = true;
		}
		$omit = $document ?: ( is_singular() ? (int) get_the_ID() : 0 );
		$args = self::restrict_posts( $input, $args, $exclude ? $omit : 0 );
		return apply_filters( 'siteorigin_widgets_posts_selector_query', Languages::listing( $args, $document ) );
	}

	public static function count( $value, int $id = 0, string $language = '' ): int {
		$args                   = self::args( $value, true, $id );
		$args['fields']         = 'ids';
		$args['posts_per_page'] = 1;
		$args['no_found_rows']  = false;
		if ( $language ) {
			$args['lang'] = sanitize_key( $language );
		}
		$query = new \WP_Query( $args );
		$total = max( 0, (int) $query->found_posts - absint( $args['offset'] ?? 0 ) );
		return min( $total, $args['posts_limit'] ?? PHP_INT_MAX );
	}

	public static function visible( $post, bool $portable = false ): bool {
		if ( ! $post instanceof \WP_Post || ! is_post_publicly_viewable( $post ) || post_password_required( $post ) || ( $portable && $post->post_password !== '' ) ) {
			return false;
		}
		return ( ! $portable && has_filter( 'siteorigin_premium_block_visible' ) ) || ! Audience::document( $post->ID );
	}
}
