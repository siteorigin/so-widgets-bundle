<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** A static reading of explicit core media in the Editor. Never dispatch a shortcode. */
final class EditorGallery {
	/**
	 * Vantage delegates ordinary galleries unchanged. Slider attributes
	 * are outside the small set accepted by gallery() below. Never invoke
	 * that callback, or assume an additional provider is also a pass-through.
	 */
	private static function coreGallery(): bool {
		if ( ! has_filter( 'post_gallery' ) ) {
			return true;
		}
		$hooks = $GLOBALS['wp_filter']['post_gallery']->callbacks ?? array();
		if ( 'vantage' !== get_template() || 1 !== count( $hooks ) ||
			array( 'vantage_gallery' ) !== array_keys( $hooks[10] ?? array() ) || ! function_exists( 'vantage_gallery' ) ) {
			return false;
		}

		// Child themes can define a function of the same name first.
		$file = ( new \ReflectionFunction( 'vantage_gallery' ) )->getFileName();
		return $file && $file === realpath( get_template_directory() . '/inc/gallery.php' );
	}

	private static function core( string $tag ): bool {
		$gallery = 'gallery' === $tag;
		$owner   = $gallery ? 'gallery_shortcode' : 'img_caption_shortcode';
		return $owner === ( $GLOBALS['shortcode_tags'][ $tag ] ?? null ) &&
			( $gallery ? self::coreGallery() : ! has_filter( 'img_caption_shortcode' ) ) &&
			! has_filter( $gallery ? 'shortcode_atts_gallery' : 'shortcode_atts_caption' );
	}

	/** Keep the caller's paragraph. Only phrasing content may go inside it. */
	private static function gallery( string $text, string $params ): string {
		$attrs = shortcode_parse_atts( rtrim( trim( $params ), '/' ) );
		if ( ! is_array( $attrs ) || array_diff( array_keys( $attrs ), array( 'ids', 'columns', 'link', 'size' ) ) ||
			! preg_match( '/^\d+(?:\s*,\s*\d+)*$/D', trim( $attrs['ids'] ?? '' ) ) ) {
			return $text;
		}
		// Avoid a broad post query or generating an arbitrarily large document.
		$ids = explode( ',', $attrs['ids'] );
		if ( count( $ids ) > 500 ) {
			return $text;
		}
		$ids  = array_unique( array_filter( array_map( array( Values::class, 'id' ), array_map( 'trim', $ids ) ) ) );
		$link = $attrs['link'] ?? 'post';
		$size = $attrs['size'] ?? 'thumbnail';
		if ( ! in_array( $link, array( 'none', 'file', 'post' ), true ) || ! preg_match( '/^[\w-]+$/D', $size ) ) {
			return $text;
		}
		$columns = min( 9, Values::id( $attrs['columns'] ?? 3 ) ) ?: 1;
		$style   = 'flex:0 1 ' . floor( 100 / $columns ) . '%;min-width:0';
		$items   = MediaBatch::copy(
			$ids,
			static function () use ( $ids, $size, $link, $style ) {
				$body = '';
				foreach ( $ids as $id ) {
					$file = get_post( $id );
					if ( ! $file || PortableMedia::restricted( $id ) || ! wp_attachment_is_image( $file ) ) {
						continue;
					}
					$image = Html::image(
						$id,
						'',
						$size,
						array(
							'class' => 'wp-image-' . $id,
							'style' => 'max-width:100%;height:auto',
						)
					);
					if ( '' === $image ) {
						continue;
					}
					if ( 'none' !== $link ) {
						$image = Html::link( 'file' === $link ? wp_get_attachment_url( $id ) : get_attachment_link( $id ), $image );
					}
					// A caption can itself contain conditional shortcodes or blocks.
					$caption = $file->post_excerpt;
					if ( '' !== $caption && false === strpos( $caption, '[' ) && false === strpos( $caption, '<!--' ) ) {
						$image .= Html::tag(
							'span',
							array(
								'class' => 'wp-caption-text',
								'style' => 'display:block',
							),
							Html::inline( $caption, true )
						);
					}
					$body .= Html::tag( 'span', array( 'style' => $style ), $image );
				}
				return $body;
			}
		);
		return '' === $items ? '' : Html::tag( 'span', array( 'style' => 'display:flex;flex-wrap:wrap' ), $items );
	}

