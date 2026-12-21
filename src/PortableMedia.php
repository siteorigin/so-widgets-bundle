<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Select media for public copies independently of the saving editor's permissions and cookies. */
final class PortableMedia {
	private static $omitted = null;

	/** A missing imported ID can use its fallback. An existing private record cannot. */
	public static function restricted( $id ): bool {
		$id = Values::id( $id );
		if ( ! $id ) {
			return false;
		}
		$item = get_post( $id );
		if ( ! $item ) {
			return false;
		}
		if ( 'attachment' !== $item->post_type || ! in_array( $item->post_status, array( 'publish', 'inherit' ), true ) ||
			'' !== $item->post_password || Audience::document( $item->ID ) ) {
			return true;
		}
		$source = $item->post_parent ? get_post( $item->post_parent ) : null;
		return $source && ( '' !== $source->post_password || ! is_post_publicly_viewable( $source ) || Audience::document( $source->ID ) );
	}

	/** A provider may have independently parsed a widget before checking its public projection. */
	public static function capture( callable $project ): array {
		$previous      = self::$omitted;
		self::$omitted = array();
		try {
			$body = $project();
			return array( $body, array_keys( self::$omitted ) );
		} finally {
			self::$omitted = $previous;
		}
	}

	private static function note( $url ) {
		if ( null !== self::$omitted && is_string( $url ) && '' !== $url ) {
			self::$omitted[ $url ] = true;
		}
	}

