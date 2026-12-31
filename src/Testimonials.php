<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Linked portraits, attributions and rich text in the Testimonials widget. */
final class Testimonials {
	/** Only an explicit alignment should override theme or editor styles. */
	public static function alignment( $choice ): string {
		return in_array( $choice, array( 'left', 'center', 'right' ), true ) ? $choice : '';
	}

	/**
	 * In the first block, empty controls were serialized as empty values.
	 * Use the same visible result for omitted values in an early block, while
	 * ordinary widget calls and newly created designs keep the form defaults.
	 */
	public static function block( array $data ): array {
		$screen = array(
			'per_line'   => 1,
			'image_size' => 0,
			'width'      => 0,
		);
		return array_replace_recursive(
			array(
				'settings' => array(
					'per_line'   => 1,
					'responsive' => array(
						'mobile' => $screen,
						'tablet' => $screen,
					),
				),
				'design'   => array(
					'image'         => array(
						'image_shape' => '',
						'image_size'  => 0,
					),
					'colors'        => array( 'text_color' => '' ),
					'padding'       => 0,
					'border_radius' => 0,
					'user_position' => '',
					'layout'        => '',
				),
			),
			$data
		);
	}

	/**
	 * A template calling testimonial_user_image() expects a CSS frame for
	 * circles. In the live widget use a real image for screen readers, image
	 * indexes, lazy loading and the copy left behind on deactivation.
	 */
	public static function image( $id, array $design, $fallback, $name = null ): string {
		$square = 'square' === ( $design['image']['image_shape'] ?? '' );
		if ( ! $square && null === $name ) {
			$src = esc_url_raw( Media::source( $id, $fallback ), array( 'http', 'https' ) );
			if ( ! $src ) {
				return '';
			}
			$src = str_replace( array( '"', '\\', "\n", "\r" ), array( '%22', '%5C', '%0A', '%0D' ), $src );
			return Html::tag(
				'div',
				array(
					'class' => 'sow-round-image-frame',
					'style' => 'background-image:url("' . $src . '")',
				),
				''
			);
		}
		$markup = Html::image(
			$id,
			$fallback,
			'full',
			array(
				'alt'   => Values::text( $name ),
				'class' => $square ? 'sow-image-shape-square' : 'sow-image-shape-round',
			)
		);
		return $square || ! $markup ? $markup : Html::wrap( 'sow-round-image-frame', $markup );
	}

	private static function author( array $item, array $design, bool $classic ): string {
		$url    = $item['url'];
		$new    = $item['new_window'];
		$name   = $item['name'];
		$place  = $item['location'];
		$colors = $design['colors'];
		$label  = '' === $name ? $place : $name;
		// The first template linked the name only while a portrait field
		// was present. Location links were independent of that condition.
		$link_name = $classic ? ! empty( $item['image'] ) || ! empty( $item['image_fallback'] ) : $item['link_name'];
		$image     = $classic
			? self::image( $item['image'], $design, $item['image_fallback'] ?? '', $label )
			: Html::image( $item['image'], $item['image_fallback'] ?? '', 'thumbnail', array( 'alt' => $label ) );
		if ( $image ) {
			if ( $classic || $item['link_image'] ) {
				// A linked portrait needs a name even on a text-free profile.
				$attrs = '' === $label ? array( 'aria-label' => Html::url( $url ) ) : array();
				$image = Html::link( $url, $image, $new, $attrs );
			}
			if ( $classic ) {
				$image = Html::wrap( 'sow-image-wrapper sow-image-wrapper-shape-' . sanitize_html_class( $design['image']['image_shape'] ), $image );
			}
		}
		$user = '';
		foreach ( array(
			'name'     => $name,
			'location' => $place,
		) as $part => $value ) {
			$is_name = 'name' === $part;
			if ( ! $is_name && '' === $value ) {
				continue;
			}
			$paint = array( 'color' => Css::color( $colors[ $part . '_color' ] ) );
			$text  = esc_html( $value );
			if ( $classic && $is_name ) {
				$text = '<strong>' . $text . '</strong>';
			}
			$text = Html::tag(
				'span',
				array(
					'class' => 'sow-testimonial-' . $part,
					'style' => $paint,
				),
				$text
			);
			if ( '' !== $value && ( ! $is_name || $link_name ) ) {
				$text = Html::link( $url, $text, $new, array( 'style' => $paint ) );
			}
			$user .= $text;
		}
		return Html::wrap( 'sow-testimonial-user', $image . Html::wrap( 'sow-text', $user ) );
	}

	private static function card( array $item, array $design, bool $classic ): string {
		$author = self::author( $item, $design, $classic );
		$colors = $design['colors'];
		$paint  = array( 'background-color' => Css::color( $colors['testimonial_background'] ) );
		$text   = Html::wrap(
			'sow-testimonial-text',
			Html::rich( $item['text'], ! $classic, false ),
			array(
				'background-color' => Css::color( $colors['text_background'] ) ?: ( $classic ? '#f0f0f0' : '' ),
				'color'            => Css::color( $colors['text_color'] ),
			)
		);
		$inside = 'text_above' === $design['layout'] ? $text . $author : $author . $text;
		return Html::wrap(
			'sow-testimonial-wrapper ' . Collections::testimonialClasses( $design ),
			Html::wrap( 'sow-testimonial', $inside, $classic ? $paint : array() ),
			$classic ? array() : $paint
		);
	}

	public static function render( array $data, array $args ): string {
		$classic  = Context::legacy();
		$design   = $data['design'];
		$settings = $data['settings'];
		$style    = array(
			'--sow-cols'            => (int) Values::number( $settings['per_line'], 1, 24, $classic ? 1 : 3 ),
			'--sow-avatar'          => Css::length( $design['image']['image_size'] ),
			'--sow-avatar-rounding' => $design['image']['image_shape'] === 'round' ? '50%' : '0',
			'--sow-pad'             => Css::length( $design['padding'] ),
			'--sow-radius'          => Css::length( $design['border_radius'] ),
		);
		foreach ( array( 'tablet', 'mobile' ) as $device ) {
			$values                                  = $settings['responsive'][ $device ];
			$style[ '--sow-' . $device . '-cols' ]   = (int) Values::number( $values['per_line'], 1, 24, 1 );
			$style[ '--sow-' . $device . '-avatar' ] = Css::length( $values['image_size'] );
		}
		$content = '';
		foreach ( $data['testimonials'] as $item ) {
			$content .= self::card( $item, $design, $classic );
		}
		$class = $classic ? 'sow-testimonials sow-testimonials-classic' : 'sow-testimonials sow-testimonials-modern';
		$align = self::alignment( $design['text_alignment'] ?? null );
		if ( $align ) {
			$class                     .= ' sow-quotes-aligned';
			$style['--sow-quote-align'] = $align;
		}
		if ( $design['equalize_testimonial_height'] ) {
			$class .= ' sow-equal-height';
		}
		return Html::title( $data['title'], $args ) . Html::wrap( $class . Responsive::testimonials( $settings ), $content, $style );
	}
}
