<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A browser supplies implied tags before Gutenberg reads the saved fallback.
 * Emit those tags at save time, leaving the editable widget instance alone.
 */
final class PortableStructure {
	public static function expand( string $html ): string {
		if ( ! self::needsTags( $html ) ) {
			return $html;
		}

		// The HTML API gained fragment serialization in WordPress 6.7.
		$fragment = is_callable( array( \WP_HTML_Processor::class, 'normalize' ) )
			? \WP_HTML_Processor::normalize( $html )
			: null;
		if ( $fragment === null ) {
			$fragment = self::explicitTags( $html );
		}
		return wp_kses( $fragment, 'post', sow_get_allowed_esc_url_protocols() );
	}

	/** Avoid changing quoting, entities or whitespace in ordinary markup. */
	private static function needsTags( string $html ): bool {
		if ( preg_match( '~<(?:table\b[^>]*|/(?:caption|colgroup|thead)\s*)>\s*<(?:tr|col)\b~i', $html ) ) {
			return true;
		}
		foreach ( array( 'p', 'li', 'dt', 'dd', 'th', 'td', 'tr', 'tbody', 'thead', 'tfoot', 'colgroup' ) as $tag ) {
			if ( stripos( $html, '<' . $tag ) !== false &&
				preg_match_all( '~<' . $tag . '(?:\s|>)~i', $html ) !== preg_match_all( '~</' . $tag . '\s*>~i', $html ) ) {
				return true;
			}
		}
		return false;
	}

	/** Complete common omissions on 6.6 and in fragments the HTML API cannot serialize. */
	private static function explicitTags( string $html ): string {
		$parts = wp_html_split( $html );
		if ( ! $parts ) {
			return $html;
		}
		$end_before = array(
			'p'        => 'address|article|aside|blockquote|details|div|dl|dt|dd|fieldset|figure|figcaption|footer|form|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|ul',
			'li'       => 'li',
			'dt'       => 'dt|dd',
			'dd'       => 'dt|dd',
			'colgroup' => 'colgroup|thead|tbody|tfoot|tr',
			'thead'    => 'tbody|tfoot',
			'tbody'    => 'tbody|tfoot',
			'tfoot'    => '',
			'tr'       => 'tr|tbody|tfoot',
			'td'       => 'td|th|tr|tbody|tfoot',
			'th'       => 'td|th|tr|tbody|tfoot',
		);
		$open       = array();
		$result     = '';
		foreach ( $parts as $part ) {
			if ( ! preg_match( '~^<(/?)([a-z][a-z0-9:-]*)(?:\s|/?>)~i', $part, $match ) ) {
				$result .= $part;
				continue;
			}
			$tag = strtolower( $match[2] );
			$end = (bool) $match[1];
			while ( $open && isset( $end_before[ end( $open ) ] ) ) {
				$name = end( $open );
				if ( $end ? $tag === $name : ! preg_match( '~^(?:' . $end_before[ $name ] . ')$~D', $tag ) ) {
					break;
				}
				$result .= '</' . array_pop( $open ) . '>';
			}
			if ( $end ) {
				if ( $tag === end( $open ) ) {
					array_pop( $open );
				}
			} else {
				if ( 'table' === end( $open ) && in_array( $tag, array( 'tr', 'col' ), true ) ) {
					$open[]  = $tag === 'col' ? 'colgroup' : 'tbody';
					$result .= '<' . end( $open ) . '>';
				}
				if ( ! preg_match( '~^(?:area|base|br|col|embed|hr|img|input|link|meta|param|source|track|wbr)$~D', $tag ) ) {
					$open[] = $tag;
				}
			}
			$result .= $part;
		}
		while ( $open && isset( $end_before[ end( $open ) ] ) ) {
			$result .= '</' . array_pop( $open ) . '>';
		}
		return $result;
	}
}
