<?php

/**
 * Normalize the 'relation' operators inside a date_query or meta_query.
 *
 * WordPress concatenates a query's 'relation' into the SQL WHERE clause, so a
 * relation supplied by the request or a widget instance must be limited to the
 * boolean operators core expects. Every relation becomes AND or OR, using the
 * same rule as WP_Date_Query::sanitize_relation(). A data position (a date
 * time-key value, or a meta clause's 'key' / 'value') is left alone, except
 * that an array nested inside a date time-key value is removed, since core
 * treats such an array as a clause group whose relation it reads raw.
 *
 * @param mixed  $clauses The date_query or meta_query array.
 * @param string $type    'date' or 'meta'.
 * @param int    $depth   Recursion depth; 0 is the top level.
 *
 * @return mixed The clauses with every relation operator normalized.
 */
function siteorigin_widget_post_selector_sanitize_relations( $clauses, $type, $depth = 0 ) {
	if ( ! is_array( $clauses ) ) {
		return $clauses;
	}

	$time_keys = array( 'after', 'before', 'year', 'month', 'monthnum', 'week', 'w', 'dayofyear', 'day', 'dayofweek', 'dayofweek_iso', 'hour', 'minute', 'second' );
	$data_keys = $type === 'date' ? $time_keys : array( 'key', 'value' );

	// A data key is only a data position inside a first-order clause. Core
	// iterates every top-level meta entry as a clause, so a top-level meta
	// 'key' / 'value' array is a group there, not data. Date clauses are
	// first-order at any depth once a time key is present. Core also drops an
	// empty-array meta value before deciding first-order; mirror that on a
	// copy so the clause is classified the same way, without altering the
	// value that WP_Query and the posts-selector filter receive.
	if ( $type === 'meta' && $depth === 0 ) {
		$first_order = false;
	} elseif ( $type === 'date' ) {
		$first_order = (bool) array_intersect( $time_keys, array_keys( $clauses ) );
	} else {
		$classify = $clauses;
		if ( isset( $classify['value'] ) && array() === $classify['value'] ) {
			unset( $classify['value'] );
		}
		$first_order = isset( $classify['key'] ) || isset( $classify['value'] );
	}

	foreach ( $clauses as $key => $value ) {
		if ( $key === 'relation' ) {
			$clauses[ $key ] = ( is_scalar( $value ) && strtoupper( (string) $value ) === 'OR' ) ? 'OR' : 'AND';
		} elseif ( $first_order && is_string( $key ) && in_array( $key, $data_keys, true ) ) {
			// A data position. For a date component, strip any nested array or
			// relation operator a payload may have hidden inside it; otherwise
			// leave the stored value untouched.
			if ( $type === 'date' && is_array( $value ) ) {
				$clauses[ $key ] = array_filter(
					$value,
					function ( $item, $item_key ) {
						return ! is_array( $item ) && $item_key !== 'relation';
					},
					ARRAY_FILTER_USE_BOTH
				);
			}
		} elseif ( is_array( $value ) ) {
			$clauses[ $key ] = siteorigin_widget_post_selector_sanitize_relations( $value, $type, $depth + 1 );
		}
	}

	return $clauses;
}

/**
 * Filter a query created from the post selector field into an array that will work properly with get_posts
 *
 * @param bool $exclude_current whether to exclude the current post or not.
 *
 * @return mixed
 */
