<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Resolve a portfolio's public taxonomy without changing the main query. */
final class BlogTerms {
	public static function layouts(): array {
		$choices = (array) apply_filters( 'siteorigin_widgets_blog_filter_categories_templates', array( 'portfolio' ) );
		$names   = array_filter( array_map( 'sanitize_key', array_filter( $choices, 'is_string' ) ) );
		return array_values( array_unique( $names ) );
	}

	private static function taxonomy( $name ): string {
		$name     = Values::text( $name );
		$taxonomy = $name !== '' ? get_taxonomy( $name ) : null;
		return $taxonomy && $taxonomy->public ? $taxonomy->name : '';
	}

	private static function read( string $taxonomy, int $id ) {
		if ( ! self::taxonomy( $taxonomy ) ) {
			return new \WP_Error( 'invalid_taxonomy', __( 'Invalid taxonomy.', 'so-widgets-bundle' ) );
		}
		return $id ? get_the_terms( $id, $taxonomy ) : get_terms( array( 'taxonomy' => $taxonomy ) );
	}

	/** Older template helpers publish the selected taxonomy as a query variable. */
	public static function terms( string $taxonomy, int $id, bool $check ) {
		set_query_var( 'siteorigin_widgets_portfolio_taxonomy', $taxonomy );
		$terms = self::read( $taxonomy, $id );
		return $check && ( ! $terms || is_wp_error( $terms ) ) ? false : $terms;
	}

	/** Flatten positive taxonomy clauses only. Exclusions don't create menu entries. */
	private static function clauses( array $rules, int $depth = 0 ): array {
		if ( $depth > 8 ) {
			return array();
		}
		$found = array();
		foreach ( $rules as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			if ( ! isset( $rule['taxonomy'] ) ) {
				$found = array_merge( $found, self::clauses( $rule, $depth + 1 ) );
			} elseif ( self::taxonomy( $rule['taxonomy'] ) && in_array( strtoupper( Values::text( $rule['operator'] ?? 'IN' ) ), array( 'IN', 'AND' ), true ) ) {
				$found[] = $rule;
			}
		}
		return $found;
	}

	/** Return the taxonomy and explicitly selected slugs, if any. */
	private static function source( array $instance, array $query ): array {
		$type   = $query['post_type'] ?? 'post';
		$chosen = apply_filters( 'siteorigin_widgets_blog_portfolio_taxonomy', '', $instance, $type );
		if ( is_array( $chosen ) && ! empty( $chosen ) ) {
			$first = reset( $chosen );
			if ( $first instanceof \WP_Term && self::taxonomy( $first->taxonomy ) ) {
				return array( $first->taxonomy, $chosen );
			}
		}
		$taxonomy = self::taxonomy( $chosen );
		$slugs    = array();
		foreach ( self::clauses( (array) ( $query['tax_query'] ?? array() ) ) as $rule ) {
			$taxonomy = $taxonomy ?: $rule['taxonomy'];
			if ( $taxonomy !== $rule['taxonomy'] ) {
				continue;
			}
			foreach ( (array) ( $rule['terms'] ?? array() ) as $term ) {
				$field = $rule['field'] ?? 'term_id';
				if ( $field === 'slug' ) {
					$slug = Values::text( $term );
				} else {
					$item = get_term_by( $field === 'name' ? 'name' : 'id', Values::text( $term ), $taxonomy );
					$slug = $item ? $item->slug : '';
				}
				if ( $slug !== '' ) {
					$slugs[ $slug ] = $slug;
				}
			}
		}
		// A mixed listing still needs its standard post categories. Merely
		// registering the project taxonomy does not enable portfolio posts.
		if ( ! $taxonomy && array( 'jetpack-portfolio' ) === array_values( (array) $type ) && post_type_exists( 'jetpack-portfolio' ) ) {
			$taxonomy = self::taxonomy( 'jetpack-portfolio-type' );
		}
		if ( ! $taxonomy ) {
			$taxonomy = self::taxonomy( apply_filters( 'siteorigin_widgets_blog_portfolio_fallback_term', 'category', $instance ) );
		}
		return array( $taxonomy, array_values( $slugs ) );
	}

