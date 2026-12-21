<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Translate the contact design sections to the public theme variables. */
final class ContactStyle {
	public static function paths(): array {
		$map      = array(
			'label_font_family'      => 'design.labels.font',
			'label_font_size'        => 'design.labels.size',
			'label_font_color'       => 'design.labels.color',
			'field_font_family'      => 'design.fields.font',
			'field_font_color'       => 'design.fields.color',
			'field_margin'           => 'design.fields.multi_margin',
			'description_font_size'  => 'design.descriptions.size',
			'description_font_color' => 'design.descriptions.color',
			'description_font_style' => 'design.descriptions.style',
			'error_border'           => 'design.errors.border_color',
			'error_text'             => 'design.errors.text_color',
			'success_font_family'    => 'design.success.font',
		);
		$sections = array(
			'container'   => array( 'container', 'background text_color padding border_color border_width border_style' ),
			'label'       => array( 'labels', 'position width align' ),
			'field'       => array( 'fields', 'font_size padding max_width height height_textarea background border_width border_color border_style border_radius' ),
			'description' => array( 'descriptions', 'top_margin' ),
			'error'       => array( 'errors', 'background padding margin' ),
			'submit'      => array( 'submit', 'background_color background_color_hover background_gradient border_color border_color_hover border_style border_width border_radius text_color text_color_hover font_size weight padding width align inset_highlight' ),
			'outline'     => array( 'focus', 'style color width' ),
			'success'     => array( 'success', 'font_size color background_color padding border_width border_color border_style' ),
		);
		foreach ( $sections as $prefix => list( $group, $keys ) ) {
			foreach ( explode( ' ', $keys ) as $key ) {
				$map[ $prefix . '_' . $key ] = 'design.' . $group . '.' . $key;
			}
		}
		return $map;
	}

	/** An untouched native form delegated input borders and the submit button to the theme. */
	public static function classic( array $data ): array {
		$design              = Values::data( $data['design'] ?? array() );
		$design['container'] = Values::data( $design['container'] ?? array() ) + array( 'background' => '' );
		$design['labels']    = Values::data( $design['labels'] ?? array() ) + array( 'align' => '' );
		$design['fields']    = Values::data( $design['fields'] ?? array() ) + array(
			'multi_margin'  => '',
			'border_color'  => '',
			'border_width'  => '',
			'border_style'  => '',
			'border_radius' => '',
		);
		$design['submit']    = Values::data( $design['submit'] ?? array() ) + array( 'styled' => false );
		$data['design']      = $design;
		$data['settings']    = Values::data( $data['settings'] ?? array() ) + array( 'required_field_indicator_message' => '' );
		return $data;
	}

	/** Some native blocks stored an empty/default size as a zero measurement. */
	public static function readable( $input ): string {
		$length = Css::length( $input );
		if ( 0 === strpos( $length, 'var(' ) || 'inherit' === $length ) {
			return $length;
		}
		return (float) $length > 0 ? $length : '';
	}

	public static function typography( array $settings ): array {
		$type              = Css::type( $settings );
		$type['font-size'] = self::readable( $type['font-size'] );
		return $type;
	}

	public static function buttonPadding( string $padding ): string {
		if ( '' === $padding ) {
			return '10px 20px';
		}
		if ( preg_match( '/^(\d+(?:\.\d+)?|\.\d+)([a-z]+|%)$/iD', $padding, $match ) ) {
			return $padding . ' ' . ( 2 * (float) $match[1] ) . $match[2];
		}
		return $padding;
	}

	public static function percent( $input ) {
		return Values::number( rtrim( Values::text( $input ), '%' ), 0, 100, 0 );
	}

	public static function values( array $data ): array {
		$vars = array();
		foreach ( self::paths() as $name => $path ) {
			$value         = _wp_array_get( $data, explode( '.', $path ), '' );
			$vars[ $name ] = is_scalar( $value ) ? $value : '';
		}
		if ( $vars['container_text_color'] === '' ) {
			unset( $vars['container_text_color'] );
		}
		$vars['label_position'] = Values::choices( $vars['label_position'], array( 'left', 'right' ), 'default' );
		foreach ( array( 'field_border_radius', 'submit_border_radius' ) as $key ) {
			$vars[ $key ] = TypeStyle::pixels( $vars[ $key ], '0px' );
		}
		foreach ( array( 'submit_background_gradient', 'submit_inset_highlight' ) as $key ) {
			$vars[ $key ] = self::percent( $vars[ $key ] ) . '%';
		}
		if ( ! empty( $vars['field_border_width'] ) && ! empty( $vars['field_border_color'] ) && ! empty( $vars['field_border_style'] ) ) {
			$vars['field_border'] = implode( ' ', array( $vars['field_border_width'], $vars['field_border_color'], $vars['field_border_style'] ) );
		}
		unset( $vars['field_border_width'], $vars['field_border_color'], $vars['field_border_style'] );
		foreach ( array( 'label_font', 'field_font', 'success_font' ) as $key ) {
			$choice                   = Values::text( $vars[ $key . '_family' ] );
			$font                     = $choice === '' ? array() : siteorigin_widget_get_font( $choice );
			$vars[ $key . '_family' ] = $font['family'] ?? '';
			if ( $key === 'success_font' || isset( $font['weight'] ) ) {
				$vars[ $key . '_weight' ] = $font['weight_raw'] ?? '';
				$vars[ $key . '_style' ]  = $font['style'] ?? '';
			}
		}
		return $vars;
	}

	public static function gradient( $background, $amount ): string {
		$color = Css::color( $background );
		$delta = self::percent( $amount );
		if ( ! $color || ! $delta ) {
			return '';
		}
		return 'linear-gradient(' . Css::lightness( $color, $delta ) . ',' . Css::lightness( $color, -$delta ) . ')';
	}

	/** Split the public border shorthand, allowing spaces within a color function. */
	public static function changes( array $changed ): array {
		if ( isset( $changed['field_border'] ) ) {
			$border = trim( Values::text( $changed['field_border'] ) );
			if ( preg_match( '/^(\S+)\s+(.+?)\s+([a-z]+)$/iD', $border, $parts ) ) {
				$changed['field_border_width'] = Css::length( $parts[1] );
				$changed['field_border_color'] = Css::color( $parts[2] );
				$changed['field_border_style'] = $parts[3];
			} elseif ( $border === '' || $border === 'none' ) {
				$changed['field_border_width'] = '';
				$changed['field_border_color'] = '';
				$changed['field_border_style'] = $border;
			}
		}
		return $changed;
	}
}
