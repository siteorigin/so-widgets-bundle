<?php

use SiteOrigin\Widgets\Admin;
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Icons;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Rest;

defined( 'ABSPATH' ) || exit;

/** WordPress-facing registry for custom widgets written against the public API. */
class SiteOrigin_Widgets_Widget_Manager {
	private $items = array();

	public function __construct() {
		add_action( 'widgets_init', array( $this, 'widgets_init' ) );
	}

	public static function single() {
		static $manager;
		if ( ! $manager ) {
			$manager = new self();
		}
		return $manager;
	}

	public function register( $id, $path, $class = false ) {
		if ( ! $class ) {
			$class = 'SiteOrigin_Widget_' . str_replace( ' ', '', ucwords( strtr( $id, '-', ' ' ) ) ) . '_Widget';
		}
		$item               = (object) array(
			'path'       => wp_normalize_path( $path ),
			'class'      => $class,
			'registered' => false,
		);
		$this->items[ $id ] = $item;
		if ( did_action( 'widgets_init' ) ) {
			$this->install( $item );
		}
		return $item;
	}

	private function install( $item ) {
		if ( ! $item->registered && is_subclass_of( $item->class, 'WP_Widget' ) ) {
			$item->registered = true;
			if ( ! self::get_widget_instance( $item->class ) ) {
				register_widget( $item->class );
			}
		}
	}

	public function widgets_init() {
		foreach ( $this->items as $item ) {
			$this->install( $item );
		}
	}

	/** Keep the class and path map in step with the switched widget factory. */
	public function networkBuiltin( $id, $slug, $class, $enabled, $registered = true ) {
		$path = wp_normalize_path( SOW_BUNDLE_DIR . 'schema/' . $slug . '.json' );
		if ( isset( $this->items[ $id ] ) && $this->items[ $id ]->path !== $path ) {
			return;
		}
		if ( ! $enabled ) {
			unset( $this->items[ $id ] );
			return;
		}
		$this->items[ $id ] = (object) array(
			'class'      => $class,
			'path'       => $path,
			'registered' => $registered,
		);
	}

	public function get_registered_widgets() {
		return $this->items;
	}

	public function get_plugin_path( $id ) {
		$alt = strpos( $id, 'sow-' ) === 0 ? substr( $id, 4 ) : 'sow-' . $id;
		return $this->items[ $id ]->path ?? $this->items[ $alt ]->path ?? false;
	}

	/** Built-in schemas are registered separately from public theme resources. */
	private function resource_folder( $id, $url ) {
		$file = $this->get_plugin_path( $id );
		if ( ! $file ) {
			return false;
		}
		$slug = Catalog::slug( $id );
		if ( $slug && $file === wp_normalize_path( SOW_BUNDLE_DIR . 'schema/' . $slug . '.json' ) ) {
			$directory = 'widgets/' . $slug . '/';
			if ( is_dir( SOW_BUNDLE_DIR . $directory ) ) {
				return $url ? siteorigin_widgets_url( $directory ) : SOW_BUNDLE_DIR . $directory;
			}
		}
		return $url ? plugin_dir_url( $file ) : plugin_dir_path( $file );
	}

	public function get_plugin_dir_path( $id ) {
		return $this->resource_folder( $id, false );
	}

	public function get_plugin_dir_url( $id ) {
		return $this->resource_folder( $id, true );
	}

	public function get_widget_filename( $id ) {
		$file = $this->get_plugin_path( $id );
		return $file ? pathinfo( $file, PATHINFO_FILENAME ) : false;
	}

	public function get_id_from_path( $path ) {
		foreach ( $this->items as $id => $item ) {
			if ( $item->path === wp_normalize_path( $path ) ) {
				return $id;
			}
		}
		return false;
	}

	public function get_class_from_path( $path ) {
		return $this->items[ $this->get_id_from_path( $path ) ]->class ?? false;
	}

