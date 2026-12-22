<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Site templates bypass rest_prepare_{post_type}. Core resolves pattern
 * references and serializes the blocks a second time immediately before
 * returning the template. Some JSON objects become lists in that step.
 */
final class TemplateTypes {
	private static function item( $data, string $type, $fallback = '' ) {
		if ( ! is_array( $data ) || ! is_array( $data['content'] ?? null ) ) {
			return $data;
		}
		$raw = $data['content']['raw'] ?? null;
		if ( ! is_string( $raw ) || false === strpos( $raw, 'wp:sowb/' ) ) {
			return $data;
		}
		$record = $data['wp_id'] ?? 0;
		if ( ! isset( $data['wp_id'] ) ) {
			// Core retains the template ID for content-only projections.
			$key = $data['id'] ?? $fallback;
			if ( is_string( $key ) && false !== strpos( $key, '//' ) ) {
				$template = get_block_template( $key, $type );
				$record   = $template->wp_id ?? 0;
			}
		}
		$id     = Values::id( $record );
		$stored = $id ? get_post( $id ) : null;
		if ( $stored && $type === $stored->post_type ) {
			// Keep hooked markup, resolved patterns and fresh values intact.
			$data['content']['raw'] = BlockContent::restore( $raw, $stored->post_content );
		}
		return $data;
	}

	public static function response( $response, $handler, $request ) {
		$callback = $handler['callback'] ?? null;
		if ( ! is_array( $callback ) || ! ( ( $callback[0] ?? null ) instanceof \WP_REST_Templates_Controller ) ||
			! in_array( $callback[1] ?? '', array( 'get_item', 'get_items', 'create_item', 'update_item' ), true ) ||
			! ( $response instanceof \WP_REST_Response ) || ! ( $request instanceof \WP_REST_Request ) ) {
			return $response;
		}
		$data = $response->get_data();
		if ( ! is_array( $data ) ) {
			return $response;
		}
		$type = 0 === strpos( $request->get_route(), '/wp/v2/template-parts' ) ? 'wp_template_part' : 'wp_template';
		if ( 'get_items' === $callback[1] ) {
			foreach ( $data as $index => $item ) {
				$data[ $index ] = self::item( $item, $type );
			}
		} else {
			$data = self::item( $data, $type, $request['id'] );
		}
		$response->set_data( $data );
		return $response;
	}
}
