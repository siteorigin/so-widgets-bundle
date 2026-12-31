<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Discover audience-specific text before an SEO plugin reads the original post fields. */
final class SharedDescriptions {
	private static $fields = array(
		'yoast_head'           => true,
		'yoast_head_json'      => true,
		'aioseo_head'          => true,
		'aioseo_head_json'     => true,
		'aioseo_meta_data'     => true,
		'_aioseop_title'       => true,
		'_aioseop_description' => true,
	);
	private $whole         = false;
	private $found         = false;
	private $private       = false;
	private $seen          = array();
	private $references    = 0;
	private $bytes         = 0;

	public static function register() {
		add_filter( 'aioseo_get_post', array( SharedPreview::class, 'observe' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( self::class, 'singular' ), 4 );
		add_filter( 'siteorigin_premium_shared_source_restricted', array( self::class, 'restricted' ), 10, 3 );
		add_filter( 'siteorigin_widgets_shared_source_restricted', array( self::class, 'restricted' ), 10, 3 );
	}

	/** An explicit summary can have its own rules, independent of the page body. */
	public static function conditionalSummary( string $text ): bool {
		if ( SummarySource::conditional( $text ) ) {
			return true;
		}
		if ( false === strpos( $text, 'wp:' ) ) {
			return false;
		}
		$source = new self();
		$source->inspect( $text, 0, true );
		return $source->private;
	}

	/** A block inside a reusable pattern may be the document's only widget. */
	private function inspect( string $body, int $depth = 0, bool $summary = false ) {
		if ( ! $summary && preg_match( '~(?<!\[)\[toggle_visibility(?=[\s/\]])~i', $body ) ) {
			$this->private = true;
		}
		foreach ( BlockContent::delimiters( $body ) as $token ) {
			list( $kind, $name, $attrs ) = $token;
			if ( 'block-closer' === $kind || ! is_array( $attrs ) ) {
				continue;
			}
			if ( Audience::guarded( $attrs ) ) {
				$this->private = true;
			}
			if ( 0 === strpos( $name, 'sowb/' ) ) {
				$this->found   = true;
				$this->private = $this->private || Audience::restricted( $attrs );
			} elseif ( 'core/block' === $name ) {
				$this->pattern( $attrs['ref'] ?? 0, $depth + 1 );
			}
			if ( $this->found && $this->private ) {
				return;
			}
		}
	}

	private function pattern( $id, int $depth ) {
		if ( ! is_int( $id ) || $id <= 0 || isset( $this->seen[ $id ] ) ) {
			return;
		}
		if ( $depth > 32 || ++$this->references > 256 ) {
			$this->private = true;
			return;
		}
		$this->seen[ $id ] = true;
		$post              = get_post( $id );
		if ( ! $post || 'wp_block' !== $post->post_type ) {
			return;
		}
		$this->bytes += strlen( $post->post_content );
		if ( $this->bytes > 16 * MB_IN_BYTES ) {
			$this->private = true;
			return;
		}
		if ( 'publish' !== $post->post_status || '' !== $post->post_password || Audience::document( $id ) ) {
			$this->private = true;
		}
		$this->inspect( $post->post_content, $depth );
	}

	/** Companion plugins ask about native widgets or embedded layouts in their settings. */
	public static function restricted( $status, $post, $body ) {
		if ( $status || ! is_string( $body ) || ! IndexPatterns::possible( $body ) ) {
			return $status;
		}
		$source = new self();
		$source->inspect( $body );
		return $source->found && ( $source->private || self::privateExcerpt( $post ) );
	}

	private static function privateExcerpt( $post ): bool {
		return $post instanceof \WP_Post && SummarySource::conditional( $post->post_excerpt );
	}

	private static function affected( $page, string $hook, string $method ) {
		if ( ! $page instanceof \WP_Post || ! IndexPatterns::possible( $page->post_content ) ||
			false !== has_filter( $hook, array( 'SiteOrigin\Premium\SearchMetadata', $method ) ) ||
			( false !== has_filter( $hook, array( 'SiteOrigin\Panels\SharedDescriptions', $method ) ) &&
				is_callable( array( 'SiteOrigin\Panels\SharedDescriptions', 'owns' ) ) && \SiteOrigin\Panels\SharedDescriptions::owns( $page ) ) ) {
			return null;
		}
		$source = new self();
		$source->inspect( $page->post_content );
		if ( ! $source->found ) {
			return null;
		}
		$source->whole = ! WidgetDocuments::available( $page, true );
		return $source->whole || $source->private || self::privateExcerpt( $page ) ? $source : null;
	}

	public static function singular() {
		if ( ! is_singular() || is_admin() || is_feed() ||
			( ! defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) && ! defined( 'AIOSEO_VERSION' ) && ! defined( 'SEOPRESS_VERSION' ) ) ) {
			return;
		}
		$page   = get_queried_object();
		$source = self::affected( $page, 'template_redirect', 'singular' );
		if ( $source ) {
			$preview = new SharedPreview();
			$preview->register( $page, $source->whole );
		}
	}

