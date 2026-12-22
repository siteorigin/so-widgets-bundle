<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Discover audience-specific text before an SEO plugin reads the original post fields. */
final class SharedDescriptions {
	private $found      = false;
	private $private    = false;
	private $seen       = array();
	private $references = 0;
	private $bytes      = 0;

	public static function register() {
		add_filter( 'aioseo_get_post', array( SharedPreview::class, 'observe' ), PHP_INT_MAX );
		add_action( 'template_redirect', array( self::class, 'singular' ), 4 );
		add_filter( 'siteorigin_premium_shared_source_restricted', array( self::class, 'restricted' ), 10, 3 );
		add_filter( 'siteorigin_widgets_shared_source_restricted', array( self::class, 'restricted' ), 10, 3 );
	}

	/** A block inside a reusable pattern may be the document's only widget. */
	private function inspect( string $body, int $depth = 0 ) {
		if ( preg_match( '~(?<!\[)\[toggle_visibility(?=[\s/\]])~i', $body ) ) {
			$this->private = true;
		}
		foreach ( BlockContent::delimiters( $body ) as $token ) {
			list( $kind, $name, $attrs ) = $token;
			if ( 'block-closer' === $kind || ! is_array( $attrs ) ) {
				continue;
			}
			if ( false === ( $attrs['metadata']['blockVisibility'] ?? null ) || Audience::conditional( $attrs['siteoriginPremium'] ?? null ) ) {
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
		return $source->found && $source->private;
	}

	public static function singular() {
		if ( ! is_singular() || is_admin() || is_feed() ||
			( ! defined( 'WPSEO_VERSION' ) && ! defined( 'RANK_MATH_VERSION' ) && ! defined( 'AIOSEO_VERSION' ) && ! defined( 'SEOPRESS_VERSION' ) ) ||
			false !== has_action( 'template_redirect', array( 'SiteOrigin\Premium\SearchMetadata', 'singular' ) ) ) {
			return;
		}
		$page = get_queried_object();
		if ( ! $page instanceof \WP_Post || ! IndexPatterns::possible( $page->post_content ) ||
			( false !== has_action( 'template_redirect', array( 'SiteOrigin\Panels\SharedDescriptions', 'singular' ) ) &&
				is_callable( array( 'SiteOrigin\Panels\SharedDescriptions', 'owns' ) ) && \SiteOrigin\Panels\SharedDescriptions::owns( $page ) ) ) {
			return;
		}
		$source = new self();
		$source->inspect( $page->post_content );
		if ( ! $source->found ) {
			return;
		}
		$whole = ! WidgetDocuments::available( $page, true );
		if ( $whole || $source->private ) {
			$preview = new SharedPreview();
			$preview->register( $page, $whole );
		}
	}
}
