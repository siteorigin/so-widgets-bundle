<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Responsive grid settings shared by third-party templates and the renderer. */
final class Masonry {
	const PROFILES = array(
		'desktop' => array( 4, 0 ),
		'tablet'  => array( 2, 768 ),
		'mobile'  => array( 1, 480 ),
	);

	/** Earlier Page Builder versions could store the unit with numeric controls. */
	private static function pixels( $value, int $fallback = 0 ): int {
		$value = preg_replace( '/px$/iD', '', trim( Values::text( $value ) ) );
		return (int) Values::number( $value, 0, 8192, $fallback );
	}

	/** An empty gutter inherits the preceding choice. Zero explicitly resets it. */
	public static function layouts( array $layout ): array {
		$layouts = array();
		$gutter  = 0;
		foreach ( self::PROFILES as $device => $defaults ) {
			list( $columns, $breakpoint ) = $defaults;
			$profile                      = (array) ( $layout[ $device ] ?? array() );
			$values                       = array();
			if ( $breakpoint ) {
				$values['breakPoint'] = self::pixels( $profile['break_point'] ?? '', $breakpoint );
			}
			$values['numColumns'] = (int) Values::number( $profile['columns'] ?? '', 1, 24, $columns );
			$values['rowHeight']  = self::pixels( $profile['row_height'] ?? '' );
			$gutter               = self::pixels( $profile['gutter'] ?? '', $gutter );
			$values['gutter']     = $gutter;
			$layouts[ $device ]   = $values;
		}
		return $layouts;
	}

	public static function template( array $data, array $args ): array {
		$items = array();
		foreach ( (array) ( $data['items'] ?? array() ) as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$title                   = Media::title( $item, 'sow-simple-masonry' );
			$item['title']           = '' === $title ? null : $title;
			$item['link_attributes'] = Values::yes( $item['new_window'] ?? false ) ? ButtonStyles::link( array( 'target' => '_blank' ) ) : array();
			$items[]                 = $item;
		}
		return array(
			'args'               => $args,
			'items'              => $items,
			'preloader_enabled'  => Values::yes( $data['preloader']['enabled'] ?? false ),
			'layout_origin_left' => Values::yes( $data['layout']['origin_left'] ?? true ) ? 'true' : 'false',
			'layouts'            => self::layouts( (array) ( $data['layout'] ?? array() ) ),
		);
	}

	public static function apply( array $data, array $vars ): array {
		$data['preloader']['enabled']  = Values::yes( $vars['preloader_enabled'] ?? false );
		$data['layout']['origin_left'] = Values::yes( $vars['layout_origin_left'] ?? true ) ? 'true' : 'false';
		foreach ( self::PROFILES as $device => $defaults ) {
			$profile = (array) ( $vars['layouts'][ $device ] ?? array() );
			foreach ( array(
				'numColumns' => 'columns',
				'rowHeight'  => 'row_height',
				'gutter'     => 'gutter',
				'breakPoint' => 'break_point',
			) as $public => $field ) {
				if ( isset( $profile[ $public ] ) && is_numeric( $profile[ $public ] ) ) {
					$data['layout'][ $device ][ $field ] = $profile[ $public ];
				}
			}
		}
		if ( isset( $vars['items'] ) && is_array( $vars['items'] ) ) {
			$data['items'] = array_filter( $vars['items'], 'is_array' );
		}
		return $data;
	}

	private static function item( array $data, array $item, array $caption, bool $classic ): string {
		$image      = $item['image'] ?? '';
		$title      = Values::text( $item['title'] ?? '' );
		$attachment = Values::id( $image );
		$alt        = $attachment ? get_post_meta( $attachment, '_wp_attachment_image_alt', true ) : '';
		$picture    = Html::image(
			$image,
			$item['image_fallback'] ?? '',
			'full',
			Media::loading(
				array(
					'class' => 'sow-masonry-grid-image',
					'title' => $title,
					'alt'   => Values::text( $alt ) ?: $title,
				),
				'masonry_grid',
				$data,
				Context::active() ?: Catalog::widget( 'simple-masonry' ),
				$image
			)
		);
		if ( ! $picture ) {
			return '';
		}
		$attrs = ButtonStyles::link( (array) ( $item['link_attributes'] ?? array() ) );
		$url   = $item['url'] ?? '';
		if ( ! $classic ) {
			$picture = Html::link( $url, $picture, false, $attrs );
		}
		if ( $title !== '' && Values::yes( $data['title']['display'] ) ) {
			$label   = Html::tag(
				'span',
				array(
					'class' => 'image-title',
					'style' => $caption,
				),
				Html::inline( $title )
			);
			$picture = $data['title']['position'] === 'above' ? $label . $picture : $picture . $label;
		}
		if ( $classic ) {
			$picture = Html::link( $url, $picture, false, $attrs );
		}
		$x = (int) Values::number( $item['column_span'] ?? '', 1, 24, 1 );
		$y = (int) Values::number( $item['row_span'] ?? '', 1, 24, 1 );
		return Html::wrap(
			'sow-masonry-grid-item',
			$picture,
			array(
				'--span-x' => $x,
				'--span-y' => $y,
			),
			array(
				'data-col-span' => $x,
				'data-row-span' => $y,
			)
		);
	}

	public static function render( array $data, array $args ): string {
		$classic  = Context::legacy();
		$profiles = self::layouts( $data['layout'] );
		$left     = Values::yes( $data['layout']['origin_left'] );
		$caption  = Css::type( $data['title'] ) + array(
			'padding'    => Css::length( $data['title']['padding'], 4 ),
			'text-align' => Css::align( $data['title']['alignment'] ),
		);
		$style    = array( 'direction' => $left ? '' : 'rtl' );
		foreach ( $profiles as $device => $profile ) {
			$prefix                    = 'desktop' === $device ? '--sow-' : '--sow-' . $device . '-';
			$style[ $prefix . 'cols' ] = $profile['numColumns'];
			$style[ $prefix . 'gap' ]  = $profile['gutter'] . 'px';
			if ( $profile['rowHeight'] ) {
				$style[ $prefix . 'row' ] = $profile['rowHeight'] . 'px';
			}
		}
		$contents = '';
		foreach ( $data['items'] as $item ) {
			$contents .= self::item( $data, $item, $caption, $classic );
		}
		$loader = '';
		if ( $contents && Values::yes( $data['preloader']['enabled'] ) && ! Context::portable() && ! Context::amp() ) {
			$loader = Html::wrap(
				'sow-masonry-grid-preloader',
				'',
				array(
					'height' => Css::length( $data['preloader']['height'] ),
					'color'  => Css::color( $data['preloader']['color'] ),
				),
				array(
					'hidden'      => true,
					'aria-hidden' => 'true',
				)
			);
		}
		return Html::title( $data['widget_title'], $args ) . $loader . Html::wrap(
			'sow-masonry-grid',
			$contents,
			$style,
			array(
				'data-layouts'            => wp_json_encode( $profiles ),
				'data-layout-origin-left' => $left ? 'true' : 'false',
				'data-tablet'             => $profiles['tablet']['breakPoint'],
				'data-mobile'             => $profiles['mobile']['breakPoint'],
			)
		);
	}
}
