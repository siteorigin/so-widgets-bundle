<?php

use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Icons;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

function siteorigin_widget_register( $id, $path, $class = false ) {
	return SiteOrigin_Widgets_Widget_Manager::single()->register( $id, $path, $class );
}

function siteorigin_widget_get_plugin_path( $id ) {
	return SiteOrigin_Widgets_Widget_Manager::single()->get_plugin_path( $id );
}

function siteorigin_widget_get_plugin_dir_path( $id ) {
	return SiteOrigin_Widgets_Widget_Manager::single()->get_plugin_dir_path( $id );
}

function siteorigin_widget_get_plugin_dir_url( $id ) {
	return SiteOrigin_Widgets_Widget_Manager::single()->get_plugin_dir_url( $id );
}

function siteorigin_widgets_url( $path = '' ) {
	return plugins_url( ltrim( $path, '/' ), SOW_BUNDLE_BASE_FILE );
}

function siteorigin_widgets_can_render_builder_field() {
	return function_exists( 'siteorigin_panels_render' );
}

function siteorigin_widgets_render_fallback( $class, $instance ) {
	$widget = Catalog::widget( $class );
	return $widget ? $widget->html( $instance, array(), true ) : '';
}

function siteorigin_widgets_array_insert( &$array, $position, $insert ) {
	$at    = is_int( $position ) ? $position : array_search( $position, array_keys( $array ), true );
	$at    = false === $at ? 0 : $at;
	$array = array_merge( array_slice( $array, 0, $at ), $insert, array_slice( $array, $at ) );
}

function siteorigin_widgets_underscores_to_camel_case( $array ) {
	$result = array();
	foreach ( (array) $array as $key => $value ) {
		$name            = preg_replace_callback( '/_(\w)/', 'siteorigin_widgets_match_to_upper', $key );
		$result[ $name ] = is_array( $value ) ? siteorigin_widgets_underscores_to_camel_case( $value ) : $value;
	}
	return $result;
}

function siteorigin_widgets_match_to_upper( $matches ) {
	return strtoupper( $matches[1] );
}

function siteorigin_widget_valid_tag( $tag, $fallback = null, $valid_tags = array() ) {
	return Values::choices( $tag, $valid_tags ?: array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'p', 'div', 'span' ), $fallback );
}

function siteorigin_sanitize_attribute_key( $attr ) {
	$key = sanitize_key( Values::text( $attr ) );
	return stripos( $key, 'on' ) === 0 ? '' : $key;
}

function siteorigin_widget_add_inline_css( $css ) {
	Css::queue( $css );
}

function siteorigin_widget_print_styles() {
	Css::flush();
}

function sow_get_allowed_esc_url_protocols() {
	return apply_filters( 'siteorigin_esc_url_protocols', array_unique( array_merge( wp_allowed_protocols(), array( 'skype', 'steam' ) ) ) );
}

function sow_esc_url_raw( $url ) {
	return esc_url_raw( Values::text( $url ), sow_get_allowed_esc_url_protocols() );
}

function sow_esc_url( $url ) {
	return esc_url( Html::url( $url ), sow_get_allowed_esc_url_protocols() );
}

function sow_esc_attr( $text, $quote_style = ENT_QUOTES, $charset = false, $double_encode = false ) {
	return htmlspecialchars( wp_check_invalid_utf8( Values::text( $text ) ), $quote_style, $charset ?: 'UTF-8', $double_encode );
}

function siteorigin_widgets_get_image_sizes() {
	return array_merge(
		wp_get_registered_image_subsizes(),
		array(
			'full' => array(
				'width'  => 0,
				'height' => 0,
				'crop'   => false,
			),
		)
	);
}

function siteorigin_widgets_get_image_size( $size ) {
	if ( is_array( $size ) ) {
		list( $width, $height ) = Values::imageSize( $size );
		return array(
			'width'  => (int) $width,
			'height' => (int) $height,
			'crop'   => false,
		);
	}
	return siteorigin_widgets_get_image_sizes()[ $size ] ?? false;
}