	/**
	 * Match the indexable selected by Yoast, which uses only host and path.
	 * Calling url_to_postid() on the original URL can select an unrelated page
	 * named by a query parameter. Neither lookup needs an HTTP request.
	 */
	private static function location( $value ): int {
		if ( ! is_string( $value ) || '' === $value ) {
			return 0;
		}
		$url   = preg_split( '/[?#]/', esc_url_raw( utf8_uri_encode( $value ) ), 2 )[0];
		$parts = wp_parse_url( $url );
		if ( ! isset( $parts['host'], $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ||
			( strcasecmp( $parts['host'], (string) wp_parse_url( site_url(), PHP_URL_HOST ) ) &&
				strcasecmp( $parts['host'], (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) {
			return 0;
		}
		if ( untrailingslashit( $url ) === untrailingslashit( home_url() ) && 'page' === get_option( 'show_on_front' ) ) {
			return Values::id( get_option( 'page_on_front' ) );
		}
		if ( function_exists( 'YoastSEO' ) ) {
			$surface = \YoastSEO()->meta;
			if ( is_callable( array( $surface, 'for_url' ) ) ) {
				$meta   = $surface->for_url( $url );
				$record = is_object( $meta ) ? $meta->indexable : null;
				if ( $record ) {
					return 'post' === $record->object_type ? Values::id( $record->object_id ) : 0;
				}
			}
		}
		return Values::id( url_to_postid( $url ) );
	}

	/** Dedicated public metadata requests are independent of the current user and global post. */
	public static function head( $response, $handler, $request ) {
		if ( ! $request instanceof \WP_REST_Request || 0 !== strcasecmp( untrailingslashit( $request->get_route() ), '/yoast/v1/get_head' ) ||
			! $response instanceof \WP_REST_Response || 200 !== $response->get_status() ) {
			return $response;
		}
		$data   = $response->get_data();
		$object = $data instanceof \stdClass;
		if ( ! $object && ! is_array( $data ) ) {
			return $response;
		}
		$fields = (array) $data;
		if ( ! isset( $fields['html'] ) && ! isset( $fields['json'] ) ) {
			return $response;
		}
		$id = self::location( $request->get_param( 'url' ) );
		if ( $id && self::affected( get_post( $id ), 'rest_request_after_callbacks', 'head' ) ) {
			if ( isset( $fields['html'] ) ) {
				$fields['html'] = '';
			}
			if ( isset( $fields['json'] ) ) {
				$fields['json'] = array();
			}
			$response->set_data( $object ? (object) $fields : $fields );
		}
		return $response;
	}

	/** Provider fields can include the original article without using the filtered post body. */
	public static function response( $response, $post, $request ) {
		if ( ! $response instanceof \WP_REST_Response || ! $post instanceof \WP_Post ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) || ! array_intersect_key( $data, self::$fields ) ||
			( $request instanceof \WP_REST_Request && 'edit' === $request->get_param( 'context' ) && current_user_can( 'edit_post', $post->ID ) ) ) {
			return $response;
		}
		if ( self::affected( $post, 'rest_prepare_' . $post->post_type, 'response' ) ) {
			$response->set_data( array_diff_key( $data, self::$fields ) );
		}
		return $response;
	}
}
