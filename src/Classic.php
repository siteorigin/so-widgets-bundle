<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Form defaults describe a newly inserted widget. The released frontend also
 * accepted sparse instances whose omitted style options had older defaults.
 * Apply those to a render-only copy before the common schema is expanded.
 */
final class Classic {
	public static function design( string $slug, array $data ): array {
		switch ( $slug ) {
			case 'button':
				return self::button( $data );
			case 'cta':
				if ( isset( $data['button'] ) ) {
					$data['button'] = self::button( Legacy::upgrade( 'button', Values::data( $data['button'] ) ) );
				}
				break;
			case 'button-grid':
				foreach ( $data['buttons'] ?? array() as $key => $item ) {
					if ( isset( $item['widget'] ) ) {
						$button                            = Legacy::upgrade( 'button', Values::data( $item['widget'] ) );
						$data['buttons'][ $key ]['widget'] = self::button( $button, true );
					}
				}
				break;
		}
		return $data;
	}

	private static function button( array $data, bool $grid = false ): array {
		$design = Values::data( $data['design'] ?? array() );
		if ( empty( $design['theme'] ) ) {
			$design['theme'] = 'atom';
		}
		if ( ! $grid ) {
			$design['align']        = Css::align( $design['align'] ?? '', 'inherit' );
			$design['mobile_align'] = Css::align( $design['mobile_align'] ?? '', $design['align'] );
		}
		if ( is_numeric( $design['rounding'] ?? '' ) ) {
			$design['rounding'] .= 'em';
		}
		$data['design'] = $design + array( 'hover' => false );
		return $data;
	}
}