function siteorigin_widget_post_selector_process_query( $query, $exclude_current = true ) {
	$query = wp_parse_args(
		$query,
		array(
			'post_status' => 'publish',
			'posts_per_page' => 10,
		)
	);

	if ( ! empty( $query['post_type'] ) ) {
		if ( $query['post_type'] == '_all' ) {
			$query['post_type'] = siteorigin_widget_post_selector_all_post_types();
		}
		$query['post_type'] = strpos( $query['post_type'], ',' ) !== false ? explode( ',', $query['post_type'] ) : $query['post_type'];
	}

	if ( ! empty( $query['post_type'] ) && $query['post_type'] == 'attachment' && $query['post_status'] == 'publish' ) {
		$query['post_status'] = 'inherit';
	}

	if ( ! empty( $query['post__in'] ) ) {
		if ( ! is_array( $query['post__in'] ) ) {
			$query['post__in'] = explode( ',', $query['post__in'] );
		}

		// Filter out empty values to prevent deprecated warnings.
		$query['post__in'] = array_filter(
			$query['post__in'],
			function ( $value ) {
				return ! empty( $value );
			}
		);

		$query['post__in'] = array_map( 'intval', $query['post__in'] );
	}

	if ( ! empty( $query['tax_query'] ) ) {
		$tax_queries = explode( ',', $query['tax_query'] );

		$query['tax_query'] = array();
		$query['tax_query']['relation'] = isset( $query['tax_query_relation'] ) ? $query['tax_query_relation'] : 'OR';

		foreach ( $tax_queries as $tq ) {
			if ( strpos( $tq, ':' ) !== false ) {
				list( $tax, $term ) = explode( ':', $tq );
			} else {
				// There's no separator, try using the previous $tax.
				$tax = empty( $tax ) ? 'category' : $tax;
				$term = $tq;
			}

			if ( empty( $tax ) || empty( $term ) ) {
				continue;
			}
			$query['tax_query'][] = array(
				'taxonomy' => $tax,
				'field' => 'slug',
				'terms' => $term,
			);
		}
	}

	if (
		isset( $query['date_type'] ) &&
		$query['date_type'] == 'relative' &&
		! empty( $query['date_query_relative'] )
	) {
		// Check if we need to decode date_query_relative.
		if ( ! is_array( $query['date_query_relative'] ) ) {
			$date_query_rel = json_decode(
				stripslashes( $query['date_query_relative'] ),
				true
			);
		} else {
			$date_query_rel = $query['date_query_relative'];
		}

		if (
			! empty( $date_query_rel['from'] ) &&
			is_array( $date_query_rel['from'] )
		) {
			$value_after = new DateTime(
				$date_query_rel['from']['value'] . ' ' . $date_query_rel['from']['unit'] . ' ago'
			);
			$value['after'] = $value_after->format( 'Y-m-d' );
		}

		if (
			! empty( $date_query_rel['to'] ) &&
			is_array( $date_query_rel['to'] )
		) {
			$value_before = new DateTime(
				$date_query_rel['to']['value'] . ' ' . $date_query_rel['to']['unit'] . ' ago'
			);
			$value['before'] = $value_before->format( 'Y-m-d' );
		}

		if ( ! empty( $value ) ) {
			$query['date_query'] = $value;
		}
		unset( $query['date_type'] );
		unset( $query['date_query_relative'] );
	} elseif ( ! empty( $query['date_query'] ) ) {
		$query['date_query'] = json_decode( stripslashes( $query['date_query'] ), true );
	}

	if (
		! empty( $query['date_query'] ) &&
		is_array( $query['date_query'] )
	) {
		$query['date_query']['inclusive'] = true;
	}

	if ( ! empty( $query['sticky'] ) ) {
		switch ( $query['sticky'] ) {
			case 'ignore':
				$query['ignore_sticky_posts'] = 1;
				break;

			case 'only':
				$post_in = empty( $query['post__in'] ) ? array() : $query['post__in'];
				$query['post__in'] = array_merge( $post_in, get_option( 'sticky_posts' ) );
				break;

			case 'exclude':
				$query['post__not_in'] = get_option( 'sticky_posts' );
				break;
		}
		unset( $query['sticky'] );
	}

	if ( ! empty( $query['additional'] ) ) {
		$query = wp_parse_args( $query['additional'], $query );
		unset( $query['additional'] );
	}

	// The post selector hands a request- or instance-built date_query and
	// meta_query straight to WP_Query, so a relation operator nested in those
	// arrays would otherwise reach the SQL WHERE clause unchecked. Force every
	// relation to AND or OR, matching core's own sanitize_relation().
	foreach ( array( 'date_query' => 'date', 'meta_query' => 'meta' ) as $arg => $type ) {
		if ( ! empty( $query[ $arg ] ) && is_array( $query[ $arg ] ) ) {
			$query[ $arg ] = siteorigin_widget_post_selector_sanitize_relations( $query[ $arg ], $type );
		}
	}

	if ( ! empty( $query['post__not_in'] ) ) {
		if ( ! is_array( $query['post__not_in'] ) ) {
			$query['post__not_in'] = explode( ',', $query['post__not_in'] );
		}

		// Filter out empty values to prevent deprecated warnings.
		$query['post__not_in'] = array_filter(
			$query['post__not_in'],
			function ( $value ) {
				return ! empty( $value );
			}
		);

		$query['post__not_in'] = array_map( 'intval', $query['post__not_in'] );
	}

	if ( $exclude_current && get_the_ID() ) {
		if ( ! isset( $query['post__not_in'] ) ) {
			$query['post__not_in'] = array();
		}
		$query['post__not_in'][] = get_the_ID();
	}

	return apply_filters( 'siteorigin_widgets_posts_selector_query', $query );
}

/**
 * Just return a comma separated list of all available post types.
 *
 * @return string
 */
function siteorigin_widget_post_selector_all_post_types() {
	$post_types = array();

	foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $id => $type ) {
		$post_types[] = $id;
	}

	return implode( ',', $post_types );
}

/**
 * Counts the total number of posts matching a query.
 *
 * This function processes a post selector query and returns the total
 * count of matching posts. It handles special query parameters like 'offset'
 * and 'posts_limit' to provide accurate counts:
 * - When 'offset' is set, it subtracts the offset value from the total count.
 * - When 'posts_limit' is set, it ensures the count doesn't exceed this limit.
 *
 * @param string|array $query The query string or array to process.
 * @return int The number of posts matching the query.
 */
function siteorigin_widget_post_selector_count_posts( $query ): int {
	$query = siteorigin_widget_post_selector_process_query( $query );

	$count_query = array_merge( $query, array(
		'fields'                 => 'ids',
		'posts_per_page'         => 1,
		'no_found_rows'          => false, // Required to get found_posts.
		'cache_results'          => false,
		'update_post_meta_cache' => false,
		'update_post_term_cache' => false,
	) );

	$posts = new WP_Query( $count_query );
	$total = $posts->found_posts;

	// WP Query doesn't reduce found_posts by the offset value, let's do that now.
	if ( ! empty( $query['offset'] ) && is_numeric( $query['offset'] ) ) {
		$total = max(
			$total - $query['offset'],
			0
		);
	}

	// If `posts_limit` is a valid number, limit the total number of posts.
	if ( ! empty( $query['posts_limit'] ) ) {
		$total = min(
			$total,
			(int) $query['posts_limit']
		);
	}

	return $total;
}
