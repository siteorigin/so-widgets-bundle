<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Explicit read adapters for fields that moved between versions. Retain the
 * original keys in memory until a widget has passed the complete save path.
 */
final class Legacy {
	/**
	 * Premium 1.x uses class_exists() at startup, then calls the stored widget
	 * through the WordPress factory. A disabled built-in still has a class for
	 * existing documents. Let the automatic content filters skip unavailable
	 * widgets without changing settings or moving callbacks.
	 */
	public static function publishing( \SiteOrigin_Widget $form, array $fields, array $values ): array {
		$known   = array(
			'so-addon-author-box-settings[c00][widget]'    => array( 'SiteOrigin_Widget_Author_Box_Widget', 'SiteOrigin_Premium_Plugin_Author_Box', 'add_author_box' ),
			'so-addon-related-posts-settings[c00][widget]' => array( 'SiteOrigin_Widget_Blog_Widget', 'SiteOrigin_Premium_Plugin_Related_Posts', 'add_related_posts' ),
		);
		$setting = $known[ $form->get_field_name( 'widget' ) ] ?? null;
		if ( ! $setting || empty( $values['widget'] ) ) {
			return $values;
		}
		list( $class, $owner, $method ) = $setting;
		$widget                         = $GLOBALS['wp_widget_factory']->widgets[ $class ] ?? null;
		if ( $class !== ( $fields['widget']['class'] ?? '' ) || is_callable( array( $widget, 'widget' ) ) ) {
			return $values;
		}

		// A nested the_content can report the outer priority. Match the actual
		// callers of add_defaults() without collecting any arguments. A sibling
		// on the same hook must still receive the complete form.
		$frames = debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 4 );
		if ( 'SiteOrigin_Premium_Options' === ( $frames[2]['class'] ?? null ) && 'get_settings' === ( $frames[2]['function'] ?? null ) &&
			$owner === ( $frames[3]['class'] ?? null ) && $method === ( $frames[3]['function'] ?? null ) ) {
			$values['widget'] = array();
		}
		return $values;
	}

	public static function networkName( $value ): string {
		$name = Values::text( $value );
		return array(
			'twitter'     => 'x-twitter',
			'email'       => 'envelope',
			'tripadvisor' => 'suitcase',
			'google-plus' => 'google',
		)[ $name ] ?? $name;
	}

	/**
	 * Global effects may be enabled when the add-on returns. A fresh import
	 * can opt out of a known effect without supplying any executable settings.
	 */
	public static function effectOptOuts( string $slug, array $data, array $fields ): array {
		$blocked = array();
		$allowed = array(
			'overlay' => array( 'image', 'image-grid', 'simple-masonry' ),
			'tooltip' => array( 'button', 'features', 'icon', 'image', 'image-grid', 'simple-masonry', 'price-table' ),
		);
		foreach ( $allowed as $effect => $widgets ) {
			$group = $data[ $effect ] ?? null;
			if ( ! is_array( $group ) || 'disabled' !== ( $group['is_enabled'] ?? null ) ||
				array_key_exists( $effect, $fields ) || ! in_array( $slug, $widgets, true ) ) {
				continue;
			}
			$blocked[ $effect ] = array( 'is_enabled' => 'disabled' );
			if ( in_array( $group['theme'] ?? null, array( 'global', 'dark', 'light' ), true ) ) {
				$blocked[ $effect ]['theme'] = $group['theme'];
			}
			if ( in_array( $group['so_field_container_state'] ?? null, array( 'open', 'closed' ), true ) ) {
				$blocked[ $effect ]['so_field_container_state'] = $group['so_field_container_state'];
			}
		}
		return $blocked;
	}

	private static function pair( array &$to, array $from, array $keys ) {
		foreach ( $keys as $key ) {
			if ( isset( $from[ $key ] ) && ! isset( $to[ $key ] ) ) {
				$to[ $key ] = $from[ $key ];
			}
		}
	}

	/**
	 * A previous release read date_format before the renamed field. Retire
	 * that alias only when an explicit date edit makes the two disagree.
	 */
	public static function savedDate( string $slug, array $input, array $old, array $clean, array $fields ): array {
		$key = 'blog' === $slug ? 'settings' : 'recent_settings';
		if ( ! isset( $input[ $key ]['date_output_format'], $clean[ $key ]['date_output_format'], $clean[ $key ]['date_format'] )
			|| isset( $fields[ $key ]['fields']['date_format'] )
			|| ! is_string( $input[ $key ]['date_output_format'] ) ) {
			return $clean;
		}
		$before   = $old[ $key ]['date_output_format'] ?? $old[ $key ]['date_format'] ?? null;
		$selected = $clean[ $key ]['date_output_format'];
		if ( $selected !== $before && $selected !== $clean[ $key ]['date_format'] && $input[ $key ]['date_output_format'] === $selected ) {
			unset( $clean[ $key ]['date_format'] );
		}
		return $clean;
	}

	/**
	 * Legacy Premium reads the old name first on the instance filter. An
	 * explicit new setting has precedence, even after a reset to the site
	 * format. Hide a conflicting alias only for this render of that widget.
	 */
	public static function displayDate( string $slug, array $data, array $fields ): array {
		$key = 'blog' === $slug ? 'settings' : 'recent_settings';
		if ( isset( $data[ $key ]['date_format'], $data[ $key ]['date_output_format'] )
			&& ! isset( $fields[ $key ]['fields']['date_format'] )
			&& $data[ $key ]['date_format'] !== $data[ $key ]['date_output_format'] ) {
			unset( $data[ $key ]['date_format'] );
		}
		return $data;
	}

	public static function upgrade( string $slug, array $data, bool $nested = false ): array {
		switch ( $slug ) {
			case 'button':
				$data = ClickAction::upgrade( $slug, $data );
				foreach ( array( 'design', 'button_icon', 'attributes' ) as $section ) {
					$group = $data[ $section ] ?? array();
					self::pair( $group, $data, array_keys( Catalog::schema( $slug )[ $section ]['fields'] ) );
					if ( $group ) {
						$data[ $section ] = $group;
					}
				}
				if ( ! $nested && isset( $data['design']['align'] ) && empty( $data['design']['mobile_align'] ) ) {
					$data['design']['mobile_align'] = $data['design']['align'];
				}
				// The first controls stored bare em values. Newer forms stored
				// a separate unit or a complete CSS length. A complete length
				// wins over stale unit metadata left by the old form defaults.
				foreach ( array( 'font_size', 'padding', 'rounding', 'icon_size', 'width' ) as $setting ) {
					$number = $data['design'][ $setting ] ?? '';
					if ( ! is_numeric( $number ) ) {
						continue;
					}
					$key  = $setting . '_unit';
					$unit = Values::text( $data['design'][ $key ] ?? $data[ $key ] ?? '' );
					$pair = preg_match( '/^(?:[a-z]{2,5}|%)$/iD', $unit ) ? Css::length( $number . $unit ) : '';
					if ( $pair !== '' ) {
						$data['design'][ $setting ] = $pair;
					} elseif ( in_array( $setting, array( 'font_size', 'padding', 'rounding' ), true ) ) {
						$data['design'][ $setting ] = $number . 'em';
					}
				}
				break;
			case 'slider':
			case 'hero':
			case 'layout-slider':
				$group = $data['controls'] ?? array();
				self::pair( $group, $data, array( 'speed', 'timeout', 'nav_color_hex', 'nav_style', 'nav_size' ) );
				if ( $group ) {
					$data['controls'] = $group;
				}
				foreach ( array( 'heading_shadow', 'text_shadow' ) as $shadow ) {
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
				$design = $data['design'] ?? array();
				// Older CTA views rendered both lines using the title tag. Preserve
				// their heading hierarchy until an editor chooses another subtitle tag.
				if ( empty( $design['fonts']['sub_title_tag'] ) && isset( $data['sub_title'] ) ) {
					$data['design']['fonts']['sub_title_tag'] = Html::heading( $design['fonts']['title_tag'] ?? '', 'h4' );
				}
				$colors = $design['colors'] ?? array();
				self::pair( $colors, $design, array( 'background_color', 'title_color', 'subtitle_color', 'border_color' ) );
				if ( $colors ) {
					$data['design']['colors'] = $colors;
				}
				if ( isset( $design['button_align'] ) && empty( $design['layout']['desktop'] ) ) {
					$data['design']['layout']['desktop'] = $design['button_align'];
				}
				break;
			case 'blog':
				// Legacy Premium reads this group in the pre-defaults instance filter.
				$data['settings'] = Values::data( $data['settings'] ?? array() );
				if ( isset( $data['settings']['date_format'] ) && ! isset( $data['settings']['date_output_format'] ) ) {
					$data['settings']['date_output_format'] = Values::text( $data['settings']['date_format'] );
				}
				break;
			case 'recent-posts':
				if ( isset( $data['recent_settings']['date_format'] ) && ! isset( $data['recent_settings']['date_output_format'] ) ) {
					$data['recent_settings']['date_output_format'] = $data['recent_settings']['date_format'];
				}
				break;
			case 'video':
				if ( empty( $data['video']['self_sources'] ) && ( isset( $data['video']['self_video'] ) || isset( $data['video']['self_video_fallback'] ) ) ) {
					$data['video']['self_sources'] = array( array_intersect_key( $data['video'], array_flip( array( 'self_video', 'self_video_fallback' ) ) ) );
				}
				break;
			case 'image':
				if ( Values::yes( $data['image_shape']['enable'] ?? false ) && '' === ( $data['image_shape']['shape'] ?? '' ) ) {
					$data['image_shape']['shape'] = 'circle';
				}
				break;
			case 'image-grid':
				if ( isset( $data['display']['spacing'] ) && empty( $data['display']['padding'] ) ) {
					$gap                        = Css::length( $data['display']['spacing'] ) ?: '0';
					$data['display']['padding'] = '0 ' . $gap . ' ' . $gap;
				}
				break;
			case 'simple-masonry':
				foreach ( array( 'mobile', 'tablet', 'desktop' ) as $device ) {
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
				foreach ( array( 'thumbnail', 'navigation' ) as $name ) {
					$group = $data['design'][ $name ] ?? array();
					self::pair( $group, $data['design'] ?? array(), array_keys( Catalog::schema( $slug )['design']['fields'][ $name ]['fields'] ) );
					if ( $group ) {
						$data['design'][ $name ] = $group;
					}
				}
				break;
			case 'headline':
				foreach ( array( 'headline', 'sub_headline', 'divider' ) as $key ) {
					if ( isset( $data[ $key ]['align'] ) && empty( $data[ $key ]['mobile_align'] ) ) {
						$data[ $key ]['mobile_align'] = $data[ $key ]['align'];
					}
				}
				if ( isset( $data['divider']['weight'] ) && ! isset( $data['divider']['thickness'] ) ) {
					$data['divider']['thickness'] = array(
						'medium' => 3,
						'thick'  => 5,
					)[ Values::text( $data['divider']['weight'] ) ] ?? 1;
				}
				if ( isset( $data['divider']['side_margin'] ) && empty( $data['divider']['width'] ) ) {
					$side                     = (float) $data['divider']['side_margin'];
					$px                       = ( $data['divider']['side_margin_unit'] ?? '' ) === 'px';
					$data['divider']['width'] = max( 0, ( $px ? ( $GLOBALS['content_width'] ?? 960 ) : 100 ) - 2 * $side ) . ( $px ? 'px' : '%' );
				}
				break;
			case 'price-table':
				if ( empty( $data['columns'] ) || ! is_array( $data['columns'] ) ) {
					break;
				}
				// Only the original top-level theme identifies an old pricing
				// design. Unrelated extension keys can have the same color names.
				if ( isset( $data['theme'] ) ) {
					$design          = (array) ( $data['design'] ?? array() );
					$design['theme'] = $data['theme'];
					unset( $data['theme'] );
					$design['button']                    = (array) ( $design['button'] ?? array() );
					$design['button']['container_color'] = '#e8e8e8';
					$placement                           = array(
						'header_text_color'          => 'header.color',
						'featured_header_text_color' => 'header.featured_color',
						'header_color'               => 'header.background_color',
						'featured_header_color'      => 'header.featured_background_color',
						'feature_text_color'         => 'feature.color',
						'button_color'               => 'button.background_color',
						'featured_button_color'      => 'button.featured_background_color',
					);
					foreach ( $placement as $key => $path ) {
						if ( isset( $data[ $key ] ) ) {
							list( $section, $property )      = explode( '.', $path );
							$design[ $section ]              = (array) ( $design[ $section ] ?? array() );
							$design[ $section ][ $property ] = $data[ $key ];
							unset( $data[ $key ] );
						}
					}
					$data['design'] = $design;
				}
				foreach ( $data['columns'] ?? array() as $i => $column ) {
					foreach ( $column['features'] ?? array() as $j => $feature ) {
						if ( ! empty( $feature['icon'] ) && empty( $feature['icon_new'] ) ) {
							$data['columns'][ $i ]['features'][ $j ]['icon_new'] = 'fontawesome-' . Values::text( $feature['icon'] );
						}
					}
				}
				break;
			case 'social-media-buttons':
				foreach ( $data['networks'] ?? array() as $i => $network ) {
					$data['networks'][ $i ]['name'] = self::networkName( $network['name'] ?? '' );
				}
				break;
			case 'contact':
				$data = ClickAction::upgrade( $slug, $data );
				if ( ! isset( $data['fields'] ) ) {
					$data['fields'] = array(
						array(
							'type'     => 'name',
							'label'    => __( 'Your name', 'so-widgets-bundle' ),
							'required' => array( 'required' => true ),
						),
						array(
							'type'     => 'email',
							'label'    => __( 'Email address', 'so-widgets-bundle' ),
							'required' => array( 'required' => true ),
						),
						array(
							'type'     => 'textarea',
							'label'    => __( 'Message', 'so-widgets-bundle' ),
							'required' => array( 'required' => true ),
						),
					);
				}
				if ( isset( $data['design']['fields']['margin'] ) && empty( $data['design']['fields']['multi_margin'] ) ) {
					$px                                       = (int) $data['design']['fields']['margin'];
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
