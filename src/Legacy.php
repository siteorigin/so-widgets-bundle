<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Explicit read adapters for fields that moved between versions. Retain the
 * original keys in memory until a widget has passed the complete save path.
 */
final class Legacy {
	private static function pair( array &$to, array $from, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $from[ $key ] ) && ! isset( $to[ $key ] ) ) {
				$to[ $key ] = $from[ $key ];
			}
		}
	}

	public static function upgrade( string $slug, array $data ) : array {
		switch ( $slug ) {
			case 'button':
				foreach ( [ 'design', 'button_icon', 'attributes' ] as $section ) {
					$group = $data[ $section ] ?? [];
					self::pair( $group, $data, array_keys( Catalog::schema( $slug )[ $section ]['fields'] ) );
					if ( $group ) {
						$data[ $section ] = $group;
					}
				}
				if ( isset( $data['design']['align'] ) && empty( $data['design']['mobile_align'] ) ) {
					$data['design']['mobile_align'] = $data['design']['align'];
				}
				foreach ( [ 'font_size', 'padding' ] as $setting ) {
					if ( is_numeric( $data['design'][ $setting ] ?? '' ) ) {
						$data['design'][ $setting ] .= 'em';
					}
				}
				break;
			case 'slider':
			case 'hero':
			case 'layout-slider':
				$group = $data['controls'] ?? [];
				self::pair( $group, $data, [ 'speed', 'timeout', 'nav_color_hex', 'nav_style', 'nav_size' ] );
				if ( $group ) {
					$data['controls'] = $group;
				}
				foreach ( [ 'heading_shadow', 'text_shadow' ] as $shadow ) {
					$opacity = $data['design'][ $shadow ] ?? null;
					if ( is_numeric( $opacity ) && $opacity > 0 && $opacity < 1 ) {
						$data['design'][ $shadow ] = round( 100 * $opacity );
					}
				}
				break;
			case 'features':
				if ( isset( $data['title_tag'] ) && ! isset( $data['fonts']['title_options']['tag'] ) ) {
					$data['fonts']['title_options']['tag'] = $data['title_tag'];
				}
				if ( isset( $data['feature_space'] ) && empty( $data['feature_spacing'] ) ) {
					$data['feature_spacing'] = '25px ' . Css::length( $data['feature_space'] );
				}
				break;
			case 'cta':
				$design = $data['design'] ?? [];
				$colors = $design['colors'] ?? [];
				self::pair( $colors, $design, [ 'background_color', 'title_color', 'subtitle_color', 'border_color' ] );
				if ( $colors ) {
					$data['design']['colors'] = $colors;
				}
				if ( isset( $design['button_align'] ) && empty( $design['layout']['desktop'] ) ) {
					$data['design']['layout']['desktop'] = $design['button_align'];
				}
				break;
			case 'recent-posts':
				if ( isset( $data['recent_settings']['date_format'] ) && ! isset( $data['recent_settings']['date_output_format'] ) ) {
					$data['recent_settings']['date_output_format'] = $data['recent_settings']['date_format'];
				}
				break;
			case 'video':
				if ( empty( $data['video']['self_sources'] ) && ( isset( $data['video']['self_video'] ) || isset( $data['video']['self_video_fallback'] ) ) ) {
					$data['video']['self_sources'] = [ array_intersect_key( $data['video'], array_flip( [ 'self_video', 'self_video_fallback' ] ) ) ];
				}
				break;
			case 'image-grid':
				if ( isset( $data['display']['spacing'] ) && empty( $data['display']['padding'] ) ) {
					$gap = Css::length( $data['display']['spacing'] ) ?: '0';
					$data['display']['padding'] = '0 ' . $gap . ' ' . $gap;
				}
				break;
			case 'simple-masonry':
				foreach ( [ 'mobile', 'tablet', 'desktop' ] as $device ) {
					if ( isset( $data[ $device . '_layout' ] ) && ! isset( $data['layout'][ $device ] ) ) {
						$data['layout'][ $device ] = Values::data( $data[ $device . '_layout' ] );
					}
				}
				if ( isset( $data['layout_origin_left'] ) && ! isset( $data['layout']['origin_left'] ) ) {
					$data['layout']['origin_left'] = $data['layout_origin_left'];
				}
				break;
			case 'post-carousel':
				if ( isset( $data['loop_posts'] ) && ! isset( $data['carousel_settings']['loop'] ) ) {
					$data['carousel_settings']['loop'] = $data['loop_posts'];
				}
				foreach ( [ 'thumbnail', 'navigation' ] as $name ) {
					$group = $data['design'][ $name ] ?? [];
					self::pair( $group, $data['design'] ?? [], array_keys( Catalog::schema( $slug )['design']['fields'][ $name ]['fields'] ) );
					if ( $group ) {
						$data['design'][ $name ] = $group;
					}
				}
				break;
			case 'headline':
				foreach ( [ 'headline', 'sub_headline', 'divider' ] as $key ) {
					if ( isset( $data[ $key ]['align'] ) && empty( $data[ $key ]['mobile_align'] ) ) {
						$data[ $key ]['mobile_align'] = $data[ $key ]['align'];
					}
				}
				if ( isset( $data['divider']['weight'] ) && ! isset( $data['divider']['thickness'] ) ) {
					$data['divider']['thickness'] = [ 'medium' => 3, 'thick' => 5 ][ Values::text( $data['divider']['weight'] ) ] ?? 1;
				}
				if ( isset( $data['divider']['side_margin'] ) && empty( $data['divider']['width'] ) ) {
					$side = (float) $data['divider']['side_margin'];
					$px = ( $data['divider']['side_margin_unit'] ?? '' ) === 'px';
					$data['divider']['width'] = max( 0, ( $px ? ( $GLOBALS['content_width'] ?? 960 ) : 100 ) - 2 * $side ) . ( $px ? 'px' : '%' );
				}
				break;
			case 'price-table':
				$placement = [
					'header_text_color' => 'header.color', 'featured_header_text_color' => 'header.featured_color',
					'header_color' => 'header.background_color', 'featured_header_color' => 'header.featured_background_color',
					'feature_text_color' => 'feature.color', 'button_color' => 'button.background_color',
					'featured_button_color' => 'button.featured_background_color',
				];
				foreach ( $placement as $key => $path ) {
					list( $section, $property ) = explode( '.', $path );
					if ( isset( $data[ $key ] ) && ! isset( $data['design'][ $section ][ $property ] ) ) {
						$data['design'][ $section ][ $property ] = $data[ $key ];
					}
				}
				if ( isset( $data['theme'] ) && empty( $data['design']['theme'] ) ) {
					$data['design']['theme'] = $data['theme'];
				}
				foreach ( $data['columns'] ?? [] as $i => $column ) {
					foreach ( $column['features'] ?? [] as $j => $feature ) {
						if ( ! empty( $feature['icon'] ) && empty( $feature['icon_new'] ) ) {
							$data['columns'][ $i ]['features'][ $j ]['icon_new'] = 'fontawesome-' . Values::text( $feature['icon'] );
						}
					}
				}
				break;
			case 'social-media-buttons':
				foreach ( $data['networks'] ?? [] as $i => $network ) {
					$name = Values::text( $network['name'] ?? '' );
					$data['networks'][ $i ]['name'] = [ 'twitter' => 'x-twitter', 'email' => 'envelope', 'tripadvisor' => 'suitcase', 'google-plus' => 'google' ][ $name ] ?? $name;
				}
				break;
			case 'contact':
				if ( ! isset( $data['fields'] ) ) {
					$data['fields'] = [
						[ 'type' => 'name', 'label' => __( 'Your name', 'so-widgets-bundle' ), 'required' => [ 'required' => true ] ],
						[ 'type' => 'email', 'label' => __( 'Email address', 'so-widgets-bundle' ), 'required' => [ 'required' => true ] ],
						[ 'type' => 'textarea', 'label' => __( 'Message', 'so-widgets-bundle' ), 'required' => [ 'required' => true ] ],
					];
				}
				if ( isset( $data['design']['fields']['margin'] ) && empty( $data['design']['fields']['multi_margin'] ) ) {
					$px = (int) $data['design']['fields']['margin'];
					$data['design']['fields']['multi_margin'] = sprintf( '%dpx %dpx %dpx', $px, $px, $px + 15 );
				}
				if ( ( $data['spam']['recaptcha']['use_captcha'] ?? false ) === true ) {
					$data['spam']['recaptcha']['use_captcha'] = 'v2';
				}
				break;
			case 'google-map':
				if ( isset( $data['settings']['zoom'] ) && ! isset( $data['settings']['mobile_zoom'] ) ) {
					$data['settings']['mobile_zoom'] = $data['settings']['zoom'];
				}
				if ( isset( $data['settings']['draggable'] ) && empty( $data['settings']['gesture_handling'] ) ) {
					$data['settings']['gesture_handling'] = empty( $data['settings']['draggable'] ) ? 'none' : ( empty( $data['settings']['scroll_zoom'] ) ? 'cooperative' : 'greedy' );
				}
				break;
		}
		return $data;
	}
}
