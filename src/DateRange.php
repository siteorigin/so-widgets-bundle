<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** The standalone picker and the nested posts selector have separate storage contracts. */
final class DateRange {
	public static function mode( array $field ): string {
		return Values::choices( $field['date_type'] ?? '', array( 'specific', 'relative' ) );
	}

	private static function date( $input ): string {
		if ( preg_match( '/^([0-9]{4})-([0-9]{1,2})-([0-9]{1,2})$/D', trim( Values::text( $input ) ), $parts ) ) {
			list( , $year, $month, $day ) = array_map( 'intval', $parts );
			if ( checkdate( $month, $day, $year ) ) {
				return sprintf( '%04d-%02d-%02d', $year, $month, $day );
			}
		}
		return '';
	}

	public static function clean( $input, string $mode ) {
		if ( '' === $mode ) {
			return Values::safeTree( $input );
		}
		if ( '' === $input || null === $input ) {
			return '';
		}
		$data  = Values::data( $input );
		$range = array();
		if ( 'specific' === $mode ) {
			foreach ( array(
				'after'  => 'from',
				'before' => 'to',
			) as $key => $alias ) {
				if ( array_key_exists( $key, $data ) || isset( $data[ $alias ] ) ) {
					$range[ $key ] = self::date( $data[ $key ] ?? $data[ $alias ] ?? '' );
				}
			}
		} elseif ( $data ) {
			$units = array( 'days', 'weeks', 'months', 'years' );
			foreach ( array( 'from', 'to' ) as $key ) {
				$item          = Values::data( $data[ $key ] ?? null );
				$range[ $key ] = array(
					'value' => (int) Values::number( $item['value'] ?? 0, 0, 9999, 0 ),
					'unit'  => Values::choices( $item['unit'] ?? '', $units, 'days' ),
				);
			}
		}
		if ( ! $range ) {
			return is_string( $input ) ? '' : array();
		}
		return is_string( $input ) ? wp_json_encode( $range ) : $range;
	}
}
