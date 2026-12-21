<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate persisted builder query values without changing the main loop. */
final class Queries {
	private static function ids( $value ): array {
		$items = is_array( $value ) ? $value : explode( ',', Values::text( $value ) );
		return array_values( array_unique( array_filter( array_map( 'absint', array_filter( $items, 'is_numeric' ) ) ) ) );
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

	public static function args( $value, bool $exclude = true ): array {
		$input = wp_parse_args( is_array( $value ) ? $value : Values::text( $value ) );
		if ( isset( $input['additional'] ) ) {
			$input = wp_parse_args( $input['additional'], $input );
		}
		$public   = get_post_types( array( 'public' => true ), 'names' );
		$types    = $input['post_type'] ?? 'post';
		$types    = is_array( $types ) ? $types : explode( ',', Values::text( $types ) );
		$selected = in_array( '_all', $types, true ) ? $public : array_intersect( $public, array_filter( $types, 'is_string' ) );
		$selected = array_values( $selected ?: array( 'post' ) );
		$args     = array(
			'post_type'      => count( $selected ) === 1 ? $selected[0] : $selected,
			'post_status'    => $selected === array( 'attachment' ) ? 'inherit' : 'publish',
			'posts_per_page' => (int) Values::number( $input['posts_per_page'] ?? '', 1, 100, 10 ),
			'order'          => strtoupper( Values::text( $input['order'] ?? '' ) ) === 'ASC' ? 'ASC' : 'DESC',
			'orderby'        => Values::choices( $input['orderby'] ?? '', array( 'ID', 'author', 'title', 'name', 'date', 'modified', 'parent', 'rand', 'comment_count', 'menu_order', 'post__in', 'meta_value', 'meta_value_num' ), 'date' ),
		);
		if ( ! empty( $input['posts_limit'] ) && is_numeric( $input['posts_limit'] ) && $input['posts_limit'] > 0 ) {
			$args['posts_limit'] = min( 1000000, (int) $input['posts_limit'] );
		}
		foreach ( array( 'author', 'cat', 'paged', 'offset', 'post_parent', 'p', 'year', 'monthnum', 'day' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
				$args[ $key ] = (int) $input[ $key ];
			}
		}
		foreach ( array( 'author_name', 'category_name', 'tag', 's', 'post_mime_type', 'meta_key', 'meta_value' ) as $key ) {
			if ( ! empty( $input[ $key ] ) && is_scalar( $input[ $key ] ) ) {
				$args[ $key ] = sanitize_text_field( $input[ $key ] );
			}
		}
		foreach ( array( 'post__in', 'post__not_in', 'category__in', 'category__not_in', 'tag__in', 'tag__not_in' ) as $key ) {
			if ( ! empty( $input[ $key ] ) ) {
				$args[ $key ] = self::ids( $input[ $key ] );
			}
		}
		if ( ! empty( $input['tax_query'] ) && is_string( $input['tax_query'] ) ) {
			$taxonomy = 'category';
			$clauses  = array( 'relation' => ( $input['tax_query_relation'] ?? '' ) === 'AND' ? 'AND' : 'OR' );
			foreach ( explode( ',', $input['tax_query'] ) as $term ) {
				if ( strpos( $term, ':' ) !== false ) {
					list( $taxonomy, $term ) = explode( ':', $term, 2 );
				}
				if ( $term && taxonomy_exists( $taxonomy ) ) {
					$clauses[] = array(
						'taxonomy' => $taxonomy,
						'field'    => 'slug',
						'terms'    => sanitize_title( $term ),
					);
				}
			}
			$args['tax_query'] = $clauses;
		}
		foreach ( array( 'date_query', 'tax_query', 'meta_query' ) as $kind ) {
			$rules = Values::data( $input[ $kind ] ?? array() );
			if ( $rules ) {
				$args[ $kind ] = self::relations( $rules, $kind );
			}
		}
		if ( ( $input['date_type'] ?? '' ) === 'relative' ) {
			$range = Values::data( $input['date_query_relative'] ?? array() );
			foreach ( array(
				'from' => 'after',
				'to'   => 'before',
			) as $edge => $property ) {
				$entry = $range[ $edge ] ?? array();
				if ( isset( $entry['value'] ) && is_numeric( $entry['value'] ) ) {
					$unit                            = Values::choices( $entry['unit'] ?? '', array( 'days', 'weeks', 'months', 'years', 'hours' ), 'days' );
					$args['date_query'][ $property ] = absint( $entry['value'] ) . ' ' . $unit . ' ago';
				}
			}
		}
		if ( ! empty( $args['date_query'] ) ) {
			$args['date_query']['inclusive'] = true;
		}
		$sticky = $input['sticky'] ?? '';
		if ( $sticky ) {
			$args['ignore_sticky_posts'] = true;
			$pins                        = (array) get_option( 'sticky_posts', array() );
			if ( $sticky === 'only' ) {
				$args['post__in'] = array_merge( $args['post__in'] ?? array(), $pins ) ?: array( 0 );
			} elseif ( $sticky === 'exclude' ) {
				$args['post__not_in'] = array_merge( $args['post__not_in'] ?? array(), $pins );
			}
		}
		if ( $exclude && get_the_ID() ) {
			$args['post__not_in'][] = get_the_ID();
			if ( isset( $args['post__in'] ) ) {
				$args['post__in'] = array_values( array_diff( $args['post__in'], $args['post__not_in'] ) ) ?: array( 0 );
			}
		}
		return apply_filters( 'siteorigin_widgets_posts_selector_query', $args );
	}

	public static function visible( $post ): bool {
		return $post instanceof \WP_Post && is_post_publicly_viewable( $post ) && ! post_password_required( $post );
	}
}
