<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Read conditional text from the requested source before a list or core splits it. */
final class SummarySource {
	const OPEN = '[toggle_visibility';
	const END  = '[/toggle_visibility]';

	/** A third party can register an unrelated handler under this name. */
	private static function owned(): bool {
		$owner = $GLOBALS['shortcode_tags']['toggle_visibility'] ?? null;
		return null === $owner || ( is_array( $owner ) && 'shortcode' === ( $owner[1] ?? null ) &&
			( $owner[0] instanceof \SiteOrigin_Premium_Plugin_Toggle_Visibility || $owner[0] instanceof \SiteOrigin\Premium\Visibility ) );
	}

	private static function possible( string $text ): bool {
		return false !== strpos( $text, self::OPEN ) && false !== strpos( $text, self::END );
	}

	/** Plain labels can reach the original shortcode parser after HTML escaping. */
	public static function legacyAttributes( $values, $defaults = array(), $input = array() ) {
		$owner = $GLOBALS['shortcode_tags']['toggle_visibility'] ?? null;
		if ( ! is_array( $values ) || ! is_array( $owner ) || 'shortcode' !== ( $owner[1] ?? null ) ||
			! ( $owner[0] instanceof \SiteOrigin_Premium_Plugin_Toggle_Visibility ) ) {
			return $values;
		}
		$post = $GLOBALS['post'] ?? null;
		if ( ! Context::active() && ( ! $post instanceof \WP_Post || ! WidgetDocuments::contains( $post->post_content ) ) ) {
			return $values;
		}
		foreach ( array( 'logged', 'display', 'roles' ) as $field ) {
			$raw = $values[ $field ] ?? null;
			if ( ! is_string( $raw ) || ( isset( $input[ $field ] ) && $input[ $field ] !== $raw ) || ! preg_match( '/^(?:&|[“”‘’])/u', $raw ) ) {
				continue;
			}
			$value = self::quotes( $raw );
			if ( '"' !== $value[0] && "'" !== $value[0] ) {
				continue;
			}
			if ( 'roles' === $field && is_array( $input ) ) {
				// Shortcode parsing splits an entity-quoted list on whitespace.
				// Rejoin adjacent roles only, never subsequent named attributes.
				$list = false;
				foreach ( $input as $name => $part ) {
					if ( ! $list ) {
						$list = 'roles' === $name;
						continue;
					}
					if ( ! is_int( $name ) || ! is_string( $part ) || ',' !== substr( $value, -1 ) ) {
						break;
					}
					$next = self::quotes( $part );
					if ( ! preg_match( '/^[\w.-]+(?:,[\w.-]+)*[,\x22\x27]?$/D', $next ) ) {
						break;
					}
					$value .= ' ' . $next;
				}
			}
			if ( strlen( $value ) >= 2 && $value[0] === substr( $value, -1 ) ) {
				$values[ $field ] = substr( $value, 1, -1 );
			}
		}
		return $values;
	}

