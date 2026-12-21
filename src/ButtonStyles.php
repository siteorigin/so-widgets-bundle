<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Share the presentation contract between the four widgets that render buttons. */
final class ButtonStyles {
	public static function variables( array $data ): array {
		$widget = Context::active();
		if ( ! $widget ) {
			return array();
		}
		$vars = $widget->get_less_variables( $data );
		return (array) apply_filters( 'siteorigin_widgets_less_variables_' . $widget->id_base, $vars, $data, $widget ) + $vars;
	}

	/**
	 * Theme stops use the selected hover color and retain its alpha channel.
	 * Highlights are bounded before the lower border is shaded.
	 */
	public static function classic( array $style, string $theme, bool $hover ): array {
		$base              = $style['--sow-bg'] ?: '#41a9d5';
		$active            = $style['--sow-active-bg'] ?: $base;
		$style['--sow-bg'] = $base;
		if ( $theme === 'atom' ) {
			$style['--sow-shade'] = Css::lightness( $base, -10 );
			if ( $hover ) {
				$style['--sow-active-bg']     = Css::lightness( $active, 2 );
				$style['--sow-active-shade']  = Css::lightness( $active, -8 );
				$style['--sow-active-border'] = implode(
					' ',
					array(
						Css::lightness( $active, 4 ),
						$style['--sow-active-bg'],
						Css::lightness( $style['--sow-active-bg'], -3 ) ?: Css::lightness( $active, -1 ),
					)
				);
			}
		} elseif ( $theme === 'flat' && $hover ) {
			$style['--sow-active-bg']     = Css::lightness( $active, 4 );
			$style['--sow-active-border'] = $style['--sow-active-bg'];
		}
		if ( ! $hover ) {
			unset( $style['--sow-active-bg'], $style['--sow-active-text'] );
		}
		return $style;
	}

	/** A network may specify only its icon, leaving link colors to the theme. */
	public static function social( array $style, string $theme ): array {
		$base               = $style['--sow-bg'];
		$active             = $style['--sow-active-bg'] ?: $base;
		$style['--sow-pad'] = $style['padding'];
		unset( $style['padding'] );
		switch ( $theme ) {
			case 'wire':
				$style['--sow-active-text']   = $style['--sow-active-text'] ?: $style['--sow-text'] ?: $base;
				$style['--sow-text']          = $base ?: $style['--sow-text'];
				$style['--sow-border']        = $style['--sow-border'] ?: $base;
				$style['--sow-active-border'] = $style['--sow-active-border'] ?: $style['--sow-border'];
				$style['--sow-active-bg']     = $active;
				unset( $style['--sow-bg'] );
				break;
			case 'flat':
				$style['--sow-border']        = $base;
				$style['--sow-active-border'] = $active;
				break;
			case 'atom':
				$style['--sow-shade']         = Css::lightness( $base, -10 );
				$style['--sow-active-bg']     = Css::lightness( $active, 2 );
				$style['--sow-active-shade']  = Css::lightness( $active, -8 );
				$style['--sow-border']        = self::edge( $base, 0 );
				$style['--sow-active-border'] = self::edge( $active, 2 );
				break;
		}
		return $style;
	}

	private static function edge( string $base, int $light ): string {
		if ( $base === '' ) {
			return '';
		}
		return implode(
			' ',
			array(
				Css::lightness( $base, $light - 13 ),
				Css::lightness( $base, $light - 15 ),
				Css::lightness( $base, $light - 18 ),
			)
		);
	}

