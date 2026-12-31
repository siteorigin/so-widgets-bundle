<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Keep editor placeholders in their own HTML context when expanding a Hero frame. */
final class HeroButtons {
	const TOKEN = '[buttons]';

	/** A paragraph can contain inline controls, but never a div. */
	private static function inline( string $buttons ): string {
		$tokens = wp_html_split( $buttons );
		foreach ( $tokens as $index => $token ) {
			if ( $index % 2 ) {
				$tokens[ $index ] = preg_replace( '~^<(/?)div(?=[\s>])~i', '<$1span', $token );
			}
		}
		return Html::tag( 'span', array( 'class' => 'sow-hero-buttons' ), implode( '', $tokens ) );
	}

	/** Preserve the original alignment, classes and ID on a dedicated button line. */
	private static function line( string $opening, string $closing, string $buttons ): string {
		if ( ! preg_match( '~^<(p|h[1-6]|blockquote)(?=[\s>])~i', $opening, $tag ) ||
			! preg_match( '~^</' . $tag[1] . '\s*>$~iD', $closing ) ) {
			return '';
		}
		$wrapper = new \WP_HTML_Tag_Processor( '<div' . substr( $opening, strlen( $tag[0] ) ) );
		if ( ! $wrapper->next_tag( 'div' ) ) {
			return '';
		}
		$wrapper->add_class( 'sow-hero-buttons' );
		return $wrapper->get_updated_html() . $buttons . '</div>';
	}

	public static function insert( string $content, string $buttons ): string {
		if ( self::TOKEN === trim( $content ) ) {
			return str_replace( self::TOKEN, Html::wrap( 'sow-hero-buttons', $buttons ), $content );
		}
		$tokens = wp_html_split( $content );
		$skip   = 0;
		$inline = null;
		foreach ( $tokens as $index => $text ) {
			if ( $index % 2 ) {
				// Never insert links into an attribute, another link or a code sample.
				if ( preg_match( '~^<(/?)(?:a|button|code|pre|kbd|samp|textarea|script|style)(?=[\s>])~i', $text, $tag ) ) {
					$skip = max( 0, $skip + ( $tag[1] ? -1 : 1 ) );
				}
				continue;
			}
			if ( $skip || false === strpos( $text, self::TOKEN ) ) {
				continue;
			}
			if ( self::TOKEN === trim( $text ) ) {
				$line = self::line( $tokens[ $index - 1 ] ?? '', $tokens[ $index + 1 ] ?? '', $buttons );
				if ( '' !== $line ) {
					$tokens[ $index - 1 ] = '';
					$tokens[ $index ]     = $line;
					$tokens[ $index + 1 ] = '';
					continue;
				}
			}
			$inline           = $inline ?? self::inline( $buttons );
			$tokens[ $index ] = str_replace( self::TOKEN, $inline, $text );
		}
		return implode( '', $tokens );
	}
}
