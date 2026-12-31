<?php

use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Rest;
use SiteOrigin\Widgets\Stock;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Common authorization and response adapters for the classic editor. */
function siteorigin_verify_request_permissions( $permission = 'edit_posts', $nonce = '_widgets_nonce', $nonce_action = 'widgets_action' ): bool {
	$token = wp_unslash( Values::text( $_REQUEST[ $nonce ] ?? '' ) );
	if ( ! current_user_can( $permission ) || ! wp_verify_nonce( $token, $nonce_action ) ) {
		wp_die( esc_html__( 'Your request could not be verified. Reload the page to continue.', 'so-widgets-bundle' ), '', array( 'response' => 403 ) );
	}
	return true;
}

class SiteOrigin_Widgets_Bundle_Actions {
	public static function register() {
		$commands = array(
			'so_widgets_preview'           => 'siteorigin_widget_preview_widget_action',
			'so_widgets_search_posts'      => 'siteorigin_widget_action_search_posts',
			'so_widgets_search_terms'      => 'siteorigin_widget_action_search_terms',
			'so_widgets_links_get_title'   => 'siteorigin_widgets_links_get_title',
			'siteorigin_widgets_get_icons' => 'siteorigin_widget_get_icon_list',
			'sow_get_posts_count'          => 'siteorigin_widget_get_posts_count_action',
			'so_widgets_image_search'      => 'siteorigin_widget_remote_image_search',
			'so_widgets_image_import'      => 'siteorigin_widget_image_import',
			'so_dismiss_widget_teaser'     => 'siteorigin_widgets_dismiss_widget_action',
		);
		foreach ( $commands as $name => $action ) {
			add_action( 'wp_ajax_' . $name, $action );
		}
	}

	public static function request( $field ): string {
		return wp_unslash( Values::text( $_REQUEST[ $field ] ?? '' ) );
	}

	public static function postResults( string $query, string $select = '', string $language = '', array $ids = array(), bool $published_only = false ) {
		$types    = get_post_types( array( 'public' => true ) );
		$eligible = (array) apply_filters( 'siteorigin_widgets_search_posts_post_types', $types );
		$types    = array_intersect( $types, array_filter( $eligible, 'is_string' ) );
		if ( $select ) {
			$types = array_intersect( $types, array_map( 'sanitize_key', explode( ',', $select ) ) );
		} else {
			unset( $types['attachment'] );
		}
		$rows = array();
		if ( $types ) {
			$order     = trim( Values::text( apply_filters( 'siteorigin_widgets_search_posts_order_by', 'post_modified DESC' ) ) );
			$sort      = 'modified';
			$direction = 'DESC';
			if ( preg_match( '/^(?:post_)?(date|modified|title|ID|menu_order)(?:\s+(ASC|DESC))?$/iD', $order, $parts ) ) {
				$sort      = strtolower( $parts[1] ) === 'id' ? 'ID' : strtolower( $parts[1] );
				$direction = strtoupper( $parts[2] ?? 'DESC' );
			}
			$args = array(
				'post_type'           => array_values( $types ),
				'post_status'         => array( 'publish', 'private', 'draft', 'pending', 'future', 'inherit' ),
				'perm'                => 'readable',
				'posts_per_page'      => 30,
				's'                   => sanitize_text_field( $query ),
				'search_columns'      => array( 'post_title' ),
				'orderby'             => $sort,
				'order'               => $direction,
				'ignore_sticky_posts' => true,
				'no_found_rows'       => true,
			);
			if ( $published_only ) {
				$args['post_status']  = 'publish';
				$args['has_password'] = false;
			}
			if ( $ids ) {
				$args['post__in'] = array_filter( array_map( array( Values::class, 'id' ), $ids ) ) ?: array( 0 );
				$args['orderby']  = 'post__in';
			}
			if ( $language ) {
				$args['lang'] = sanitize_key( $language );
			}
			$matches = SiteOrigin\Widgets\Languages::query(
				$language,
				static function () use ( $args ) {
					return ( new WP_Query( $args ) )->posts;
				}
			);
			foreach ( $matches as $post ) {
				if ( current_user_can( 'read_post', $post->ID ) && ( $post->post_status === 'publish' || current_user_can( 'edit_post', $post->ID ) ) ) {
					$rows[] = array(
						'value' => $post->ID,
						'label' => wp_strip_all_tags( $post->post_title ),
						'type'  => $post->post_type,
					);
				}
			}
		}
		return apply_filters( 'siteorigin_widgets_search_posts_results', $rows );
	}

