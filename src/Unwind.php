<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** SiteOrigin themes that promote media from the unrendered post content. */
final class Unwind {
	const PICTURE = '<!--sowb-unwind-picture-';

	/** One placeholder per distinct tag in each post, even when the theme reads it twice. */
	private static $pictures = array();

	/** The Image template extracts only the first raw picture on each page. */
	private $first = true;
	private $video = false;

	private static function videoTemplate(): bool {
		$prefix = str_replace( '-', '_', get_template() );
		return function_exists( $prefix . '_get_video' ) && function_exists( $prefix . '_filter_video' );
	}

	/** Match a parent theme and its actual Image format helpers, including child themes. */
	public static function supported(): bool {
		$prefix = array(
			'siteorigin-unwind' => 'siteorigin_unwind',
			'siteorigin-corp'   => 'siteorigin_corp',
			'siteorigin-north'  => 'siteorigin_north',
			'vantage'           => 'vantage',
		)[ get_template() ] ?? '';
		return '' !== $prefix && function_exists( $prefix . '_get_image' ) && function_exists( $prefix . '_strip_image' );
	}

	/** A new REST post receives its format terms after wp_insert_post_data. */
	public static function format( $prepared, $request ) {
		if ( $prepared instanceof \stdClass && ! isset( $prepared->_siteorigin_unwind_format ) &&
			$request instanceof \WP_REST_Request && is_string( $request['format'] ) && self::supported() ) {
			// Carry only this write's format. A nested post save has its own input.
			$prepared->_siteorigin_unwind_format = sanitize_key( $request['format'] );
		}
		return $prepared;
	}

	/** Separate state per saved document, including nested saves and copy preparation. */
	public static function copies( int $id, array $input = array() ) {
		if ( ! self::supported() ) {
			return null;
		}
		if ( 'post' !== ( $input['post_type'] ?? ( $id ? get_post_type( $id ) : '' ) ) ) {
			return null;
		}
		$format = $input['_siteorigin_unwind_format'] ?? $input['post_format'] ?? ( $id ? get_post_format( $id ) : '' );
		if ( 'video' === $format && self::videoTemplate() ) {
			$state        = new self();
			$state->video = true;
			return $state;
		}
		return 'image' === $format ? new self() : null;
	}

	/** Account for any images and page breaks in surrounding blocks. */
	public function advance( string $html ) {
		if ( $this->video ) {
			return;
		}
		$boundary = strrpos( $html, '<!--nextpage-->' );
		if ( false !== $boundary ) {
			$this->first = true;
			$html        = substr( $html, $boundary + strlen( '<!--nextpage-->' ) );
		}
		if ( $this->first && self::lead( $html ) ) {
			$this->first = false;
		}
	}

	/** A live Page Builder can hide a Layout's saved pictures while Widgets Bundle is off. */
	private static function lead( string $html ): bool {
		$image = stripos( $html, '<img' );
		if ( false === $image || false === strpos( $html, 'wp:siteorigin-panels/layout-block' ) ) {
			return false !== $image;
		}
		$depth = 0;
		foreach ( BlockContent::delimiters( $html ) as $token ) {
			list( $kind, $name, , $start, $length ) = $token;
			if ( 'siteorigin-panels/layout-block' !== $name ) {
				continue;
			}
			if ( 'block-opener' === $kind ) {
				if ( ! $depth && $start > $image ) {
					return true;
				}
				++$depth;
			} elseif ( 'block-closer' === $kind && $depth && 0 === --$depth ) {
				$image = stripos( $html, '<img', $start + $length );
				if ( false === $image ) {
					return false;
				}
			}
		}
		return true;
	}

