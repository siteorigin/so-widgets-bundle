<?php
/** Published widget filters and actions that span several independent wrappers. */

use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $check ) {
	$source  = 'L\'aube &amp; la "marée"';
	$seen    = array();
	$observe = static function ( $result, $raw ) use ( $source, &$seen ) {
		if ( $source === $raw ) {
			$seen[] = $result;
			return 'Map ' . $result;
		}
		return $result;
	};
	add_filter( 'attribute_escape', $observe, 10, 2 );
	try {
		$check( 'Map L&#039;aube &amp; la &quot;marée&quot;' === sow_esc_attr( $source ), 'The standard attribute path preserves existing entities.' );
		$check( 'Map L&#039;aube &amp;amp; la "marée"' === sow_esc_attr( $source, 'single', 'UTF-8', true ), 'A nested builder field can encode only single quotes and double encode its data.' );
		$check( 'Map L\'aube &amp; la &quot;marée&quot;' === sow_esc_attr( $source, 'double' ), 'Named double quotes use WordPress encoding.' );
		$check( 3 === count( $seen ), 'One attribute_escape notification per operation supplies the original source.' );
	} finally {
		remove_filter( 'attribute_escape', $observe );
	}

	$cta    = array(
		'title'  => 'Register for the trail',
		'button' => array( 'text' => 'Book a place' ),
	);
	$seen   = array();
	$insert = static function ( $instance ) use ( &$seen ) {
		$seen[] = $instance;
		echo '<span>' . esc_html( current_action() ) . '</span>';
	};
	add_action( 'siteorigin_widgets_cta_before_wrapper', $insert );
	add_action( 'siteorigin_widgets_cta_after_wrapper', $insert );
	try {
		$html      = Catalog::widget( 'cta' )->html( $cta );
		$before    = strpos( $html, 'siteorigin_widgets_cta_before_wrapper' );
		$body      = strpos( $html, 'sow-cta-wrapper' );
		$button_at = strpos( $html, 'Book a place' );
		$after     = strpos( $html, 'siteorigin_widgets_cta_after_wrapper' );
		$check( false !== $before && $before < $body && $body < $button_at && $button_at < $after, 'The Call To Action includes extension output around the complete title and button wrapper.' );
		$check( 2 === count( $seen ) && $seen[0] === $seen[1] && $cta['title'] === $seen[0]['title'] && $cta['button']['text'] === $seen[0]['button']['text'], 'Both wrapper actions receive one copy of the same prepared instance.' );
	} finally {
		remove_action( 'siteorigin_widgets_cta_before_wrapper', $insert );
		remove_action( 'siteorigin_widgets_cta_after_wrapper', $insert );
	}

	$seen    = array();
	$overlay = static function ( $attrs, $frame, $image ) use ( &$seen ) {
		$seen[]              = array( $attrs, $frame, $image );
		$attrs['class'][]    = 'coast-overlay';
		$attrs['style'][]    = 'color:#333333';
		$attrs['data-coast'] = 'low tide';
		return $attrs;
	};
	add_filter( 'siteorigin_widgets_slider_overlay_attributes', $overlay, 91, 3 );
	try {
		$file  = home_url( '/coast.webp' );
		$frame = array(
			'content'    => 'Morning tide',
			'background' => array(
				'image_fallback' => $file,
				'opacity'        => 42,
			),
		);
		$html  = Catalog::widget( 'hero' )->html( array( 'frames' => array( $frame ) ) );
		$check( 1 === count( $seen ) && in_array( 'sow-slider-image-overlay', $seen[0][0]['class'], true ) && is_array( $seen[0][0]['style'] ), 'A Hero overlay exposes the original class and CSS declaration lists once per picture.' );
		$check( $frame['content'] === $seen[0][1]['content'] && $file === $seen[0][2]['image'] && 0.42 === $seen[0][2]['opacity'], 'The overlay callback receives the frame and resolved image, with percentage opacity converted to a fraction.' );
		$check( false !== strpos( $html, 'coast-overlay' ) && false !== strpos( $html, 'color:#333333' ) && false !== strpos( $html, 'data-coast="low tide"' ), 'Overlay class, safe CSS and custom data reach the same live slide.' );
	} finally {
		remove_filter( 'siteorigin_widgets_slider_overlay_attributes', $overlay, 91 );
	}

	$seen    = array();
	$replace = static function ( $body, $row, $instance ) use ( &$seen ) {
		$seen[] = array( wp_strip_all_tags( $body ), $row['title'], $instance['title'] );
		return '<strong>Updated ' . esc_html( $row['title'] ) . '</strong>';
	};
	add_filter( 'siteorigin_widgets_anything_carousel_render_item_content', $replace, 91, 3 );
	try {
		$carousel = array(
			'title' => 'Water conditions',
			'items' => array(
				array(
					'title'        => 'Bay',
					'content_text' => 'Calm',
				),
				array(
					'title'        => 'Pier',
					'content_text' => 'Wave warning',
				),
			),
		);
		$html     = Catalog::widget( 'anything-carousel' )->html( $carousel );
		$check( array( array( 'Calm', 'Bay', 'Water conditions' ), array( 'Wave warning', 'Pier', 'Water conditions' ) ) === $seen, 'The Anything Carousel passes the current text, row and full instance in source order.' );
		$check( false !== strpos( $html, '<strong>Updated Bay</strong>' ) && false !== strpos( $html, '<strong>Updated Pier</strong>' ) && false === strpos( $html, 'Wave warning' ), 'Each carousel item uses its own filtered markup in place of the original body.' );
	} finally {
		remove_filter( 'siteorigin_widgets_anything_carousel_render_item_content', $replace, 91 );
	}

	$button = Catalog::widget( 'button' );
	$sample = array( 'text' => 'Trail map' );
	foreach ( array( 'form_options', 'settings_form', 'sanitize_instance', 'instance' ) as $name ) {
		$hook      = 'siteorigin_widgets_' . $name;
		$local     = $hook . '_sow-button';
		$seen      = array();
		$customize = static function ( $data, ...$args ) use ( $button, $name, $local, &$seen ) {
			if ( end( $args ) !== $button ) {
				return $data;
			}
			$seen[]   = current_filter();
			$specific = current_filter() === $local;
			if ( 'form_options' === $name || 'settings_form' === $name ) {
				if ( ! $specific ) {
					$data['map_key'] = array(
						'type'  => 'text',
						'label' => 'Route',
					);
				} else {
					$data['map_key']['label'] .= ' key';
				}
			} else {
				$data['text'] .= $specific ? ' north' : ' heading';
			}
			return $data;
		};
		add_filter( $hook, $customize, 99, 3 );
		add_filter( $local, $customize, 99, 3 );
		try {
			if ( 'instance' === $name ) {
				$markup = $button->html( $sample );
				$check( false !== strpos( $markup, 'Trail map heading north' ) && 'Trail map' === $sample['text'], 'Display filters change the rendered text only.' );
			} elseif ( 'sanitize_instance' === $name ) {
				$saved = $button->update( $sample, array() );
				$check( 'Trail map heading north' === $saved['text'], 'The two save filters see the sanitized text and the same widget.' );
			} else {
				$form = $button->get_form( 'form_options' === $name ? 'widget' : 'settings' );
				$check( 'Route key' === $form['map_key']['label'], 'The widget-specific schema can use a field from the general filter.' );
			}
			$check( array( $hook, $local ) === $seen, $name . ' runs before the named filter.' );
		} finally {
			remove_filter( $hook, $customize, 99 );
			remove_filter( $local, $customize, 99 );
		}
	}

	$trail  = array();
	$styles = static function () {
		return array( content_url( '/theme/ink,night.css' ), 'https://styles.invalid/night.css' );
	};
	$extend = static function ( $list ) use ( &$trail ) {
		$trail[] = current_filter();
		return $list . ', /local-map.css, /local-map.css';
	};
	$before = static function ( $settings, $id ) use ( &$trail ) {
		if ( 'widget-sow-editor-4-overview' === $id ) {
			$trail[]                  = current_filter();
			$settings['content_css'] .= ',/details.css,https://theme.invalid/extra.css';
		}
		return $settings;
	};
	add_filter( 'user_can_richedit', '__return_true' );
	add_filter( 'editor_stylesheets', $styles, 99 );
	add_filter( 'mce_css', $extend, 99 );
	add_filter( 'tiny_mce_before_init', $before, 99, 2 );
	try {
		$options = \SiteOrigin\Widgets\RichEditor::settings( 'widget-sow-editor-4-overview', array() );
		$urls    = explode( ',', $options['content_css'] );
		$check( array( 'mce_css', 'tiny_mce_before_init' ) === $trail, 'Editors include the theme CSS filter before applying the final TinyMCE options.' );
		$check( false !== strpos( $urls[0], 'dashicons' ) && false !== strpos( $urls[1], 'wp-content.css' ), 'The WordPress icons and body styles remain available in a mounted editor.' );
		$check( in_array( content_url( '/theme/ink%2Cnight.css' ), $urls, true ) && in_array( '/local-map.css', $urls, true ) && '/details.css' === end( $urls ), 'Local theme URLs, embedded commas and late relative styles retain their order.' );
		$check( false === strpos( $options['content_css'], '.invalid/' ) && count( $urls ) === count( array_unique( $urls ) ), 'Additional styles are unique and stay on configured asset hosts.' );
	} finally {
		remove_filter( 'tiny_mce_before_init', $before, 99 );
		remove_filter( 'mce_css', $extend, 99 );
		remove_filter( 'editor_stylesheets', $styles, 99 );
		remove_filter( 'user_can_richedit', '__return_true' );
	}

	$video     = Catalog::widget( 'video' );
	$entry     = array(
		'title'     => 'Trail film',
		'host_type' => 'external',
		'video'     => array( 'external_video' => home_url( '/trail.mp4' ) ),
		'playback'  => array( 'oembed' => false ),
	);
	$seen      = array();
	$adornment = static function ( $instance ) use ( &$seen ) {
		$seen[] = $instance;
		echo '<span>' . esc_html( current_filter() ) . '</span>';
	};
	$start     = 'siteorigin_widgets_sow-video_before_video';
	$end       = 'siteorigin_widgets_sow-video_after_video';
	add_action( $start, $adornment );
	add_action( $end, $adornment );
	try {
		foreach ( array( $entry, array( 'video' => array() ) + $entry ) as $current ) {
			$seen    = array();
			$html    = $video->html( $current );
			$heading = strpos( $html, 'Trail film' );
			$before  = strpos( $html, $start );
			$wrapper = strpos( $html, 'sow-video-wrapper' );
			$after   = strpos( $html, $end );
			$check( false !== $heading && $heading < $before && $before < $wrapper && $wrapper < $after, 'Output slots enclose the player after the heading, including an empty player.' );
			$check( 2 === count( $seen ) && $seen[0] === $seen[1] && 'external' === $seen[0]['host_type'] && ! isset( $seen[0]['_sow_video'] ), 'Both Video callbacks receive the public instance.' );
			$seen = array();
			$copy = siteorigin_widgets_render_fallback( get_class( $video ), $current );
			$check( ! $seen && false === strpos( $copy, $start ), 'Saved copies never call the live player decorations.' );
		}
	} finally {
		remove_action( $start, $adornment );
		remove_action( $end, $adornment );
	}

	$bundle = SiteOrigin_Widgets_Bundle::single();
	$custom = home_url( '/media/widget.png?language=2&theme=ink' );
	$seen   = array();
	$banner = static function ( $url, $item ) use ( $custom, &$seen ) {
		$seen[ $item['ID'] ] = $item;
		switch ( $item['ID'] ) {
			case 'button':
				return $custom;
			case 'accordion':
				return array();
			default:
				return '';
		}
	};
	if ( ! function_exists( 'submit_button' ) ) {
		require_once ABSPATH . 'wp-admin/includes/admin.php';
	}
	$folders = static function ( $folders ) {
		$folders[] = __DIR__ . '/widget-folders';
		return $folders;
	};
	add_filter( 'siteorigin_widgets_widget_folders', $folders );
	add_filter( 'siteorigin_widgets_widget_banner', $banner, 90, 2 );
	ob_start();
	try {
		$bundle->admin_page();
		$html  = ob_get_contents();
		$count = count( $bundle->get_widgets_list() );
	} finally {
		remove_filter( 'siteorigin_widgets_widget_folders', $folders );
		ob_end_clean();
		remove_filter( 'siteorigin_widgets_widget_banner', $banner, 90 );
	}
	$check( isset( $seen['button']['Active'], $seen['button']['Name'], $seen['button']['File'] ) && count( $seen ) === $count, 'The chooser offers the banner filter each active and inactive widget descriptor.' );
	$extension = $seen['cove-map'];
	$check( $extension['HideActivate'] && 'https://example.org/cove' === $extension['WidgetURI'] && 'https://example.org/intro' === $extension['VideoURI'], 'The banner callback can inspect the external widget headers.' );
	$check( false !== strpos( $html, 'Cove map' ) && false === strpos( $html, 'value="cove-map"' ), 'A widget that supplies its own activation policy has a name and no activation control.' );
	$tags  = new WP_HTML_Tag_Processor( $html );
	$query = array(
		'tag_name'   => 'IMG',
		'class_name' => 'so-widget-banner',
	);
	$check( $tags->next_tag( $query ) && $custom === $tags->get_attribute( 'src' ) && '' === $tags->get_attribute( 'alt' ), 'The chosen image URL round trips beside the widget name.' );
	$check( ! $tags->next_tag( $query ) && false !== strpos( $html, 'dashicons-' ), 'Missing or malformed banners fall back to a normal widget icon.' );

	// Observe an actual dashboard submission before it can change an option.
	$request  = $_REQUEST;
	$post     = $_POST;
	$cancel   = new RuntimeException( 'Stop before saving' );
	$defaults = static function ( $active ) {
		$active['cove-map'] = true;
		return $active;
	};
	$current  = array();
	$option   = static function () use ( &$current ) {
		return $current;
	};
	$observe  = static function ( $proposed ) use ( $check, $cancel, &$current ) {
		$kept = array_intersect_key( $proposed, array_flip( array( 'cove-map', 'so-cove-map-widget', 'another-extension' ) ) );
		$check( $kept === $current && false === $proposed['button'], 'Disabling visible widgets keeps extension-owned choices, including an absent default.' );
		throw $cancel;
	};
	add_filter( 'pre_option_siteorigin_widgets_active', $option );
	add_filter( 'siteorigin_widgets_widget_folders', $folders );
	add_filter( 'siteorigin_widgets_default_active', $defaults );
	add_filter( 'pre_update_option_siteorigin_widgets_active', $observe, 1 );
	try {
		$_POST    = array( '_wpnonce' => wp_create_nonce( 'sowb_save' ) );
		$_REQUEST = $_POST;
		foreach ( array(
			array(),
			array( 'cove-map' => true ),
			array( 'cove-map' => false ),
			array(
				'so-cove-map-widget' => 1,
				'another-extension'  => true,
			),
		) as $current ) {
			try {
				\SiteOrigin\Widgets\Admin::save();
			} catch ( RuntimeException $error ) {
				if ( $cancel !== $error ) {
					throw $error;
				}
			}
		}
	} finally {
		remove_filter( 'pre_option_siteorigin_widgets_active', $option );
		remove_filter( 'siteorigin_widgets_widget_folders', $folders );
		remove_filter( 'siteorigin_widgets_default_active', $defaults );
		remove_filter( 'pre_update_option_siteorigin_widgets_active', $observe, 1 );
		$_REQUEST = $request;
		$_POST    = $post;
	}
} )( $check );

