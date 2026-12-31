<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Project a widget post before WordPress flattens an excerpt or shows one
 * page of a longer article. Never change the WP_Post or its editor source.
 */
final class Excerpt {
	private static $reading = array();

	/** A second loop must not trigger the current page's legacy content notice. */
	public static function otherPost( \WP_Post $post ): string {
		$key = get_current_blog_id() . ':' . $post->ID;
		if ( isset( self::$reading[ $key ] ) ) {
			return '';
		}
		self::$reading[ $key ] = true;
		try {
			return DocumentScope::review(
				static function () use ( $post ) {
					$source = get_post( $post->ID );
					if ( ! $source || ! WidgetDocuments::available( $source ) ) {
						return '';
					}
					// Keep core's explicit post, More marker, block allowlist,
					// footnotes and word limit. Do not call the loop content filter.
					$body = self::project(
						array( get_the_content( '', false, $source ) ),
						true,
						static function ( $name, $attrs ) {
							return Audience::guarded( $attrs ) || ( 0 === strpos( $name, 'sowb/' ) && Audience::restricted( $attrs ) );
						}
					)[0];
					$text = excerpt_remove_blocks( strip_shortcodes( $body ) );
					if ( function_exists( 'excerpt_remove_footnotes' ) ) {
						$text = excerpt_remove_footnotes( $text );
					}
					$text = preg_replace( '~</(?:p|div|article|li|dt|dd|h[1-6]|td|figcaption|blockquote)>|<br\s*/?>~i', ' ', $text );
					return wp_trim_words( $text, max( 0, (int) apply_filters( 'excerpt_length', 55 ) ), apply_filters( 'excerpt_more', ' [&hellip;]' ) );
				},
				''
			);
		} finally {
			unset( self::$reading[ $key ] );
		}
	}

	public static function pages( $pages, $post ) {
		if ( ! $post instanceof \WP_Post || ! is_array( $pages ) || ! $pages ||
			! IndexPatterns::possible( $post->post_content ) ) {
			return $pages;
		}
		$source     = $post->post_content;
		$live       = ! Indexing::shared() && ! doing_filter( 'get_the_excerpt' );
		$shortcodes = false !== strpos( $source, SummarySource::OPEN ) && ( ! $live || ! shortcode_exists( 'toggle_visibility' ) ||
			count( $pages ) > 1 || false !== strpos( $source, '<!--more' ) );
		$settings   = false !== strpos( $source, 'siteoriginPremium' ) || false !== strpos( $source, '\u' );
		$visibility = false !== strpos( $source, 'blockVisibility' ) || false !== strpos( $source, '\u' );
		if ( ! $visibility && ! $settings && ! $shortcodes ) {
			return $pages;
		}

		// Page Builder handles the Layout documents. Premium also projects
		// its own block rules, when enabled, ahead of this filter.
		if ( false !== has_filter( 'content_pagination', array( 'SiteOrigin\Panels\DocumentAccess', 'excerptPages' ) ) &&
			is_callable( array( 'SiteOrigin\Panels\Sources', 'hasLayout' ) ) && \SiteOrigin\Panels\Sources::hasLayout( $source ) ) {
			return $pages;
		}
		if ( ! Indexing::shared() && doing_filter( 'get_the_excerpt' ) &&
			false !== has_filter( 'content_pagination', array( 'SiteOrigin\Premium\Visibility', 'excerptPages' ) ) ) {
			$settings = false;
		}
		if ( ( ! $visibility && ! $settings && ! $shortcodes ) || ! WidgetDocuments::contains( $source ) ) {
			return $pages;
		}
		if ( WidgetDocuments::withheld( $post ) ) {
			return array_fill_keys( array_keys( $pages ), '' );
		}

		$shared = Indexing::shared();
		return self::project(
			$pages,
			$shortcodes,
			static function ( $name, $attrs ) use ( $settings, $shared ) {
				$rule = $attrs['siteoriginPremium'] ?? null;
				return Audience::hidden( $attrs ) ||
					( $settings && $rule && ( $shared ? Audience::conditional( $rule ) : ! Audience::permitted( $name, $rule ) ) );
			},
			$live
		);
	}

