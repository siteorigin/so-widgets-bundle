<?php
/** Field callbacks supplied by a theme or plugin can resolve methods dynamically. */
defined( 'WP_CLI' ) && WP_CLI || exit;

final class SOWB_Test_Field_Callbacks {
	public function __call( $key, $parameters ) {
		return array( $key, $parameters );
	}

	public static function __callStatic( $key, $parameters ) {
		return array( $key, $parameters );
	}
}

( static function ( $check ) {
	$source = new SOWB_Test_Field_Callbacks();
	foreach ( array( array( $source, 'changed' ), array( get_class( $source ), 'changed' ), get_class( $source ) . '::changed' ) as $fn ) {
		$options = array(
			'type'     => 'text',
			'sanitize' => $fn,
		);
		$control = new SiteOrigin_Widget_Field_Text( 'distance', 'route-distance', 'route[distance]', $options );
		foreach ( array( 0, 'previous', false, null ) as $value ) {
			$check( array( 'changed', array( '12', $value ) ) === $control->sanitize( '12', array(), $value ), 'A dynamically provided sanitizer receives the previous value unchanged.' );
		}
		$widget  = new class( 'sow-walk-test', 'Trail', array(), array(), array( 'distance' => $options ) ) extends SiteOrigin_Widget {};
		$updated = $widget->update( array( 'distance' => '19' ), array( 'distance' => '13' ) );
		$check( array( 'changed', array( '19', '13' ) ) === $updated['distance'], 'Saving a widget invokes the same dynamic method.' );
	}
	foreach ( array( 'intval', Closure::fromCallable( 'intval' ) ) as $fn ) {
		$check( 12 === SiteOrigin_Widget_Field_Factory::filter_value( '12', $fn, 16 ), 'An old number is not a base conversion.' );
	}
	$check( 0 === SiteOrigin_Widget_Field_Factory::filter_value( 'piers', 'strcmp', 'piers' ), 'A required internal argument retains the old value.' );
	$attempts = 0;
	$fn       = static function () use ( &$attempts ) {
		++$attempts;
		throw new ReflectionException( 'Thrown inside a callback.' );
	};
	try {
		SiteOrigin_Widget_Field_Factory::filter_value( '10', $fn, 0 );
		$check( false, 'A provider error must reach its caller.' );
	} catch ( ReflectionException $error ) {
		$check( 1 === $attempts, 'An exception from the callback itself does not cause a retry.' );
	}
} )( $check );