	public static function query( array $instance, array $query, int $post_id ) {
		list( $taxonomy, $selected ) = self::source( $instance, $query );
		if ( ! $post_id && $selected ) {
			set_query_var( 'siteorigin_widgets_portfolio_taxonomy', $taxonomy );
			return $selected;
		}
		$terms = self::terms( $taxonomy, $post_id, true );
		if ( ! $terms && $taxonomy !== 'category' ) {
			$terms = self::terms( 'category', $post_id, true );
		}
		return $terms;
	}

	/** Query restrictions affect the menu. Per-post classes use the actual attached terms. */
	public static function facets( array $instance, \WP_Query $query, bool $enable ): array {
		list( $taxonomy, $selected ) = self::source( $instance, $query->query );
		$taxonomy                    = self::taxonomy( apply_filters( 'siteorigin_widgets_blog_portfolio_taxonomy_filter', $taxonomy ) );
		$context                     = array( 'taxonomy' => $taxonomy );
		if ( ! $taxonomy || ! $enable ) {
			return $context;
		}
		$attached = array();
		foreach ( $query->posts as $post ) {
			if ( ! Queries::visible( $post ) ) {
				continue;
			}
			foreach ( self::attached( $post, $taxonomy ) as $term ) {
				$attached[ $term->slug ] = $term;
			}
		}
		$validate = apply_filters( 'siteorigin_widgets_blog_portfolio_ensure_valid_terms', true );
		if ( $selected ) {
			$terms = array_filter(
				$selected,
				static function ( $item ) use ( $validate, $attached ) {
					$slug = $item instanceof \WP_Term ? $item->slug : Values::text( $item );
					return ! $validate || isset( $attached[ $slug ] );
				}
			);
		} elseif ( $validate ) {
			$terms = wp_list_sort( $attached, 'name' );
		} else {
			$terms = self::read( $taxonomy, 0 );
		}
		$context['terms'] = is_array( $terms ) ? array_values( $terms ) : array();
		return $context;
	}

	public static function attached( \WP_Post $post, string $taxonomy ): array {
		$terms = self::read( $taxonomy, $post->ID );
		return is_array( $terms ) ? array_values(
			array_filter(
				$terms,
				static function ( $term ) {
					return $term instanceof \WP_Term;
				}
			)
		) : array();
	}

	public static function menu( array $context, array $style, bool $classic = false ): string {
		if ( empty( $context['filter_categories'] ) || empty( $context['terms'] ) || Context::amp() ) {
			return '';
		}
		$taxonomy = self::taxonomy( $context['taxonomy'] ?? 'category' );
		$entries  = array();
		foreach ( (array) $context['terms'] as $item ) {
			$term = $item instanceof \WP_Term ? $item : get_term_by( 'slug', Values::text( $item ), $taxonomy );
			if ( $term && self::taxonomy( $term->taxonomy ) ) {
				$entries[ $term->slug ] = $term->name;
			}
		}
		if ( ! $entries ) {
			return '';
		}
		$html = '';
		foreach ( array( '*' => __( 'All', 'so-widgets-bundle' ) ) + $entries as $term => $label ) {
			if ( $classic && $html !== '' ) {
				$html .= ' ';
			}
			$html .= Html::tag(
				'button',
				array(
					'data-sow-term' => $term,
					'aria-pressed'  => $term === '*' ? 'true' : 'false',
					'type'          => 'button',
					'class'         => $term === '*' ? 'active' : '',
				),
				esc_html( $label )
			);
		}
		$type = Css::type( $style );
		if ( $classic ) {
			$controls = array();
			foreach ( array( 'color', 'font-size', 'font-family', 'font-weight', 'font-style' ) as $key ) {
				$controls[ '--sow-term-' . $key ] = $type[ $key ] ?? '';
			}
			$type = $controls;
		}
		return Html::wrap(
			'sow-portfolio-filter-terms',
			$html,
			$type + array(
				( $classic ? '--sow-term-transform' : 'text-transform' ) => Values::yes( $style['text_transform'] ?? false ) ? 'uppercase' : '',
				'--sow-selected-border' => Css::color( $style['selected_border_color'] ?? '' ),
				'--sow-selected-width'  => Css::length( $style['selected_border_thickness'] ?? '' ),
				'--sow-term-hover'      => Css::color( $style['color_hover'] ?? '' ),
			),
			array(
				'role'       => 'group',
				'aria-label' => __( 'Filter posts by category', 'so-widgets-bundle' ),
				'hidden'     => true,
			)
		);
	}
}
