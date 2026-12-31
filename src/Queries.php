<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate persisted builder query values without changing the main loop. */
final class Queries {
	/** A minus sign has meaning for author and category filters. */
	private static function integer( $value ) {
		if ( is_int( $value ) ) {
			return $value < -PHP_INT_MAX ? null : $value;
		}
		if ( ! is_string( $value ) ) {
			return null;
		}
		$raw = trim( $value );
		if ( ! preg_match( '/^([+-]?)(\d+)$/D', $raw, $match ) ) {
			return null;
		}
		$id = Values::id( $match[2] );
		if ( ! $id && '' !== trim( $match[2], '0' ) ) {
			return null;
		}
		return '-' === $match[1] ? -$id : $id;
	}

	private static function ids( $value, bool $signed = false, bool $zero = false, &$incomplete = false ): array {
		$items = is_array( $value ) ? $value : explode( ',', Values::text( $value ) );
		$out   = array();
		foreach ( $items as $item ) {
			$id = self::integer( $item );
			if ( null === $id ) {
				$incomplete = true;
			} elseif ( $id || $zero ) {
				$out[] = $signed ? $id : abs( $id );
			}
		}
		return array_values( array_unique( $out ) );
	}

	/** Classic forms use URL parameters. Blocks can hold a JSON string or an object. */
	public static function decode( $query ): array {
		if ( ! is_string( $query ) || strpos( ltrim( $query ), '{' ) === 0 ) {
			return Values::data( $query );
		}
		return wp_parse_args( ltrim( self::separators( $query ), "?\t\n\r " ) );
	}

	/** KSES can encode parameter separators in a block's saved attributes. */
	private static function separators( string $query ): string {
		return false === strpos( $query, '&amp;' ) ? $query :
			preg_replace( '/&amp;(?=[A-Za-z0-9_-]+(?:(?:\[|%5[Bb])[A-Za-z0-9_-]*(?:\]|%5[Dd])){0,12}=)/', '&', $query );
	}

	/**
	 * Older selectors use wp_parse_args directly. Keep the stored spelling
	 * only if each change was an escaped separator before a parameter name.
	 */
	public static function retained( $query, $stored ) {
		if ( is_array( $query ) && is_array( $stored ) && is_string( $query['additional'] ?? null ) && isset( $stored['additional'] ) ) {
			$query['additional'] = self::retained( $query['additional'], $stored['additional'] );
		}
		if ( is_string( $query ) && is_string( $stored ) && $query !== $stored &&
			false !== strpos( $query, '&amp;' ) && false === strpbrk( $stored, '<>' ) &&
			$query === str_replace( '&', '&amp;', $stored ) && $stored === self::separators( $query ) ) {
			return $stored;
		}
		return $query;
	}