function siteorigin_widgets_get_attachment_image_src( $attachment, $size = 'full', $fallback = false, $fallback_size = array() ) {
	if ( is_numeric( $attachment ) ) {
		$image = wp_get_attachment_image_src( absint( $attachment ), $size ?: 'full' );
		if ( $image ) {
			return $image;
		}
	} elseif ( ! $fallback ) {
		$fallback = $attachment;
	}
	$url = esc_url_raw( Values::text( $fallback ), array( 'http', 'https' ) );
	return $url ? array( $url, absint( $fallback_size[0] ?? 0 ), absint( $fallback_size[1] ?? 0 ), false ) : false;
}

function siteorigin_widgets_get_attachment_image( $attachment, $size, $fallback, $atts = array() ) {
	return Html::image( $attachment, $fallback, $size, $atts );
}

function siteorigin_widget_get_icon( $icon_value, $icon_styles = false, $title = null ) {
	return Icons::render( Values::text( $icon_value ), (array) $icon_styles, Values::text( $title ) ) ?: false;
}

function siteorigin_widgets_font_families() {
	return apply_filters(
		'siteorigin_widgets_font_families',
		array(
			'Arial'           => 'Arial, Helvetica, sans-serif',
			'Georgia'         => 'Georgia, serif',
			'Courier New'     => 'Courier New, monospace',
			'Helvetica Neue'  => 'Helvetica Neue, Helvetica, Arial, sans-serif',
			'Lucida Grande'   => 'Lucida Grande, Verdana, sans-serif',
			'Times New Roman' => 'Times New Roman, Times, serif',
		)
	);
}

function siteorigin_widgets_fonts_google_webfonts() {
	return apply_filters( 'siteorigin_widgets_google_webfonts', array() );
}

function siteorigin_widgets_is_google_webfont( $font_value ) {
	$family = explode( ':', Values::text( $font_value ) )[0];
	return isset( siteorigin_widgets_fonts_google_webfonts()[ $family ] );
}

function siteorigin_widget_get_font( $font_value ) {
	$text                 = trim( Values::text( $font_value ) );
	list( $name, $style ) = array_pad( explode( ':', $text, 2 ), 2, '' );
	if ( $name === 'default' || ! preg_match( '/^[\pL\pN .\-]+$/uD', $name ) ) {
		return array( 'family' => 'default' );
	}
	$font = array( 'family' => siteorigin_widgets_font_families()[ $name ] ?? $name );
	if ( preg_match( '/^([1-9]00)?(italic)?$/', $style, $matches ) && $style !== '' ) {
		$font['weight']     = $style;
		$font['weight_raw'] = $matches[1] ?? '';
		$font['style']      = $matches[2] ?? '';
	}
	return apply_filters( 'siteorigin_widgets_font', $font, $font_value );
}

function siteorigin_widgets_get_measurements_list() {
	return apply_filters( 'siteorigin_widgets_measurements', array( 'px', 'em', 'rem', '%', 'vh', 'vw', 'ch', 'pt', 'pc', 'ex', 'cm', 'mm', 'in' ) );
}

function siteorigin_widget_post_selector_process_query( $query, $exclude_current = true ) {
	return Queries::args( $query, $exclude_current );
}

function siteorigin_widget_post_selector_all_post_types() {
	return get_post_types( array( 'public' => true ), 'objects' );
}

function siteorigin_widget_post_selector_count_posts( $query ): int {
	$args                   = Queries::args( $query );
	$args['fields']         = 'ids';
	$args['posts_per_page'] = 1;
	$args['no_found_rows']  = false;
	$total                  = (int) ( new WP_Query( $args ) )->found_posts;
	return min( max( 0, $total - absint( $args['offset'] ?? 0 ) ), $args['posts_limit'] ?? PHP_INT_MAX );
}

function siteorigin_widget_shortcode_register() {
	if ( ! shortcode_exists( 'siteorigin_widget' ) ) {
		add_shortcode( 'siteorigin_widget', 'siteorigin_widget_shortcode' );
	}
}

function siteorigin_widget_shortcode_panels_cache_shortcode( $shortcode, $widget ) {
	return $widget instanceof SiteOrigin_Widget ? 'siteorigin_widget' : $shortcode;
}