	/** A classic caption wraps one image, optionally linked, followed by text. */
	private static function caption( string $text, string $params, string $body ): string {
		$attrs = shortcode_parse_atts( $params );
		if ( ! is_array( $attrs ) || ! preg_match( '/^attachment_(\d+)$/D', $attrs['id'] ?? '', $match ) ||
			! preg_match( '~^\s*(?:<a\s[^>]*>\s*)?<img\s~i', $body ) || 1 !== preg_match_all( '/<img\s/i', $body ) ) {
			return $text;
		}
		// The shortcode ID may be the only identifier on an offloaded image.
		$id = Values::id( $match[1] );
		if ( ! $id ) {
			return $text;
		}
		if ( PortableMedia::restricted( $id ) ) {
			return '';
		}
		$body = PortableMedia::markup( $body );
		$tags = new \WP_HTML_Tag_Processor( $body );
		if ( ! $tags->next_tag( 'img' ) || ! $tags->get_attribute( 'src' ) ) {
			return '';
		}
		// Retain confirmed CDN ownership for a later saved-copy review.
		if ( ! preg_match( '/(?:^|\s)wp-image-\d+(?:\s|$)/', Values::text( $tags->get_attribute( 'class' ) ) ) &&
			'attachment' === get_post_type( $id ) ) {
			$tags->add_class( 'wp-image-' . $id );
		}
		$body = Html::inline( $tags->get_updated_html(), true );
		if ( '' !== ( $attrs['caption'] ?? '' ) ) {
			$body .= ' ' . Html::inline( $attrs['caption'], true );
		}
		return Html::tag( 'span', array( 'class' => 'wp-caption' ), $body );
	}

	public static function project( string $html ): string {
		if ( ! preg_match( '/\[(?:gallery|(?:wp_)?caption)\s/', $html ) || has_filter( 'pre_do_shortcode_tag' ) || has_filter( 'do_shortcode_tag' ) ) {
			return $html;
		}
		$tokens = wp_html_split( $html );
		$count  = count( $tokens );
		$skip   = 0;
		$result = '';
		for ( $i = 0; $i < $count; ++$i ) {
			$text = $tokens[ $i ];
			if ( $i % 2 ) {
				if ( preg_match( '~^<(/?)(?:a|button|code|pre|kbd|samp|textarea|script|style)(?=[\s>])~i', $text, $tag ) ) {
					$skip = max( 0, $skip + ( $tag[1] ? -1 : 1 ) );
				}
			} elseif ( ! $skip && preg_match( '/^\s*\[gallery\s+([^<>\[\]]+)\]\s*$/D', $text, $match ) && self::core( 'gallery' ) ) {
				$text = self::gallery( $text, $match[1] );
			} elseif ( ! $skip && preg_match( '/^\s*\[((?:wp_)?caption)\s+([^<>\[\]]+)\]\s*$/D', $text, $match ) && self::core( $match[1] ) ) {
				// Bound look-ahead and stop at a second instruction or a paragraph boundary.
				for ( $end = $i + 2; $end < min( $i + 64, $count ); $end += 2 ) {
					if ( preg_match( '~^</?p\b~i', $tokens[ $end - 1 ] ) ) {
						break;
					}
					if ( false === strpos( $tokens[ $end ], '[' ) ) {
						continue;
					}
					$tail = preg_replace( '~\[/' . $match[1] . '\]\s*$~D', '', $tokens[ $end ], 1, $closed );
					if ( $closed && false === strpos( $tail, '[' ) ) {
						$body = implode( '', array_slice( $tokens, $i + 1, $end - $i - 1 ) );
						$text = self::caption( $text . $body . $tokens[ $end ], $match[2], $body . $tail );
						$i    = $end;
					}
					break;
				}
			}
			$result .= $text;
		}
		return $result;
	}
}