	/** Return the same class for every instance sharing this media query. */
	public static function responsive( array $vars, string $kind ): string {
		$breakpoint = Css::length( $vars['responsive_breakpoint'] ?? '' );
		if ( $breakpoint === '780px' || ! preg_match( '/^\d+(?:\.\d+)?(?:px|em|rem)?$/D', $breakpoint ) ) {
			return '';
		}
		$class = 'sow-controls-' . sanitize_html_class( str_replace( '.', '-', $breakpoint ) );
		$s     = '.' . $class;
		switch ( $kind ) {
			case 'grid':
				$rules = $s . '.sow-buttons-grid{grid-template-columns:repeat(var(--sow-mobile-cols,1),minmax(var(--sow-button-track-min,0),1fr));gap:var(--sow-mobile-gap,var(--sow-gap,1em));justify-items:var(--sow-mobile-align,center)}';
				break;
			case 'cta':
				$rules = $s . '.sow-cta-base:is([data-mobile=above],[data-mobile=below]) .sow-cta-wrapper{flex-direction:var(--sow-mobile-direction);text-align:center}' .
					$s . '.sow-cta-base:is([data-mobile=above],[data-mobile=below]) .sow-cta-text{flex:auto}';
				if ( Context::legacy() ) {
					$rules .= $s . '.sow-cta-classic{--sow-cta-side:0px}' .
						$s . '.sow-cta-classic:is([data-mobile=above],[data-mobile=below]){--sow-cta-width:100%;--sow-cta-top:0px;--sow-cta-spacing:1em;--sow-cta-align:center;--sow-cta-bottom:0px}';
				}
				break;
			default:
				$rules = $s . ':is(.ow-button-base,.social-media-button-container){text-align:var(--sow-mobile-align,var(--sow-align,inherit))}' .
					$s . '.ow-button-base .sowb-button{width:var(--sow-mobile-width,auto)}';
		}
		Responsive::media( $breakpoint, $rules );
		return ' sow-controls-custom ' . $class;
	}

	/** Allow display and accessibility attributes from the PHP extension filter. */
	public static function link( array $source ): array {
		$output = array();
		foreach ( $source as $name => $value ) {
			if ( $name === 'class' ) {
				$items           = is_array( $value ) ? $value : preg_split( '/\s+/', Values::text( $value ) );
				$output['class'] = array_filter( $items, 'is_scalar' );
			} elseif ( $name === 'id' ) {
				$output['id'] = sanitize_html_class( Values::text( $value ) );
			} elseif ( $name === 'download' ) {
				$output['download'] = $value === null || $value === true ? true : sanitize_file_name( Values::text( $value ) );
			} elseif ( $name === 'target' && in_array( $value, array( '_blank', '_self', '_parent', '_top' ), true ) ) {
				$output['target'] = $value;
			} elseif ( is_string( $name ) && preg_match( '/^(?:rel|title|role|lang|hreflang|aria-[a-z0-9_-]+|data-[a-z0-9_-]+)$/D', $name ) ) {
				$output[ $name ] = Values::text( $value );
			}
		}
		if ( ( $output['target'] ?? '' ) === '_blank' ) {
			$rel           = preg_split( '/\s+/', $output['rel'] ?? '', -1, PREG_SPLIT_NO_EMPTY );
			$output['rel'] = implode( ' ', array_unique( array_merge( array( 'noopener', 'noreferrer' ), array_diff( $rel, array( 'opener' ) ) ) ) );
		}
		return $output;
	}

	public static function font( array $vars, string $name, string $family = '' ): array {
		$type    = Values::text( $vars[ $name . $family ] ?? '' );
		$weight  = Values::text( $vars[ $name . '_weight' ] ?? '' );
		$style   = Values::text( $vars[ $name . '_style' ] ?? '' );
		$variant = $weight;
		if ( $style === 'italic' && strpos( $weight, 'italic' ) === false ) {
			$variant .= 'italic';
		}
		if ( $type && strpos( $type, ':' ) === false && $variant && preg_match( '/^([1-9]00)?(italic)?$/D', $variant ) ) {
			$type .= ':' . $variant;
		}
		$font = Css::font( $type );
		if ( preg_match( '/^([1-9]00|bold|normal)?(italic)?$/D', $weight, $parts ) ) {
			$font['font-weight'] = $parts[1] ?? '';
			$font['font-style']  = Css::keyword( $style, array( 'italic', 'normal', 'oblique' ), $parts[2] ?? '' );
		}
		return $font;
	}
}
