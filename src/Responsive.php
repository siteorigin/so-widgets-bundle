<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Only the native, generated media rules are shared with the block preview. */
final class Responsive {
	private static $preview;

	public static function preview( callable $render ): array {
		$before        = self::$preview;
		self::$preview = array();
		try {
			$output = $render();
			return array( $output, implode( "\n", array_keys( self::$preview ) ) );
		} finally {
			self::$preview = $before;
		}
	}

	public static function size( $input, string $fallback = '780px' ): string {
		$size = Css::length( $input );
		return preg_match( '/^(?:0|(?:\d+(?:\.\d+)?|\.\d+)(?:px|em|rem))$/D', $size ) ? $size : $fallback;
	}

	public static function media( string $size, string $rules ) {
		if ( Context::portable() || self::size( $size, '' ) === '' || preg_match( '/[<>\\\\]|url\s*\(/i', $rules ) ) {
			return;
		}
		self::emit( $size, $rules );
	}

	/** Built-in selectors can contain child combinators. Call only with a validated size. */
	private static function emit( string $size, string $rules, bool $minimum = false ) {
		$block = ( $minimum ? '(min-width:' : '(max-width:' ) . $size . '){' . $rules . '}';
		if ( is_array( self::$preview ) ) {
			self::$preview[ '@media' . $block . '@container sowb-preview ' . $block ] = true;
		} else {
			Css::queue( '@media' . $block );
		}
	}

	public static function classes( string $kind, array $data ): string {
		if ( Context::portable() ) {
			return '';
		}
		$widget = Context::active();
		$size   = self::size( $data['_sow_breakpoint'] ?? ( $widget ? $widget->get_global_settings( 'responsive_breakpoint' ) : '' ) );
		if ( $size === '780px' ) {
			return '';
		}
		$name     = 'sow-' . $kind . '-breakpoint-' . str_replace( '.', '-', $size );
		$selector = '.' . $name;
		switch ( $kind ) {
			case 'contact':
				// Contact fields use the configured maximum width starting at this exact size.
				$selector .= '.sow-contact-form';
				$rules     = $selector . '.sow-labels-left .sow-form-field{flex-direction:row}' .
					$selector . '.sow-labels-right .sow-form-field{flex-direction:row-reverse}' .
					$selector . ' .sow-text-field{max-width:var(--sow-field-max,100%)}';
				$wide      = '(min-width:' . $size . '){' . $rules . '}';
				if ( is_array( self::$preview ) ) {
					$narrow = '(width < ' . $size . '){' .
						$selector . ':is(.sow-labels-left,.sow-labels-right) .sow-form-field{flex-direction:column}' .
						$selector . ' .sow-text-field{max-width:100%}}';
					self::$preview[ '@media' . $wide . '@container sowb-preview ' . $narrow ] = true;
				} else {
					Css::queue( '@media' . $wide );
				}
				return ' sow-size-custom ' . $name;
			case 'image':
				$rules = $selector . '.sow-image-fixed{--sow-fixed-height:auto}';
				break;
			case 'headline':
				$rules = $selector . '.sow-headline-container :is(.sow-headline,.sow-sub-headline,.decoration){text-align:var(--sow-mobile-align,var(--sow-align,inherit))}';
				break;
			case 'features':
				if ( Context::legacy() ) {
					// Both the narrow layout and the desktop edge correction
					// applied at the precise breakpoint in Widgets Bundle 1.x.
					self::emit(
						$size,
						$selector . '.sow-features-classic>.sow-feature-row-start{padding-left:0}' .
						$selector . '.sow-features-classic>.sow-feature-row-end{padding-right:0}',
						true
					);
				}
				$rules = $selector . '.sow-features-responsive{--sow-count:1;--sow-gap-y:var(--mobile-gap-y);--sow-gap-x:var(--mobile-gap-x);--sow-feature-width:100%;--sow-side-direction:column;--sow-bottom-direction:column-reverse;--sow-side-inset:20px;--sow-unset-direction:row;--sow-side-text:center;--sow-side-gap:var(--sow-icon-gap,0px);--sow-side-title:0px}' .
					$selector . '.sow-features-classic.sow-features-fixed{gap:var(--mobile-gap-y) var(--mobile-gap-x)}' .
					$selector . '.sow-features-spaced.sow-features-responsive .sow-feature-mobile-text :is(.sow-features-feature-title,.sow-features-feature-text:first-child>:first-child,' .
					'.sow-features-feature-text:first-child>:is(ol,ul):first-child>li:first-child,.sow-features-feature-content:empty+.sow-more-text){margin-top:0}';
				break;
			case 'author-box':
				$rules = $selector . '.sow-author-box{--sow-author-flow:column;--sow-author-align:center;--sow-author-items:center;--sow-author-display:block;--sow-author-end:center;--sow-avatar-gap:15px}';
				break;
			default:
				return '';
		}
		self::emit( $size, $rules );
		return ' sow-size-custom ' . $name;
	}

	/** Match the breakpoints used by the slider controls before scripts mount. */
	public static function slider( string $size ): string {
		$size = self::size( $size );
		if ( Context::portable() || $size === '780px' ) {
			return '';
		}
		$name  = 'sow-slide-breakpoint-' . str_replace( '.', '-', $size );
		$rules = ' .sow-slider-base.' . $name . ':not([data-ready]){' .
			'--sow-current-height:var(--sow-small-height,var(--sow-height,auto));' .
			'--sow-current-pad:var(--sow-small-pad,var(--sow-pad,0px));' .
			'--sow-current-inset:var(--sow-small-inset,var(--sow-inset,0px));' .
			'--sow-current-pad-top:var(--sow-small-pad-top,var(--sow-pad-top,0px));' .
			'--sow-small-layer:absolute}';
		self::media( $size, $rules );
		return ' sow-size-custom ' . $name;
	}

	public static function testimonials( array $settings ): string {
		$tablet  = self::size( $settings['responsive']['tablet']['width'] ?? '', '800px' );
		$mobile  = self::size( $settings['responsive']['mobile']['width'] ?? '', '480px' );
		$classic = Context::legacy();
		if ( Context::portable() || ! $classic && $tablet === '800px' && $mobile === '480px' ) {
			return '';
		}
		$name = 'sow-reviews-' . str_replace( '.', '-', $tablet . '-' . $mobile );
		foreach ( array(
			'tablet' => $tablet,
			'mobile' => $mobile,
		) as $device => $size ) {
			if ( $classic && ( '0' === $size || '0px' === $size ) ) {
				continue;
			}
			$selector = ( $classic ? '.sow-testimonials-classic.' : '.sow-testimonials-modern.' ) . $name;
			$rules    = $selector . '{--sow-current-cols:var(--sow-' . $device . '-cols);--sow-current-avatar:var(--sow-' . $device . '-avatar)';
			if ( $device === 'mobile' ) {
				$rules .= ';--sow-side-flow:column;--sow-user-width:100%;--sow-user-items:center;--sow-review-align:var(--sow-quote-align,center)';
				if ( $classic ) {
					$rules .= ';--sow-review-spacing:0 10px;--sow-review-end:30px;--sow-square-display:inline'
						. ';--sow-review-side:var(--sow-quote-gutter,0px);--sow-review-top:0;--sow-review-side-gap:15px'
						. ';--sow-review-profile:0 var(--sow-review-side) 15px'
						. ';--sow-review-image-wrap:100%;--sow-review-image-height:auto;--sow-review-square:var(--sow-avatar,0)';
				}
			}
			self::media( $size, $rules . '}' );
		}
		return ' sow-size-custom ' . $name;
	}
}
