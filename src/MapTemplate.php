<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Translate the saved field tree into the public template filter's vocabulary.
 * Keep entities intact until the final script_map_data() conversion so a theme
 * may supply a stored address in the same format as a widget.
 */
final class MapTemplate {
	private static function address( $value ): string {
		$place = Values::data( $value );
		foreach ( array( 'location', 'address', 'name' ) as $property ) {
			if ( ! empty( $place[ $property ] ) ) {
				return trim( Values::text( $place[ $property ] ), '() ' );
			}
		}
		return $place ? Map::location( $place ) : Values::text( $value );
	}

	private static function icon( $media, $size ) {
		$source = siteorigin_widgets_get_attachment_image_src( $media, Values::imageSize( $size ) ?: 'full' );
		return $source[0] ?? false;
	}

	private static function markers( array $markers ): array {
		$positions = array();
		foreach ( (array) $markers['marker_positions'] as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$size     = ImageSize::requested( $item, 'custom_marker_icon_size', '' );
			$position = array(
				'place'                => self::address( $item['place'] ?? '' ),
				'info'                 => wp_kses_post( Values::text( $item['info'] ?? '' ) ),
				'infoMaxWidth'         => Values::text( $item['info_max_width'] ?? '' ),
				'customMarkerIcon'     => self::icon( $item['custom_marker_icon'] ?? 0, $size ) ?: '',
				'customMarkerIconSize' => $size,
			);
			if ( isset( $item['custom_marker_icon_fallback'] ) ) {
				$position['customMarkerIconFallback'] = Media::source( $item['custom_marker_icon_fallback'] );
			}
			$positions[] = $position;
		}
		return array(
			'markerIcon'         => self::icon( $markers['marker_icon'], ImageSize::requested( $markers, 'marker_icon_size' ) ),
			'markersDraggable'   => Values::yes( $markers['markers_draggable'] ),
			'markerAtCenter'     => Values::yes( $markers['marker_at_center'] ),
			'markerInfoDisplay'  => Values::text( $markers['info_display'] ),
			'markerInfoMultiple' => Values::yes( $markers['info_multiple'] ),
			'markerPositions'    => $positions ?: false,
		);
	}

	private static function directions( array $directions ) {
		if ( ! $directions['origin'] || ! $directions['destination'] ) {
			return '';
		}
		$stops = array();
		foreach ( (array) $directions['waypoints'] as $point ) {
			if ( ! empty( $point['location'] ) ) {
				$stops[] = array(
					'location' => self::address( $point['location'] ),
					'stopover' => Values::yes( $point['stopover'] ?? false ),
				);
			}
		}
		return array(
			'origin'            => self::address( $directions['origin'] ),
			'destination'       => self::address( $directions['destination'] ),
			'travelMode'        => Values::text( $directions['travel_mode'] ),
			'avoidHighways'     => Values::yes( $directions['avoid_highways'] ),
			'avoidTolls'        => Values::yes( $directions['avoid_tolls'] ),
			'preserveViewport'  => Values::yes( $directions['preserve_viewport'] ),
			'waypoints'         => $stops,
			'optimizeWaypoints' => Values::yes( $directions['optimize_waypoints'] ),
		);
	}

	private static function styles( array $instance ): array {
		$styles = $instance['styles'];
		$rules  = array();
		if ( in_array( $styles['style_method'], array( 'raw', 'raw_json' ), true ) ) {
			$rules = Values::data( $styles['raw_json_map_styles'] );
		} elseif ( 'normal' !== $styles['style_method'] ) {
			foreach ( $styles['custom_map_styles'] as $style ) {
				$changes = array( array( 'visibility' => Values::yes( $style['visibility'] ) ) );
				$color   = Css::color( $style['color'] );
				if ( $color ) {
					$changes[] = array( 'color' => $color );
				}
				$rules[] = array(
					'featureType' => $style['map_feature'],
					'elementType' => $style['element_type'],
					'stylers'     => $changes,
				);
			}
		}
		$filtered = apply_filters(
			'siteorigin_widgets_google_maps_widget_styles',
			array(
				'styles'   => $rules,
				'map_name' => Values::text( $styles['styled_map_name'] ),
			),
			$instance
		);
		return array(
			'mapName'   => Values::text( $filtered['map_name'] ?? '' ) ?: false,
			'mapStyles' => array_values( Values::data( $filtered['styles'] ?? array() ) ) ?: false,
		);
	}

