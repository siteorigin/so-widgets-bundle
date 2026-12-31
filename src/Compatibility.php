<?php

use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Values;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\StyleCache;
use SiteOrigin\Widgets\StyleFiles;
use SiteOrigin\Widgets\DocumentScope;
use SiteOrigin\Widgets\ShopDescription;

defined( 'ABSPATH' ) || exit;

class SiteOrigin_Widgets_Bundle_Compatibility {
	const CLEARED_STYLESHEETS_OPTION = 'siteorigin_widgets_cleared_stylesheets';
	const CLEARED_STYLESHEETS_LIMIT  = 10000;
	private $clears                  = array();

	public static function single() {
		static $compat;
		if ( ! $compat ) {
			$compat = new self();
		}
		return $compat;
	}

	public function __construct() {
		add_action( 'init', array( $this, 'init' ) );
		add_action( 'siteorigin_widgets_initialize_widget_siteorigin-premium', array( SiteOrigin\Widgets\LegacyDocument::class, 'attach' ) );
		add_filter( 'siteorigin_panels_sanitize_version', array( $this, 'add_sanitize_version_signal' ) );
		foreach ( array( 'add', 'update', 'delete' ) as $event ) {
			add_action( $event . '_option_siteorigin_widgets_active', array( $this, 'refresh_widget_dialog' ), 10, 0 );
		}
	}

	/** The list and tabs predate Page Builder's public clear_widget_cache() method. */
	public function refresh_widget_dialog() {
		if ( ! defined( 'SITEORIGIN_PANELS_VERSION' ) ) {
			return;
		}
		foreach ( array( 'siteorigin_panels_widgets', 'siteorigin_panels_widget_dialog_tabs' ) as $key ) {
			delete_transient( $key );
		}
	}

	/** Keep the old selectors. Page Builder 2 draws the icon from these classes alone. */
	public static function widget_dialog_icon( $class, $suffix, $existing ) {
		$classes = array( 'so-widget-icon', 'so-widget-icon-' . strtolower( sanitize_html_class( $suffix ) ) );
		$custom  = is_string( $existing ) ? trim( $existing ) : '';
		if ( $custom && 'dashicons-screenoptions' !== $custom ) {
			return implode( ' ', array_unique( array_merge( $classes, preg_split( '/\s+/', $custom ) ) ) );
		}
		$slug = SiteOrigin\Widgets\Catalog::slug( $class );
		$icon = SiteOrigin\Widgets\Catalog::all()[ $slug ][3] ?? 'screenoptions';
		return implode( ' ', $classes ) . ' dashicons dashicons-' . $icon;
	}

