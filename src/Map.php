<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Map {
	public static function plain( $value ): string {
		$text = Values::text( $value );
		// Old data may contain an HTML entity for a JSON escape. Decode the
		// string independently, before assembling a new map options object.
		$quoted  = wp_json_encode( $text );
		$decoded = json_decode( html_entity_decode( $quoted, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		return is_string( $decoded ) ? $decoded : html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	public static function location( $stored ): string {
		$place = Values::data( $stored );
		foreach ( array( 'location', 'address', 'name' ) as $key ) {
			if ( ! empty( $place[ $key ] ) ) {
				return trim( self::plain( $place[ $key ] ), '() ' );
			}
		}
		if ( isset( $place['lat'], $place['lng'] ) && is_numeric( $place['lat'] ) && is_numeric( $place['lng'] ) ) {
			return $place['lat'] . ',' . $place['lng'];
		}
		return self::plain( $stored );
	}

	public static function view( array $data, bool $portable, \SiteOrigin_Widget $widget ): string {
		$settings = $data['settings'];
		$config   = $widget->get_global_settings();
		$address  = self::location( $data['map_center'] );
		$url      = $settings['destination_url'] ?: 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address );
		$caption  = Html::link( $url, esc_html( $address ?: __( 'View map', 'so-widgets-bundle' ) ), $settings['new_window'] );
		$image    = Html::image( $settings['fallback_image'], $settings['fallback_image_fallback'] ?? '', $settings['fallback_image_size'], array( 'alt' => $address ) );
		$fallback = Html::wrap( 'sow-map-fallback', $image . $caption );
		if ( $portable || $address === '' ) {
			return $fallback;
		}
		$options = array(
			'address'            => $address,
			'zoom'               => (int) Values::number( $settings['zoom'], 0, 21, 12 ),
			'mobileZoom'         => (int) Values::number( $settings['mobile_zoom'], 0, 21, 12 ),
			'gestureHandling'    => Values::choices( $settings['gesture_handling'], array( 'greedy', 'cooperative', 'none', 'auto' ), 'auto' ),
			'disableUi'          => $settings['disable_default_ui'],
			'markerAtCenter'     => $data['markers']['marker_at_center'],
			'markerIcon'         => Media::source( $data['markers']['marker_icon'], $data['markers']['marker_icon_fallback'] ?? '' ),
			'markersDraggable'   => $data['markers']['markers_draggable'],
			'markerInfoDisplay'  => $data['markers']['info_display'],
			'markerInfoMultiple' => $data['markers']['info_multiple'],
			'markerPositions'    => array(),
			'breakpoint'         => absint( $config['responsive_breakpoint'] ?? 780 ),
			'mapId'              => $settings['map_id'],
			'static'             => $settings['map_type'] === 'static',
			'apiKey'             => Values::text( $config['api_key'] ?? '' ),
		);
		foreach ( $data['markers']['marker_positions'] as $marker ) {
			$location = self::location( $marker['place'] );
			if ( $location !== '' ) {
				$options['markerPositions'][] = array(
					'place'        => $location,
					'info'         => wp_kses_post( $marker['info'] ),
					'infoMaxWidth' => absint( $marker['info_max_width'] ),
					'icon'         => Media::source( $marker['custom_marker_icon'], $marker['custom_marker_icon_fallback'] ?? '' ),
				);
			}
		}
		$directions = $data['directions'];
		if ( $directions['origin'] && $directions['destination'] ) {
			foreach ( $directions['waypoints'] as $index => $point ) {
				$directions['waypoints'][ $index ]['location'] = self::plain( $point['location'] );
			}
			$directions['origin']      = self::plain( $directions['origin'] );
			$directions['destination'] = self::plain( $directions['destination'] );
			$options['directions']     = array(
				'origin'            => $directions['origin'],
				'destination'       => $directions['destination'],
				'travelMode'        => strtoupper( $directions['travel_mode'] ),
				'avoidHighways'     => $directions['avoid_highways'],
				'avoidTolls'        => $directions['avoid_tolls'],
				'optimizeWaypoints' => $directions['optimize_waypoints'],
				'waypoints'         => $directions['waypoints'],
				'preserveViewport'  => $directions['preserve_viewport'],
			);
		}
		$styles                   = $data['styles'];
		$options['styledMapName'] = Values::text( $styles['styled_map_name'] );
		if ( in_array( $styles['style_method'], array( 'raw', 'raw_json' ), true ) ) {
			$options['mapStyles'] = Values::data( $styles['raw_json_map_styles'] );
		} elseif ( $styles['style_method'] !== 'normal' ) {
			foreach ( $styles['custom_map_styles'] as $style ) {
				$changes = array( array( 'visibility' => $style['visibility'] ? 'on' : 'off' ) );
				if ( $style['color'] ) {
					$changes[] = array( 'color' => Css::color( $style['color'] ) );
				}
				$options['mapStyles'][] = array(
					'featureType' => $style['map_feature'],
					'elementType' => $style['element_type'],
					'stylers'     => $changes,
				);
			}
		}
		$filtered                 = apply_filters(
			'siteorigin_widgets_google_maps_widget_styles',
			array(
				'styles'   => $options['mapStyles'] ?? array(),
				'map_name' => $options['styledMapName'],
			),
			$data
		);
		$options['mapStyles']     = array_values( Values::data( $filtered['styles'] ?? array() ) );
		$options['styledMapName'] = self::plain( $filtered['map_name'] ?? '' );
		$consent                  = '';
		if ( $options['apiKey'] !== '' && ! empty( $config['map_consent'] ) ) {
			$design  = $config['map_consent_design']['button'];
			$consent = Html::wrap(
				'sow-map-consent',
				wp_kses_post( $config['map_consent_notice'] ) . Html::tag(
					'button',
					array(
						'type'  => 'button',
						'class' => 'sow-map-load',
						'style' => array(
							'--sow-bg'          => Css::color( $design['background'] ),
							'--sow-text'        => Css::color( $design['color'] ),
							'--sow-active-bg'   => Css::color( $design['background_hover'] ),
							'--sow-active-text' => Css::color( $design['color_hover'] ),
						),
					),
					esc_html( $config['map_consent_btn_text'] )
				)
			);
		}
		return Html::wrap(
			'sow-google-map-canvas',
			$fallback . $consent,
			array(
				'height' => Css::length( $settings['height'] ) ?: '480px',
				'width'  => $options['static'] ? Css::length( $settings['width'] ) : '100%',
			),
			array(
				'id'           => wp_unique_id( 'map-canvas-' ),
				'data-options' => wp_json_encode( $options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
			)
		);
	}
}