	/** Keep the destination usable if the theme takes the image out of its link. */
	public function widget( string $html, string $class ): string {
		if ( $this->video ) {
			// Encode before recording the exact public copy fingerprint.
			return self::addresses( $html, 0 );
		}
		$label = $this->first && 'SiteOrigin_Widget_Image_Widget' === $class && false !== stripos( $html, '<img' );
		$this->advance( $html );
		if ( ! $label ) {
			return $html;
		}
		$tokens = wp_html_split( $html );
		foreach ( $tokens as $index => $tag ) {
			if ( 0 !== stripos( $tag, '<img' ) ) {
				continue;
			}
			// wp_html_split retains empty text tokens between adjacent tags.
			$opening = $tokens[ $index - 2 ] ?? '';
			if ( 0 !== stripos( $opening, '<a ' ) || '' !== trim( $tokens[ $index - 1 ] ) ||
				'' !== trim( $tokens[ $index + 1 ] ?? '' ) || 0 !== strcasecmp( $tokens[ $index + 2 ] ?? '', '</a>' ) ) {
				break;
			}
			$attrs = wp_kses_hair( substr( $opening, 3, -1 ), wp_allowed_protocols() );
			if ( '' !== trim( $attrs['href']['value'] ?? '' ) ) {
				$tokens[ $index ] .= '<span>' . esc_html__( 'Open link', 'so-widgets-bundle' ) . '</span>';
				return implode( '', $tokens );
			}
			break;
		}
		return $html;
	}