function siteorigin_widget_shortcode( $attr, $content = '' ) {
	$name   = html_entity_decode( Values::text( $attr['class'] ?? '' ), ENT_QUOTES, 'UTF-8' );
	$widget = Catalog::widget( $name );
	if ( ! $widget || ! is_string( $content ) ) {
		return '';
	}
	$parser   = new WP_HTML_Tag_Processor( $content );
	$raw      = $parser->next_tag() ? $parser->get_attribute( 'value' ) : $content;
	$data     = Values::data( $raw );
	$instance = $widget->update_without_saving( $data['instance'] ?? $data );
	return $widget->html( $instance );
}
function siteorigin_widget_post_selector_sanitize_relations( $clauses, $type, $depth = 0 ) {
	return is_array( $clauses ) ? Queries::relations( $clauses, Values::text( $type ), (int) $depth ) : array();
}
function siteorigin_loading_optimization_attributes( $attr, $widget, $instance, $class ) {
	if ( apply_filters( 'siteorigin_widgets_' . $widget . '_lazy_load', 'lazy', $instance, $class ) ) {
		$optimized = wp_get_loading_optimization_attributes( 'img', (array) $attr, 'wp_get_attachment_image' );
		return array_merge( (array) $attr, $optimized );
	}
	return $attr;
}

function siteorigin_widgets_strip_escape_sequences( $value, $html = false ) {
	$source = wp_check_invalid_utf8( Values::text( $value ) );
	$source = preg_replace( '~\\\\(?:u[\da-f]{4}|x[\da-f]{2}|[0-7]{3})|(?![\r\n])\p{Cc}~iu', '', $source );
	return $html ? preg_replace( '/&(?:#(?:[0-9]+|x[0-9a-f]+)|[a-z][a-z0-9]+);/i', '', $source ) : $source;
}

/** Inline executable attributes are no longer emitted from widget data. */
function siteorigin_widget_onclick( $onclick = null, $recursive = true ) {
	return '';
}

function siteorigin_sanitize_json( $value, $max_depth = 10 ) {
	$data = json_decode( Values::text( $value ), true, max( 1, min( 64, (int) $max_depth ) ), JSON_BIGINT_AS_STRING );
	if ( ! is_array( $data ) ) {
		return '[]';
	}
	return wp_json_encode(
		map_deep(
			$data,
			static function ( $item ) {
				return is_string( $item ) ? sanitize_text_field( $item ) : $item;
			}
		)
	) ?: '[]';
}

function siteorigin_widget_shortcode_escape_widget_data( $data ) {
	return is_array( $data ) ? map_deep(
		$data,
		static function ( $item ) {
			return is_scalar( $item ) ? esc_html( $item ) : '';
		}
	) : array();
}

function siteorigin_widgets_icon_families_filter( $families ) {
	return Icons::register( $families );
}

function siteorigin_widget_add_bundle_groups( $widgets ) {
	$registry = Catalog::enrolled();
	foreach ( $widgets as $class => $item ) {
		if ( ! isset( $registry[ $class ] ) || ! is_array( $item ) ) {
			continue;
		}
		$suffix                      = preg_replace( '/^SiteOrigin_Widgets?_|_Widget$/i', '', $class );
		$widgets[ $class ]['icon']   = 'so-widget-icon so-widget-icon-' . strtolower( sanitize_html_class( $suffix ) );
		$groups                      = (array) ( $item['groups'] ?? array() );
		$widgets[ $class ]['groups'] = array_values( array_unique( array_merge( $groups, array( 'so-widgets-bundle' ) ) ) );
	}
	return $widgets;
}
function sow_carousel_register_image_sizes() {
	add_image_size( 'sow-carousel-default', 272, 182, true );
}

function sow_carousel_handle_post_limit( $posts, $paged = 0 ) {
	if ( ! $posts instanceof WP_Query ) {
		return $posts;
	}
	$limited = SiteOrigin\Widgets\CarouselPages::limit( $posts, max( 1, (int) $paged ) );
	set_query_var( 'sow-total_posts', $limited->found_posts );
	return $limited;
}

function sow_carousel_get_next_posts_page() {
	check_ajax_referer( 'widgets_action', '_widgets_nonce' );
	$key    = SiteOrigin_Widgets_Bundle_Actions::request( 'instance_hash' );
	$page   = absint( SiteOrigin_Widgets_Bundle_Actions::request( 'paged' ) );
	$result = SiteOrigin\Widgets\CarouselPages::page( $key, $page );
	if ( $result === null ) {
		wp_send_json_error( array( 'message' => __( 'Reload this page to see more posts.', 'so-widgets-bundle' ) ), 404 );
	}
	wp_send_json( $result );
}
