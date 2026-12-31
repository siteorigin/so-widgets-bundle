<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Search editor choices within the selected public content types and page language. */
final class PostSelector {
	/**
	 * Keep legacy posts controls on a URL query string. Nested parameters
	 * can have their own percent escapes that must survive a second save.
	 */
	public static function formValue( $input ): string {
		if ( ! is_array( $input ) ) {
			return wp_strip_all_tags( Values::text( $input ) );
		}
		$data = Values::safeTree( $input, 0, true );
		foreach ( array( 'post_type', 'post__in', 'post__not_in', 'author', 'tax_query' ) as $key ) {
			if ( ! empty( $data[ $key ] ) && is_array( $data[ $key ] ) && count( $data[ $key ] ) === count( array_filter( $data[ $key ], 'is_scalar' ) ) ) {
				$data[ $key ] = implode( ',', array_map( array( Values::class, 'text' ), $data[ $key ] ) );
			}
		}
		$additional = $data['additional'] ?? null;
		if ( is_string( $additional ) && false === strpos( $additional, '=' ) && false !== stripos( $additional, '%3d' ) ) {
			$data['additional'] = urldecode( $additional );
		}
		$query = http_build_query( $data, '', '&' );
		return str_replace( '%2C', ',', $query );
	}

	public static function routes() {
		$page = Rest::pageArgument();
		register_rest_route(
			'sowb/v2',
			'/query-options',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'permission_callback' => array( Rest::class, 'edit' ),
				'callback'            => array( self::class, 'options' ),
				'args'                => array(
					'postId'    => $page,
					'kind'      => array(
						'type'     => 'string',
						'enum'     => array( 'posts', 'terms', 'authors' ),
						'required' => true,
					),
					'query'     => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 256,
					),
					'selected'  => array(
						'type'      => 'string',
						'default'   => '',
						'maxLength' => 4096,
					),
					'postTypes' => array(
						'type'      => 'string',
						'default'   => 'post',
						'maxLength' => 512,
					),
				),
			)
		);
		register_rest_route(
			'sowb/v2',
			'/query-count',
			array(
				'methods'             => \WP_REST_Server::CREATABLE,
				'permission_callback' => array( Rest::class, 'edit' ),
				'callback'            => array( self::class, 'count' ),
				'args'                => array(
					'postId' => $page,
					'query'  => array(
						'type'      => 'string',
						'required'  => true,
						'maxLength' => 65536,
					),
				),
			)
		);
	}

	private static function authors( $search, $types, $selected ) {
		$authors = get_users(
			array(
				'include'             => $selected,
				'fields'              => array( 'ID', 'display_name' ),
				'has_published_posts' => array_values( $types ),
				'search'              => $search === '' ? '' : '*' . $search . '*',
				'search_columns'      => array( 'display_name' ),
				'number'              => 12,
				'orderby'             => 'display_name',
			)
		);
		$results = array();
		foreach ( $authors as $person ) {
			$results[] = array(
				'label' => wp_strip_all_tags( $person->display_name ),
				'value' => (string) $person->ID,
				'type'  => 'author',
			);
		}
		return $results;
	}

	public static function options( $request ) {
		$language = Languages::page( Values::id( $request['postId'] ) );
		$search   = sanitize_text_field( $request['query'] );
		$public   = get_post_types( array( 'public' => true ) );
		$selected = explode( ',', $request['postTypes'] );
		$types    = in_array( '_all', $selected, true ) ? $public : array_intersect( $public, array_map( 'sanitize_key', $selected ) );
		if ( ! $types ) {
			return rest_ensure_response( array() );
		}
		$list     = implode( ',', $types );
		$selected = $request['selected'] !== '' ? array_map( 'trim', array_slice( explode( ',', $request['selected'] ), 0, 12 ) ) : array();
		$ids      = array();
		if ( $selected && $request['kind'] !== 'terms' ) {
			$ids = array_values( array_filter( array_map( array( Values::class, 'id' ), $selected ) ) );
			if ( ! $ids ) {
				return rest_ensure_response( array() );
			}
			$selected = array_map( 'strval', $ids );
		}
		if ( $request['kind'] === 'terms' ) {
			$slugs = array();
			foreach ( $selected as $term ) {
				$pair = explode( ':', $term, 2 );
				if ( isset( $pair[1] ) && $pair[1] !== '' ) {
					$slugs[] = sanitize_title( $pair[1] );
				}
			}
			if ( $selected && ! $slugs ) {
				return rest_ensure_response( array() );
			}
			$rows = \SiteOrigin_Widgets_Bundle_Actions::termResults( $search, $list, $language, $slugs );
		} elseif ( $request['kind'] === 'authors' ) {
			$rows = self::authors( $search, $types, $ids );
		} else {
			$rows = \SiteOrigin_Widgets_Bundle_Actions::postResults( $search, $list, $language, $ids );
		}
		$choices = array();
		foreach ( (array) $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['value'], $row['label'] ) ) {
				continue;
			}
			if ( $selected && ! in_array( Values::text( $row['value'] ), $selected, true ) ) {
				continue;
			}
			$choices[] = array(
				'value' => Values::text( $row['value'] ),
				'label' => wp_strip_all_tags( Values::text( $row['label'] ) ),
				'type'  => sanitize_key( Values::text( $row['type'] ?? '' ) ),
			);
			if ( count( $choices ) >= 12 ) {
				break;
			}
		}
		return rest_ensure_response( $choices );
	}

	public static function count( $request ) {
		$id       = Values::id( $request['postId'] );
		$language = Languages::page( $id );
		$count    = Languages::query(
			$language,
			static function () use ( $request, $id, $language ) {
				return Queries::count( $request['query'], $id, $language );
			}
		);
		return rest_ensure_response( array( 'count' => $count ) );
	}
}
