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

	/** Keep browser options limited to public settings understood by the client. */
	private static function options( array $source, array $data, array $config ): array {
		$map     = \SiteOrigin_Widget_GoogleMap_Widget::script_map_data( $source );
		$options = array(
			'address'            => Values::text( $map['address'] ?? '' ),
			'zoom'               => (int) Values::number( $map['zoom'] ?? null, 0, 21, 12 ),
			'mobileZoom'         => (int) Values::number( $map['mobileZoom'] ?? null, 0, 21, 12 ),
			'breakpoint'         => absint( Responsive::size( $map['breakpoint'] ?? 780 ) ),
			'apiKey'             => Values::text( $map['apiKey'] ?? $config['api_key'] ?? '' ),
			'static'             => 'static' === $data['settings']['map_type'],
			'mapId'              => Values::text( $data['settings']['map_id'] ),
			'gestureHandling'    => Values::choices( $map['gestureHandling'] ?? '', array( 'greedy', 'cooperative', 'none', 'auto' ), 'auto' ),
			'disableUi'          => Values::yes( $map['disableUi'] ?? false ),
			'markerAtCenter'     => Values::yes( $map['markerAtCenter'] ?? true ),
			'markersDraggable'   => Values::yes( $map['markersDraggable'] ?? false ),
			'markerIcon'         => Media::source( $map['markerIcon'] ?? '' ) ?: Media::source( $data['markers']['marker_icon_fallback'] ?? '' ),
			'markerInfoDisplay'  => Values::choices( $map['markerInfoDisplay'] ?? '', array( 'click', 'mouseover', 'always' ), 'click' ),
			'markerInfoMultiple' => Values::yes( $map['markerInfoMultiple'] ?? true ),
			'markerPositions'    => array(),
			'mapStyles'          => array(),
			'styledMapName'      => self::plain( $map['mapName'] ?? '' ),
		);
		if ( isset( $map['center_user_location'] ) ) {
			$options['center_user_location'] = Values::yes( $map['center_user_location'] );
		}
		foreach ( (array) ( $map['markerPositions'] ?? array() ) as $point ) {
			if ( ! is_array( $point ) || '' === Values::text( $point['place'] ?? '' ) ) {
				continue;
			}
			$options['markerPositions'][] = array(
				'place'        => $point['place'],
				'info'         => wp_kses_post( Values::text( $point['info'] ?? '' ) ),
				'infoMaxWidth' => absint( Values::text( $point['infoMaxWidth'] ?? 0 ) ),
				'icon'         => Media::source( $point['customMarkerIcon'] ?? '' ) ?: Media::source( $point['customMarkerIconFallback'] ?? '' ),
			);
		}
		foreach ( Values::data( $map['mapStyles'] ?? false ) as $rule ) {
			if ( ! is_array( $rule ) ) {
				continue;
			}
			// The old checkbox exposes a boolean, the Maps API requires on/off.
			foreach ( (array) ( $rule['stylers'] ?? array() ) as $key => $styler ) {
				if ( is_bool( $styler['visibility'] ?? null ) ) {
					$rule['stylers'][ $key ]['visibility'] = $styler['visibility'] ? 'on' : 'off';
				}
			}
			$options['mapStyles'][] = $rule;
		}
		$route = Values::data( $map['directions'] ?? '' );
		if ( ! empty( $route['origin'] ) && ! empty( $route['destination'] ) ) {
			$stops = array();
			foreach ( (array) ( $route['waypoints'] ?? array() ) as $stop ) {
				if ( ! empty( $stop['location'] ) ) {
					$stops[] = array(
						'location' => Values::text( $stop['location'] ),
						'stopover' => Values::yes( $stop['stopover'] ?? true ),
					);
				}
			}
			$options['directions'] = array(
				'origin'            => $route['origin'],
				'destination'       => $route['destination'],
				'travelMode'        => strtoupper( Values::text( $route['travelMode'] ?? 'driving' ) ),
				'avoidHighways'     => Values::yes( $route['avoidHighways'] ?? false ),
				'avoidTolls'        => Values::yes( $route['avoidTolls'] ?? false ),
				'optimizeWaypoints' => Values::yes( $route['optimizeWaypoints'] ?? false ),
				'preserveViewport'  => Values::yes( $route['preserveViewport'] ?? false ),
				'waypoints'         => $stops,
			);
		}
		return $options;
	}

	private static function consent( array $vars, array $config ): string {
		$design     = $config['map_consent_design']['button'] ?? array();
		$button     = Html::tag(
			'button',
			array(
				'type'  => 'button',
				'class' => 'sow-map-load',
				'style' => array(
					'--sow-bg'          => Css::color( $design['background'] ?? '' ),
					'--sow-text'        => Css::color( $design['color'] ?? '' ),
					'--sow-active-bg'   => Css::color( $design['background_hover'] ?? '' ),
					'--sow-active-text' => Css::color( $design['color_hover'] ?? '' ),
				),
			),
			esc_html( Values::text( $vars['map_consent_btn_text'] ?? '' ) ?: $config['map_consent_btn_text'] )
		);
		$image      = Media::source( $vars['consent_background_image'] ?? '' );
		$background = $image ? Html::image(
			0,
			$image,
			'full',
			array(
				'class' => 'sow-map-consent-image',
				'alt'   => '',
			)
		) : '';
		return Html::wrap( 'sow-map-consent', $background . wp_kses_post( Values::text( $vars['map_consent_notice'] ?? $config['map_consent_notice'] ) ) . $button );
	}

	/** Premium 1 used a jQuery Maps event. Current Premium supplies its own location control. */
	private static function legacyLocation(): bool {
		$class = 'SiteOrigin_Premium_Plugin_Map_Styles';
		if ( ! class_exists( $class, false ) || ! is_callable( array( $class, 'single' ) ) ) {
			return false;
		}
		$addon = $class::single();
		return is_object( $addon ) && get_class( $addon ) === $class
			&& false !== has_filter( 'siteorigin_widgets_template_variables_sow-google-map', array( $addon, 'add_template_variables' ) );
	}

	private static function locationLabels(): array {
		return array(
			'label' => __( 'Use my location', 'so-widgets-bundle' ),
			'busy'  => __( 'Locating…', 'so-widgets-bundle' ),
			'error' => __( 'Location unavailable. Check your browser’s location settings.', 'so-widgets-bundle' ),
			'done'  => __( 'Map centered on your location.', 'so-widgets-bundle' ),
		);
	}

	/** An address is a normal form answer. A map preview is a separate explicit action. */
	public static function contact( array $args ): string {
		$settings = $args['field']['location_options'] ?? array();
		if ( empty( $args['sow_has_value'] ) ) {
			$args['value'] = self::location( $settings['default_location'] ?? '' );
		}
		$input = new \WP_HTML_Tag_Processor( Contact::input( 'location', $args ) );
		if ( $input->next_tag( 'input' ) ) {
			$input->add_class( 'sow-google-map-autocomplete' );
		}
		$html = $input->get_updated_html();
		if ( ! Values::yes( $settings['show_map'] ?? false ) || Context::amp() || Context::isPreview() || Context::portable() || is_admin() ) {
			return $html;
		}
		$config = Catalog::widget( 'google-map' )->get_global_settings();
		$key    = Values::text( $config['api_key'] ?? '' );
		if ( '' === $key ) {
			return $html;
		}
		$options = array(
			'contact'          => true,
			'apiKey'           => $key,
			'mapId'            => Values::text( $settings['map_id'] ?? '' ),
			'zoom'             => 10,
			'mobileZoom'       => 10,
			'disableUi'        => true,
			'gestureHandling'  => 'cooperative',
			'markerAtCenter'   => true,
			'markersDraggable' => true,
			'markerPositions'  => array(),
			'loadError'        => __( 'Map unavailable. You can still submit your address.', 'so-widgets-bundle' ),
		);
		if ( Values::yes( $settings['center_user_location'] ?? false ) ) {
			$options['locationControl']         = self::locationLabels();
			$options['locationControl']['done'] = __( 'Location added to the address field.', 'so-widgets-bundle' );
		}
		$consent = Values::yes( $config['map_consent'] ?? false );
		$label   = $consent ? Values::text( $config['map_consent_btn_text'] ?? '' ) : '';
		$vars    = array(
			'map_consent_btn_text' => $label ?: __( 'Preview address on Google Maps', 'so-widgets-bundle' ),
			'map_consent_notice'   => $consent ? ( $config['map_consent_notice'] ?? '' ) : '',
		);
		if ( $consent ) {
			$background                       = $config['map_consent_design']['background'] ?? array();
			$vars['consent_background_image'] = Media::source( $background['image'] ?? '' ) ?: Media::source( $background['image_fallback'] ?? '' );
		}
		Assets::styles( 'google-map' );
		return $html . Html::wrap(
			'sow-google-map-canvas',
			self::consent( $vars, $config ),
			array( 'height' => '260px' ),
			array( 'data-options' => wp_json_encode( $options ) )
		);
	}

	public static function view( array $data, bool $portable, \SiteOrigin_Widget $widget ): string {
		$settings = $data['settings'];
		$config   = $widget->get_global_settings();
		$vars     = $data['_sow_map_template'] ?? MapTemplate::export( $data, $config, $portable );
		$source   = 'static' !== $settings['map_type'] && is_array( $vars['map_data'] ?? null ) ? $vars['map_data'] : MapTemplate::settings( $data, $config, $portable );
		$address  = self::plain( $source['address'] ?? '' );
		$url      = Values::text( $vars['destination_url'] ?? $settings['destination_url'] ) ?: 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( $address );
		$new      = Values::yes( $vars['new_window'] ?? $settings['new_window'] );
		$caption  = Html::link( $url, esc_html( $address ?: __( 'View map', 'so-widgets-bundle' ) ), $new );
		$image    = wp_kses_post( Values::text( $vars['fallback_image_data']['img'] ?? '' ) );
		$fallback = Html::wrap( 'sow-map-fallback', $image . $caption );
		if ( $portable || '' === $address ) {
			return $fallback;
		}
		$options = self::options( $source, $data, $config );
		if ( $options['static'] ) {
			$options['breakpoint'] = absint( Responsive::size( $vars['breakpoint'] ?? $options['breakpoint'] ) );
			// A provider can supply its own prepared static map. Never append
			// the site's Google key to an alternative image endpoint.
			$image_url = Values::text( $vars['src_url'] ?? '' );
			if ( $image_url && $image_url !== MapTemplate::staticUrl( $source, $settings ) ) {
				$options['staticSource'] = Media::source( $image_url );
				$options['apiKey']       = '';
			}
		}
		if ( ! $options['static'] && '' !== $options['apiKey'] && ! empty( $options['center_user_location'] )
			&& Values::yes( $data['center_user_location'] ?? false ) && self::legacyLocation() ) {
			$options['locationControl'] = self::locationLabels();
		}
		$consent = '';
		if ( ( '' !== $options['apiKey'] || ! empty( $options['staticSource'] ) ) && Values::yes( $vars['map_consent'] ?? $config['map_consent'] ?? false ) ) {
			$consent = self::consent( $vars, $config );
		}
		$id = sanitize_html_class( Values::text( $vars['map_id'] ?? '' ) ) ?: wp_unique_id( 'sow' );
		return Html::wrap(
			'sow-google-map-canvas',
			$fallback . $consent,
			array(
				'height' => Css::length( $settings['height'] ) ?: '480px',
				'width'  => $options['static'] ? Css::length( $settings['width'] ) : '100%',
			),
			array(
				'id'           => 'map-canvas-' . $id,
				'data-options' => wp_json_encode( $options, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ),
			)
		);
	}
}
