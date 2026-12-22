<?php
/** In-process observers loaded only after cache-services.php confirms there are no real providers. */
defined( 'WP_CLI' ) && WP_CLI && defined( 'SOWB_LOCAL_CACHE_HANDLERS' ) || exit;

final class SOWB_Cache_Observer {
	public static $seen = array();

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

function w3tc_flush_post( $id ) {
	SOWB_Cache_Observer::add( 'w3', $id );
}

function w3tc_flush_all() {
	SOWB_Cache_Observer::add( 'w3' );
}

function run_litespeed_cache() {}

function breeze_varnish_purge_cache( $url ) {
	SOWB_Cache_Observer::add( 'breeze', $url );
}

function rocket_clean_post( $id ) {
	SOWB_Cache_Observer::add( 'rocket', $id );
}

function rocket_clean_domain() {
	SOWB_Cache_Observer::add( 'rocket' );
}

function rocket_clean_minify( $scope ) {
	SOWB_Cache_Observer::add( 'minify', $scope );
}

class Breeze_PurgeCache {
	public static function breeze_cache_flush( $objects = true, $posts = true, $html = false ) {
		SOWB_Cache_Observer::add( 'breeze', array( $objects, $posts, $html ) );
	}
}

class WP_Optimize {}
class WPO_Page_Cache {
	public static $available = true;

	public static function instance() {
		return self::$available ? new self() : null;
	}

	public function delete_single_post_cache( $id ) {
		SOWB_Cache_Observer::add( 'optimize', $id );
	}

	public function purge() {
		SOWB_Cache_Observer::add( 'optimize' );
	}
}

class Swift_Performance_Cache {
	public static function clear_post_cache( $id ) {
		SOWB_Cache_Observer::add( 'swift', $id );
	}

	public static function clear_all_cache() {
		SOWB_Cache_Observer::add( 'swift' );
	}
}

class_alias( 'SOWB_Cache_Observer', 'Hummingbird\WP_Hummingbird' );
