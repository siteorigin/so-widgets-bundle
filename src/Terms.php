<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Resolve the public Taxonomy widget against the current post, including translated terms. */
final class Terms {
	/** Themes can opt in a registered custom taxonomy for this display only. */
	public static function choices(): array {
		$public  = get_taxonomies( array( 'public' => true ), 'names' );
		$names   = apply_filters( 'siteorigin_widgets_taxonomy_names', array_values( $public ) );
		$choices = array();
		foreach ( (array) $names as $name ) {
			if ( ! is_string( $name ) || '' === $name ) {
				continue;
			}
			$taxonomy = get_taxonomy( $name );
			if ( $taxonomy && ( $taxonomy->public || ! $taxonomy->_builtin ) ) {
				$choices[ $name ] = $taxonomy->label;
			}
		}
		return $choices;
	}

	/** Retain a valid but presently unavailable key. Display still requires choices(). */
	public static function missing( string $name, array $choices ): bool {
		return ! isset( $choices[ $name ] ) && preg_match( '/^[a-z0-9_-]{1,32}$/D', $name );
	}

	public static function template( array $data ): array {
		return array(
			'title'          => $data['title'] ?? '',
			'taxonomy_name'  => $data['taxonomy'] ?? '',
			'label'          => $data['label'] ?? '',
			'display_format' => $data['display_format'] ?? '',
			'new_window'     => ! empty( $data['new_window'] ),
		);
	}

	private static function entries( string $name, string $mode, bool $new, int $id ): array {
		if ( $id <= 0 || '' === $name || ! isset( self::choices()[ $name ] ) ) {
			return array();
		}
		$terms = get_the_terms( $id, $name );
		if ( ! is_array( $terms ) ) {
			return array();
		}
		$links = array();
		$plain = array( 'class' => 'so-taxonomy-text' );
		foreach ( $terms as $term ) {
			if ( ! $term instanceof \WP_Term || '' === $term->name ) {
				continue;
			}
			$label = esc_html( $term->name );
			$url   = 'text' === $mode ? '' : get_term_link( $term );
			if ( ! is_string( $url ) || '' === Html::url( $url ) ) {
				$links[] = Html::tag( 'span', $plain, $label );
				continue;
			}
			$links[] = Html::link(
				$url,
				$label,
				$new,
				array(
					'class' => 'so-taxonomy-' . $mode,
					'rel'   => 'tag',
				)
			);
		}
		return $links;
	}

	public static function render( array $data, array $args ): string {
		$classic = Context::legacy();
		$mode    = Values::choices( $data['display_format'], array( 'button', 'link', 'text' ), $classic ? '' : 'link' );
		$links   = self::entries( Values::text( $data['taxonomy'] ), $mode, Values::yes( $data['new_window'] ), (int) get_the_ID() );
		$label   = Values::text( $data['label'] );
		$heading = '' === $label ? '' : Html::tag( 'span', array( 'class' => 'sow-taxonomy-label' ), esc_html( $label ) ) . ' ';
		$list    = implode( $classic || 'button' === $mode ? ' ' : ', ', $links );
		if ( $classic && 'text' === $mode ) {
			$list = '<p>' . $list . '</p>';
		}
		$color   = Css::color( $data['color'] );
		$hover   = Css::color( $data['hover_color'] );
		$classes = $classic ? 'sow-taxonomy-classic' : 'sow-taxonomy-modern so-taxonomy-' . $mode;
		if ( $color ) {
			$classes .= ' sow-taxonomy-color';
		}
		if ( $hover ) {
			$classes .= ' sow-taxonomy-hover';
		}
		return Html::title( $data['title'], $args ) . Html::wrap(
			'sow-taxonomy ' . $classes,
			$heading . $list,
			array(
				'--sow-term-color' => $color,
				'--sow-link-hover' => $hover,
			)
		);
	}
}