	/** Respect an explicit language from a classic integration, otherwise use the current document. */
	public static function searchLanguage(): string {
		$language = sanitize_key( self::request( 'language' ) );
		if ( '' !== $language ) {
			return $language;
		}
		$id = Values::id( self::request( 'postId' ) );
		return $id && current_user_can( 'edit_post', $id ) ? SiteOrigin\Widgets\Languages::page( $id ) : '';
	}

	public static function search_posts() {
		siteorigin_verify_request_permissions();
		wp_send_json( self::postResults( self::request( 'query' ), self::request( 'postTypes' ), self::searchLanguage() ) );
	}

	public static function termResults( string $query, string $select = '', string $language = '', array $terms = array() ) {
		$for_posts = $select ? get_object_taxonomies( explode( ',', $select ) ) : array();
		$types     = array();
		$rows      = array();
		foreach ( get_taxonomies( array( 'public' => true ) ) as $type ) {
			$cap = siteorigin_widget_get_taxonomy_capability( $type );
			if ( $cap && current_user_can( $cap ) && ( ! $select || in_array( $type, $for_posts, true ) ) ) {
				$types[] = $type;
			}
		}
		$args = array(
			'taxonomy'   => $types,
			'search'     => sanitize_text_field( $query ),
			'hide_empty' => false,
			'number'     => 30,
			'orderby'    => 'name',
		);
		if ( $language ) {
			$args['lang'] = sanitize_key( $language );
		}
		if ( $terms ) {
			$args['slug'] = $terms;
		}
		$terms = $types ? SiteOrigin\Widgets\Languages::query(
			$language,
			static function () use ( $args ) {
				return get_terms( $args );
			}
		) : array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$rows[] = array(
					'value' => $term->taxonomy . ':' . $term->slug,
					'label' => wp_strip_all_tags( $term->name ),
					'type'  => $term->taxonomy,
				);
			}
		}
		return apply_filters( 'siteorigin_widgets_search_terms_results', $rows );
	}

	public static function imageResults( string $query, int $page ) {
		return Stock::search( $query, $page );
	}

	public static function remoteImage( $input ): string {
		return Stock::address( $input, true );
	}
}

function siteorigin_widget_preview_widget_action() {
	siteorigin_verify_request_permissions();
	$widget = Catalog::widget( SiteOrigin_Widgets_Bundle_Actions::request( 'class' ) );
	$data   = Values::data( SiteOrigin_Widgets_Bundle_Actions::request( 'data' ) );
	if ( ! $widget ) {
		wp_die( esc_html__( 'The widget is unavailable.', 'so-widgets-bundle' ), '', array( 'response' => 400 ) );
	}
	$markup = Context::preview(
		static function () use ( $widget, $data ) {
			return Rest::safePreview( $widget->html( $widget->update_without_saving( $data ) ) );
		}
	);
	nocache_headers();
	echo '<!doctype html><html ' . get_language_attributes() . '><head><meta charset="' . esc_attr( get_bloginfo( 'charset' ) ) . '">';
	wp_print_styles( 'sowb-canvas' );
	echo '</head><body>' . $markup . '</body></html>';
	wp_die();
}

function siteorigin_widget_user_can_edit_post_type( $post_type ) {
	$object = is_object( $post_type ) ? $post_type : get_post_type_object( Values::text( $post_type ) );
	return isset( $object->cap->edit_posts ) && current_user_can( $object->cap->edit_posts );
}

function siteorigin_widget_action_search_posts() {
	SiteOrigin_Widgets_Bundle_Actions::search_posts();
}

function siteorigin_widget_get_taxonomy_capability( $type ) {
	$taxonomy = get_taxonomy( Values::text( $type ) );
	return $taxonomy->cap->assign_terms ?? $taxonomy->cap->edit_terms ?? $taxonomy->cap->manage_terms ?? false;
}

