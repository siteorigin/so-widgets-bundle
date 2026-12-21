<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Blog query data and layout used by the public widget and theme templates. */
final class Blog {
	public static function template( array $data ): array {
		$settings             = (array) ( $data['settings'] ?? array() );
		$settings['template'] = Values::text( $data['template'] ?? 'standard' );
		$template_settings    = array(
			'date_output_format' => $settings['date_output_format'] ?? null,
			'filter_categories'  => ! empty( $settings['filter_categories'] ),
		);
		$vars                 = BlogPaging::args( $data );
		$posts                = new \WP_Query( $vars );
		return array(
			'title'             => Values::text( $data['title'] ?? '' ),
			'settings'          => $settings,
			'template_settings' => $template_settings,
			'posts'             => $posts,
			'query'             => $vars,
		);
	}
}
