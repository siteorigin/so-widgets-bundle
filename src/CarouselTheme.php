<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * The carousel's PHP presentation filter can supply an item loop. Keep the
 * selected template server-side, and let the extension choose it again on AJAX.
 */
final class CarouselTheme {
	private $file;
	private $options;

	private function __construct( string $file, array $options ) {
		$this->file    = $file;
		$this->options = $options;
	}

	public static function from( array $settings, bool $ajax = false, array $instance = array() ) {
		$file = $ajax ? apply_filters( 'siteorigin_post_carousel_ajax_item_template', '', $instance ) : ( $settings['item_template'] ?? '' );
		if ( ! is_string( $file ) || $file === '' || wp_is_stream( $file ) || strpos( $file, "\0" ) !== false ) {
			return null;
		}
		$file = realpath( $file );
		if ( ! $file || pathinfo( $file, PATHINFO_EXTENSION ) !== 'php' || ! is_file( $file ) || ! is_readable( $file ) ) {
			return null;
		}
		$roots = array( WP_PLUGIN_DIR, get_template_directory(), get_stylesheet_directory() );
		if ( defined( 'SITEORIGIN_PREMIUM_BASE_FILE' ) ) {
			$roots[] = dirname( SITEORIGIN_PREMIUM_BASE_FILE );
		}
		foreach ( $roots as $root ) {
			$folder = realpath( $root );
			if ( $folder && strpos( $file, $folder . DIRECTORY_SEPARATOR ) === 0 ) {
				unset( $settings['item_template'], $settings['posts'], $settings['args'] );
				return new self( $file, $settings );
			}
		}
		return null;
	}

	public function stored(): array {
		$out = array();
		foreach ( $this->options as $name => $value ) {
			if ( is_scalar( $value ) || $name === 'image_size' && is_array( $value ) ) {
				$out[ $name ] = $value;
			}
		}
		return $out;
	}

	public function render( \WP_Query $source, array $instance, array $args = array(), bool $ajax = false ): array {
		$posts        = clone $source;
		$posts->posts = array();
		foreach ( $source->posts as $post ) {
			if ( Queries::visible( $post ) && ( ! $ajax || $post->post_password === '' ) ) {
				$posts->posts[] = $post;
			}
		}
		$posts->post_count = count( $posts->posts );
		if ( ! $posts->post_count ) {
			return array( '', 0 );
		}
		$posts->rewind_posts();
		$settings = array(
			'posts' => $posts,
			'args'  => $args,
		) + $this->options;
		$file     = $this->file;
		$html     = Posts::withPost(
			$posts,
			$posts->posts[0],
			static function () use ( $settings, $file, $instance, $args ) {
				ob_start();
				try {
					include $file;
					return ob_get_contents();
				} finally {
					ob_end_clean();
				}
			}
		);
		return array( $html, $posts->post_count );
	}
}
