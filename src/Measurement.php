<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate the classic pair of inputs and the block editor's single CSS value. */
final class Measurement {
	const STANDARD  = array( 'px', '%', 'in', 'cm', 'mm', 'em', 'rem', 'pt', 'pc', 'ex', 'ch', 'vw', 'vh', 'vmin', 'vmax' );
	const SUPPORTED = array( 'svh', 'lvh', 'dvh', 'cqw', 'lh' );

	/** Field definitions can exclude a unit or specify their own order. */
	public static function units( array $field ): array {
		$list    = is_array( $field['units'] ?? null ) ? $field['units'] : siteorigin_widgets_get_measurements_list();
		$units   = array_filter( (array) $list, 'is_string' );
		$allowed = array_intersect( $units, array_merge( self::STANDARD, self::SUPPORTED ) );
		return $allowed ? array_values( array_unique( $allowed ) ) : self::STANDARD;
	}

	/**
	 * A rendered selector wins on a direct field submission. Stored widget
	 * arrays can carry a stale selector, so a complete length wins there.
	 */
	public static function parts( $value, array $field, $selector = null, bool $posted = false ): array {
		$units   = self::units( $field );
		$raw     = trim( Values::text( $value ) );
		$parts   = array();
		$default = array();
		$number  = preg_match( '/^(-?(?:\d+|\d*\.\d+))([a-z]+|%)?$/iD', $raw, $parts );
		preg_match( '/^-?(?:\d+|\d*\.\d+)([a-z]+|%)$/iD', Values::text( $field['default'] ?? '' ), $default );
		$suffix    = strtolower( $parts[2] ?? '' );
		$requested = $posted ? array( $selector, $suffix ) : array( $suffix, $selector );
		$unit      = $units[0];
		foreach ( array_merge( $requested, array( $default[1] ?? '', $field['default_unit'] ?? '', $field['unit'] ?? '' ) ) as $entry ) {
			if ( in_array( $entry, $units, true ) || ( empty( $field['units'] ) && in_array( $entry, self::SUPPORTED, true ) ) ) {
				$unit = $entry;
				break;
			}
		}
		return array( $number ? $parts[1] : $raw, $unit, (bool) $number );
	}

	public static function clean( $value, array $field, $selector = null, bool $posted = false ): string {
		$count = (int) Values::number( $field['max_lengths'] ?? 1, 1, 4, 1 );
		$raw   = trim( Values::text( $value ) );
		if ( '' === $raw || $count > 1 ) {
			return Css::length( $raw, $count );
		}
		// Reject unsupported suffixes. Do not turn arbitrary strings into zero.
		$valid = Css::length( is_numeric( $raw ) && (float) $raw === 0.0 ? '0' : $raw );
		if ( '' === $valid || ( ! $posted && ! is_numeric( $raw ) ) ) {
			return $valid;
		}
		list( $number, $unit, $numeric ) = self::parts( $raw, $field, $selector, $posted );
		if ( ! $numeric || ( ! $posted && '0' === $raw && ! $selector ) ) {
			return $valid;
		}
		// Keep exact decimals and explicit zero without a lossy float cast.
		if ( $posted ) {
			$number = preg_replace( '/^(-?)\./', '${1}0.', $number );
		}
		return Css::length( $number . $unit );
	}
}
