<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Identify a widget document without rendering a block or running its content.
 * Each decision uses the current post and pattern records, including a second
 * decision after the requested audience changes in the same WordPress request.
 */
final class WidgetDocuments {
	const EMPTY_OTHER          = '<!-- sowb-empty-related-summary -->';
	private static $more_links = array();
	private $seen              = array();
	private $visits            = 0;
	private $bytes             = 0;

	public static function contains( string $source, bool $visible_only = false ): bool {
		return ( new self() )->find( $source, $visible_only, 0 );
	}

	private function find( string $source, bool $visible_only, int $depth ): bool {
		if ( false !== strpos( $source, 'wp:sowb/' ) ) {
			foreach ( BlockContent::delimiters( $source ) as $token ) {
				if ( 'block-closer' !== $token[0] && 0 === strpos( $token[1], 'sowb/' ) ) {
					return true;
				}
			}
		}
		if ( $depth >= 32 || ! BlockContent::mentions( $source, 'core/block' ) ) {
			return false;
		}
		foreach ( BlockContent::referencesIn( $source ) as $reference ) {
			if ( ++$this->visits > 256 ) {
				return false;
			}
			$id = $reference['attrs']['ref'] ?? null;
			if ( ! is_int( $id ) || $id < 1 || isset( $this->seen[ $id ] ) ) {
				continue;
			}
			if ( $visible_only && ! has_filter( 'siteorigin_premium_block_visible' ) &&
				( $reference['conditional'] || Audience::guarded( $reference['attrs'] ) ) ) {
				continue;
			}
			$this->seen[ $id ] = true;
			$pattern           = get_post( $id );
			if ( ! $pattern || 'wp_block' !== $pattern->post_type || 'publish' !== $pattern->post_status ||
				'' !== $pattern->post_password || ( $visible_only && ! Audience::available( $pattern ) ) ) {
				continue;
			}
			$this->bytes += strlen( $pattern->post_content );
			if ( $this->bytes > 16 * MB_IN_BYTES ) {
				return false;
			}
			if ( $this->find( $pattern->post_content, $visible_only, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}

	/** Shared metadata cannot rely on a grant for the current visitor. */
	public static function withheld( $post, bool $shared = false ): bool {
		if ( ! $post instanceof \WP_Post || ! IndexPatterns::possible( $post->post_content ) ) {
			return false;
		}
		$current = $post->ID ? get_post( $post->ID ) : null;
		if ( ! $current ) {
			return false;
		}
		return ! self::available( $current, $shared ) && self::contains( $post->post_content );
	}

	public static function available( \WP_Post $current, bool $shared = false ): bool {
		$shared = $shared || Indexing::shared();
		if ( is_callable( array( 'SiteOrigin\Panels\DocumentAccess', 'visible' ) ) ) {
			return \SiteOrigin\Panels\DocumentAccess::visible( $current, $shared );
		}

		$status = get_post_status_object( get_post_status( $current ) );
		if ( ( ! $status || ! $status->public ) && ( $shared || ! current_user_can( 'read_post', $current->ID ) ) ) {
			return false;
		}
		if ( $shared ) {
			return '' === $current->post_password && ! Audience::document( $current->ID );
		}
		return '0' !== $current->post_password && ! post_password_required( $current ) && Audience::available( $current );
	}

	/** Themes can remove the post anchor and even the link itself. Remember
	 * what core was actually given so a later content check need not guess
	 * the theme's HTML or repeat a potentially stateful filter. */
	public static function moreLink( $link ) {
		$post = $GLOBALS['post'] ?? null;
		if ( $post instanceof \WP_Post && $post->ID && is_string( $link ) && '' !== $link &&
			false !== strpos( $post->post_content, '<!--more' ) && IndexPatterns::possible( $post->post_content ) ) {
			self::$more_links[ get_current_blog_id() ][ $post->ID ][ $link ] = true;
		}
		return $link;
	}

	/** A theme can ask for a page or a teaser instead of the raw source. */
	private static function part( \WP_Post $post, string $output ): bool {
		$source = $post->post_content;
		if ( false === strpos( $source, '<!--more' ) && false === strpos( $source, '<!--nextpage-->' ) ) {
			return false;
		}

		// WordPress strips these wrappers and the line breaks touching a page boundary.
		$source = preg_replace( '~<!-- /?wp:(?:nextpage|more)(?: [^\r\n<>]+)? -->~', '', $source );
		$output = trim( $output );
		foreach ( explode( '<!--nextpage-->', $source ) as $page ) {
			if ( $output === trim( $page ) ) {
				return true;
			}
			$pieces = preg_split( '/<!--more[^\r\n]*?-->/', $page, 2 );
			if ( 2 !== count( $pieces ) ) {
				continue;
			}
			$teaser = trim( $pieces[0] );
			if ( '' !== $teaser && 0 === strpos( $output, $teaser ) &&
				( $teaser === $output || false !== strpos( $output, '#more-' . $post->ID . '"' ) || false !== strpos( $output, 'id="more-' . $post->ID . '"' ) ) ) {
				return true;
			}
			// A singular request can omit its teaser and leave the continuation marker.
			if ( 0 === strpos( $output, '<span id="more-' . $post->ID . '"></span>' ) ) {
				return true;
			}
			// get_the_content() balances markup after appending the final
			// link, even if the theme requested none. A matching prefix
			// alone could belong to another loop.
			$links     = self::$more_links[ get_current_blog_id() ][ $post->ID ] ?? array();
			$links[''] = true;
			foreach ( array_keys( $links ) as $link ) {
				if ( $output === trim( force_balance_tags( $pieces[0] . $link ) ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Intercept only the actual loop document before shortcodes and blocks run. */
	public static function content( $content ) {
		$post = $GLOBALS['post'] ?? null;
		if ( ! $post instanceof \WP_Post || ! is_string( $content ) || '' === $content ||
			! IndexPatterns::possible( $post->post_content ) ||
			( $content !== $post->post_content && ! self::part( $post, $content ) ) ) {
			return $content;
		}
		if ( self::withheld( $post ) ) {
			return '';
		}
		if ( $content === $post->post_content && false !== stripos( $content, '[toggle_visibility' ) &&
			( ! shortcode_exists( 'toggle_visibility' ) || Indexing::shared() ) ) {
			return Excerpt::pages( array( $content ), $post )[0];
		}
		return $content;
	}

	/** An empty excerpt makes wp_trim_excerpt render the post at priority 10. */
	public static function beforeExcerpt( $excerpt, $post = null ) {
		if ( self::withheld( $post ) ) {
			return '<!-- sowb-withheld -->';
		}
		if ( is_string( $excerpt ) && $post instanceof \WP_Post &&
			( false !== strpos( $excerpt, SummarySource::OPEN ) || false !== strpos( $excerpt, 'wp:' ) ) &&
			self::contains( $post->post_content ) ) {
			$excerpt = Excerpt::article( $excerpt );
			// A deliberately empty summary must not fall back to the body.
			if ( '' === trim( $excerpt ) && false !== has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) ) {
				return '<!-- sowb-withheld -->';
			}
		}
		$host = $GLOBALS['post'] ?? null;
		if ( is_string( $excerpt ) && '' === trim( $excerpt ) && $post instanceof \WP_Post && $post->ID > 0 &&
			$host instanceof \WP_Post && $host->ID !== $post->ID &&
			class_exists( 'SiteOrigin_Premium_Plugin_Toggle_Visibility_Metabox', false ) &&
			false !== has_filter( 'get_the_excerpt', 'wp_trim_excerpt' ) && LegacyAccess::notice( $host ) ) {
			$summary = Excerpt::otherPost( $post );
			return '' === trim( $summary ) ? self::EMPTY_OTHER : $summary;
		}
		return $excerpt;
	}

	public static function excerpt( $excerpt, $post = null ) {
		if ( self::EMPTY_OTHER === $excerpt && $post instanceof \WP_Post && '' === trim( $post->post_excerpt ) ) {
			return '';
		}
		return self::withheld( $post ) || ( '<!-- sowb-withheld -->' === $excerpt && $post instanceof \WP_Post && self::contains( $post->post_content ) ) ? '' : $excerpt;
	}
}
