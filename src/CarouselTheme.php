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
		$file  = $ajax ? apply_filters( 'siteorigin_post_carousel_ajax_item_template', '', $instance ) : ( $settings['item_template'] ?? '' );
		$roots = defined( 'SITEORIGIN_PREMIUM_BASE_FILE' ) ? array( dirname( SITEORIGIN_PREMIUM_BASE_FILE ) ) : array();
		$file  = ExtensionFiles::resolve( $file, array( 'php' ), $roots );
		if ( ! $file ) {
			return null;
		}
		unset( $settings['item_template'], $settings['posts'], $settings['args'] );
		return new self( $file, $settings );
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
