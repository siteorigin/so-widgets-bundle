<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Blog query data and layout used by the public widget and theme templates. */
final class Blog {
	const LAYOUTS = array( 'standard', 'grid', 'alternate', 'offset', 'masonry', 'portfolio' );

	public static function layout( array $data ): string {
		$requested = sanitize_key( Values::text( $data['template'] ?? '' ) );
		$custom    = $requested && apply_filters( 'siteorigin_widgets_blog_custom_template', false, $data );
		return $custom || in_array( $requested, self::LAYOUTS, true ) ? $requested : 'standard';
	}

	public static function responsive(): string {
		$widget     = Context::active();
		$breakpoint = $widget instanceof \SiteOrigin_Widget_Blog_Widget ? Css::length( $widget->get_global_settings( 'responsive_breakpoint' ) ) : '';
		if ( $breakpoint === '780px' || ! preg_match( '/^\d+(?:\.\d+)?(?:px|em|rem)?$/D', $breakpoint ) ) {
			return '';
		}
		$selector = 'sow-blog-size-' . sanitize_html_class( str_replace( '.', '-', $breakpoint ) );
		Css::queue( '@media(max-width:' . $breakpoint . '){.' . $selector . '{--sow-blog-count:1;--sow-blog-direction:column;--sow-blog-offset:1fr}}' );
		return ' sow-blog-custom ' . $selector;
	}

	/** Only an explicit PHP extension may select a file outside the built-in set. */
	public static function file( array $data ): string {
		$layout  = Values::choices( $data['template'] ?? '', self::LAYOUTS, 'standard' );
		$default = SOW_BUNDLE_DIR . 'widgets/blog/tpl/' . $layout . '.php';
		$custom  = apply_filters( 'siteorigin_widgets_blog_template_file', $default, $data );
		if ( $custom === $default || ! is_string( $custom ) || strpos( $custom, "\0" ) !== false || wp_is_stream( $custom ) ||
			pathinfo( $custom, PATHINFO_EXTENSION ) !== 'php' ) {
			return $default;
		}
		$path = realpath( $custom );
		return $path && is_file( $path ) && is_readable( $path ) && pathinfo( $path, PATHINFO_EXTENSION ) === 'php' ? $path : $default;
	}

	public static function renderer( array $instance, \WP_Query $posts ): callable {
		$template = self::file( $instance );
		return static function ( \WP_Post $post ) use ( $instance, $posts, $template ) {
			return self::entry( $template, $instance, $posts, $post );
		};
	}

	private static function entry( string $template, array $instance, \WP_Query $posts, \WP_Post $post ): string {
		$settings          = $instance['settings'];
		$template_settings = $instance['template_settings'] ?? array();
		$query             = $posts->query;
		$widget            = Context::active();
		$custom            = dirname( $template ) !== SOW_BUNDLE_DIR . 'widgets/blog/tpl' && $widget instanceof \SiteOrigin_Widget_Blog_Widget;
		if ( $custom ) {
			$widget->override_read_more( $settings );
		}
		ob_start();
		try {
			include $template;
			return ob_get_contents();
		} finally {
			ob_end_clean();
			if ( $custom ) {
				$widget->override_read_more( $settings, false );
			}
		}
	}

	public static function form( array $fields ): array {
		$choices = array();
		$control = $fields['template'];
		foreach ( $control['options'] as $slug => $label ) {
			$choices[ $slug ] = array(
				'label'  => $label,
				'values' => $control['presets'][ $slug ] ?? array(),
			);
		}
		$control['options'] = array();
		// Embedded forms rewrite each preset's values under a parent key.
		unset( $control['presets'] );
		foreach ( (array) apply_filters( 'siteorigin_widgets_blog_templates', $choices ) as $slug => $choice ) {
			if ( ! is_string( $slug ) || ! $slug || sanitize_key( $slug ) !== $slug ) {
				continue;
			}
			$control['options'][ $slug ] = array(
				'label'  => is_array( $choice ) ? Values::text( $choice['label'] ?? $slug ) : Values::text( $choice ),
				'values' => is_array( $choice ) ? (array) ( $choice['values'] ?? array() ) : array(),
			);
		}
		$fields['template'] = $control;
		$event              = 'active_template[' . implode( ',', BlogTerms::layouts() ) . ']';
		$visibility         = array(
			$event                   => array( 'show' ),
			'_else[active_template]' => array( 'hide' ),
		);
		$fields['settings']['fields']['filter_categories']['state_handler'] = $visibility;
		$fields['design']['fields']['filter_categories']['state_handler']   = $visibility + array(
			'filter_categories[show]'  => array( 'show' ),
			'_else[filter_categories]' => array( 'hide' ),
		);
		return $fields;
	}

	public static function template( array $data ): array {
		$settings                      = (array) ( $data['settings'] ?? array() );
		$settings['template']          = Values::text( $data['template'] ?? 'standard' );
		$enabled                       = ! empty( $settings['filter_categories'] ) && in_array( $settings['template'], BlogTerms::layouts(), true );
		$settings['filter_categories'] = $enabled;
		$template_settings             = array(
			'date_output_format' => $settings['date_output_format'] ?? null,
			'filter_categories'  => ! empty( $settings['filter_categories'] ),
		);
		$vars                          = BlogPaging::args( $data );
		$posts                         = new \WP_Query( $vars );
		if ( $enabled || $settings['template'] === 'portfolio' ) {
			$template_settings += BlogTerms::facets( $data, $posts, $enabled );
		}
		return array(
			'title'             => Values::text( $data['title'] ?? '' ),
			'settings'          => $settings,
			'template_settings' => $template_settings,
			'posts'             => $posts,
			'query'             => $vars,
		);
	}
}
