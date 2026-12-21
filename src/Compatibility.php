<?php

use SiteOrigin\Widgets\Values;
use SiteOrigin\Widgets\Context;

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
		add_filter( 'siteorigin_widgets_template_variables_lsow-tabs', array( $this, 'empty_tab_collections' ) );
		add_filter( 'siteorigin_widgets_slider_attr', array( $this, 'amp_slider' ) );
		if ( apply_filters( 'siteorigin_widgets_load_cache_compatibility', true ) ) {
			foreach ( array( 'added', 'deleted' ) as $event ) {
				add_action( 'siteorigin_widgets_stylesheet_' . $event, array( $this, 'clear_page_cache' ) );
			}
			add_action( 'siteorigin_widgets_stylesheet_cleared', array( $this, 'clear_all_cache' ) );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			add_filter( 'woocommerce_format_content', array( $this, 'woocommerce_shop_page_content' ), 10, 2 );
			add_filter( 'render_block_core/query-title', array( $this, 'shop_description_block' ), 10, 2 );
			add_filter( 'render_block_core/term-description', array( $this, 'shop_description_block' ), 10, 2 );
		}
	}

	/** The Livemesh template appends to these lists before rendering. A new, empty panel has no append step. */
	public function empty_tab_collections( $variables ) {
		return (array) $variables + array(
			'tab_elements' => array(),
			'tab_panes'    => array(),
		);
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

	public function amp_slider( $attributes ) {
		if ( is_array( $attributes ) && Context::amp() ) {
			// The AMP plugin owns image loading and layout on its endpoints.
			$attributes['loading'] = false;
		}
		return $attributes;
	}

	private function is_shop() {
		// A new shop permalink may resolve as a page before rewrite rules refresh.
		return is_post_type_archive( 'product' ) || ( function_exists( 'is_shop' ) && is_shop() );
	}

	/**
	 * WooCommerce's catalog templates can have an empty term description or omit it.
	 * Limit the addition to the stock template. Custom templates own their layout.
	 */
	public function shop_description_block( $content, $block ) {
		$id    = $GLOBALS['_wp_current_template_id'] ?? '';
		$title = ( $block['blockName'] ?? '' ) === 'core/query-title';
		if ( ( $title && ( ! $content || ( $block['attrs']['type'] ?? '' ) !== 'archive' ) ) ||
			( ! $title && trim( $content ) !== '' ) ||
			! wp_is_block_theme() || ! $this->is_shop() ||
			substr( $id, -strlen( '//archive-product' ) ) !== '//archive-product' ) {
			return $content;
		}
		$template = get_block_template( $id, 'wp_template' );
		if ( ! $template || $template->source !== 'plugin' || ! empty( $template->wp_id ) ||
			( $title && has_block( 'core/term-description', $template->content ) ) || has_block( 'core/post-content', $template->content ) ||
			strpos( $template->content, 'wp:woocommerce/product-collection' ) === false ) {
			return $content;
		}
		$description = $this->woocommerce_shop_page_content( '' );
		return $description !== '' ? $content . '<div class="page-description">' . $description . '</div>' : $content;
	}

	public function woocommerce_shop_page_content( $content, $raw = null ) {
		static $rendering = false;
		if ( $rendering || ! function_exists( 'wc_get_page_id' ) || ! $this->is_shop() ||
			is_search() || absint( get_query_var( 'paged' ) ) > 1 ) {
			return $content;
		}
		$id   = wc_get_page_id( 'shop' );
		$page = $id > 0 ? get_post( $id ) : null;
		if ( ! $page || $page->post_status !== 'publish' || post_password_required( $page ) ) {
			return $content;
		}
		// Product cards and archive details share the same formatting filter.
		if ( $raw !== null && ( ( $raw !== $page->post_content && ! doing_action( 'woocommerce_archive_description' ) ) ||
			! is_string( $raw ) || strpos( $raw, 'wp:sowb/' ) === false || strpos( $content, 'so-widget-sow-' ) !== false ) ) {
			return $content;
		}
		foreach ( parse_blocks( $page->post_content ) as $block ) {
			if ( $this->find_sowb_block( $block ) ) {
				$rendering       = true;
				$previous        = $GLOBALS['post'] ?? null;
				$had_post        = array_key_exists( 'post', $GLOBALS );
				$GLOBALS['post'] = $page;
				try {
					return do_blocks( $page->post_content );
				} finally {
					if ( $had_post ) {
						$GLOBALS['post'] = $previous;
					} else {
						unset( $GLOBALS['post'] );
					}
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
