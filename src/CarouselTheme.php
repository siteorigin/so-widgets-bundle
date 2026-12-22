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

	/** Absolute paths for PHP extensions that add content around the default list. */
	public static function path( string $slug ): string {
		return SOW_BUNDLE_DIR . ( 'post-carousel' === $slug ? 'widgets/post-carousel/tpl/item.php' : 'widgets/anything-carousel/tpl/item.php' );
	}

	public static function from( array $settings, bool $ajax = false, array $instance = array() ) {
		$file = $ajax ? apply_filters( 'siteorigin_post_carousel_ajax_item_template', 'tpl/item.php', $instance ) : ( $settings['item_template'] ?? '' );
		if ( ! $file || 'tpl/item.php' === $file || self::path( 'post-carousel' ) === $file || self::path( 'anything-carousel' ) === $file ) {
			return null;
		}
		$roots = defined( 'SITEORIGIN_PREMIUM_BASE_FILE' ) ? array( dirname( SITEORIGIN_PREMIUM_BASE_FILE ) ) : array();
		$file  = ExtensionFiles::resolve( $file, array( 'php' ), $roots );
		if ( ! $file ) {
			return null;
		}
		unset( $settings['item_template'], $settings['posts'], $settings['args'] );
		return new self( $file, $settings );
	}

	/**
	 * Allow a theme to include the original path even after overriding the
	 * filter. Render the list directly so its replacement never calls itself.
	 */
	public static function builtin( string $slug, array $settings, array $instance, $widget = null ): string {
		$widget = $widget instanceof \SiteOrigin_Widget_Base_Carousel ? $widget : Catalog::widget( $slug );
		if ( ! $widget || Context::portable() ) {
			return '';
		}
		unset( $settings['item_template'] );
		$settings['attributes']['widget'] = 'post-carousel' === $slug ? 'post' : 'anything';
		$data                             = Slides::configured( $widget->add_defaults( Catalog::schema( $slug ), $instance ), $settings );
		if ( 'anything-carousel' === $slug ) {
			return Slides::itemMarkup( $data, Slides::itemList( $data, false, $widget ), Context::legacy() );
		}
		$query = $settings['posts'] ?? null;
		return $query instanceof \WP_Query ? self::postItems( $query, $data, wp_doing_ajax() ) : '';
	}

	public static function postItems( \WP_Query $query, array $data, bool $ajax ): string {
		$markup = '';
		unset( $data['_sow_carousel_query'], $data['_sow_carousel_theme'] );
		foreach ( $query->posts as $post ) {
			if ( Queries::visible( $post ) && ( ! $ajax || '' === $post->post_password ) ) {
				$markup .= Posts::withPost(
					$query,
					$post,
					static function () use ( $post, $data ) {
						return Html::wrap( 'sow-carousel-item', Posts::slide( $data, $post ) );
					}
				);
			} else {
				$title = Posts::titleOnly( 'post-carousel', $data, $post );
				if ( '' !== $title ) {
					$markup .= Html::wrap( 'sow-carousel-item', $title );
				}
			}
		}
		return $markup;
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

	/** Include a trusted theme once per complete list, in the widget’s scope. */
	public function items( array $instance, array $args, $widget, array $context = array() ): string {
		$settings = array( 'item_template' => $this->file ) + $context + $this->options;
		unset( $instance['_sow_carousel_theme'], $instance['_sow_carousel_query'] );
		$display = function ( $settings, $args, $instance ) {
			ob_start();
			try {
				include $settings['item_template'];
				return ob_get_contents();
			} finally {
				ob_end_clean();
			}
		};
		return $display->call( $widget, $settings, $args, $instance );
	}

	public function render( \WP_Query $source, array $instance, array $args = array(), bool $ajax = false, $widget = null ): array {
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
		$context = array(
			'posts' => $posts,
			'args'  => $args,
		);
		$widget  = $widget ?: Catalog::widget( 'post-carousel' );
		$html    = Posts::withPost(
			$posts,
			$posts->posts[0],
			function () use ( $context, $widget, $instance, $args ) {
				return $this->items( $instance, $args, $widget, $context );
			}
		);
		return array( $html, $posts->post_count );
	}
}
