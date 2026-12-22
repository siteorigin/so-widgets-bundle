<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Stock search is a deliberate action by an uploader, never a preview request. */
final class Stock {
	const SEARCH = 'https://stock.siteorigin.com/wp-admin/admin-ajax.php';
	const HOSTS  = array( 'stock.siteorigin.com', 'pixabay.com', 'www.pixabay.com', 'cdn.pixabay.com' );

	public static function enabled(): bool {
		return current_user_can( 'upload_files' ) && (bool) apply_filters( 'siteorigin_widgets_image_search_enabled', true );
	}

	/** Earlier service responses used an HTTP prefix for some thumbnails. */
	public static function address( $input, bool $image = false ): string {
		if ( ! is_string( $input ) || strlen( $input ) > 2048 ) {
			return '';
		}
		$input = preg_replace( '~^http://~i', 'https://', trim( $input ) );
		$url   = esc_url_raw( $input, array( 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== ( $parts['scheme'] ?? '' ) ||
			! in_array( strtolower( $parts['host'] ?? '' ), self::HOSTS, true ) ||
			isset( $parts['user'] ) || isset( $parts['pass'] ) || isset( $parts['port'] ) || isset( $parts['fragment'] ) ||
			( $image && ! preg_match( '/\.(?:jpe?g|webp|png|gif|avif)$/iD', $parts['path'] ?? '' ) ) ) {
			return '';
		}
		return $url;
	}

	public static function search( string $query, int $page ) {
		if ( ! self::enabled() ) {
			return self::unavailable();
		}
		$term = trim( sanitize_text_field( $query ) );
		if ( '' === $term || strlen( $term ) > 400 || $page < 1 || $page > 1000 ) {
			return new \WP_Error( 'sowb_stock_query', __( 'Enter a shorter search term and start again.', 'so-widgets-bundle' ) );
		}
		$url      = add_query_arg(
			array(
				'action' => 'image_search',
				'q'      => rawurlencode( $term ),
				'page'   => $page,
			),
			self::SEARCH
		);
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 8,
				'redirection'         => 0,
				'limit_response_size' => MB_IN_BYTES,
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return self::unavailable();
		}
		$payload = json_decode( wp_remote_retrieve_body( $response ), true, 24, JSON_BIGINT_AS_STRING );
		if ( ! is_array( $payload ) || ! empty( $payload['error'] ) || ! is_array( $payload['items'] ?? null ) ) {
			return self::unavailable();
		}
		$items = array();
		foreach ( array_slice( $payload['items'], 0, 100 ) as $image ) {
			$url = self::address( $image['full_url'] ?? '', true );
			if ( ! $url || ! is_array( $image ) || ! empty( $image['sponsored'] ) ) {
				continue;
			}
			$item = array(
				'full_url'         => $url,
				'import_signature' => wp_create_nonce( 'sowb_image_' . $url ),
			);
			foreach ( array( 'thumbnail', 'preview', 'url' ) as $name ) {
				$item[ $name ] = self::address( $image[ $name ] ?? '' );
			}
			foreach ( array( 'id', 'source', 'title', 'tags', 'author', 'width', 'height' ) as $name ) {
				if ( isset( $image[ $name ] ) && is_scalar( $image[ $name ] ) ) {
					$item[ $name ] = sanitize_text_field( $image[ $name ] );
				}
			}
			$items[] = $item;
		}
		$keywords = array();
		foreach ( array_slice( (array) ( $payload['keywords'] ?? array() ), 0, 12 ) as $keyword ) {
			if ( is_string( $keyword ) && strlen( $keyword ) <= 100 && '' !== trim( $keyword ) ) {
				$keywords[] = sanitize_text_field( $keyword );
			}
		}
		// Some stock responses only returned items and suggested keywords.
		$pages = Values::id( $payload['pages'] ?? 0 );
		return array(
			'items'    => $items,
			'keywords' => $keywords,
			'page'     => $page,
			'total'    => Values::id( $payload['total'] ?? 0 ) ?: count( $items ),
			'pages'    => min( 1000, $pages ?: $page + (int) ! empty( $payload['items'] ) ),
		);
	}

	private static function unavailable() {
		return new \WP_Error( 'sowb_stock_unavailable', __( 'Image search is temporarily unavailable. Try the Media Library.', 'so-widgets-bundle' ) );
	}

	private static function failed() {
		return new \WP_Error( 'sowb_stock_import', __( 'The image could not be imported.', 'so-widgets-bundle' ) );
	}

	/** Cap the streamed response before handing a verified image to WordPress. */
	public static function import( string $url, string $signature, int $parent ) {
		if ( ! self::enabled() || ! $url || self::address( $url, true ) !== $url ||
			! wp_verify_nonce( $signature, 'sowb_image_' . $url ) || $parent < 0 ||
			( $parent && ! current_user_can( 'edit_post', $parent ) ) ) {
			return new \WP_Error( 'sowb_stock_permission', __( 'This image is unavailable. Search again before importing.', 'so-widgets-bundle' ) );
		}
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$limit = min( 16 * MB_IN_BYTES, wp_max_upload_size() );
		$name  = sanitize_file_name( wp_basename( wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( $limit < 1 || ! $name || strlen( $name ) > 210 ) {
			return self::failed();
		}
		$file = wp_tempnam( $name );
		if ( ! $file ) {
			return self::failed();
		}
		try {
			$response = wp_safe_remote_get(
				$url,
				array(
					'timeout'             => 18,
					'redirection'         => 0,
					'limit_response_size' => $limit + 1,
					'stream'              => true,
					'filename'            => $file,
				)
			);
			clearstatcache( true, $file );
			if ( 200 !== wp_remote_retrieve_response_code( $response ) || ! is_file( $file ) ||
				! filesize( $file ) || filesize( $file ) > $limit ) {
				return self::failed();
			}
			$size = wp_getimagesize( $file );
			if ( empty( $size[0] ) || empty( $size[1] ) || $size[0] * $size[1] > 40000000 ) {
				return self::failed();
			}
			$kind = wp_check_filetype_and_ext( $file, $name );
			if ( empty( $kind['ext'] ) || ! in_array( $kind['type'], array( 'image/jpeg', 'image/webp', 'image/png', 'image/gif', 'image/avif' ), true ) ||
				wp_get_image_mime( $file ) !== $kind['type'] ) {
				return self::failed();
			}
			$id = media_handle_sideload(
				array(
					'name'     => $kind['proper_filename'] ?: $name,
					'tmp_name' => $file,
				),
				$parent
			);
			if ( is_wp_error( $id ) || ! $id ) {
				return self::failed();
			}
			add_post_meta( $id, '_source_url', explode( '?', $url, 2 )[0] );
			return array(
				'error'         => false,
				'attachment_id' => $id,
				'thumb'         => wp_get_attachment_image_url( $id, 'thumbnail' ),
				'url'           => wp_get_attachment_url( $id ),
			);
		} finally {
			if ( is_file( $file ) ) {
				wp_delete_file( $file );
			}
		}
	}
}
