<?php

use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Bundle_Compatibility {
	public static function single() {
		static $compat;
		if ( ! $compat ) {
			$compat = new self();
		}
		return $compat;
	}

	public function __construct() {
		add_action( 'init', array( $this, 'init' ) );
		add_filter( 'siteorigin_panels_sanitize_version', array( $this, 'add_sanitize_version_signal' ) );
	}

	public function init() {
		SiteOrigin\Widgets\Indexing::register();
		SiteOrigin\Widgets\Builders::register();
		if ( apply_filters( 'siteorigin_widgets_load_cache_compatibility', true ) ) {
			foreach ( array( 'added', 'deleted' ) as $event ) {
				add_action( 'siteorigin_widgets_stylesheet_' . $event, array( $this, 'clear_page_cache' ) );
			}
			add_action( 'siteorigin_widgets_stylesheet_cleared', array( $this, 'clear_all_cache' ) );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			add_filter( 'woocommerce_format_content', array( $this, 'woocommerce_shop_page_content' ) );
		}
	}

	/** Increment the suffix if the persisted widget cleaning contract changes. */
	public function add_sanitize_version_signal( $version ) {
		return $version . ';sowb:2';
	}

	private function builders() {
		return array(
			'Beaver Builder'  => 'FLBuilderModel',
			'Elementor'       => 'Elementor\\Plugin',
			'Visual Composer' => 'Vc_Manager',
		);
	}

	public function get_active_builder() {
		foreach ( $this->builders() as $name => $class ) {
			if ( class_exists( $class, false ) ) {
				return array( 'name' => $name );
			}
		}
		return null;
	}

	public function is_builder_active( $builder ) {
		$name  = is_array( $builder ) ? ( $builder['name'] ?? '' ) : $builder;
		$class = $this->builders()[ Values::text( $name ) ] ?? null;
		return $class && class_exists( $class, false );
	}

	public function clear_page_cache( $name ) {
		if ( ! preg_match( '/-(\d+)(?:\.css)?$/D', basename( Values::text( $name ) ), $matches ) ) {
			return;
		}
		$id = absint( $matches[1] );
		if ( ! $id || ! get_post_status( $id ) ) {
			return;
		}
		clean_post_cache( $id );
		do_action( 'litespeed_purge_post', $id );
		do_action( 'wphb_clear_page_cache', $id );
		foreach ( array( 'w3tc_flush_post', 'rocket_clean_post' ) as $purge ) {
			if ( function_exists( $purge ) ) {
				$purge( $id );
			}
		}
	}

	public function clear_all_cache() {
		do_action( 'litespeed_purge_all' );
		do_action( 'wphb_clear_page_cache' );
		foreach ( array( 'w3tc_flush_all', 'rocket_clean_domain', 'rocket_clean_minify', 'breeze_varnish_purge_cache' ) as $purge ) {
			if ( function_exists( $purge ) ) {
				$purge();
			}
		}
	}

	public function woocommerce_shop_page_content( $content ) {
		static $rendering = false;
		if ( $rendering || ! function_exists( 'wc_get_page_id' ) || ! is_post_type_archive( 'product' ) ||
			is_search() || absint( get_query_var( 'paged' ) ) > 1 ) {
			return $content;
		}
		$id   = wc_get_page_id( 'shop' );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( ! $page || $page->post_status !== 'publish' || post_password_required( $page ) ) {
			return $content;
		}
		foreach ( parse_blocks( $page->post_content ) as $block ) {
			if ( $this->find_sowb_block( $block ) ) {
				$rendering = true;
				try {
					return do_blocks( $page->post_content );
				} finally {
					$rendering = false;
				}
			}
		}
		return $content;
	}

	public function find_sowb_block( $block ) {
		$pending = array( $block );
		while ( $pending ) {
			$item = array_pop( $pending );
			if ( strpos( Values::text( $item['blockName'] ?? '' ), 'sowb/' ) === 0 ) {
				return true;
			}
			foreach ( (array) ( $item['innerBlocks'] ?? array() ) as $child ) {
				if ( is_array( $child ) ) {
					$pending[] = $child;
				}
			}
		}
		return false;
	}
}