	private static function attachment( $id, $fallback ) {
		if ( null === self::$omitted ) {
			return;
		}
		self::note( $fallback );
		$id = Values::id( $id );
		if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
			return;
		}
		self::note( wp_get_attachment_url( $id ) );
		$meta = wp_get_attachment_metadata( $id, true );
		foreach ( array_keys( (array) ( $meta['sizes'] ?? array() ) ) as $size ) {
			self::note( wp_get_attachment_image_url( $id, $size ) );
		}
	}

	/** Remove both halves of a media control before any title, alt text or source lookup. */
	public static function project( array $fields, array $data, int $depth = 0 ): array {
		if ( $depth >= Values::MAX_DEPTH ) {
			return array();
		}
		foreach ( $fields as $name => $field ) {
			if ( ! isset( $data[ $name ] ) || ! is_array( $field ) ) {
				continue;
			}
			$type  = $field['type'] ?? '';
			$value = $data[ $name ];
			if ( 'media' === $type && self::restricted( $value ) ) {
				$backup = $name . '_fallback';
				self::attachment( $value, $data[ $backup ] ?? '' );
				$data[ $name ]   = '';
				$data[ $backup ] = '';
			} elseif ( is_array( $value ) && $value ) {
				$children = (array) ( $field['fields'] ?? array() );
				if ( 'widget' === $type ) {
					$slug = Catalog::slug( $field['class'] ?? '' );
					if ( $slug ) {
						$children += Catalog::schema( $slug );
					}
				}
				if ( ! $children ) {
					continue;
				}
				if ( 'repeater' === $type ) {
					foreach ( $value as $index => $item ) {
						if ( is_array( $item ) ) {
							$data[ $name ][ $index ] = self::project( $children, $item, $depth + 1 );
						}
					}
				} else {
					$data[ $name ] = self::project( $children, $value, $depth + 1 );
				}
			}
		}
		return $data;
	}

	/** Preserve a URL with an explicitly public owner, including shared uploads. */
	public static function blocked( array $urls ): array {
		$hidden = array();
		$seen   = array();
		foreach ( UploadLookup::identify( $urls ) as $url => $owners ) {
			foreach ( $owners as $id ) {
				if ( ! isset( $seen[ $id ] ) ) {
					$seen[ $id ] = self::restricted( $id );
				}
				if ( ! $seen[ $id ] ) {
					continue 2;
				}
			}
			$hidden[ $url ] = true;
		}
		return $hidden;
	}

	/** Inspect a previously saved body without invoking widget rendering or reading editor cookies. */
	public static function stale( string $markup, string $slug, array $data ): bool {
		if ( self::markup( $markup ) !== $markup ) {
			return true;
		}
		// CDN fallback URLs may now belong to restricted media controls.
		// Report only actual references left in the copy, not the preserved
		// values in the block comment or unrelated fields.
		list( , $skipped ) = self::capture(
			static function () use ( $slug, $data ) {
				return self::project( Catalog::schema( $slug ), $data );
			}
		);
		if ( ! $skipped ) {
			return false;
		}
		$tags    = new \WP_HTML_Tag_Processor( $markup );
		$skipped = array_fill_keys( $skipped, true );
		while ( $tags->next_tag() ) {
			foreach ( self::attributes( $tags ) as $items ) {
				foreach ( $items as $url ) {
					if ( isset( $skipped[ $url ] ) ) {
						return true;
					}
				}
			}
		}
		return false;
	}

	/** Use for a single static destination. markup() resolves the full set together. */
	public static function allowsUrl( $url ): bool {
		return ! self::blocked( array( $url ) );
	}

	/** Keep identifying classes distinct from filenames. A CDN URL can still have an explicit ID. */
	private static function identifier( \WP_HTML_Tag_Processor $tag ): int {
		if ( ! in_array( $tag->get_tag(), array( 'IMG', 'AUDIO', 'VIDEO' ), true ) ) {
			return 0;
		}
		$class = Values::text( $tag->get_attribute( 'class' ) );
		return preg_match( '/(?:^|\s)wp-(?:image|audio|video)-(\d+)(?:\s|$)/', $class, $id ) ? Values::id( $id[1] ) : 0;
	}

	private static function attributes( \WP_HTML_Tag_Processor $tag ): array {
		$found = array();
		foreach ( array( 'src', 'href', 'poster' ) as $key ) {
			$url = $tag->get_attribute( $key );
			if ( is_string( $url ) && '' !== $url && '#' !== $url[0] ) {
				$found[ $key ] = array( trim( $url ) );
			}
		}
		$sizes = Values::text( $tag->get_attribute( 'srcset' ) );
		if ( '' !== $sizes ) {
			foreach ( explode( ',', $sizes ) as $item ) {
				$found['srcset'][] = preg_split( '/\s+/', trim( $item ), 2 )[0];
			}
		}
		$style = Values::text( $tag->get_attribute( 'style' ) );
		if ( false !== stripos( $style, 'url' ) && preg_match_all( '/\burl\s*\(([^)]*)\)/i', $style, $matches ) ) {
			foreach ( $matches[1] as $url ) {
				$found['style'][] = trim( $url, " \t\r\n'\"" );
			}
		}
		return $found;
	}

	/** Remove confirmed references from authored HTML without executing blocks or shortcodes. */
	public static function markup( string $html ): string {
		if ( ! preg_match( '/(?:\b(?:src(?:set)?|poster|href)\s*=|\burl\s*\(|\bwp-(?:image|audio|video)-\d+)/i', $html ) ) {
			return $html;
		}
		$tags       = new \WP_HTML_Tag_Processor( $html );
		$urls       = array();
		$references = array();
		$elements   = array();
		$i          = 0;
		while ( $tags->next_tag() ) {
			++$i;
			$id = self::identifier( $tags );
			if ( $id && self::restricted( $id ) ) {
				$elements[ $i ] = true;
			}
			foreach ( self::attributes( $tags ) as $key => $items ) {
				foreach ( $items as $url ) {
					$urls[ $url ]                     = true;
					$references[ $i ][ $key ][ $url ] = true;
				}
			}
		}
		$blocked = self::blocked( array_keys( $urls ) );
		if ( ! $blocked && ! $elements ) {
			return $html;
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		$i    = 0;
		while ( $tags->next_tag() ) {
			++$i;
			$attrs = $references[ $i ] ?? array();
			if ( isset( $elements[ $i ] ) || ( ! empty( $attrs['src'] ) && array_intersect_key( $attrs['src'], $blocked ) ) ) {
				foreach ( array_keys( $attrs['src'] ?? array() ) as $url ) {
					self::note( $url );
				}
				// A missing source must not fall through to its alternate
				// sources, metadata, thumbnail or a CSS background.
				foreach ( $tags->get_attribute_names_with_prefix( '' ) ?? array() as $key ) {
					$tags->remove_attribute( $key );
				}
				if ( 'IMG' === $tags->get_tag() ) {
					$tags->set_attribute( 'alt', '' );
				}
				continue;
			}
			foreach ( $attrs as $key => $items ) {
				if ( array_intersect_key( $items, $blocked ) ) {
					$tags->remove_attribute( $key );
				}
			}
		}
		return $tags->get_updated_html();
	}
}