	/** Only offer the posts index when it represents the collection the author chose. */
	public static function archive( $value ): string {
		$input = self::decode( $value );
		if ( ( ! $input && ! in_array( $value, array( '', array(), '{}' ), true ) ) ||
			( array_key_exists( 'post_type', $input ) && ! in_array( $input['post_type'], array( 'post', array( 'post' ) ), true ) ) ) {
			return '';
		}
		// Older selectors serialize both date controls even after the dates
		// have been cleared. A relative range is inactive in specific mode.
		if ( ( $input['date_type'] ?? '' ) === 'specific' ) {
			unset( $input['date_type'], $input['date_query_relative'] );
			$dates = Values::data( $input['date_query'] ?? array() );
			if ( count( $dates ) === 2 && ( $dates['after'] ?? null ) === '' && ( $dates['before'] ?? null ) === '' ) {
				unset( $input['date_query'] );
			}
		}
		unset( $input['post_type'] );
		foreach ( $input as $key => $setting ) {
			if ( ! in_array( $key, array( 'order', 'orderby', 'posts_per_page' ), true ) || ! is_scalar( $setting ) ) {
				return '';
			}
		}
		if ( 'page' === get_option( 'show_on_front' ) ) {
			$id   = Values::id( get_option( 'page_for_posts' ) );
			$page = $id ? get_post( $id ) : null;
			if ( ! $page || 'page' !== $page->post_type || 'publish' !== $page->post_status || ! self::visible( $page, true ) ) {
				return '';
			}
		}
		return Html::url( get_post_type_archive_link( 'post' ) );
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
			$args['posts_limit'] = (int) Values::number( $input['posts_limit'], 0, 1000000, 1000000 );
		}
		foreach ( array( 'author', 'cat', 'paged', 'offset', 'post_parent', 'p', 'year', 'monthnum', 'day', 'tag_id', 'w' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_numeric( $input[ $key ] ) ) {
				$value = self::integer( $input[ $key ] );
				if ( null === $value ) {
					$input['post__in'] = array( 0 );
				} else {
					$args[ $key ] = $value;
				}
			}
		}
		foreach ( array( 'author_name', 'category_name', 'tag', 's', 'post_mime_type', 'meta_key', 'meta_value', 'name', 'pagename' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_scalar( $input[ $key ] ) && ( $input[ $key ] !== '' || $key === 'meta_value' && ! empty( $input['meta_key'] ) ) ) {
				$args[ $key ] = sanitize_text_field( $input[ $key ] );
			}
		}
		foreach ( array( 'author', 'cat' ) as $key ) {
			if ( isset( $input[ $key ] ) && is_string( $input[ $key ] ) && preg_match( '/^-?\d+(?:\s*,\s*-?\d+)+$/D', trim( $input[ $key ] ) ) ) {
				$ids = self::ids( $input[ $key ], true, true );
				if ( $ids ) {
					$args[ $key ] = implode( ',', $ids );
				} else {
					$input['post__in'] = array( 0 );
				}
			}
		}
		foreach ( array( 'author__in', 'author__not_in', 'post_parent__in', 'post_parent__not_in', 'category__in', 'category__not_in', 'category__and', 'tag__in', 'tag__not_in', 'tag__and' ) as $key ) {
			// Parent zero selects top-level posts. An impossible include
			// must not turn into an unrestricted WordPress query.
			$parent = 0 === strpos( $key, 'post_parent__' );
			if ( ! empty( $input[ $key ] ) || ( $parent && '0' === Values::text( $input[ $key ] ?? '' ) ) ) {
				$partial      = false;
				$args[ $key ] = self::ids( $input[ $key ], false, $parent, $partial );
				if ( ( ! $args[ $key ] && false === strpos( $key, '__not_in' ) ) || ( $partial && false !== strpos( $key, '__and' ) ) ) {
					$input['post__in'] = array( 0 );
				}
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
					$delta                           = (int) abs( Values::number( $entry['value'], -9999, 9999, 0 ) );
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

	private static function published( $post, bool $public ): bool {
		if ( ! $post instanceof \WP_Post || ! $post->ID || ! is_post_publicly_viewable( $post ) ||
			'0' === $post->post_password || ( $public && '' !== $post->post_password ) ) {
			return false;
		}
		// Filters can return an earlier WP_Query after a password or status
		// change. Core normally already has each current post in object cache.
		$source = get_post( $post->ID );
		return $source && $source->post_password === $post->post_password && is_post_publicly_viewable( $source ) && ! post_password_required( $source );
	}

	public static function visible( $post, bool $portable = false ): bool {
		$public = $portable || Indexing::shared();
		return self::published( $post, $public ) &&
			( $public ? ! Audience::document( $post->ID ) : Audience::available( $post ) );
	}

	/**
	 * Only an explicit live content-level grant can retain a linked title
	 * after visible() declined the post. No excerpts, post templates or images.
	 */
	public static function listingTitle( $post ) {
		if ( Context::portable() || Indexing::shared() || ! has_filter( 'siteorigin_premium_document_listing' ) ||
			! has_filter( 'siteorigin_premium_document_visible' ) || ! self::published( $post, true ) ) {
			return null;
		}
		$meta = Values::data( get_post_meta( $post->ID, 'siteorigin_premium_meta', true ) );
		$rule = Values::data( $meta['toggle_visibility'] ?? null );
		if ( 'content' !== ( $rule['target'] ?? '' ) || ! Audience::document( $post->ID ) ) {
			return null;
		}
		$copy                        = clone $post;
		$copy->post_content          = '';
		$copy->post_content_filtered = '';
		$copy->post_excerpt          = '';
		return apply_filters( 'siteorigin_premium_document_listing', false, clone $copy ) ? $copy : null;
	}
}