	public function init() {
		SiteOrigin\Widgets\Indexing::register();
		SiteOrigin\Widgets\Builders::register();
		add_filter( 'wp_import_post_data_processed', array( SiteOrigin\Widgets\WordPressImport::class, 'visibility' ), 10, 2 );
		if ( ! is_callable( array( SiteOrigin\Panels\ImportedMedia::class, 'register' ) ) ) {
			add_action( 'import_start', array( SiteOrigin\Widgets\WordPressImport::class, 'start' ) );
		}
		if ( SiteOrigin\Widgets\Unwind::supported() ) {
			add_filter( 'rest_pre_insert_post', array( SiteOrigin\Widgets\Unwind::class, 'format' ), 20, 2 );
			add_filter( 'content_pagination', array( SiteOrigin\Widgets\Unwind::class, 'pages' ), 20, 2 );
			add_filter( 'the_content', array( SiteOrigin\Widgets\Unwind::class, 'restore' ), -1 );
			if ( 'vantage' === get_template() ) {
				add_filter( 'the_content', array( SiteOrigin\Widgets\Unwind::class, 'vantage' ), PHP_INT_MIN );
			}
		}
		if ( SiteOrigin\Widgets\ThemeGallery::supported() ) {
			add_filter( 'content_pagination', array( SiteOrigin\Widgets\ThemeGallery::class, 'pages' ), 20, 2 );
			add_filter( 'get_post_galleries', array( SiteOrigin\Widgets\ThemeGallery::class, 'galleries' ), 1, 2 );
		}
		add_filter( 'siteorigin_widgets_template_variables_lsow-tabs', array( $this, 'empty_tab_collections' ) );
		add_filter( 'siteorigin_widgets_slider_attr', array( $this, 'amp_slider' ) );
		if ( apply_filters( 'siteorigin_widgets_load_cache_compatibility', true ) ) {
			add_action( 'siteorigin_widgets_stylesheet_added', array( $this, 'stylesheet_added' ), 10, 3 );
			add_action( 'siteorigin_widgets_stylesheet_deleted', array( $this, 'clear_page_cache' ) );
			add_action( 'siteorigin_widgets_stylesheet_cleared', array( $this, 'clear_all_cache' ) );
			add_action( 'siteorigin_widgets_stylesheet_cleared', array( $this, 'record_cleared_stylesheets' ), 11 );
		}
		if ( function_exists( 'wc_get_page_id' ) ) {
			add_filter( 'woocommerce_enable_open_graph', array( ShopDescription::class, 'openGraph' ), 20 );
			add_filter( 'woocommerce_open_graph_tags', array( ShopDescription::class, 'graphTags' ), PHP_INT_MAX, 2 );
			add_filter( 'woocommerce_short_description', array( ShopDescription::class, 'beforeBlocks' ), 1 );
			add_filter( 'woocommerce_format_content', array( $this, 'woocommerce_shop_page_content' ), 20, 2 );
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

	public function get_active_builder() {
		foreach ( SiteOrigin\Widgets\Builders::providers() as $name => $info ) {
			if ( $this->is_builder_active( $name ) ) {
				return array(
					'name'      => $name,
					'file_path' => $info[1],
				);
			}
		}
		return null;
	}

	public function is_builder_active( $builder ) {
		$name = is_array( $builder ) ? ( $builder['name'] ?? '' ) : $builder;
		$info = SiteOrigin\Widgets\Builders::providers()[ Values::text( $name ) ] ?? null;
		return $info && class_exists( $info[0], $name === 'Visual Composer' );
	}

	public function clear_page_cache( $name ) {
		StyleCache::post( Values::text( $name ) );
	}

	public function stylesheet_added( $name, $instance = array(), $written = false ) {
		StyleCache::post( Values::text( $name ), true === $written );
	}

	public function clear_all_cache() {
		$depth = count( $GLOBALS['wp_current_filter'] );
		$owner = new DocumentScope();
		unset( $this->clears[ $depth ] );
		$this->clears[ $depth ] = array( $owner, StyleCache::all() );
	}

	public function record_cleared_stylesheets( $deleted = array() ) {
		// A provider can trigger nested cleanups. Pair only callbacks from
		// the current action and consume each result once.
		$depth                    = count( $GLOBALS['wp_current_filter'] );
		list( $owner, $complete ) = $this->clears[ $depth ] ?? array( new DocumentScope(), false );
		unset( $this->clears[ $depth ] );
		StyleFiles::remember( $deleted, $complete, $owner );
	}

	public function amp_slider( $attributes ) {
		if ( is_array( $attributes ) && Context::amp() ) {
			// The AMP plugin owns image loading and layout on its endpoints.
			$attributes['loading'] = false;
		}
		return $attributes;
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
			! wp_is_block_theme() || ! ShopDescription::archive() ||
			substr( $id, -strlen( '//archive-product' ) ) !== '//archive-product' ) {
			return $content;
		}
		$template = get_block_template( $id, 'wp_template' );
		if ( ! $template || $template->source !== 'plugin' || ! empty( $template->wp_id ) ||
			( $title && BlockContent::mentions( $template->content, 'core/term-description' ) ) || BlockContent::mentions( $template->content, 'core/post-content' ) ||
			strpos( $template->content, 'wp:woocommerce/product-collection' ) === false ) {
			return $content;
		}
		$description = $this->woocommerce_shop_page_content( '' );
		return $description !== '' ? $content . '<div class="page-description">' . $description . '</div>' : $content;
	}

	public function woocommerce_shop_page_content( $content, $raw = null ) {
		return ShopDescription::format( $content, $raw );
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