	/** Blog and Recent Posts may summarize an article with no widget of its own. */
	public static function article( string $source, bool $full = false ): string {
		$live   = $full && ! Indexing::shared() && ! Context::isPreview();
		$source = SummarySource::article( $source, $live );
		if ( false === strpos( $source, 'wp:' ) || ( false === strpos( $source, 'siteoriginPremium' ) &&
			false === strpos( $source, 'blockVisibility' ) && false === strpos( $source, '\u' ) && false === strpos( $source, 'wp:sowb/' ) ) ) {
			return $source;
		}
		return self::project(
			array( $source ),
			false,
			static function ( $name, $attrs ) use ( $live ) {
				if ( $live ) {
					return Audience::hidden( $attrs ) || ! Audience::permitted( $name, $attrs['siteoriginPremium'] ?? null );
				}
				return Audience::guarded( $attrs ) || ( 0 === strpos( $name, 'sowb/' ) && Audience::restricted( $attrs ) );
			}
		)[0];
	}

	/** The editing account cannot grant access to a shared search result. */
	public static function shared( string $source, bool $widgets_only = false ): string {
		$shortcodes = ! $widgets_only && false !== stripos( $source, 'toggle_visibility' );
		$settings   = false !== strpos( $source, 'siteoriginPremium' ) || false !== strpos( $source, '\u' ) ||
			false !== strpos( $source, 'blockVisibility' ) || false !== strpos( $source, 'disable_' ) || false !== strpos( $source, 'toggle_' );
		if ( ( ! $settings && ! $shortcodes ) || ! WidgetDocuments::contains( $source ) ) {
			return $source;
		}
		return self::project(
			array( $source ),
			$shortcodes,
			static function ( $name, $attrs ) use ( $widgets_only ) {
				if ( 0 === strpos( $name, 'sowb/' ) ) {
					// A provider can disappear before an indexer reads the previous preview.
					return Audience::hidden( $attrs ) || Audience::restricted( $attrs );
				}
				return ! $widgets_only && Audience::guarded( $attrs );
			}
		)[0];
	}

	private static function project( array $pages, bool $shortcodes, callable $withhold, bool $live = false ): array {
		if ( $shortcodes ) {
			$pages = SummarySource::pages( $pages, $live );
		}
		$blocks = 0;
		foreach ( $pages as $key => $page ) {
			if ( ! is_string( $page ) ) {
				continue;
			}
			$result = '';
			$offset = 0;
			// Across nextpage markers, retain the nesting depth of the
			// protected region until its own closing delimiter appears.
			foreach ( BlockContent::delimiters( $page ) as $token ) {
				list( $kind, $name, $attrs, $at, $length ) = $token;
				if ( $blocks ) {
					$result .= self::breaks( $page, $offset, $at - $offset );
					if ( 'block-opener' === $kind ) {
						++$blocks;
					} elseif ( 'block-closer' === $kind ) {
						--$blocks;
					}
				} else {
					$result .= substr( $page, $offset, $at - $offset );
					if ( 'block-closer' !== $kind && $withhold( $name, $attrs ) ) {
						$blocks = 'block-opener' === $kind ? 1 : 0;
					} else {
						$result .= substr( $page, $at, $length );
					}
				}
				$offset = $at + $length;
			}
			$pages[ $key ] = $result . ( $blocks ? self::breaks( $page, $offset, strlen( $page ) - $offset ) : substr( $page, $offset ) );
		}
		return $pages;
	}

	/** Keep the original teaser boundary even when its label belonged to a denied Group. */
	private static function breaks( string $page, int $at, int $length ): string {
		return $length && preg_match( '~<!--more.*?-->~', substr( $page, $at, $length ) ) ? '<!--more-->' : '';
	}
}