	public static function get_widget_instance( $class_or_hash ) {
		$widgets = $GLOBALS['wp_widget_factory']->widgets ?? array();
		if ( ! is_string( $class_or_hash ) || $class_or_hash === '' ) {
			return false;
		}
		if ( isset( $widgets[ $class_or_hash ] ) ) {
			return $widgets[ $class_or_hash ];
		}
		foreach ( $widgets as $widget ) {
			if ( get_class( $widget ) === $class_or_hash ) {
				return $widget;
			}
		}
		return false;
	}
}

class SiteOrigin_Widgets_Bundle {
	use SiteOrigin_Widgets_Bundle_Admin;

	public static $default_active_widgets = array(
		'button'        => true,
		'editor'        => true,
		'google-map'    => true,
		'image'         => true,
		'post-carousel' => true,
		'slider'        => true,
	);

	public static function single() {
		static $bundle;
		if ( ! $bundle ) {
			$bundle = new self();
		}
		return $bundle;
	}

	public function __construct() {
		SiteOrigin\Widgets\CssMode::register();
		$this->register_admin_actions();
		SiteOrigin\Widgets\LottieFiles::register();
		add_action( 'siteorigin_widgets_version_update', array( $this, 'handle_update' ), 10, 2 );
		add_filter( 'siteorigin_panels_widgets', 'siteorigin_widget_add_bundle_groups', 11 );
		add_action( 'after_setup_theme', array( $this, 'load_widget_plugins' ), 11 );
		add_action( 'init', array( $this, 'set_plugin_textdomain' ), 0 );
		add_action( 'change_locale', array( Catalog::class, 'clearLocale' ) );
		add_action( 'load_textdomain', array( Catalog::class, 'clearLocale' ) );
		add_action( 'unload_textdomain', array( Catalog::class, 'clearLocale' ) );
		SiteOrigin_Widgets_Widget_Manager::single();
		add_action( 'init', array( Assets::class, 'register' ), 9 );
		add_action( 'widgets_init', array( $this, 'publishing' ), 20 );
		add_action( 'after_setup_theme', array( SiteOrigin\Widgets\NetworkWidgets::class, 'start' ), 12 );
		add_action( 'wp_ajax_sow_carousel_load', 'sow_carousel_get_next_posts_page' );
		add_action( 'wp_ajax_nopriv_sow_carousel_load', 'sow_carousel_get_next_posts_page' );
		add_filter( 'register_block_type_args', array( Blocks::class, 'declareAudience' ) );
		add_action( 'init', array( Blocks::class, 'register' ), 12 );
		add_action( 'init', 'siteorigin_widget_shortcode_register', 15 );
		add_action( 'rest_api_init', array( Rest::class, 'routes' ) );
		add_action( 'enqueue_block_editor_assets', array( Assets::class, 'visibilitySchema' ), 0 );
		add_action( 'enqueue_block_editor_assets', array( Assets::class, 'editor' ) );
		add_action( 'enqueue_block_assets', array( Assets::class, 'canvas' ) );
		add_action( 'admin_enqueue_scripts', array( Admin::class, 'assets' ), 100 );
		add_action( 'admin_menu', array( Admin::class, 'menu' ) );
		add_action( 'admin_post_sowb_save', array( Admin::class, 'save' ) );
		add_action( 'admin_init', array( $this, 'plugin_version_check' ) );
		add_action( 'wp_footer', 'siteorigin_widget_print_styles', 5 );
		add_filter( 'siteorigin_widgets_icon_families', 'siteorigin_widgets_icon_families_filter' );
		add_filter( 'siteorigin_panels_cache_shortcode', 'siteorigin_widget_shortcode_panels_cache_shortcode', 10, 2 );
		add_filter( 'siteorigin_panels_widget_object', array( $this, 'load_missing_widget' ), 10, 2 );
		add_filter( 'siteorigin_panels_data', array( $this, 'load_missing_widgets' ) );
		add_filter( 'siteorigin_panels_prebuilt_layout', array( $this, 'load_missing_widgets' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( SOW_BUNDLE_BASE_FILE ), array( $this, 'plugin_action_links' ) );
	}

	public function get_active_widgets( $filter = true ) {
		$active = (array) get_option( 'siteorigin_widgets_active', array() );
		foreach ( $active as $name => $value ) {
			if ( preg_match( '/^so-([a-z-]+)-widget$/', $name, $hits ) ) {
				$active[ $hits[1] ] = $active[ $hits[1] ] ?? $value;
				unset( $active[ $name ] );
			}
		}
		$active += (array) apply_filters( 'siteorigin_widgets_default_active', self::$default_active_widgets );
		return $filter ? apply_filters( 'siteorigin_widgets_active_widgets', $active ) : $active;
	}

	public function get_widget_folders() {
		return (array) apply_filters( 'siteorigin_widgets_widget_folders', array( SOW_BUNDLE_DIR . 'widgets/' ) );
	}

	private function external_widgets() {
		$found = array();
		foreach ( $this->get_widget_folders() as $folder ) {
			if ( ! is_string( $folder ) || ! is_dir( $folder ) ) {
				continue;
			}
			foreach ( (array) glob( trailingslashit( $folder ) . '*', GLOB_ONLYDIR ) as $path ) {
				$slug = basename( $path );
				$file = $path . '/' . $slug . '.php';
				if ( $slug === sanitize_key( $slug ) && ! isset( Catalog::all()[ $slug ] ) && is_file( $file ) ) {
					$found[ $slug ] = $file;
				}
			}
		}
		return $found;
	}

	public function get_widgets_list() {
		$active       = $this->get_active_widgets();
		$descriptions = Catalog::descriptions();
		$widgets      = array();
		foreach ( Catalog::all() as $slug => $item ) {
			$path             = SOW_BUNDLE_DIR . 'schema/' . $slug . '.json';
			$widgets[ $path ] = array(
				'ID'            => $slug,
				'File'          => $path,
				'Active'        => ! empty( $active[ $slug ] ),
				'Name'          => preg_replace( '/^SiteOrigin /', '', $item[2] ),
				'Author'        => 'SiteOrigin',
				'AuthorURI'     => 'https://siteorigin.com/',
				'Description'   => $descriptions[ $slug ],
				'HideActivate'  => false,
				'WidgetURI'     => '',
				'VideoURI'      => '',
				'Keywords'      => '',
				'Documentation' => Catalog::documentation( $slug ),
			);
		}
		foreach ( $this->external_widgets() as $slug => $file ) {
			$widgets[ $file ]                 = array(
				'ID'     => $slug,
				'File'   => $file,
				'Active' => ! empty( $active[ $slug ] ),
			) +
				get_file_data(
					$file,
					array(
						'Name'          => 'Widget Name',
						'Author'        => 'Author',
						'Description'   => 'Description',
						'AuthorURI'     => 'Author URI',
						'WidgetURI'     => 'Widget URI',
						'VideoURI'      => 'Video URI',
						'HideActivate'  => 'Hide Activate',
						'Documentation' => 'Documentation',
						'Keywords'      => 'Keywords',
					)
				);
			$widgets[ $file ]['HideActivate'] = ! empty( $widgets[ $file ]['HideActivate'] );
		}
		return $widgets;
	}

	/**
	 * Register only the crops a site needs. An inactive widget can still render
	 * a saved page without adding image files to every future upload.
	 */
	public function publishing() {
		if ( is_multisite() ) {
			// A network plugin may change sites between this hook and
			// either image registration callback. Resolve at execution.
			add_action( 'init', array( SiteOrigin\Widgets\NetworkWidgets::class, 'registerSizes' ) );
			add_action( 'wp_loaded', array( SiteOrigin\Widgets\NetworkWidgets::class, 'registerSizes' ) );
			return;
		}
		$active = $this->get_active_widgets();
		if ( ! empty( $active['post-carousel'] ) ) {
			add_action( 'init', 'sow_carousel_register_image_sizes' );
		}
		if ( ! empty( $active['blog'] ) ) {
			add_action( 'wp_loaded', array( Catalog::widget( SiteOrigin_Widget_Blog_Widget::class ), 'register_image_sizes' ) );
		}
		if ( ! empty( $active['recent-posts'] ) ) {
			$recent = Catalog::widget( SiteOrigin_Widget_Recent_Posts_Widget::class );
			add_action( 'wp_loaded', array( $recent, 'register_image_size' ) );
			add_filter( 'siteorigin_widgets_block_exclude_widget', array( $recent, 'exclude_from_widgets_block_cache' ), 10, 2 );
		}
	}

	public function load_widget_plugins() {
		foreach ( $this->get_active_widgets() as $slug => $enabled ) {
			if ( $enabled ) {
				$this->include_widget( $slug );
			}
		}
	}

	public function include_widget( $widget_id ) {
		$slug = Catalog::slug( $widget_id );
		if ( $slug ) {
			$item = Catalog::all()[ $slug ];
			siteorigin_widget_register( $item[1], SOW_BUNDLE_DIR . 'schema/' . $slug . '.json', $item[0] );
			return true;
		}
		$custom = $this->external_widgets();
		if ( isset( $custom[ $widget_id ] ) ) {
			require_once $custom[ $widget_id ];
			return true;
		}
		return false;
	}

	private function change( $id, $enabled ) {
		if ( ! isset( Catalog::all()[ $id ] ) && ! isset( $this->external_widgets()[ $id ] ) ) {
			return false;
		}
		$state        = $this->get_active_widgets( false );
		$state[ $id ] = $enabled;
		update_option( 'siteorigin_widgets_active', $state );
		wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
		return true;
	}

	public function activate_widget( $widget_id, $include = true ) {
		return $this->change( $widget_id, true ) && ( ! $include || $this->include_widget( $widget_id ) );
	}

	public function deactivate_widget( $widget_id ) {
		return $this->change( $widget_id, false );
	}

	/** Existing layouts must not silently change the site's widget preferences. */
	public function load_missing_widget( $the_widget, $class ) {
		return $the_widget ?: Catalog::widget( $class );
	}

	public function load_missing_widgets( $data ) {
		if ( is_array( $data ) && isset( $data['widgets'] ) && is_array( $data['widgets'] ) ) {
			foreach ( $data['widgets'] as $item ) {
				$name = $item['panels_info']['class'] ?? $item['info']['class'] ?? '';
				if ( Catalog::slug( $name ) && ! SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $name ) ) {
					$this->include_widget( $name );
				}
			}
		}
		return $data;
	}

