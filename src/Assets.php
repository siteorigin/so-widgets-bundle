<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Assets {
	private static $localized   = false;
	private static $templates   = false;
	private static $icon_config = array();
	private static $styles      = array();

	/** Optional controls can come from a template, wrapper or output filter. */
	private static $controls = array(
		'headline' => array( 'data-fit-text-compressor' ),
		'video'    => array( 'data-toggle-playback', 'data-show-cover' ),
		'blog'     => array( 'sow-blog-layout-masonry', 'sow-portfolio-filter-terms', 'data-sow-blog-scroll', 'data-navigation' ),
	);

	/**
	 * Shared sheets are requested once, even for repeated or nested widgets. The
	 * editor widget uses the base rules only. Other widgets can request icons
	 * while rendering, independently of their own control styles.
	 */
	const SHEETS = array(
		'fonts'            => array( 'icon' ),
		'headline'         => array( 'headline' ),
		'button'           => array( 'button' ),
		'button-grid'      => array( 'button-grid' ),
		'button-icon'      => array( 'button-icon' ),
		'cta'              => array( 'cta' ),
		'classic-cta'      => array( 'classic-cta' ),
		'social'           => array( 'social-media-buttons' ),
		'classic-social'   => array( 'classic-social-media-buttons' ),
		'classic-recent'   => array( 'classic-recent-posts' ),
		'classic-features' => array( 'classic-features' ),
		'features'         => array( 'features' ),
		'price-table'      => array( 'price-table' ),
		'classic-prices'   => array( 'classic-price-table' ),
		'testimonial'      => array( 'testimonial' ),
		'classic-quotes'   => array( 'classic-testimonial' ),
		'panels'           => array( 'accordion', 'tabs' ),
		'classic-panels'   => array( 'classic-accordion', 'classic-tabs' ),
		'image'            => array( 'image' ),
		'gallery'          => array( 'image-grid' ),
		'masonry'          => array( 'simple-masonry' ),
		'video'            => array( 'video' ),
		'lottie'           => array( 'lottie-player' ),
		'map'              => array( 'google-map' ),
		'blog'             => array( 'blog' ),
		'classic-blog'     => array( 'classic-blog' ),
		'recent-posts'     => array( 'recent-posts' ),
		'author-box'       => array( 'author-box' ),
		'taxonomy'         => array( 'taxonomy' ),
		'slides'           => array( 'hero', 'slider', 'layout-slider', 'post-carousel', 'anything-carousel' ),
		'slider'           => array( 'hero', 'slider', 'layout-slider' ),
		'classic-slider'   => array( 'classic-hero', 'classic-layout-slider', 'classic-slider' ),
		'carousel'         => array( 'post-carousel', 'anything-carousel' ),
		'classic-carousel' => array( 'classic-post-carousel' ),
		'classic-anything' => array( 'classic-anything-carousel' ),
		'contact'          => array( 'contact' ),
		'contact-select'   => array( 'contact-select' ),
		'classic-contact'  => array( 'classic-contact' ),
	);

	public static function register() {
		$base         = plugins_url( 'assets/', SOW_BUNDLE_BASE_FILE );
		$version      = SOW_BUNDLE_VERSION;
		self::$styles = array();
		$prefix       = 'sowb-front';
		foreach ( array( 'base' => array() ) + self::SHEETS as $sheet => $slugs ) {
			$handle   = $sheet === 'base' ? $prefix : $prefix . '-' . $sheet;
			$filename = 'front-' . $sheet . '.css';
			if ( wp_register_style( $handle, $base . $filename, $sheet === 'base' ? array() : array( $prefix ), $version ) ) {
				// WordPress decides which small files to inline in the head or footer.
				wp_style_add_data( $handle, 'path', SOW_BUNDLE_DIR . 'assets/' . $filename );
			}
			foreach ( $slugs as $slug ) {
				self::$styles[ $slug ][] = $handle;
			}
		}
		wp_register_style( 'sowb-canvas', $base . 'front.css', array( $prefix ), $version );
		wp_register_style( 'sowb-editor', $base . 'editor.css', array( 'wp-components', 'sowb-canvas' ), $version );
		wp_register_script(
			'sowb-front',
			$base . 'front.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'sowb-classic-cta',
			$base . 'classic-cta.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'sowb-click-actions',
			$base . 'click-actions.js',
			array(),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'sowb-contact-select',
			$base . 'contact-select.js',
			array( 'sowb-front' ),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'sowb-lottie',
			$base . 'lottie.js',
			array( 'sowb-front' ),
			$version,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'sowb-classic-recovery',
			$base . 'classic-recovery.js',
			array( 'wp-element', 'wp-i18n' ),
			$version,
			true
		);
		wp_set_script_translations( 'sowb-classic-recovery', 'so-widgets-bundle', SOW_BUNDLE_DIR . 'languages' );
		wp_register_script(
			'sowb-editor',
			$base . 'editor.js',
			array( 'wp-element', 'wp-blocks', 'wp-components', 'wp-keycodes', 'wp-i18n', 'wp-api-fetch', 'wp-hooks', 'wp-dom-ready', 'wp-data' ),
			$version,
			true
		);
		wp_set_script_translations( 'sowb-editor', 'so-widgets-bundle', SOW_BUNDLE_DIR . 'languages' );
		add_action( 'admin_footer', array( self::class, 'templates' ) );
		add_action( 'admin_print_footer_scripts', array( self::class, 'data' ), 1 );
		add_action( 'wp_print_footer_scripts', array( self::class, 'data' ), 1 );
	}

	/** Register before Gutenberg creates its current and deprecated attribute maps. */
	public static function visibilitySchema() {
		$blocks = wp_scripts()->registered['wp-blocks'] ?? null;
		$handle = 'siteorigin-block-attributes-v1';
		if ( ! $blocks || in_array( $handle, $blocks->deps, true ) ) {
			return;
		}
		wp_register_script( $handle, plugins_url( 'assets/visibility-schema.js', SOW_BUNDLE_BASE_FILE ), array( 'wp-hooks' ), SOW_BUNDLE_VERSION );
		$blocks->deps[] = $handle;
	}

	public static function editor() {
		if ( ! wp_script_is( 'sowb-editor', 'registered' ) ) {
			self::register();
		}
		if ( 'widgets.php' === ( $GLOBALS['pagenow'] ?? '' ) && ! wp_use_widgets_block_editor() ) {
			$editor = wp_scripts()->registered['sowb-editor'] ?? null;
			if ( $editor && ! in_array( 'sowb-classic-recovery', $editor->deps, true ) ) {
				$editor->deps[] = 'sowb-classic-recovery';
			}
		}
		if ( current_user_can( 'upload_files' ) && ! did_action( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
		}
		// Use WordPress's dynamic editor API. It loads the classic editor handle
		// only and does not depend on the block editor package in widget screens.
		if ( ! did_action( 'wp_enqueue_editor' ) && user_can_richedit() ) {
			wp_enqueue_editor();
		}
		if ( ! isset( self::$icon_config[ get_current_blog_id() ] ) ) {
			self::$icon_config[ get_current_blog_id() ] = Icons::editor();
		}
		wp_enqueue_style( 'sowb-editor' );
		wp_enqueue_script( 'sowb-editor' );
	}

	public static function canvas() {
		if ( is_admin() ) {
			wp_enqueue_style( 'sowb-front' );
			wp_enqueue_style( 'sowb-editor' );
		}
	}

	/** Rendering determines the widget set, including nested widgets and late sidebars. */
	public static function styles( string $slug ) {
		wp_enqueue_style( 'sowb-front' );
		if ( wp_style_is( 'sowb-canvas' ) || wp_style_is( 'sowb-canvas', 'done' ) ) {
			return;
		}
		$handles = self::$styles[ $slug ] ?? array();
		$classic = self::$styles[ 'classic-' . $slug ] ?? array();
		if ( $classic && Context::legacy() ) {
			$handles = in_array( $slug, array( 'price-table', 'testimonial' ), true ) ? $classic : array_merge( $handles, $classic );
		}
		foreach ( $handles as $handle ) {
			wp_enqueue_style( $handle );
		}
	}

	/** Preserve explicit enqueues, even when no widget HTML is rendered here. */
	public static function widget( string $slug, \SiteOrigin_Widget $widget ) {
		if ( isset( self::$controls[ $slug ] ) && Context::active() === $widget ) {
			self::styles( $slug );
		} else {
			self::frontend( $slug );
		}
	}

	/** Premium navigation can insert filter controls on subsequent Blog pages. */
	public static function rendered( string $slug, $html ) {
		if ( ! isset( self::$controls[ $slug ] ) || ! is_string( $html ) || wp_script_is( 'sowb-front' ) || Context::amp() ) {
			return;
		}
		foreach ( self::$controls[ $slug ] as $marker ) {
			if ( false !== stripos( $html, $marker ) ) {
				wp_enqueue_script( 'sowb-front' );
				return;
			}
		}
	}

	public static function frontend( string $slug ) {
		self::styles( $slug );
		if ( $slug === 'cta' && Context::legacy() && ! Context::amp() ) {
			wp_enqueue_script( 'sowb-classic-cta' );
		}
		if ( ! Context::amp() && in_array( $slug, array( 'accordion', 'tabs', 'post-carousel', 'anything-carousel', 'slider', 'layout-slider', 'hero', 'video', 'google-map', 'lottie-player', 'contact', 'headline', 'simple-masonry', 'blog' ), true ) ) {
			wp_enqueue_script( 'sowb-front' );
		}
	}

	/** Restrict shared footer templates to enrolled forms or an explicit API call. */
	public static function templates( $direct = false ) {
		if ( self::$templates || ( true !== $direct && ! wp_script_is( 'sowb-editor', 'enqueued' ) ) ) {
			return;
		}
		// Builder integrations can request a footer for each enrolled widget.
		// Providers generally emit templates with shared, document-wide IDs.
		self::$templates = true;
		do_action( 'siteorigin_widgets_footer_admin_templates' );
	}

	/** No settings values or persisted post data belong in shared editor config. */
	public static function data() {
		if ( self::$localized || ! wp_script_is( 'sowb-editor', 'enqueued' ) ) {
			return;
		}
		self::$localized = true;
		$active          = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		$drafts          = ClassicDrafts::scope();
		$definitions     = array();
		$variables       = array();
		$reader          = new FieldVariables();
		foreach ( Catalog::enrolled() as $class => $id ) {
			$widget = Catalog::widget( $class );
			if ( ! $widget ) {
				continue;
			}
			$slug     = Catalog::slug( $class );
			$fields   = $widget->form_options();
			$declared = $reader->collect( $widget, $fields );
			if ( $declared ) {
				$variables[ $class ] = $declared;
			}
			$exposed = self::publicFields( $fields, $widget );
			if ( $drafts && $slug ) {
				ClassicDrafts::controls( $exposed, Catalog::schema( $slug ) );
			}
			$definitions[ $class ] = array(
				'name'        => wp_strip_all_tags( $widget->name ),
				'id'          => $id,
				'slug'        => $slug ?: $id,
				'description' => wp_strip_all_tags( $widget->widget_options['description'] ?? '' ),
				'active'      => $slug === '' || ! empty( $active[ $slug ] ),
				'blockName'   => Catalog::block( $class ),
				'fields'      => $exposed,
				'defaults'    => Legacy::upgrade( $slug, array() ),
			) + BlockIcon::definition( $id, $slug );
		}
		$config = array(
			'widgets'    => $definitions,
			'postId'     => get_the_ID() ?: 0,
			'ajax'       => admin_url( 'admin-ajax.php' ),
			'nonces'     => array(
				'widgets' => current_user_can( 'edit_posts' ) ? wp_create_nonce( 'widgets_action' ) : '',
				'images'  => Stock::enabled() ? wp_create_nonce( 'so-image' ) : '',
			),
			'media'      => current_user_can( 'upload_files' ),
			'postTypes'  => wp_list_pluck( get_post_types( array( 'public' => true ), 'objects' ), 'label' ),
			'images'     => array_values( array_unique( array_merge( get_intermediate_image_sizes(), array( 'full' ) ) ) ),
			'fonts'      => array_keys( Fonts::SYSTEM ),
			'palettes'   => self::palette(),
			'icons'      => plugins_url( 'assets/fonts/', SOW_BUNDLE_BASE_FILE ),

			'editor'     => did_action( 'enqueue_block_editor_assets' ) > 0,
			'widgetArea' => in_array( $GLOBALS['pagenow'] ?? '', array( 'widgets.php', 'customize.php' ), true ) && wp_use_widgets_block_editor(),
		) + ( self::$icon_config[ get_current_blog_id() ] ?? Icons::editor() );
		if ( 'widgets.php' === ( $GLOBALS['pagenow'] ?? '' ) ) {
			$config['classicDrafts'] = $drafts;
		}
		if ( $variables ) {
			$fields = wp_json_encode( $variables, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
			if ( $fields ) {
				wp_add_inline_script( 'sowb-editor', 'window.sow_field_javascript_variables=Object.assign(Object.create(null),' . $fields . ',window.sow_field_javascript_variables||{});', 'before' );
			}
		}
		wp_add_inline_script( 'sowb-editor', 'window.sowbConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	/** Keep the theme's order before editor extensions and per-control swatches. */
	public static function palette( $local = array() ) {
		if ( $local === false ) {
			return false;
		}
		$available = wp_get_global_settings( array( 'color', 'palette' ) );
		$theme     = array_merge( $available['theme'] ?? array(), $available['custom'] ?? array() );
		$initial   = self::swatches( $theme );
		$filtered  = apply_filters( 'siteorigin_widget_color_palette', $initial );
		if ( $filtered === false ) {
			return false;
		}
		$colors = self::swatches( array_merge( (array) $filtered, is_array( $local ) ? $local : array() ) );
		return $colors ?: self::swatches( $available['default'] ?? array() );
	}

	private static function swatches( $choices ): array {
		$result = array();
		foreach ( (array) $choices as $choice ) {
			$color = is_array( $choice ) ? ( $choice['color'] ?? '' ) : $choice;
			$color = Css::color( $color );
			if ( $color !== '' && ! isset( $result[ strtolower( $color ) ] ) ) {
				$result[ strtolower( $color ) ] = $color;
			}
		}
		return array_values( $result );
	}

	/** Extension help text supports lists, code samples and links, without form controls. */
	public static function instructions( $value ): string {
		$inline    = array( 'b', 'i', 'em', 'strong', 'span', 'small', 'p', 'br', 'div', 'ul', 'ol', 'li', 'code', 'pre', 'h3', 'h4', 'h5', 'h6' );
		$tags      = array_fill_keys( $inline, array() );
		$tags['a'] = array(
			'href'   => true,
			'title'  => true,
			'rel'    => true,
			'target' => true,
		);
		return wp_kses( Values::text( $value ), $tags, array( 'http', 'https', 'mailto' ) );
	}

	/** Shared choices for native React forms and the PHP field adapter. */
	public static function linkControl( array $field ): array {
		$out = array( 'type' => 'link' );
		foreach ( array( 'readonly', 'single', 'published_only', 'allow_shortcode' ) as $flag ) {
			if ( isset( $field[ $flag ] ) ) {
				$out[ $flag ] = Values::yes( $field[ $flag ] );
			}
		}
		return $out + self::postTypes( $field );
	}

	private static function postTypes( array $field ): array {
		$out   = array();
		$types = $field['post_types'] ?? null;
		if ( is_array( $types ) ) {
			$types = array_filter( array_map( 'sanitize_key', array_filter( $types, 'is_string' ) ) );
			if ( $types ) {
				$out['post_types'] = array_values( array_unique( $types ) );
			}
		}
		return $out;
	}

	/** Extension search controls. A caller may add flags, never replace request routing or credentials. */
	public static function autocomplete( array $field ): array {
		$source   = $field['source'] ?? 'posts';
		$out      = array(
			'type'     => 'autocomplete',
			'multiple' => Values::yes( $field['multiple'] ?? true ),
			'source'   => in_array( $source, array( 'posts', 'terms' ), true ) ? $source : '',
		) + self::postTypes( $field );
		$reserved = array( 'action', 'postid', 'posttypes', 'query', 'term', 'language', 'nonce', 'constructor', 'prototype' );
		foreach ( (array) ( $field['ajax_data'] ?? array() ) as $name => $value ) {
			if ( is_string( $name ) && preg_match( '/^[a-z][a-z0-9_-]{0,63}$/iD', $name ) && ! in_array( strtolower( $name ), $reserved, true ) && is_scalar( $value ) ) {
				$out['ajax_data'][ $name ] = $value;
			}
		}
		return $out;
	}

	/** Public class names are used by extension scripts in both form engines. */
	public static function selectClasses( array $field ): array {
		$classes = array();
		foreach ( (array) ( $field['input_css_classes'] ?? array() ) as $item ) {
			foreach ( preg_split( '/\s+/', trim( Values::text( $item ) ) ) as $name ) {
				if ( '' !== $name && sanitize_html_class( $name ) === $name ) {
					$classes[] = $name;
				}
			}
		}
		if ( ! empty( $field['select2'] ) ) {
			$classes[] = 'sow-select2';
		}
		return array_values( array_unique( $classes ) );
	}

	public static function publicFields( array $schema, $widget = null, array $stack = array(), int $depth = 0 ): array {
		return PasswordFields::schema( self::descriptors( $schema, $widget, $stack, $depth ) );
	}

	private static function descriptors( array $schema, $widget, array $stack, int $depth ): array {
		if ( $depth >= Values::MAX_DEPTH ) {
			return array();
		}
		$allowed = array_flip( array( 'type', 'label', 'default', 'description', 'placeholder', 'min', 'max', 'step', 'unit', 'units', 'default_unit', 'multiple', 'rows', 'custom_size', 'custom_size_enforce', 'options', 'class', 'item_name', 'repeater', 'library', 'image_search', 'hidden', 'presets', 'values', 'default_preset', 'state', 'preset_scope', 'preserve_custom', 'required', 'show_count', 'posts_limit', 'state_emitter', 'state_handler', 'alpha', 'palettes' ) );
		$out     = array();
		foreach ( $schema as $key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['type'] ) ) {
				continue;
			}
			$out[ $key ] = array_intersect_key( $field, $allowed );
			if ( 'date_output_format' === $key && 'sow-recent-posts' === ( $widget->id_base ?? '' )
				&& isset( $field['options'][''] ) && ( $field['default'] ?? null ) === get_option( 'date_format' ) ) {
				// Save the editor's site-default choice without freezing today's
				// PHP date pattern into new blocks or nested widget instances.
				$out[ $key ]['default'] = '';
			}
			if ( in_array( $field['type'], array( 'select', 'multi-select' ), true ) ) {
				$classes = self::selectClasses( $field );
				if ( $classes ) {
					$out[ $key ]['input_css_classes'] = $classes;
				}
				if ( ! empty( $field['select2'] ) ) {
					$out[ $key ]['select2'] = true;
				}
			}
			if ( in_array( $field['type'], array( 'date-range', 'date_range' ), true ) && DateRange::mode( $field ) ) {
				$out[ $key ]['date_type'] = DateRange::mode( $field );
			}
			if ( in_array( $field['type'], Values::MULTIPLE_MEDIA, true ) ) {
				$out[ $key ] = \SiteOrigin_Widget_Field_Multiple_Media::presentation( $field ) + $out[ $key ];
			}
			if ( 'autocomplete' === $field['type'] ) {
				$out[ $key ] = self::autocomplete( $field ) + $out[ $key ];
			}
			if ( 'link' === $field['type'] ) {
				$out[ $key ] += self::linkControl( $field );
			}
			if ( 'select' === $field['type'] && is_array( $field['value_aliases'] ?? null ) && empty( $field['multiple'] ) ) {
				$out[ $key ]['value_aliases'] = array_map( 'strval', array_filter( $field['value_aliases'], 'is_scalar' ) );
			}
			if ( 'measurement' === $field['type'] && ( isset( $field['units'] ) || has_filter( 'siteorigin_widgets_get_measurements_list' ) || has_filter( 'siteorigin_widgets_measurements' ) ) ) {
				$out[ $key ]['units'] = Measurement::units( $field );
			}
			if ( 'builder' === $field['type'] ) {
				$type                        = Values::text( $field['builder_type'] ?? '' );
				$out[ $key ]['builder_type'] = preg_match( '/^[A-Za-z0-9_-]+$/D', $type ) ? $type : 'sow-builder-field';
			}
			if ( $field['type'] === 'html' && isset( $field['markup'] ) ) {
				$out[ $key ]['markup'] = self::instructions( $field['markup'] );
			}
			if ( $field['type'] === 'color' && isset( $field['palettes'] ) ) {
				$out[ $key ]['palettes'] = $field['palettes'] === false ? false : self::swatches( $field['palettes'] );
			}
			if ( $field['type'] === 'tinymce' ) {
				$id                               = 'widget-' . ( $widget->id_base ?? 'sow' ) . '-1-' . sanitize_key( $key );
				$out[ $key ]['visual']            = RichEditor::settings( $id, $field );
				$out[ $key ]                     += RichEditor::media( $id, $field );
				$out[ $key ]['quicktags_buttons'] = RichEditor::quicktags( $id, $field );
			}
			if ( $field['type'] === 'widget' ) {
				$class = Values::text( $field['class'] ?? '' );
				if ( $class && ! in_array( $class, $stack, true ) ) {
					$nested                = Values::children( $field, $widget );
					$out[ $key ]['fields'] = self::descriptors( $nested, Catalog::widget( $class ), array_merge( $stack, array( $class ) ), $depth + 1 );
				} elseif ( ! $class && is_array( $field['fields'] ?? null ) ) {
					$out[ $key ]['fields'] = self::descriptors( $field['fields'], $widget, $stack, $depth + 1 );
				} else {
					unset( $out[ $key ]['default'] );
				}
			} elseif ( $field['type'] === 'posts' ) {
				if ( ! empty( $field['post_types'] ) && is_array( $field['post_types'] ) ) {
					$types                     = self::postTypes( $field )['post_types'] ?? array();
					$out[ $key ]['post_types'] = array_values( array_intersect( $types, array_merge( array( '_all' ), get_post_types( array( 'public' => true ) ) ) ) );
				}
				$query = array_replace( (array) ( $field['fields'] ?? array() ), (array) ( $field['query_fields'] ?? array() ) );
				foreach ( $query as $name => $options ) {
					if ( ! is_array( $options ) || 'password' === ( $options['type'] ?? '' ) ) {
						continue;
					}
					$control = array_intersect_key( $options, array_flip( array( 'label', 'description', 'default', 'placeholder', 'remove' ) ) );
					if ( isset( $options['options'] ) && is_array( $options['options'] ) ) {
						// Choices are a map of query values to labels. Never expose
						// editor initialization callbacks or backend field objects.
						$control['options'] = array_map( 'strval', array_filter( $options['options'], 'is_scalar' ) );
					}
					$out[ $key ]['query_fields'][ $name ] = $control;
				}
			} elseif ( isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$out[ $key ]['fields'] = self::descriptors( $field['fields'], $widget, $stack, $depth + 1 );
			}
			if ( $field['type'] === 'notify' && ! empty( $field['custom_label'] ) && is_string( $field['custom_label'] ) ) {
				$out[ $key ]['type']  = 'message';
				$out[ $key ]['label'] = wp_strip_all_tags( $field['custom_label'] );
			} elseif ( isset( $field['label'] ) && is_string( $field['label'] ) ) {
				$out[ $key ]['label'] = wp_strip_all_tags( $field['label'] );
			}
		}
		return $out;
	}
}
