<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress switches options and object caches when changing sites, but the
 * widget factory, sidebar callbacks and registered block types are global.
 * Keep these registries in step without invoking other plugins' boot hooks.
 */
final class NetworkWidgets {
	private static $ready      = false;
	private static $busy       = false;
	private static $prototypes = array();
	private static $sites      = array();
	private static $sizes      = array();
	private static $known      = array();

	public static function start() {
		if ( ! is_multisite() ) {
			return;
		}
		self::$known[ get_current_blog_id() ] = true;
		add_action( 'widgets_init', array( self::class, 'ready' ), 101 );
		add_action( 'switch_blog', array( self::class, 'switchSite' ), 40, 3 );
		add_action( 'wp_uninitialize_site', array( self::class, 'forget' ) );
		foreach ( array( 'add', 'update', 'delete' ) as $event ) {
			add_action( $event . '_option_siteorigin_widgets_active', array( self::class, 'refresh' ), 20, 0 );
		}
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $event ) {
			add_action( $event, array( self::class, 'changed' ), 20 );
		}
	}

	/** WP_Widget_Factory creates its sidebar and update callbacks at 100. */
	public static function ready() {
		foreach ( self::installed() as $class => $widget ) {
			if ( get_class( $widget ) === $class ) {
				self::$prototypes[ $class ] = clone $widget;
			}
		}
		self::$ready = true;
	}

	public static function forget( $site ) {
		unset( self::$known[ (int) ( $site->blog_id ?? $site ) ] );
	}

	/** Remember the outer objects while an extension is using them on the stack. */
	private static function installed(): array {
		$classes = array_column( Catalog::all(), 0 );
		return array_intersect_key( $GLOBALS['wp_widget_factory']->widgets, array_flip( $classes ) );
	}

	public static function switchSite( $new, $old, $context ) {
		if ( self::$busy || (int) $new === (int) $old ) {
			return;
		}
		$widgets = array();
		$depth   = count( $GLOBALS['_wp_switched_stack'] );
		if ( 'restore' === $context ) {
			$frame = self::$sites[ $depth ] ?? null;
			unset( self::$sites[ $depth ] );
			if ( $frame && (int) $new === $frame[0] ) {
				$widgets = $frame[1];
			}
		} else {
			self::$sites[ $depth - 1 ] = array( (int) $old, self::installed() );
		}
		if ( ! isset( self::$known[ $new ] ) ) {
			// During site creation the options and posts tables might not exist.
			if ( ! wp_is_site_initialized( $new ) ) {
				return;
			}
			self::$known[ $new ] = true;
		}
		self::apply( $widgets );
	}

	/** Track actual filter-defined sizes too. A later theme override belongs to the theme. */
	public static function image( $name, $width, $height, $crop ) {
		if ( ! is_multisite() ) {
			add_image_size( $name, $width, $height, $crop );
			return;
		}
		$current = wp_get_additional_image_sizes()[ $name ] ?? null;
		if ( $current && $current !== ( self::$sizes[ $name ] ?? null ) ) {
			return;
		}
		add_image_size( $name, $width, $height, $crop );
		self::$sizes[ $name ] = wp_get_additional_image_sizes()[ $name ];
	}

	/** Match the normal carousel timing, then register post sizes once the theme is ready. */
	public static function registerSizes() {
		$active = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		if ( 'init' === current_filter() ) {
			if ( ! empty( $active['post-carousel'] ) ) {
				sow_carousel_register_image_sizes();
			}
			return;
		}
		self::images( $active );
	}

	private static function images( array $active ) {
		$current = wp_get_additional_image_sizes();
		foreach ( self::$sizes as $name => $spec ) {
			if ( $spec === ( $current[ $name ] ?? null ) ) {
				remove_image_size( $name );
			}
		}
		self::$sizes = array();
		if ( ! empty( $active['blog'] ) ) {
			Catalog::widget( \SiteOrigin_Widget_Blog_Widget::class )->register_image_sizes();
		}
		if ( ! empty( $active['recent-posts'] ) ) {
			Catalog::widget( \SiteOrigin_Widget_Recent_Posts_Widget::class )->register_image_size();
		}
		if ( ! empty( $active['post-carousel'] ) ) {
			sow_carousel_register_image_sizes();
		}
	}

	/** Update only the relevant sidebar callbacks when a site changes a saved instance. */
	public static function changed( $name ) {
		if ( ! self::$ready || self::$busy || strpos( $name, 'widget_sow-' ) !== 0 ) {
			return;
		}
		$slug = Catalog::slug( substr( $name, 7 ) );
		if ( ! $slug ) {
			return;
		}
		$class  = Catalog::all()[ $slug ][0];
		$widget = $GLOBALS['wp_widget_factory']->widgets[ $class ] ?? null;
		if ( $widget && get_class( $widget ) === $class && $name === $widget->option_name ) {
			self::$busy = true;
			try {
				self::detach( $widget );
				self::controls( $widget, true );
			} finally {
				self::$busy = false;
			}
		}
	}

	/** WP_Widget::_register() can create options. A site visit must be read-only. */
	private static function controls( \WP_Widget $widget, bool $restore ) {
		global $wp_registered_widget_controls, $wp_registered_widgets;
		$number    = $widget->number;
		$id        = $widget->id;
		$instances = get_option( $widget->option_name, array() );
		$numbers   = array();
		$instances = (array) $instances;
		foreach ( array_keys( $instances ) as $key ) {
			if ( is_int( $key ) && $key >= 0 ) {
				$numbers[] = $key;
			} elseif ( ! isset( $instances['_multiwidget'] ) && 'number' !== $key ) {
				// A single pre-multiwidget record is addressable as item 2
				// after WordPress converts it. Leave conversion to core.
				$numbers = array( 2 );
				break;
			}
		}
		foreach ( $numbers ?: array( -1 ) as $key ) {
			$widget->_set( -1 === $key ? 1 : $key );
			// A third-party widget may deliberately own a specific numeric ID.
			if ( ! isset( $wp_registered_widgets[ $widget->id ] ) && ! isset( $wp_registered_widget_controls[ $widget->id ] ) ) {
				$widget->_register_one( $key );
			}
		}
		if ( $restore ) {
			$widget->number = $number;
			$widget->id     = $id;
		}
	}

	/** Do not unregister another extension's callback on a shared ID. */
	private static function detach( \WP_Widget $widget ) {
		foreach ( array( 'wp_registered_widgets', 'wp_registered_widget_controls', 'wp_registered_widget_updates' ) as $registry ) {
			foreach ( $GLOBALS[ $registry ] ?? array() as $key => $entry ) {
				$callback = $entry['callback'] ?? null;
				if ( is_array( $callback ) && ( $callback[0] ?? null ) === $widget ) {
					unset( $GLOBALS[ $registry ][ $key ] );
				}
			}
		}
	}

	public static function refresh() {
		self::apply( self::installed() );
	}

	private static function apply( array $returning ) {
		global $wp_widget_factory;
		if ( self::$busy || ! $wp_widget_factory ) {
			return;
		}
		self::$busy = true;
		try {
			$active   = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
			$registry = \WP_Block_Type_Registry::get_instance();
			$manager  = \SiteOrigin_Widgets_Widget_Manager::single();
			$controls = array();
			foreach ( Catalog::all() as $slug => $details ) {
				list( $class, $id ) = $details;
				$enabled            = ! empty( $active[ $slug ] );
				if ( ! did_action( 'widgets_init' ) ) {
					// The manager has read the first site's choices, but core
					// has not yet instantiated or registered the widgets.
					$manager->networkBuiltin( $id, $slug, $class, $enabled, false );
					continue;
				}
				$block = $registry->get_registered( Catalog::block( $class ) );
				if ( $block && array( Blocks::class, 'render' ) === $block->render_callback ) {
					$block->supports['inserter'] = $enabled;
				}
				$prior = $wp_widget_factory->widgets[ $class ] ?? null;
				if ( $prior && get_class( $prior ) !== $class ) {
					continue;
				}
				if ( $prior ) {
					self::detach( $prior );
					self::$prototypes[ $class ] = self::$prototypes[ $class ] ?? $prior;
					unregister_widget( $class );
				}
				$manager->networkBuiltin( $id, $slug, $class, $enabled );
				if ( ! $enabled ) {
					continue;
				}
				if ( isset( $returning[ $class ] ) ) {
					$widget = $returning[ $class ];
				} else {
					// Constructors attach request-wide hooks. Cloning a prototype
					// avoids duplicate listeners and isolates mutable widget numbers.
					$prototype = self::$prototypes[ $class ] ?? Catalog::widget( $class );
					if ( ! $prototype instanceof \SiteOrigin_Widget ) {
						continue;
					}
					self::$prototypes[ $class ] = $prototype;
					$widget                     = clone $prototype;
					$widget->updated            = false;
				}
				$wp_widget_factory->widgets[ $class ] = $widget;
				$controls[ $widget->option_name ]     = $widget;
			}
			if ( ! self::$ready ) {
				return;
			}
			if ( $controls && ! wp_installing() && function_exists( 'wp_prime_option_caches' ) ) {
				wp_prime_option_caches( array_keys( $controls ) );
			}
			foreach ( $controls as $widget ) {
				self::controls( $widget, isset( $returning[ get_class( $widget ) ] ) );
			}
			self::images( $active );
		} finally {
			self::$busy = false;
		}
	}
}
