<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Move a complete manual selection together, including its exclusions. */
final class ImportedQuery {
	public static function rewrite( $query, array $ids, $observe = null, bool $loop = false ) {
		if ( ! $ids ) {
			return $query;
		}
		$used = array();
		$map  = static function ( $part ) use ( &$used, $ids ) {
			$key = 'post: ' . $part[0];
			if ( ! Values::id( $part[0] ) || ! isset( $ids[ $key ] ) ) {
				throw new \InvalidArgumentException();
			}
			$used[ $key ] = Values::id( $ids[ $key ] );
			return (string) ( $used[ $key ] ?: $part[0] );
		};
		try {
			$result = self::visit( $query, $map, $loop ? 2 : 1 );
		} catch ( \InvalidArgumentException $error ) {
			return $query;
		}
		if ( $observe ) {
			foreach ( $used as $key => $id ) {
				$observe( $key, false );
			}
		}
		return in_array( 0, $used, true ) || count( array_unique( $used ) ) !== count( $used ) ? $query : $result;
	}

	/** Only retain a complete declarative selection for an unavailable provider. */
	public static function authorFeed( $query ): bool {
		$selected = false;
		try {
			self::visit(
				$query,
				static function ( $part ) use ( &$selected ) {
					if ( ! Values::id( $part[0] ) ) {
						throw new \InvalidArgumentException();
					}
					$selected = true;
					return $part[0];
				},
				1
			);
		} catch ( \InvalidArgumentException $error ) {
			return false;
		}
		if ( $selected ) {
			return true;
		}
		// The standard Recent Posts form can save only its count.
		$args = Queries::decode( $query );
		return $args && ! array_diff_key( $args, array_flip( array( 'post_type', 'posts_per_page', 'order', 'orderby' ) ) ) &&
			'post' === ( $args['post_type'] ?? 'post' ) && Values::id( $args['posts_per_page'] ?? 5 ) &&
			in_array( $args['order'] ?? 'DESC', array( 'ASC', 'DESC' ), true ) &&
			in_array( $args['orderby'] ?? 'date', array( 'date', 'title', 'ID', 'modified', 'rand', 'comment_count' ), true );
	}

	private static function visit( $raw, $map, int $level ) {
		$data = $raw;
		$json = false;
		if ( is_string( $raw ) ) {
			$json = '{' === substr( ltrim( $raw ), 0, 1 );
			if ( ! $json ) {
				if ( substr_count( $raw, '&' ) >= (int) ini_get( 'max_input_vars' ) ) {
					throw new \InvalidArgumentException();
				}
				$seen = array();
				foreach ( preg_split( '/&(?:amp;)?/', ltrim( $raw, "? \n\r\t" ), -1, PREG_SPLIT_NO_EMPTY ) as $pair ) {
					$key = urldecode( explode( '=', $pair, 2 )[0] );
					if ( ! preg_match( '/^[\w-]+(?:\[[\w-]*\]){0,12}$/D', $key ) || ( isset( $seen[ $key ] ) && '[]' !== substr( $key, -2 ) ) ) {
						throw new \InvalidArgumentException();
					}
					$seen[ $key ] = true;
				}
			}
			$data = $json ? json_decode( $raw, true, 64 ) : Queries::decode( $raw );
		}
		if ( ! is_array( $data ) ) {
			throw new \InvalidArgumentException();
		}
		foreach ( array( 'p', 'page_id', 'post_parent', 'post_parent__in', 'post_parent__not_in' ) as $other ) {
			if ( ! empty( $data[ $other ] ) ) {
				throw new \InvalidArgumentException();
			}
		}
		$next = $data;
		foreach ( array( 'post__in', 'post__not_in' ) as $key ) {
			if ( ! array_key_exists( $key, $data ) || '' === $data[ $key ] ) {
				continue;
			}
			$list  = is_array( $data[ $key ] );
			$parts = $list ? $data[ $key ] : array( $data[ $key ] );
			foreach ( $parts as $index => $part ) {
				if ( ( ! is_string( $part ) && ! is_int( $part ) ) ||
					! preg_match( '/^\s*[1-9]\d*(?:\s*,\s*[1-9]\d*)*\s*$/D', $part ) || ( $list && false !== strpos( (string) $part, ',' ) ) ) {
					throw new \InvalidArgumentException();
				}
				$id              = preg_replace_callback( '/\d+/', $map, (string) $part );
				$parts[ $index ] = is_int( $part ) ? (int) $id : $id;
			}
			$next[ $key ] = $list ? $parts : $parts[0];
		}
		if ( $level > 0 && isset( $data['additional'] ) ) {
			$next['additional'] = self::visit( $data['additional'], $map, 0 );
		}
		if ( 2 === $level && isset( $data['posts'] ) ) {
			$next['posts'] = self::visit( $data['posts'], $map, 1 );
		}
		if ( $json ) {
			// json_decode discards duplicate keys. Count object members before
			// and after decoding, keeping objects with numeric keys as objects.
			$members = '/"(?:[^"\\\\]++|\\\\.)*+"(*SKIP)(*F)|:/';
			$count   = preg_match_all( $members, $raw );
			if ( false === $count || $count !== preg_match_all( $members, wp_json_encode( json_decode( $raw, false, 64 ) ) ) ) {
				throw new \InvalidArgumentException();
			}
		}
		if ( ! is_string( $raw ) || $next === $data ) {
			return is_string( $raw ) ? $raw : $next;
		}
		// Replace digits in place. Skip URL keys (including array indexes)
		// and percent escapes. Both the source and decoded result must agree.
		// Ignore quoted indexes and Unicode escapes, including surrogate
		// pairs. An escaped backslash followed by a literal u is still text.
		$pattern = $json ?
			'/(?:"\d+"(?=\s*:)|\\\\(?:\\\\|u[\da-fA-F]{4}))(*SKIP)(*F)|\d+/' :
			'/(?:(?:^|&)[^&=]*+=|%[\da-fA-F]{2})(*SKIP)(*F)|\d+/';
		preg_match_all( $pattern, $raw, $matched );
		$numeric = $json ? $pattern : '';
		$numbers = self::numbers( $next, $numeric );
		if ( $matched[0] !== self::numbers( $data, $numeric ) || count( $numbers ) !== count( $matched[0] ) ) {
			throw new \InvalidArgumentException();
		}
		$index  = 0;
		$result = preg_replace_callback(
			$pattern,
			static function () use ( &$index, $numbers ) {
				return $numbers[ $index++ ];
			},
			$raw
		);
		if ( Queries::decode( $result ) !== $next ) {
			throw new \InvalidArgumentException();
		}
		return $result;
	}

	private static function numbers( array $data, string $json_pattern ): array {
		if ( $json_pattern ) {
			preg_match_all( $json_pattern, wp_json_encode( $data ), $matches );
			return $matches[0];
		}
		$text = '';
		array_walk_recursive(
			$data,
			static function ( $value ) use ( &$text ) {
				$text .= '&' . $value;
			}
		);
		return preg_split( '/\D+/', $text, -1, PREG_SPLIT_NO_EMPTY );
	}
}
