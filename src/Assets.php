<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Assets {
	private static $localized = false;

	public static function register() {
		$base = plugins_url( 'assets/', SOW_BUNDLE_BASE_FILE );
		$version = SOW_BUNDLE_VERSION;
		wp_register_style( 'sowb-front', $base . 'front.css', [], $version );
		wp_register_style( 'sowb-editor', $base . 'editor.css', [ 'wp-components', 'sowb-front' ], $version );
		wp_register_script( 'sowb-front', $base . 'front.js', [], $version, [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_register_script( 'sowb-lottie', $base . 'lottie.js', [ 'sowb-front' ], $version, [ 'in_footer' => true, 'strategy' => 'defer' ] );
		wp_register_script(
			'sowb-editor',
			$base . 'editor.js',
			[ 'wp-element', 'wp-blocks', 'wp-components', 'wp-i18n', 'wp-api-fetch', 'wp-hooks', 'wp-dom-ready', 'wp-data' ],
			$version,
			true
		);
		wp_set_script_translations( 'sowb-editor', 'so-widgets-bundle' );
		add_action( 'admin_print_footer_scripts', [ self::class, 'data' ], 1 );
		add_action( 'wp_print_footer_scripts', [ self::class, 'data' ], 1 );
	}

	public static function editor() {
		if ( ! wp_script_is( 'sowb-editor', 'registered' ) ) {
			self::register();
		}
		if ( current_user_can( 'upload_files' ) && ! did_action( 'wp_enqueue_media' ) ) {
			wp_enqueue_media();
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

	public static function frontend( string $slug ) {
		wp_enqueue_style( 'sowb-front' );
		if ( in_array( $slug, [ 'accordion', 'tabs', 'post-carousel', 'anything-carousel', 'slider', 'layout-slider', 'hero', 'video', 'google-map', 'lottie-player', 'contact', 'headline', 'simple-masonry' ], true ) ) {
			wp_enqueue_script( 'sowb-front' );
		}
	}

	/** No settings values or persisted post data belong in shared editor config. */
	public static function data() {
		if ( self::$localized || ! wp_script_is( 'sowb-editor', 'enqueued' ) ) {
			return;
		}
		self::$localized = true;
		$active = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		$definitions = [];
		foreach ( Catalog::enrolled() as $class => $id ) {
			$widget = Catalog::widget( $class );
			if ( ! $widget ) {
				continue;
			}
			$slug = Catalog::slug( $class );
			$definitions[ $class ] = [
				'name' => wp_strip_all_tags( $widget->name ),
				'id' => $id,
				'slug' => $slug ?: $id,
				'description' => wp_strip_all_tags( $widget->widget_options['description'] ?? '' ),
				'active' => $slug === '' || ! empty( $active[ $slug ] ),
				'blockName' => Catalog::block( $class ),
				'icon' => Catalog::all()[ $slug ][3] ?? 'screenoptions',
				'fields' => self::publicFields( $widget->form_options() ),
				'defaults' => Legacy::upgrade( $slug, [] ),
			];
		}
		$config = [
			'widgets' => $definitions,
			'media' => current_user_can( 'upload_files' ),
			'postTypes' => wp_list_pluck( get_post_types( [ 'public' => true ], 'objects' ), 'label' ),
			'images' => array_values( array_unique( array_merge( get_intermediate_image_sizes(), [ 'full' ] ) ) ),
			'fonts' => array_keys( siteorigin_widgets_font_families() ),
			'icons' => plugins_url( 'assets/fonts/', SOW_BUNDLE_BASE_FILE ),
			'families' => Icons::names(),
			'editor' => did_action( 'enqueue_block_editor_assets' ) > 0,
		];
		wp_add_inline_script( 'sowb-editor', 'window.sowbConfig=' . wp_json_encode( $config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

	public static function publicFields( array $schema ) : array {
		$allowed = array_flip( [ 'type', 'label', 'default', 'description', 'placeholder', 'min', 'max', 'step', 'unit', 'units', 'multiple', 'rows', 'options', 'class', 'item_name', 'repeater', 'library', 'hidden', 'presets', 'required', 'state_emitter', 'state_handler' ] );
		$out = [];
		foreach ( $schema as $key => $field ) {
			if ( ! is_array( $field ) || ! isset( $field['type'] ) ) {
				continue;
			}
			$out[ $key ] = array_intersect_key( $field, $allowed );
			if ( isset( $field['fields'] ) && is_array( $field['fields'] ) && $field['type'] !== 'posts' ) {
				$out[ $key ]['fields'] = self::publicFields( $field['fields'] );
			}
			if ( isset( $field['label'] ) && is_string( $field['label'] ) ) {
				$out[ $key ]['label'] = wp_strip_all_tags( translate( $field['label'], 'so-widgets-bundle' ) );
			}
		}
		return $out;
	}
}
