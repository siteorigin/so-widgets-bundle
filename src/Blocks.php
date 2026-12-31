<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Blocks {
	const LEGACY        = 'sowb/widget-block';
	private static $map = array();

	/** An ancestor Group can carry access rules for one of our widgets. */
	public static function declareAudience( $args ) {
		if ( ! isset( $args['attributes']['siteoriginPremium'] ) ) {
			$args['attributes']['siteoriginPremium'] = array( 'type' => 'object' );
		}
		return $args;
	}

	public static function register() {
		$active = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		foreach ( Catalog::enrolled() as $class => $id ) {
			$slug   = Catalog::slug( $class );
			$name   = Catalog::block( $class );
			$widget = Catalog::widget( $class );
			if ( ! $widget || ! preg_match( '~^sowb/[a-z0-9-]+$~D', $name ) ) {
				continue;
			}
			self::$map[ $name ] = $class;
			self::define( $name, $widget->name, ! $slug || ! empty( $active[ $slug ] ) );
		}
		add_filter( 'siteorigin_widgets_block_exclude_widget', array( self::class, 'recentPosts' ), 10, 2 );
		self::define( self::LEGACY, __( 'SiteOrigin Widget', 'so-widgets-bundle' ), false );
		add_filter( 'content_pagination', array( Excerpt::class, 'pages' ), 12, 2 );
		add_filter( 'shortcode_atts_toggle_visibility', array( SummarySource::class, 'legacyAttributes' ), 10, 3 );
		add_filter( 'pre_render_block', array( Audience::class, 'beforeBlock' ), PHP_INT_MAX, 3 );
		add_filter( 'render_block', array( Audience::class, 'beforeBlock' ), PHP_INT_MAX, 2 );
		add_filter( 'pre_render_block', array( self::class, 'unavailable' ), PHP_INT_MAX, 3 );
		add_filter( 'render_block', array( self::class, 'unavailable' ), PHP_INT_MAX, 2 );
		add_filter( 'the_content_more_link', array( WidgetDocuments::class, 'moreLink' ), PHP_INT_MAX );
		add_filter( 'the_content', array( WidgetDocuments::class, 'content' ), 1 );
		add_filter( 'get_the_excerpt', array( WidgetDocuments::class, 'beforeExcerpt' ), 8, 2 );
		add_filter( 'get_the_excerpt', array( WidgetDocuments::class, 'excerpt' ), PHP_INT_MAX, 2 );
		add_filter( 'the_content', array( MediaBatch::class, 'beforeBlocks' ), 8 );
		add_filter( 'widget_block_content', array( MediaBatch::class, 'beforeBlocks' ), 8 );
		add_filter( 'render_block_data', array( Audience::class, 'inherit' ), 10, 3 );
		// Core's preset style filter at priority 10 can replace an earlier
		// short-circuit value with null. Run after it, even on older versions.
		add_filter( 'pre_render_block', array( Audience::class, 'pattern' ), PHP_INT_MAX, 3 );
		add_filter( 'render_block_core/block', array( Audience::class, 'pattern' ), PHP_INT_MAX, 3 );
		add_filter( 'block_categories_all', array( self::class, 'categories' ) );
		add_filter( 'wp_insert_post_data', array( self::class, 'save' ), 18, 3 );
		add_filter( 'pre_update_option_widget_block', array( self::class, 'saveArea' ), 18, 2 );
	}

	private static function define( string $name, string $title, bool $insert ) {
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( $name ) ) {
			return;
		}
		register_block_type(
			$name,
			array(
				'api_version'     => 3,
				'uses_context'    => array( 'postId', 'postType' ),
				'title'           => $title,
				'category'        => 'siteorigin',
				'supports'        => array(
					'html'            => false,
					'anchor'          => true,
					'customClassName' => true,
					'inserter'        => $insert,
					'align'           => array( 'full', 'wide' ),
				),
				'attributes'      => array(
					'widgetClass'       => array( 'type' => 'string' ),
					'widgetData'        => array( 'type' => 'object' ),
					'widgetMarkup'      => array( 'type' => 'string' ),
					'widgetNotFound'    => array( 'type' => 'boolean' ),
					'widgetIcons'       => array( 'type' => 'array' ),
					'anchor'            => array( 'type' => 'string' ),
					'className'         => array( 'type' => 'string' ),
					'align'             => array( 'type' => 'string' ),
					'siteoriginPremium' => array( 'type' => 'object' ),
					'sowVersion'        => array( 'type' => 'number' ),
					'sowFallbackHash'   => array( 'type' => 'string' ),
					'fallback'          => array(
						'type'   => 'string',
						'source' => 'html',
					),
				),
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	public static function categories( $categories ) {
		if ( ! in_array( 'siteorigin', wp_list_pluck( $categories, 'slug' ), true ) ) {
			$categories[] = array(
				'slug'  => 'siteorigin',
				'title' => __( 'SiteOrigin', 'so-widgets-bundle' ),
			);
		}
		return $categories;
	}

	public static function resolve( string $name, array $attributes ): string {
		if ( $name !== self::LEGACY ) {
			return self::$map[ $name ] ?? '';
		}
		$declared = Values::text( $attributes['widgetClass'] ?? '' );
		return in_array( $declared, self::$map, true ) ? $declared : '';
	}

	public static function wrapper( array $attrs ): array {
		$args   = array();
		$anchor = Values::text( $attrs['anchor'] ?? '' );
		if ( preg_match( '/^[\pL\pN_.:-]+$/uD', $anchor ) ) {
			$args['anchor'] = $anchor;
		}
		$classes = trim( Values::text( $attrs['className'] ?? '' ) );
		if ( preg_match( '/^[\pL\pN_ -]+$/uD', $classes ) ) {
			$args['className'] = $classes;
		}
		if ( in_array( $attrs['align'] ?? '', array( 'wide', 'full' ), true ) ) {
			$args['align'] = $attrs['align'];
		}
		return $args;
	}

	public static function recentPosts( $excluded, $class ) {
		return 'SiteOrigin_Widget_Recent_Posts_Widget' === $class || $excluded;
	}

	/**
	 * Widgets that always rendered live already used their heading in a
	 * sidebar. An edit there must not switch those widgets to a plain label.
	 */
	public static function areaTitle( \SiteOrigin_Widget $widget, array $data ): array {
		if ( ! Values::yes( $data['_sow_plain_title'] ?? false ) ||
			in_array( $widget->id_base, array( 'sow-blog', 'sow-contact-form', 'sow-post-carousel' ), true ) ||
			apply_filters( 'siteorigin_widgets_block_exclude_widget', false, get_class( $widget ), $data ) ) {
			return array();
		}
		return array(
			'before_title' => '',
			'after_title'  => '',
		);
	}

	private static function inArea(): bool {
		// An article may render inside a sidebar. A shortcode in post content
		// can also render a sidebar. Use the nearer context.
		$filters = $GLOBALS['wp_current_filter'] ?? array();
		for ( $index = count( $filters ) - 1; $index >= 0; --$index ) {
			if ( 'widget_block_content' === $filters[ $index ] || 'the_content' === $filters[ $index ] ) {
				return 'widget_block_content' === $filters[ $index ];
			}
		}
		return false;
	}

	/** Without its provider WordPress may print the old inner HTML of a named widget verbatim. */
	public static function unavailable( $html, $parsed, $parent = null ) {
		if ( '' === $html || self::stale( $parsed ) ) {
			return '';
		}
		// A direct WP_Block::render() skips the outer pre-render callback.
		return $parent instanceof \WP_Block && self::stale( $parent->parsed_block ) ? '' : $html;
	}

	private static function stale( $parsed ): bool {
		$name = $parsed['blockName'] ?? '';
		if ( ! is_string( $name ) || 0 !== strpos( $name, 'sowb/' ) ) {
			return false;
		}
		$attrs = $parsed['attrs'] ?? array();
		$type  = \WP_Block_Type_Registry::get_instance()->get_registered( $name );
		if ( $type && $type->is_dynamic() ) {
			// Let a live provider evaluate its own settings, including nested
			// layouts. A generic wrapper can outlive the class it points at.
			if ( self::LEGACY !== $name || array( self::class, 'render' ) !== $type->render_callback ||
				( is_array( $attrs ) && '' !== self::resolve( $name, $attrs ) ) ) {
				return false;
			}
		}
		return Audience::restricted( $attrs );
	}

	public static function render( $attrs, $content, $block ) {
		// A document grant never clears a rule on a widget or its containing group.
		if ( ! Audience::block( $attrs, $block ) ) {
			return '';
		}
		// A template can supply a post from a different loop. Recheck the
		// explicit source on each callback, including a changed password.
		$source_id = Values::id( $block->context['postId'] ?? get_the_ID() );
		$source    = $source_id && isset( $block->context['postId'] ) ? get_post( $source_id ) : null;
		if ( $source ? ! WidgetDocuments::available( $source ) : ! Audience::available( $source_id ) ) {
			return '';
		}
		$class  = self::resolve( $block->name, $attrs );
		$widget = $class ? Catalog::widget( $class ) : null;
		if ( ! $widget ) {
			// A grant on the outer block does not authorize a copy of a nested
			// layout made in another context. Keep public missing-widget copies.
			if ( Audience::restricted( $attrs ) || Audience::restricted( $block->parsed_block['attrs'] ?? null ) ) {
				return '';
			}
			return wp_kses_post( $content );
		}
		$data              = Values::data( $attrs['widgetData'] ?? array() );
		$args              = self::wrapper( $attrs );
		$args['sow_block'] = true;
		if ( 'sow-editor' === $widget->id_base && ! self::inArea() ) {
			$args['sow_saved_embeds'] = EditorEmbeds::saved( $block, $class, $data );
		}
		if ( isset( $args['align'] ) ) {
			$args['className'] = trim( ( $args['className'] ?? '' ) . ' align' . $args['align'] );
		}
		if ( self::inArea() ) {
			$args += self::areaTitle( $widget, $data );
		}
		$previous                                  = $GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] ?? null;
		$GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] = true;
		try {
			return Languages::render(
				$source_id,
				static function () use ( $widget, $data, $args ) {
					return $widget->html( $data, $args );
				}
			);
		} finally {
			if ( $previous === null ) {
				unset( $GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] );
			} else {
				$GLOBALS['SITEORIGIN_WIDGET_BLOCK_RENDER'] = $previous;
			}
		}
	}

	public static function save( $post, $input, $original = array() ) {
		if ( ( $post['post_type'] ?? '' ) === 'revision' || empty( $post['post_content'] ) || strpos( $post['post_content'], 'wp:sowb/' ) === false ) {
			return $post;
		}
		$id = absint( $input['ID'] ?? 0 );
		// A reviewed Page Builder copy or restore owns only its Layout blocks.
		// Keep its exact, verified document untouched. Ordinary saves continue.
		if ( $id && is_callable( array( \SiteOrigin\Panels\BlockCopies::class, 'preservesSiblings' ) ) &&
			\SiteOrigin\Panels\BlockCopies::preservesSiblings( $id, wp_unslash( $post['post_content'] ) ) ) {
			return $post;
		}
		$stored   = $id ? get_post( $id ) : null;
		$previous = $stored ? $stored->post_content : '';
		$author   = absint( $post['post_author'] ?? 0 );
		$active   = $GLOBALS['post'] ?? null;
		if ( $stored ) {
			$GLOBALS['post'] = $stored;
		}
		try {
			$content = wp_unslash( $post['post_content'] );
			if ( isset( $original['post_content'] ) && is_string( $original['post_content'] ) && $original['post_content'] !== $post['post_content'] ) {
				$content = BlockContent::restore( $content, wp_unslash( $original['post_content'] ) );
			}
			// Only a verified patch has already run update(). Normal saves and
			// any edits from earlier filters still use the actual stored version.
			if ( \SiteOrigin_Widgets_Block_Abilities::prepared_for( $id, $previous, $content ) ) {
				$previous = $content;
			}
			$import_rule          = ! $id && ! empty( $input['import_id'] ) && ! empty( $input['_sow_import_restricted'] );
			$unwind               = 'post' === ( $post['post_type'] ?? '' ) ? Unwind::copies( $id, $input ) : null;
			$save                 = static function () use ( $content, $previous, $author, $id, $unwind, $import_rule ) {
				return wp_slash( self::rewrite( $content, $previous, $author, $import_rule || Audience::document( $id ), false, $unwind ) );
			};
			$post['post_content'] = Languages::render(
				$id,
				isset( $original['_sow_author_import'] ) && ImportedAuthor::matches( $original ) ? static function () use ( $save ) {
					return ImportedAuthor::during( $save );
				} : $save
			);
		} finally {
			$GLOBALS['post'] = $active;
		}
		return $post;
	}

	public static function saveArea( $instances, $old = array() ) {
		if ( ! is_array( $instances ) ) {
			return $instances;
		}
		foreach ( $instances as $key => $item ) {
			if ( isset( $item['content'] ) && is_string( $item['content'] ) ) {
				// WordPress submits the whole widget_block option even for a
				// single changed sidebar. Unrelated saved entries keep their bytes.
				$prior = Values::text( $old[ $key ]['content'] ?? '' );
				if ( $prior !== $item['content'] ) {
					$instances[ $key ]['content'] = self::rewrite( $item['content'], $prior, 0, false, true );
				}
			}
		}
		return $instances;
	}

	public static function rewrite( string $content, string $previous = '', int $author = 0, bool $restricted = false, bool $area = false, $unwind = null ): string {
		if ( strpos( $content, 'wp:sowb/' ) === false ) {
			return $content;
		}
		return MediaBatch::copy(
			$restricted ? array() : MediaBatch::document( $content ),
			static function () use ( $content, $previous, $author, $restricted, $area, $unwind ) {
				return BlockContent::save( $content, $previous, $author, $restricted, $area, $unwind );
			}
		);
	}
}