// 2d830446 and 5f5b6957. A theme can consume a family through the
// named provider after the registry has lazily initialized its data.
( static function ( $check ) {
	$fonts = SiteOrigin_Widget_Field_Icon::get_icon_families();
	$data  = SiteOrigin\Widgets\Icons::editor();
	foreach ( SiteOrigin\Widgets\Icons::names() as $family => $label ) {
		$tag = 'siteorigin_widgets_icons_' . $family;
		$check( 10 === has_filter( $tag, $tag . '_filter' ), 'A named priority-10 provider loads ' . $label . '.' );
		$check( ! isset( $data['iconLibraries'][ $family ] ), 'A bundled table stays out of the initial editor response for ' . $label . '.' );
		$first = null;
		$probe = static function ( $values ) use ( &$first ) {
			$first = $values;
			return $values;
		};
		add_filter( $tag, $probe, 5 );
		try {
			$seed = array( 'local-coast' => '&#x2713;' );
			$list = apply_filters( $tag, $seed );
			$check( $first === $seed && ( $list['local-coast'] ?? '' ) === '&#x2713;', 'A priority-5 theme supplies the initial ' . $label . ' list.' );
			unset( $list['local-coast'] );
			$check( $fonts[ $family ]['icons'] === $list && ! empty( $list ), 'Direct consumers receive the picker table for ' . $label . '.' );
		} finally {
			remove_filter( $tag, $probe, 5 );
		}
	}
	foreach ( array( 'fontawesome', 'materialicons' ) as $family ) {
		$tag = 'siteorigin_widgets_icon_styles_' . $family;
		$check( 10 === has_filter( $tag, $tag . '_filter' ) && $fonts[ $family ]['styles'] === apply_filters( $tag, array() ), 'Styled families retain their own direct provider for ' . $family . '.' );
	}
	$check( 'local' === apply_filters( 'siteorigin_widgets_icons_genericons', array( 'standard' => 'local' ) )['standard'], 'Keep earlier Genericons definitions on a name collision.' );
	$check( 'local' !== apply_filters( 'siteorigin_widgets_icons_elegantline', array( 'mobile' => 'local' ) )['mobile'], 'Other families supply their canonical definitions at priority 10.' );
	$extend = static function ( $fonts ) {
		$fonts['genericons']['icons']['local-coast'] = '&#x2713;';
		return $fonts;
	};
	add_filter( 'siteorigin_widgets_icon_families', $extend, 21 );
	try {
		$custom = SiteOrigin\Widgets\Icons::editor()['iconLibraries'];
		$check( false !== strpos( siteorigin_widget_get_icon( 'genericons-local-coast' ), '✓' ), 'The live widget honors the same extended family as the picker.' );
		$check( '&#x2713;' === $custom['genericons']['local-coast'] && ! empty( $custom['genericons']['standard'] ), 'An amended table is available in the editor alongside its original icons.' );
	} finally {
		remove_filter( 'siteorigin_widgets_icon_families', $extend, 21 );
	}
} )( $check );