	private static function quotes( string $text ): string {
		return str_replace( array( '“', '”', '‘', '’' ), array( '"', '"', "'", "'" ), html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Read a prospective SEO source without invoking content or provider filters. */
	public static function conditional( string $text ): bool {
		return self::possible( $text ) && self::owned() && (bool) self::ranges( $text );
	}

	/** Check an Editor field for unrelated conditions outside complete shortcode pairs. */
	public static function outside( string $text ): string {
		if ( ! self::possible( $text ) ) {
			return $text;
		}
		$content = '';
		$cursor  = 0;
		foreach ( self::ranges( $text ) as $range ) {
			$content .= substr( $text, $cursor, $range[0] - $cursor );
			$cursor   = $range[1];
		}
		return $content . substr( $text, $cursor );
	}

	/** Use the active provider's public contract, including for non-widget articles in a list. */
	public static function article( string $source, bool $full = false ): string {
		if ( false !== has_filter( 'siteorigin_premium_summary_source' ) ) {
			$public = apply_filters( 'siteorigin_premium_summary_source', $source, $full ? 'full' : 'summary' );
			$source = is_string( $public ) ? $public : '';
		}
		if ( ! self::possible( $source ) || ! self::owned() ) {
			return $source;
		}
		return $full ? self::pages( array( $source ), true )[0] : self::outside( $source );
	}

	/** Do not run inner shortcodes after their original owner was disabled. */
	public static function prose( string $source ): string {
		if ( ! self::possible( $source ) || ! self::owned() ) {
			return $source;
		}
		$live = Html::live() && ! Indexing::shared();
		if ( $live && shortcode_exists( 'toggle_visibility' ) && false === strpos( $source, '<!--more' ) ) {
			return $source;
		}
		return self::pages( array( $source ), $live )[0];
	}

	/**
	 * WordPress slices <!--nextpage--> before the_content. Match complete
	 * pairs in the combined source, then apply each range to its original
	 * page keys. Preserve a More cut without making its private label public.
	 */
	public static function pages( array $pages, bool $live ): array {
		if ( ! self::owned() || ! $pages ) {
			return $pages;
		}
		foreach ( $pages as $text ) {
			if ( ! is_string( $text ) ) {
				return $pages;
			}
		}
		$active = $live && shortcode_exists( 'toggle_visibility' );
		$source = implode( "\n", $pages );
		if ( ! self::possible( $source ) || ( $active && 1 === count( $pages ) && false === strpos( $source, '<!--more' ) ) ) {
			return $pages;
		}

		return self::fragments( $pages, $source, self::ranges( $source ), $active );
	}

	/**
	 * Removing a block can orphan a shortcode tag and vice versa. If exactly
	 * one end of an owned pair would be removed, omit the whole pair. An
	 * intact outer pair remains available to its registered reader.
	 */
	public static function exclude( array $pages, array $blocks ): array {
		$source = implode( "\n", $pages );
		if ( self::possible( $source ) && self::owned() ) {
			$pairs  = self::ranges( $source );
			$next   = 0;
			$merged = array();
			foreach ( $blocks as $block ) {
				list( $from, $to ) = $block;
				while ( isset( $pairs[ $next ] ) && $pairs[ $next ][0] < $to ) {
					list( $left, $right ) = $pairs[ $next ];
					if ( $left < $from && $right > $to ) {
						break;
					}
					++$next;
					if ( $right > $from ) {
						$from = min( $from, $left );
						$to   = max( $to, $right );
					}
				}
				// One shortcode can cross several consecutive hidden blocks.
				while ( $merged && end( $merged )[1] >= $from ) {
					$prior = array_pop( $merged );
					$from  = min( $from, $prior[0] );
					$to    = max( $to, $prior[1] );
				}
				$merged[] = array( $from, $to );
			}
			$blocks = $merged;
		}
		return self::fragments( $pages, $source, $blocks, false );
	}

	private static function fragments( array $pages, string $source, array $regions, bool $active ): array {
		$first  = 0;
		$offset = 0;
		foreach ( $pages as $key => $page ) {
			if ( ! isset( $regions[ $first ] ) ) {
				break;
			}
			if ( '' === $page ) {
				++$offset;
				continue;
			}
			$end     = $offset + strlen( $page );
			$visible = '';
			$cursor  = $offset;
			while ( isset( $regions[ $first ] ) && $regions[ $first ][0] < $end ) {
				list( $start, $limit ) = $regions[ $first ];
				$from                  = max( $offset, $start );
				$to                    = min( $end, $limit );
				$visible              .= substr( $source, $cursor, $from - $cursor );
				$fragment              = substr( $source, $from, $to - $from );
				if ( $active ) {
					// Allow the registered reader to decide for each page,
					// including either side of a Read More link.
					$opening  = $regions[ $first ][2];
					$balanced = ( $start < $from ? $opening : '' ) . $fragment . ( $to < $limit ? self::END : '' );
					$visible .= preg_replace_callback(
						'~<!--more.*?-->~',
						static function () use ( $opening ) {
							return self::END . '<!--more-->' . $opening;
						},
						$balanced
					);
				} elseif ( false !== strpos( $fragment, '<!--more' ) && preg_match( '~<!--more.*?-->~', $fragment ) ) {
					$visible .= '<!--more-->';
				}
				$cursor = $to;
				if ( $limit > $end ) {
					break;
				}
				++$first;
			}
			$pages[ $key ] = $visible . substr( $source, $cursor, $end - $cursor );
			$offset        = $end + 1;
		}
		return $pages;
	}

	/** Ignore block attributes and literal examples. Keep only outermost matched ranges. */
	private static function ranges( string $source ): array {
		$stack   = array();
		$ranges  = array();
		$example = 0;
		$base    = 0;
		foreach ( wp_html_split( $source ) as $index => $part ) {
			$start = $base;
			$base += strlen( $part );
			if ( $index % 2 ) {
				if ( preg_match( '~^<(/?)(?:pre|code|kbd|samp|textarea|script|style)\b~i', $part, $tag ) ) {
					$example = max( 0, $example + ( $tag[1] ? -1 : 1 ) );
				}
				continue;
			}
			if ( $example || ! preg_match_all( '~\[/?toggle_visibility(?=[\s/\]])[^\]]*+\]~', $part, $found, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			foreach ( $found[0] as $match ) {
				list( $tag, $pos ) = $match;
				$pos              += $start;
				$finish            = $pos + strlen( $tag );
				$left              = $pos > 0 && '[' === $source[ $pos - 1 ];
				$right             = isset( $source[ $finish ] ) && ']' === $source[ $finish ];
				if ( self::END === $tag ) {
					if ( $left || ! $stack ) {
						continue;
					}
					list( $at, $opening, $escaped, $keep ) = array_pop( $stack );
					while ( count( $ranges ) > $keep ) {
						array_pop( $ranges );
					}
					if ( ! $escaped || ! $right ) {
						$ranges[] = array( $at, $finish, $opening );
					}
				} elseif ( '/' !== $tag[1] && ! ( $left && $right ) && ! preg_match( '~/\s*\]$~', $tag ) ) {
					$stack[] = array( $pos, $tag, $left, count( $ranges ) );
				}
			}
		}
		return $ranges;
	}
}
