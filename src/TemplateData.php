<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Keep filter-owned presentation values out of persisted widget data. Widgets
 * can still offer their public template variables without loading templates.
 */
final class TemplateData {
	/** A saved title remains the template value. Sanitize its slug separately for output. */
	private static function titles( $rows, string $base ): array {
		$out  = array();
		$seen = array();
		foreach ( (array) $rows as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			$position = count( $out );
			$title    = Values::text( $row['title'] ?? '' );
			$slug     = sanitize_title( $title );
			$anchor   = '' === $slug ? $base . '-' . $position : $title;
			$slug     = '' === $slug ? $anchor : $slug;
			if ( isset( $seen[ $slug ] ) ) {
				// The first occurrence owns the old URL. A later item needs
				// a stable target even after another page load.
				$anchor .= '-' . $position;
				$slug    = sanitize_title( $anchor );
				if ( '' === $slug || isset( $seen[ $slug ] ) ) {
					// WordPress can truncate the suffix on a long Unicode title.
					$fallback = $base . '-' . $position;
					$anchor   = $fallback;
					$copy     = 2;
					while ( isset( $seen[ $anchor ] ) ) {
						$anchor = $fallback . '-' . $copy++;
					}
					$slug = $anchor;
				}
			}
			$seen[ $slug ] = true;
			$out[ $key ]   = array(
				'before_title' => '',
				'after_title'  => '',
				'anchor'       => $anchor,
			) + $row;
		}
		return $out;
	}

	public static function export( string $slug, array $data, array $args ): array {
		switch ( $slug ) {
			case 'author-box':
				$settings = (array) ( $data['settings'] ?? array() );
				$design   = (array) ( $data['design'] ?? array() );
				$size     = Values::number( $design['avatar']['size'] ?? 100, 1, 512, 100 );
				return array(
					'title_tag'             => Html::heading( $design['name']['tag'] ?? '', 'h4' ),
					'responsive_breakpoint' => Responsive::size( Catalog::widget( 'author-box' )->get_global_settings( 'responsive_breakpoint' ) ),
					'show_avatar'           => Values::yes( $settings['avatar'] ?? false ),
					'link_avatar'           => Values::yes( $settings['link_avatar'] ?? false ),
					'link_name'             => Values::yes( $settings['link_name'] ?? false ),
					'author_bio'            => Values::yes( $settings['author_bio'] ?? false ),
					'link_all_posts'        => Values::yes( $settings['link_all_posts'] ?? false ),
					'avatar_image_size'     => $size . 'px',
				);
			case 'taxonomy':
				return Terms::template( $data );
			case 'blog':
				return Blog::template( $data );
			case 'recent-posts':
				return RecentPosts::template( $data );
			case 'simple-masonry':
				return Masonry::template( $data, $args );
			case 'slider':
				return SlideStyle::template( $data );
			case 'video':
				return Media::videoArgs( $data, ! empty( $args['sow_portable'] ) );
			case 'accordion':
				$tag     = Html::heading( $data['design']['heading']['title_tag'] ?? 'div', 'div' );
				$heading = (bool) preg_match( '/^h[1-6]$/', $tag );
				return array(
					'panels'                   => self::titles( $data['panels'] ?? array(), 'sow-accordion' ),
					'icon_open'                => Values::text( $data['design']['heading']['icon_open'] ?? '' ) ?: 'ionicons-plus',
					'icon_close'               => Values::text( $data['design']['heading']['icon_close'] ?? '' ) ?: 'ionicons-minus',
					'title_tag'                => $tag,
					'title_level'              => $heading ? (int) substr( $tag, 1 ) : 2,
					'title_has_native_heading' => $heading,
				);
			case 'tabs':
				return array(
					'tabs'              => self::titles( $data['tabs'] ?? array(), 'sow-tabs' ),
					'initial_tab_index' => max( 0, (int) ( $data['initial_tab_position'] ?? 1 ) - 1 ),
				);
			case 'headline':
				$vars = array(
					'order'       => $data['order'] ?? array(),
					'has_divider' => ! empty( $data['divider'] ) && 'none' !== ( $data['divider']['style'] ?? '' ),
				);
				foreach ( array( 'headline', 'sub_headline' ) as $part ) {
					$vars[ $part ] = $data[ $part ]['text'] ?? '';
					foreach ( array( 'tag', 'destination_url', 'new_window' ) as $attr ) {
						$vars[ $part . '_' . $attr ] = $data[ $part ][ $attr ] ?? '';
					}
				}
				return $vars;
			case 'features':
				return array(
					'tag'           => Html::heading( $data['fonts']['title_options']['tag'] ?? 'h5', 'h5' ),
					'feature_width' => Catalog::widget( 'features' )->calculate_feature_width( $data ),
				);
			case 'price-table':
				return array(
					'title'                => $data['title'] ?? '',
					'columns'              => $data['columns'] ?? array(),
					'before_title'         => $args['before_title'] ?? '',
					'after_title'          => $args['after_title'] ?? '',
					'equalize_row_heights' => $data['equalize_row_heights'] ?? false,
					'any_column_has_image' => (bool) array_filter( array_column( (array) ( $data['columns'] ?? array() ), 'image' ) ),
					'title_has_font'       => ! empty( $data['design']['fonts']['title']['size'] ) || ( ! empty( $data['design']['fonts']['title']['font'] ) && 'default' !== $data['design']['fonts']['title']['font'] ),
					'button_attrs'         => PriceStyle::attributes( ! empty( $data['button_new_window'] ) ),
				);
		}
		$keys = array(
			'editor'        => array( 'text' ),
			'icon'          => array( 'icon', 'url', 'new_window', 'title' ),
			'image'         => array( 'title', 'title_position', 'url', 'link_title', 'new_window' ),
			'lottie-player' => array( 'file', 'url', 'new_window' ),
			'testimonial'   => array( 'testimonials', 'settings', 'design' ),
		);
		return array_intersect_key( $data, array_flip( $keys[ $slug ] ?? array() ) );
	}