	public function plugin_version_check() {
		$option = 'siteorigin_widget_bundle_version';
		$old    = get_option( $option, '' );
		if ( current_user_can( 'manage_options' ) && apply_filters( 'siteorigin_widgets_is_new_version', version_compare( (string) $old, SOW_BUNDLE_VERSION, '<' ) ) ) {
			SiteOrigin\Widgets\CssMode::discover();
			SiteOrigin\Widgets\Fonts::migrate( $old );
			update_option( $option, SOW_BUNDLE_VERSION );
			do_action( 'siteorigin_widgets_version_update', SOW_BUNDLE_VERSION, $old );
		}
	}

	public function plugin_action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'plugins.php?page=so-widgets-plugins' ) ) . '">' . esc_html__( 'Manage widgets', 'so-widgets-bundle' ) . '</a>' );
		return $links;
	}

	public function clear_widget_cache( $upgrader = null, $hook_extra = array() ) {
		if ( ! in_array( $hook_extra['type'] ?? '', array( 'translation', 'core' ), true ) ) {
			self::clear_file_cache();
		}
	}

	public static function clear_file_cache( $force_delete = false, $css_expire = 604800 ) {
		// Version 2 creates no expiring per-instance files. Leave 1.x
		// styles in place for rollback unless the caller asks to purge them.
		wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
		if ( $force_delete ) {
			SiteOrigin\Widgets\StyleFiles::clear();
		}
	}

	public function is_block_editor() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && $screen->is_block_editor();
	}
}
