<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Blocks {
	const LEGACY = 'sowb/widget-block';
	private static $map = [];

	public static function register() {
		$active = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		foreach ( Catalog::enrolled() as $class => $id ) {
			$slug = Catalog::slug( $class );
			$name = Catalog::block( $class );
			$widget = Catalog::widget( $class );
			if ( ! $widget || ! preg_match( '~^sowb/[a-z0-9-]+$~D', $name ) ) {
				continue;
			}
			self::$map[ $name ] = $class;
			self::define( $name, $widget->name, ! $slug || ! empty( $active[ $slug ] ) );
		}
		self::define( self::LEGACY, __( 'SiteOrigin Widget', 'so-widgets-bundle' ), false );
		add_filter( 'block_categories_all', [ self::class, 'categories' ] );
		add_filter( 'wp_insert_post_data', [ self::class, 'save' ], 18, 2 );
		add_filter( 'pre_update_option_widget_block', [ self::class, 'saveArea' ], 18 );
	}

	private static function define( string $name, string $title, bool $insert ) {
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			return;
		}
		register_block_type( $name, [
			'api_version' => 3,
			'uses_context' => [ 'postId', 'postType' ],
			'title' => $title,
			'category' => 'siteorigin',
			'supports' => [ 'html' => false, 'anchor' => true, 'customClassName' => true, 'inserter' => $insert, 'align' => [ 'full', 'wide' ] ],
			'attributes' => [
				'widgetClass' => [ 'type' => 'string' ],
				'widgetData' => [ 'type' => 'object' ],
				'widgetMarkup' => [ 'type' => 'string' ],
				'widgetNotFound' => [ 'type' => 'boolean' ],
				'widgetIcons' => [ 'type' => 'array' ],
				'anchor' => [ 'type' => 'string' ],
				'className' => [ 'type' => 'string' ],
				'align' => [ 'type' => 'string' ],
				'sowVersion' => [ 'type' => 'number' ],
				'fallback' => [ 'type' => 'string', 'source' => 'html' ],
			],
			'render_callback' => [ self::class, 'render' ],
		] );
	}

	public static function categories( $categories ) {
		if ( ! in_array( 'siteorigin', wp_list_pluck( $categories, 'slug' ), true ) ) {
			$categories[] = [ 'slug' => 'siteorigin', 'title' => __( 'SiteOrigin', 'so-widgets-bundle' ) ];
		}
		return $categories;
	}

	public static function resolve( string $name, array $attributes ) : string {
		if ( $name !== self::LEGACY ) {
			return self::$map[ $name ] ?? '';
		}
		$declared = Values::text( $attributes['widgetClass'] ?? '' );
		return in_array( $declared, self::$map, true ) ? $declared : '';
	}

	public static function wrapper( array $attrs ) : array {
		$args = [];
		$anchor = Values::text( $attrs['anchor'] ?? '' );
		if ( preg_match( '/^[\pL\pN_.:-]+$/uD', $anchor ) ) {
			$args['anchor'] = $anchor;
		}
		$classes = trim( Values::text( $attrs['className'] ?? '' ) );
		if ( preg_match( '/^[\pL\pN_ -]+$/uD', $classes ) ) {
			$args['className'] = $classes;
		}
		if ( in_array( $attrs['align'] ?? '', [ 'wide', 'full' ], true ) ) {
			$args['align'] = $attrs['align'];
		}
		return $args;
	}

	public static function render( $attrs, $content, $block ) {
		$class = self::resolve( $block->name, $attrs );
		$widget = $class ? Catalog::widget( $class ) : null;
		if ( ! $widget ) {
			return wp_kses_post( $content );
		}
		$data = Values::data( $attrs['widgetData'] ?? [] );
		$args = self::wrapper( $attrs );
		if ( isset( $args['align'] ) ) {
			$args['className'] = trim( ( $args['className'] ?? '' ) . ' align' . $args['align'] );
		}
		if ( ! empty( $data['_sow_plain_title'] ) && doing_filter( 'widget_block_content' ) ) {
			$args['before_title'] = $args['after_title'] = '';
		}
		$previous = $GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] ?? null;
		$GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] = true;
		try {
			return $widget->html( $data, $args );
		} finally {
			if ( $previous === null ) {
				unset( $GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] );
			} else {
				$GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] = $previous;
			}
		}
	}

	public static function save( $post, $input ) {
		if ( ! empty( $post['post_content'] ) && strpos( $post['post_content'], 'wp:sowb/' ) !== false ) {
			$post['post_content'] = wp_slash( self::rewrite( wp_unslash( $post['post_content'] ) ) );
		}
		return $post;
	}

	public static function saveArea( $instances ) {
		if ( ! is_array( $instances ) ) {
			return $instances;
		}
		foreach ( $instances as $key => $item ) {
			if ( isset( $item['content'] ) && is_string( $item['content'] ) ) {
				$instances[ $key ]['content'] = self::rewrite( $item['content'] );
			}
		}
		return $instances;
	}

	/** Process only SiteOrigin blocks. Other fragments retain their raw bytes. */
	public static function rewrite( string $content ) : string {
		if ( strpos( $content, 'wp:sowb/' ) === false ) {
			return $content;
		}
		$blocks = parse_blocks( $content );
		return self::walk( $blocks ) ? serialize_blocks( $blocks ) : $content;
	}

	private static function walk( array &$blocks ) : bool {
		$changed = false;
		foreach ( $blocks as &$block ) {
			if ( ! empty( $block['innerBlocks'] ) ) {
				$changed = self::walk( $block['innerBlocks'] ) || $changed;
			}
			$name = $block['blockName'] ?? '';
			$attrs = $block['attrs'] ?? [];
			if ( strpos( $name, 'sowb/' ) !== 0 || ! is_array( $attrs ) || ! empty( $block['innerBlocks'] ) ) {
				continue;
			}
			$class = self::resolve( $name, $attrs );
			$widget = $class ? Catalog::widget( $class ) : null;
			if ( ! $widget || ! is_array( $attrs['widgetData'] ?? null ) ) {
				continue;
			}
			$wrapper = self::wrapper( $attrs );
			$instance = $widget->update_without_saving( $attrs['widgetData'] );
			unset( $instance['_sow_form_timestamp'] );
			if ( isset( $attrs['widgetData']['_sow_form_timestamp'] ) && is_numeric( $attrs['widgetData']['_sow_form_timestamp'] ) ) {
				$instance['_sow_form_timestamp'] = $attrs['widgetData']['_sow_form_timestamp'];
			}
			$portable = $widget->html( $instance, $wrapper, true );
			unset( $attrs['anchor'], $attrs['className'], $attrs['align'], $attrs['fallback'], $attrs['html'] );
			$attrs['widgetClass'] = $class;
			$attrs['widgetData'] = (object) $instance;
			// v1 reads the optional cache. A blank cache forces dynamic rendering.
			$attrs['widgetMarkup'] = '';
			$attrs['widgetIcons'] = [];
			$block['attrs'] = $attrs + $wrapper;
			$block['innerHTML'] = $portable;
			$block['innerContent'] = [ $portable ];
			$changed = true;
		}
		unset( $block );
		return $changed;
	}
}