function siteorigin_widget_action_search_terms() {
	siteorigin_verify_request_permissions();
	wp_send_json(
		SiteOrigin_Widgets_Bundle_Actions::termResults(
			SiteOrigin_Widgets_Bundle_Actions::request( 'term' ),
			SiteOrigin_Widgets_Bundle_Actions::request( 'postTypes' ),
			SiteOrigin_Widgets_Bundle_Actions::searchLanguage()
		)
	);
}

function siteorigin_widget_get_posts_count_action() {
	siteorigin_verify_request_permissions();
	$query = SiteOrigin_Widgets_Bundle_Actions::request( 'query' );
	wp_send_json( array( 'posts_count' => siteorigin_widget_post_selector_count_posts( $query ) ) );
}

function siteorigin_widget_get_icon_list() {
	siteorigin_verify_request_permissions();
	$family   = sanitize_key( SiteOrigin_Widgets_Bundle_Actions::request( 'family' ) );
	$families = apply_filters( 'siteorigin_widgets_icon_families', array() );
	wp_send_json( $families[ $family ] ?? array() );
}

function siteorigin_widgets_links_get_title() {
	siteorigin_verify_request_permissions();
	$id = Values::id( SiteOrigin_Widgets_Bundle_Actions::request( 'postId' ) );
	if ( ! $id || ! current_user_can( 'read_post', $id ) ) {
		wp_die( esc_html__( 'This post is unavailable.', 'so-widgets-bundle' ), '', array( 'response' => 403 ) );
	}
	echo esc_html( get_the_title( $id ) ?: __( '(No Title)', 'so-widgets-bundle' ) );
	wp_die();
}

function siteorigin_widgets_dismiss_widget_action() {
	siteorigin_verify_request_permissions( 'edit_posts', '_wpnonce', 'dismiss-widget-teaser' );
	$id = sanitize_key( SiteOrigin_Widgets_Bundle_Actions::request( 'widget' ) );
	if ( ! $id ) {
		wp_send_json_error( array(), 400 );
	}
	$user         = get_current_user_id();
	$old          = get_user_meta( $user, 'teasers_dismissed', true );
	$state        = is_array( $old ) ? $old : array();
	$state[ $id ] = true;
	update_user_meta( $user, 'teasers_dismissed', $state );
	wp_send_json_success();
}

function siteorigin_widget_remote_image_search() {
	siteorigin_verify_request_permissions( 'upload_files', '_sononce', 'so-image' );
	$query = trim( SiteOrigin_Widgets_Bundle_Actions::request( 'q' ) );
	if ( $query === '' ) {
		wp_send_json_error( array( 'message' => __( 'Enter a search term.', 'so-widgets-bundle' ) ), 400 );
	}
	$rows = SiteOrigin_Widgets_Bundle_Actions::imageResults( $query, max( 1, Values::id( SiteOrigin_Widgets_Bundle_Actions::request( 'page' ) ) ) );
	if ( is_wp_error( $rows ) ) {
		wp_send_json_error( array( 'message' => $rows->get_error_message() ), 'sowb_stock_query' === $rows->get_error_code() ? 400 : 503 );
	}
	wp_send_json( $rows );
}

function siteorigin_widget_image_import() {
	siteorigin_verify_request_permissions( 'upload_files', '_sononce', 'so-image' );
	$parent   = trim( SiteOrigin_Widgets_Bundle_Actions::request( 'post_id' ) );
	$post_id  = Values::id( $parent );
	$url      = SiteOrigin_Widgets_Bundle_Actions::remoteImage( SiteOrigin_Widgets_Bundle_Actions::request( 'full_url' ) );
	$token    = SiteOrigin_Widgets_Bundle_Actions::request( 'import_signature' );
	$response = Stock::import( $url, $token, $parent && ! $post_id ? -1 : $post_id );
	if ( is_wp_error( $response ) ) {
		wp_send_json(
			array(
				'error'   => true,
				'message' => $response->get_error_message(),
			),
			'sowb_stock_permission' === $response->get_error_code() ? 403 : 400
		);
	}
	wp_send_json( $response );
}
