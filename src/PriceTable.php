<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Public pricing columns. Both presentations share the saved fields and link filters. */
final class PriceTable {
	public static function render( array $data, array $args, bool $portable ): string {
		$classic  = Context::legacy();
		$values   = ButtonStyles::variables( $data );
		$template = (array) ( $data['_sow_table'] ?? array() );
		$args     = array_intersect_key(
			$template,
			array(
				'before_title' => true,
				'after_title'  => true,
			)
		) + $args;
		$items    = array_values( $data['columns'] );
		$count    = count( $items );
		$equal    = ! empty( $data['equalize_row_heights'] );
		$reserve  = $equal && ( ( $template['any_column_has_image'] ?? array_filter( array_column( $items, 'image' ) ) ) || array_filter( array_column( $items, 'image_fallback' ) ) );
		$rows     = 1;
		$columns  = '';
		foreach ( $items as $index => $column ) {
			$rows        = max( $rows, count( $column['features'] ) );
			$prefix      = $column['featured'] ? 'featured_' : '';
			$classes     = 'ow-pt-column ' . Collections::columnClasses( $column, $index, $count );
			$content     = self::heading( $values, $column, $prefix, $classic, ! empty( $template['title_has_font'] ) );
			$image       = Collections::columnImage( $column );
			$description = self::details( $values, $column, $classic );
			if ( $classic ) {
				$content .= $description;
				if ( '' !== $image || $reserve ) {
					$content .= Html::wrap( 'ow-pt-image', $image );
				}
			} else {
				$content .= $image . $description;
			}
			$content .= self::features( $values, $column['features'], $classic, $portable );
			if ( '' !== $column['button'] && ( ! $classic || '0' !== $column['button'] ) ) {
				$content .= PriceStyle::button( $values, $column, (bool) $data['button_new_window'], $prefix, $template );
			}
			$columns .= Html::wrap( $classes, $content, $classic ? PriceStyle::column( $values, $prefix ) : array() );
		}
		return Html::title( $data['title'], $args ) . Html::wrap(
			'ow-pt-columns-atom' . ( $classic ? ' sow-price-table-classic' : ' sow-price-table-modern' ),
			$columns,
			array(
				'--sow-cols' => max( 1, $count ),
				'--sow-rows' => $rows,
			),
			array( 'data-equalize' => $equal ? 'true' : '' )
		);
	}

	private static function heading( array $values, array $column, string $prefix, bool $classic, bool $custom_title ): string {
		$paint    = array(
			'background-color' => Css::color( $values[ $prefix . 'header_color' ] ?? '' ),
			'color'            => Css::color( $values[ $prefix . 'header_text_color' ] ?? '' ),
		);
		$label    = wp_kses_post( $column['title'] );
		$sub      = wp_kses_post( $column['subtitle'] );
		$subtitle = '' === $sub ? '' : Html::wrap( 'ow-pt-subtitle', $sub, PriceStyle::type( $values, 'subtitle' ) );
		$font     = PriceStyle::type( $values, 'title' );
		if ( $classic ) {
			// With the subtitle inside the heading, apply a custom font to
			// the title alone so relative sizes cannot compound.
			if ( $custom_title ) {
				$label = Html::wrap( 'ow-pt-title-text', $label, PriceStyle::title( $font ) );
			}
			return Html::wrap( 'ow-pt-title', $label . $subtitle );
		}
		return Html::wrap( 'ow-pt-heading', Html::wrap( 'ow-pt-title', $label, $font ) . $subtitle, $paint );
	}

	private static function details( array $values, array $column, bool $classic ): string {
		$price      = wp_kses_post( $column['price'] );
		$sale       = wp_kses_post( $column['sale_price'] );
		$discounted = '' !== $sale && ( ! $classic || '0' !== $sale );
		if ( ! $discounted ) {
			$content = Html::wrap( 'ow-pt-price', $price, PriceStyle::type( $values, 'price' ) );
		} else {
			$offered = Html::tag(
				'ins',
				array(
					'class' => 'ow-pt-sale-price',
					'style' => PriceStyle::type( $values, 'sale_price' ),
				),
				$sale
			);
			// Original and sale sizes are independent, including relative units.
			if ( $classic ) {
				$original = Html::tag( 'del', array( 'class' => 'ow-pt-original-price' ), $price );
				$content  = Html::wrap( 'ow-pt-price', $original, PriceStyle::type( $values, 'original_price' ) ) . ' ' . $offered;
			} else {
				$original = Html::tag(
					'del',
					array(
						'class' => 'ow-pt-original-price',
						'style' => PriceStyle::type( $values, 'original_price' ),
					),
					$price
				);
				$content  = Html::wrap( 'ow-pt-price', $original . ' ' . $offered );
			}
		}
		$content .= Html::wrap( 'ow-pt-per', wp_kses_post( $column['per'] ), PriceStyle::type( $values, 'period' ) );
		return Html::wrap( 'ow-pt-details', $content );
	}

	private static function features( array $values, array $items, bool $classic, bool $portable ): string {
		$rows = '';
		foreach ( array_values( $items ) as $index => $feature ) {
			$icon   = Icons::render( $feature['icon_new'], array( 'color' => Css::color( $feature['icon_color'] ) ) );
			$body   = $icon ? Html::wrap( 'sow-feature-icon', $icon ) : '';
			$body  .= Html::wrap( 'sow-feature-text', Html::rich( $feature['text'], $classic, ! $portable ) );
			$parity = $index % 2 ? 'odd' : 'even';
			$rows  .= Html::wrap( 'ow-pt-feature ow-pt-feature-' . $parity . ' ow-pt-feature-index-' . $index, $body, array(), array( 'title' => $feature['hover'] ) );
		}
		return Html::wrap( 'ow-pt-features', $rows, PriceStyle::features( $values, $classic ) );
	}
}