	/** A feature filter traditionally returns a length or calc(percentage - spacing). */
	private static function featureWidth( $value ): string {
		$text = trim( Values::text( $value ) );
		if ( preg_match( '/^calc\(([\d.]+%)\s+-\s+([-.\d]+[A-Za-z%]*)\)$/D', $text, $parts ) ) {
			$width = Css::length( $parts[1] );
			$gap   = Css::length( $parts[2] );
			return $width && '' !== $gap ? 'calc(' . $width . ' - ' . $gap . ')' : '';
		}
		return Css::length( $text );
	}

	public static function apply( string $slug, array $data, array $vars ): array {
		if ( 'google-map' === $slug ) {
			$data['_sow_map_template'] = $vars;
			return $data;
		}
		if ( 'author-box' === $slug ) {
			foreach ( array( 'show_avatar', 'link_avatar', 'link_name', 'author_bio', 'link_all_posts' ) as $option ) {
				if ( isset( $vars[ $option ] ) ) {
					$key                      = 'show_avatar' === $option ? 'avatar' : $option;
					$data['settings'][ $key ] = Values::yes( $vars[ $option ] );
				}
			}
			$data['design']['name']['tag'] = Html::heading( $vars['title_tag'] ?? $data['design']['name']['tag'], 'h4' );
			if ( preg_match( '/^(\d+)(?:px)?$/iD', Values::text( $vars['avatar_image_size'] ?? '' ), $parts ) ) {
				$data['design']['avatar']['size'] = (int) Values::number( $parts[1], 16, 512, 100 );
			}
			if ( isset( $vars['responsive_breakpoint'] ) ) {
				$data['_sow_breakpoint'] = Responsive::size( $vars['responsive_breakpoint'] );
			}
			return $data;
		}
		if ( $slug === 'blog' ) {
			if ( ( $vars['posts'] ?? null ) instanceof \WP_Query ) {
				$data['_sow_blog_query'] = $vars['posts'];
			}
			$data['template_settings'] = (array) ( $vars['template_settings'] ?? array() );
			$data['title']             = Values::text( $vars['title'] ?? $data['title'] );
			$data['settings']          = (array) ( $vars['settings'] ?? array() ) + $data['settings'];
			return $data;
		}
		if ( $slug === 'simple-masonry' ) {
			return Masonry::apply( $data, $vars );
		}
		if ( $slug === 'recent-posts' ) {
			if ( ( $vars['query'] ?? null ) instanceof \WP_Query ) {
				$data['_sow_recent_query'] = $vars['query'];
			}
			if ( isset( $vars['settings'] ) && is_array( $vars['settings'] ) ) {
				$data['recent_settings'] = $vars['settings'] + $data['recent_settings'];
			}
		}
		if ( 'slider' === $slug && is_array( $vars['frames'] ?? null ) ) {
			$vars['frames'] = SlideStyle::frames( $vars['frames'], $data );
		}
		if ( $slug === 'video' ) {
			$data['_sow_video'] = $vars;
		}
		if ( $slug === 'headline' ) {
			foreach ( array( 'headline', 'sub_headline' ) as $part ) {
				$data[ $part ]['text'] = Values::text( $vars[ $part ] ?? $data[ $part ]['text'] );
				foreach ( array( 'tag', 'destination_url', 'new_window' ) as $attr ) {
					if ( isset( $vars[ $part . '_' . $attr ] ) ) {
						$data[ $part ][ $attr ] = $vars[ $part . '_' . $attr ];
					}
				}
			}
			if ( isset( $vars['has_divider'] ) ) {
				if ( ! Values::yes( $vars['has_divider'] ) ) {
					$data['divider']['style'] = 'none';
				} elseif ( 'none' === $data['divider']['style'] ) {
					$data['divider']['style'] = 'solid';
				}
			}
			if ( is_array( $vars['order'] ?? null ) ) {
				$data['order'] = $vars['order'];
			}
			return $data;
		}
		if ( $slug === 'taxonomy' && isset( $vars['taxonomy_name'] ) ) {
			$data['taxonomy'] = Values::text( $vars['taxonomy_name'] );
		}
		if ( $slug === 'price-table' ) {
			$data['_sow_table'] = array_intersect_key(
				$vars,
				array_flip( array( 'button_attrs', 'title_has_font', 'before_title', 'after_title', 'any_column_has_image' ) )
			);
		}
		if ( $slug === 'image-grid' ) {
			// Only generated template items carry image HTML and link attributes.
			$data['images']                    = array_filter( (array) ( $vars['images'] ?? array() ), 'is_array' );
			$data['display']['max_width']      = $vars['max_width'] ?? '';
			$data['display']['max_height']     = $vars['max_height'] ?? '';
			$data['display']['title_display']  = in_array( $vars['title_position'] ?? '', array( 'above', 'below' ), true );
			$data['display']['title_position'] = $data['display']['title_display'] ? $vars['title_position'] : '';
			return $data;
		}
		if ( $slug === 'image' ) {
			$data['_sow_image_attributes'] = (array) ( $vars['attributes'] ?? array() );
			$data['_sow_image_classes']    = (array) ( $vars['classes'] ?? array() );
			$link                          = (array) ( $vars['link_attributes'] ?? array() );
			if ( $data['new_window'] && isset( $vars['new_window'] ) && ! Values::yes( $vars['new_window'] ) ) {
				if ( '_blank' === ( $link['target'] ?? '' ) ) {
					unset( $link['target'] );
				}
				if ( 'noopener noreferrer' === ( $link['rel'] ?? '' ) ) {
					unset( $link['rel'] );
				}
			}
			$data['_sow_image_link'] = $link;
		}
		if ( $slug === 'cta' ) {
			foreach ( array( 'title_tag', 'sub_title_tag' ) as $tag ) {
				$data['design']['fonts'][ $tag ] = $vars[ $tag ] ?? $data['design']['fonts'][ $tag ];
			}
		}
		if ( $slug === 'button' ) {
			$data['_sow_link_props']              = ButtonStyles::link( (array) ( $vars['button_attributes'] ?? array() ) );
			$data['_sow_icon_source']             = Media::source( $vars['icon_image_url'] ?? '' );
			$data['url']                          = $vars['href'] ?? $data['url'];
			$data['design']['align']              = $vars['align'] ?? $data['design']['align'];
			$data['button_icon']['icon_selected'] = $vars['icon'] ?? $data['button_icon']['icon_selected'];
			$data['button_icon']['icon_color']    = $vars['icon_color'] ?? $data['button_icon']['icon_color'];
		}
		if ( $slug === 'lottie-player' ) {
			foreach ( array( 'autoplay', 'controls', 'loop' ) as $toggle ) {
				$data[ $toggle ] = Values::yes( $vars['attributes'][ $toggle ] ?? $data[ $toggle ] );
			}
			$data['file_fallback'] = '';
		}
		if ( $slug === 'contact' ) {
			// Only the public submit label attributes can reach the button.
			$data['_sow_submit'] = array();
			foreach ( (array) ( $vars['submit_attributes'] ?? array() ) as $name => $value ) {
				if ( is_string( $name ) && preg_match( '/^(?:id|title|aria-[a-z0-9_-]+|data-[a-z0-9_-]+)$/D', $name ) ) {
					$data['_sow_submit'][ $name ] = Values::text( $value );
				}
			}
		}
		if ( $slug === 'tabs' ) {
			$data['initial_tab_position'] = (int) ( $vars['initial_tab_index'] ?? 0 ) + 1;
		}
		if ( $slug === 'accordion' ) {
			$heading                                = $data['design']['heading'];
			$data['design']['heading']['title_tag'] = Html::heading( $vars['title_tag'] ?? '', 'div' );
			$data['_sow_heading_level']             = (int) Values::number( $vars['title_level'] ?? 2, 1, 6, 2 );
			$data['_sow_filtered_icons']            = false;
			foreach ( array(
				'icon_open'  => 'ionicons-plus',
				'icon_close' => 'ionicons-minus',
			) as $key => $default ) {
				$previous                          = Values::text( $heading[ $key ] ?? '' ) ?: $default;
				$icon                              = Values::text( $vars[ $key ] ?? $previous );
				$data['_sow_filtered_icons']       = $data['_sow_filtered_icons'] || $icon !== $previous;
				$data['design']['heading'][ $key ] = $icon;
			}
		}
		if ( $slug === 'features' ) {
			$data['fonts']['title_options']['tag'] = $vars['tag'] ?? 'h5';
			$width                                 = $vars['feature_width'] ?? '';
			$data['_sow_feature_width']            = $width === Catalog::widget( 'features' )->calculate_feature_width( $data ) ? '' : self::featureWidth( $width );
		}
		if ( in_array( $slug, array( 'post-carousel', 'anything-carousel' ), true ) && isset( $vars['settings'] ) ) {
			$data = Slides::configured( $data, (array) $vars['settings'] );
		}
		foreach ( $vars as $key => $value ) {
			if ( array_key_exists( $key, $data ) && is_array( $data[ $key ] ) === is_array( $value ) ) {
				$data[ $key ] = $value;
			}
		}
		return $data;
	}
}
