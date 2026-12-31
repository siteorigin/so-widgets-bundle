<?php
/** In-process observers loaded only after cache-services.php confirms there are no real providers. */
defined( 'WP_CLI' ) && WP_CLI && defined( 'SOWB_LOCAL_CACHE_HANDLERS' ) || exit;

final class SOWB_Cache_Observer {
	public static $seen         = array();
	public static $domainResult = true;

	public static function add( $call, $arg = null ) {
		self::$seen[ $call ][] = $arg;
	}

	public static function take() {
		$seen       = self::$seen;
		self::$seen = array();
		ksort( $seen );
		return $seen;
	}
}

function rocket_clean_post( $id ) {
	SOWB_Cache_Observer::add( 'rocket', $id );
}

function rocket_clean_domain() {
	SOWB_Cache_Observer::add( 'rocket' );
	return SOWB_Cache_Observer::$domainResult;
}

function rocket_clean_minify( $scope ) {
	SOWB_Cache_Observer::add( 'minify', $scope );
}
