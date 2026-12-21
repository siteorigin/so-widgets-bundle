<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Blog query data and layout used by the public widget and theme templates. */
final class Blog {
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
		$control['presets'] = array();
		foreach ( (array) apply_filters( 'siteorigin_widgets_blog_templates', $choices ) as $slug => $choice ) {
			if ( ! is_string( $slug ) || ! $slug || sanitize_key( $slug ) !== $slug ) {
				continue;
			}
			$control['options'][ $slug ] = is_array( $choice ) ? Values::text( $choice['label'] ?? $slug ) : Values::text( $choice );
			$control['presets'][ $slug ] = is_array( $choice ) ? (array) ( $choice['values'] ?? array() ) : array();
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