	/**
	 * The template removes one tag from get_the_content() before do_blocks
	 * replaces a saved copy with the live widget. Let the theme choose the
	 * same native image as it would with a self-closing widget block.
	 * Video templates remove every occurrence of a promoted URL, including links in other blocks.
	 */
	public static function pages( $pages, $post ) {
		if ( ! is_array( $pages ) || ! $post instanceof \WP_Post || 'post' !== $post->post_type || false === strpos( $post->post_content, 'wp:sowb/' ) ||
			is_admin() || is_feed() || doing_filter( 'get_the_excerpt' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			false === has_filter( 'the_content', 'do_blocks' ) || ! self::supported() ) {
			return $pages;
		}
		$format = get_post_format( $post );
		$video  = 'video' === $format && self::videoTemplate();
		if ( ! $video && 'image' !== $format ) {
			return $pages;
		}
		if ( $video && WidgetDocuments::withheld( $post ) ) {
			return array_fill_keys( array_keys( $pages ), '' );
		}
		$needle = $video ? 'http' : '<img';
		$scope  = get_current_blog_id() . ':' . $post->ID;
		foreach ( $pages as $index => $page ) {
			if ( ! is_string( $page ) || false === strpos( $page, 'wp:sowb/' ) || false === stripos( $page, $needle ) ) {
				continue;
			}
			$offset = 0;
			$result = '';
			foreach ( BlockContent::tokens( $page, true ) as $token ) {
				if ( ! $video && empty( $token['opening'] ) ) {
					continue;
				}
				$start = $token['start'] + ( $video ? 0 : $token['opening'] );
				$end   = $token['start'] + $token['length'] - ( $video ? 0 : $token['closing'] );
				$body  = substr( $page, $start, $end - $start );
				if ( false === stripos( $body, $needle ) ) {
					continue;
				}
				// A missing provider, or a block whose callback was replaced by
				// another extension, may rely on the saved image for display.
				$type = \WP_Block_Type_Registry::get_instance()->get_registered( $token['name'] );
				if ( ! $type || array( Blocks::class, 'render' ) !== $type->render_callback || ! Catalog::widget( $token['class'] ) ) {
					continue;
				}
				$result .= substr( $page, $offset, $start - $offset );
				$result .= $video ? self::addresses( $body, $token['opening'] ?? $token['length'] ) : self::hide( $body, $scope );
				$offset  = $end;
			}
			if ( $offset ) {
				$pages[ $index ] = $result . substr( $page, $offset );
			}
		}
		return $pages;
	}

	/**
	 * Corp, North and Vantage can strip a link to an independently
	 * promoted film. Unwind also removes standalone widget addresses.
	 * Keep JSON decoded values unchanged. In HTML, encode the first slash
	 * because older WordPress versions turn encoded colons back into literal
	 * colons when filtering link attributes for users without unfiltered HTML.
	 */
	private static function addresses( string $block, int $opening ): string {
		$comment = substr( $block, 0, $opening );
		$body    = substr( $block, $opening );
		return ( preg_replace( '~(https?):(?=//)~i', '$1\u003A', $comment ) ?? $comment ) .
			( preg_replace( '~(https?:)/(?=/)~i', '$1&#x2F;', $body ) ?? $body );
	}

	/** The Video template can still be used after the bundle is switched off. */
	public function video(): bool {
		return $this->video;
	}

	/**
	 * Fresh copies already have their address escapes before hashing. During
	 * opt-in review, only adjust the body if its prior fingerprint matches.
	 * Never rebuild settings or change the HTML of an unrecognized copy.
	 */
	public function videoCopy( string $block, array $item = array() ): string {
		if ( ! $this->video || false === stripos( $block, 'http' ) ) {
			return $block;
		}
		$end = strpos( $block, '-->' );
		if ( false === $end ) {
			return $block;
		}
		$end += 3;
		$head = self::addresses( substr( $block, 0, $end ), $end );
		$body = $item['body'] ?? '';
		if ( '' !== $body && 2 === ( $item['attrs']['sowVersion'] ?? 0 ) &&
			'' === ( $item['attrs']['widgetMarkup'] ?? null ) && array() === ( $item['attrs']['widgetIcons'] ?? null ) &&
			0 === substr_compare( $block, $body, $end, strlen( $body ) ) ) {
			$hash = hash( 'sha256', $body );
			if ( $hash === ( $item['attrs']['sowFallbackHash'] ?? null ) && 1 === substr_count( $head, $hash ) &&
				preg_match( '~"sowFallbackHash"\s*:\s*"' . $hash . '"~', $head ) ) {
				$copy = self::addresses( $body, 0 );
				return str_replace( $hash, hash( 'sha256', $copy ), $head ) . $copy . substr( $block, $end + strlen( $body ) );
			}
		}
		return $head . substr( $block, $end );
	}

	private static function hide( $body, $scope ) {
		return preg_replace_callback(
			'/<img\b[^>]*>/i',
			static function ( $tag ) use ( $scope ) {
				if ( ! isset( self::$pictures[ $scope ][ $tag[0] ] ) ) {
					self::$pictures[ $scope ][ $tag[0] ] = self::PICTURE . wp_generate_uuid4() . '-->';
				}
				return self::$pictures[ $scope ][ $tag[0] ];
			},
			$body
		) ?? $body;
	}

	/**
	 * Vantage's content-video template passes null to the_content when
	 * it finds no standalone clip. Recover just this loop's page, before
	 * WordPress renders the blocks. Respect explicit strings, even empty ones.
	 */
	public static function vantage( $value ) {
		if ( null !== $value || is_admin() || is_feed() || doing_filter( 'get_the_excerpt' ) ||
			( defined( 'REST_REQUEST' ) && REST_REQUEST ) || 'vantage' !== get_template() || ! self::videoTemplate() ||
			! in_the_loop() || ! is_main_query() || ! is_singular( 'post' ) ) {
			return $value;
		}
		$article = $GLOBALS['post'] ?? null;
		if ( ! $article instanceof \WP_Post || ! $article->ID || (int) $article->ID !== get_queried_object_id() ||
			'post' !== $article->post_type || 'video' !== get_post_format( $article ) ||
			! WidgetDocuments::contains( $article->post_content ) || ! WidgetDocuments::available( $article ) ) {
			return $value;
		}
		return get_the_content();
	}

	/** Restore the original fallback before any later decision to use it. */
	public static function restore( $content ) {
		if ( is_string( $content ) && false !== strpos( $content, self::PICTURE ) ) {
			$scope = get_current_blog_id() . ':' . get_the_ID();
			if ( isset( self::$pictures[ $scope ] ) ) {
				return strtr( $content, array_flip( self::$pictures[ $scope ] ) );
			}
		}
		return $content;
	}
}