	/** Interactive data is also useful for drawing a responsive static image. */
	public static function settings( array $instance, array $config, bool $portable ): array {
		$settings = $instance['settings'];
		// Maps expose their global setting to both PHP templates before
		// converting it to a numeric threshold for the browser.
		$width      = $config['responsive_breakpoint'] ?? '';
		$breakpoint = ! empty( $width ) && ! is_bool( $width ) && Responsive::size( $width, '' ) ? $width : '780';
		$data       = array(
			'address'         => self::address( $instance['map_center'] ),
			'zoom'            => (int) Values::number( $settings['zoom'], 0, 21, 12 ),
			'mobileZoom'      => (int) Values::number( $settings['mobile_zoom'], 0, 21, 12 ),
			'gestureHandling' => $settings['gesture_handling'],
			'disableUi'       => Values::yes( $settings['disable_default_ui'] ),
			'apiKey'          => $portable ? '' : Values::text( $config['api_key'] ?? '' ),
			'breakpoint'      => $breakpoint,
		);
		if ( ! $portable ) {
			$data += self::markers( $instance['markers'] );
		}
		return $data;
	}

	/**
	 * Provide a complete static URL to theme templates. Our own renderer
	 * delays the request until consent and uses actual element dimensions.
	 */
	public static function staticUrl( array $data, array $settings ): string {
		$pins = array();
		foreach ( (array) ( $data['markerPositions'] ?? array() ) as $marker ) {
			if ( ! empty( $marker['place'] ) ) {
				$pins[] = Map::plain( $marker['place'] );
			}
		}
		if ( ! empty( $data['markerAtCenter'] ) ) {
			$pins[] = Map::plain( $data['address'] );
		}
		$width  = min( 640, absint( $settings['width'] ) ?: 640 );
		$height = min( 640, absint( $settings['height'] ) ?: 480 );
		$query  = array(
			'center' => Map::plain( $data['address'] ),
			'zoom'   => $data['zoom'],
			'size'   => $width . 'x' . $height,
			'scale'  => 2,
		);
		if ( $pins ) {
			$query['markers'] = implode( '|', $pins );
		}
		if ( '' !== $data['apiKey'] ) {
			$query['key'] = $data['apiKey'];
		}
		return 'https://maps.googleapis.com/maps/api/staticmap?' . http_build_query( $query, '', '&', PHP_QUERY_RFC3986 );
	}

	public static function export( array $instance, array $config, bool $portable ): array {
		$settings = $instance['settings'];
		$data     = self::settings( $instance, $config, $portable );
		$fallback = array(
			'img' => Html::image(
				$settings['fallback_image'],
				$settings['fallback_image_fallback'] ?? '',
				ImageSize::requested( $settings, 'fallback_image_size' ),
				array( 'alt' => Map::plain( $data['address'] ) )
			),
		);
		if ( 'static' === $settings['map_type'] ) {
			return array(
				'src_url'             => $portable ? '' : self::staticUrl( $data, $settings ),
				'destination_url'     => $settings['destination_url'],
				'new_window'          => Values::yes( $settings['new_window'] ),
				'fallback_image_data' => $fallback,
				'breakpoint'          => $data['breakpoint'],
			);
		}
		if ( ! $portable ) {
			$data              += self::styles( $instance );
			$data['directions'] = self::directions( $instance['directions'] );
		}
		$id = wp_unique_id( 'sow' );
		if ( empty( $settings['map_id'] ) ) {
			$data['id'] = substr( md5( $id ), 0, 6 );
		}
		return array(
			'map_id'                   => $id,
			'map_data'                 => $data,
			'fallback_image_data'      => $fallback,
			'map_consent'              => ! $portable && ! empty( $config['map_consent'] ),
			'map_consent_notice'       => $portable ? '' : wp_kses_post( Values::text( $config['map_consent_notice'] ?? '' ) ),
			'map_consent_btn_text'     => $portable ? '' : Values::text( $config['map_consent_btn_text'] ?? '' ),
			'consent_background_image' => $portable ? '' : plugins_url( 'assets/map-consent.svg', SOW_BUNDLE_BASE_FILE ),
		);
	}
}
