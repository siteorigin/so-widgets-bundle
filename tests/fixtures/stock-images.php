<?php
use SiteOrigin\Widgets\Stock;

defined( 'WP_CLI' ) && WP_CLI || exit;

/**
 * Invoke real WordPress importer code, with all HTTP intercepted before
 * transport selection or DNS. Only a local WordPress test image is copied.
 */
return static function ( $source, $expect ) {
	$current    = get_current_user_id();
	$parent     = 0;
	$attachment = 0;
	$temp       = '';
	$file       = '';
	$requests   = array();
	$photo      = 'https://cdn.pixabay.com/photo/river-test.png?sample=1';
	$sample     = array(
		'items'    => array(
			array(
				'full_url'  => $photo,
				'thumbnail' => 'http://cdn.pixabay.com/photo/river-small.png',
				'preview'   => 'https://cdn.pixabay.com/photo/river-medium.png',
				'url'       => 'https://pixabay.com/photos/river/',
				'title'     => '<em>River</em> walk',
				'source'    => 'pixabay',
			),
			array( 'full_url' => 'https://example.org/river.png' ),
			array(
				'full_url'  => 'https://cdn.pixabay.com/photo/offer.png',
				'sponsored' => true,
			),
			array( 'url' => 'https://pixabay.com/photos/river/' ),
			array( 'full_url' => 'https://cdn.pixabay.com/photo/river.txt' ),
			false,
		),
		'keywords' => array( 'River', 'Walking', array() ),
		'pages'    => 3,
		'total'    => 30,
	);
	$payload    = $sample;
	$mode       = 'image';
	$intercept  = static function ( $early, $args, $url ) use ( &$temp, $photo, $source, &$requests, &$payload, &$mode ) {
		$requests[] = array( $url, $args );
		$response   = array(
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'headers'  => array(),
			'body'     => '',
		);
		if ( 0 === strpos( $url, Stock::SEARCH . '?' ) ) {
			if ( is_wp_error( $payload ) ) {
				return $payload;
			}
			$response['body'] = wp_json_encode( $payload );
			return $response;
		}
		if ( $url !== $photo || empty( $args['stream'] ) || ! is_file( $args['filename'] ) ) {
			return new WP_Error( 'fixture', 'Only local stock fixtures are available.' );
		}
		$temp = $args['filename'];
		if ( 'missing' === $mode ) {
			return new WP_Error( 'fixture', 'Offline' );
		}
		if ( 'wrong' === $mode ) {
			file_put_contents( $temp, 'The supplied file is not an image.' );
		} else {
			copy( $source, $temp );
		}
		return $response;
	};
	$tiny       = static function () {
		return 16;
	};
	$ajax       = static function ( $hook, $input ) use ( $expect ) {
		$action = 'search' === $hook ? 'siteorigin_widget_remote_image_search' : 'siteorigin_widget_image_import';
		$expect( (bool) has_action( 'wp_ajax_so_widgets_image_' . $hook, $action ), 'Use the registered authenticated image action.' );
		$request = $_REQUEST;
		$end     = new RuntimeException( 'Token indicating the end of an AJAX response.' );
		$handler = static function () use ( $end ) {
			return static function () use ( $end ) {
				throw $end;
			};
		};
		add_filter( 'wp_doing_ajax', '__return_true' );
		add_filter( 'wp_die_ajax_handler', $handler );
		ob_start();
		try {
			$_REQUEST = wp_slash( $input + array( '_sononce' => wp_create_nonce( 'so-image' ) ) );
			$action();
		} catch ( RuntimeException $exception ) {
			if ( $end !== $exception ) {
				throw $exception;
			}
		} finally {
			$body = ob_get_clean();
			remove_filter( 'wp_die_ajax_handler', $handler );
			remove_filter( 'wp_doing_ajax', '__return_true' );
			$_REQUEST = $request;
		}
		return json_decode( $body, true );
	};
	add_filter( 'pre_http_request', $intercept, PHP_INT_MAX, 3 );
	try {
		$parent = wp_insert_post(
			array(
				'post_title'  => 'Stock image test',
				'post_type'   => 'page',
				'post_status' => 'draft',
			)
		);
		$expect( $parent > 0, 'Create a temporary Media Library parent.' );
		$requests = array();
		try {
			wp_set_current_user( 0 );
			$expect( ! Stock::enabled() && is_wp_error( Stock::search( 'river', 1 ) ), 'No search or upload control for guests.' );
		} finally {
			wp_set_current_user( $current );
		}
		add_filter( 'siteorigin_widgets_image_search_enabled', '__return_false' );
		try {
			$expect( ! Stock::enabled() && is_wp_error( Stock::search( 'river', 1 ) ), 'An opt-out prevents search even for an uploader.' );
		} finally {
			remove_filter( 'siteorigin_widgets_image_search_enabled', '__return_false' );
		}
		$expect( is_wp_error( Stock::search( '', 1 ) ) && is_wp_error( Stock::search( 'river', 1001 ) ) && empty( $requests ), 'An invalid or disabled search never leaves the site.' );
		$expect(
			null === $ajax(
				'search',
				array(
					'_sononce' => '',
					'q'        => 'river',
				)
			) && ! $requests,
			'A stale editor must refresh before making a provider request.'
		);
		$results = $ajax(
			'search',
			array(
				'q'    => 'River & hills',
				'page' => '2',
			)
		);
		$expect( 1 === count( $requests ) && ! is_wp_error( $results ), 'A submitted query makes one request.' );
		list( $url, $args ) = reset( $requests );
		parse_str( wp_parse_url( $url, PHP_URL_QUERY ), $selection );
		$expect(
			array(
				'action' => 'image_search',
				'q'      => 'River & hills',
				'page'   => '2',
			) === $selection,
			'Search arguments survive encoding.'
		);
		$expect( $args['reject_unsafe_urls'] && MB_IN_BYTES === $args['limit_response_size'] && ! $args['redirection'], 'The query goes only to the expected HTTPS service with a bounded response.' );
		$expect( array( 'River', 'Walking' ) === $results['keywords'] && 2 === $results['page'] && 3 === $results['pages'] && 30 === $results['total'], 'Retain keyword suggestions and pagination.' );
		$expect( 1 === count( $results['items'] ), 'Only supported files from the expected service can be imported.' );
		$item = reset( $results['items'] );
		$expect( $item['full_url'] === $photo && $item['thumbnail'] === 'https://cdn.pixabay.com/photo/river-small.png' && 'River walk' === $item['title'], 'Normalize old preview URLs and use plain text captions.' );
		$token = $item['import_signature'];
		$expect( $token && wp_verify_nonce( $token, 'sowb_image_' . $photo ), 'Sign the exact authorized file.' );
		$expect( is_wp_error( Stock::import( $photo, '', $parent ) ) && is_wp_error( Stock::import( $item['thumbnail'], $token, $parent ) ) && 1 === count( $requests ), 'Stale selections cannot silently choose another image.' );
		$payload = array( 'items' => $sample['items'] );
		$expect( 2 === Stock::search( 'river', 1 )['pages'], 'An old provider without totals may still have a next page.' );
		$payload = array( 'items' => array() );
		$expect( 2 === Stock::search( 'river', 2 )['pages'], 'An empty next page ends an uncounted result set.' );
		$payload = new WP_Error( 'fixture', 'Unavailable' );
		$expect( is_wp_error( Stock::search( 'river', 2 ) ), 'Report a provider failure.' );
		$payload = array( 'error' => true );
		$expect( is_wp_error( Stock::search( 'river', 2 ) ), 'Report an unexpected service reply.' );
		foreach ( array( 'missing', 'wrong' ) as $mode ) {
			$expect( is_wp_error( Stock::import( $photo, $token, $parent ) ) && $temp && ! is_file( $temp ), 'Do not import an unavailable or invalid image and always remove its temporary file.' );
		}
		$mode = 'image';
		add_filter( 'upload_size_limit', $tiny );
		try {
			$expect( is_wp_error( Stock::import( $photo, $token, $parent ) ) && ! is_file( $temp ), 'Keep the WordPress upload limit and clean up rejected results.' );
			$expect( 17 === end( $requests )[1]['limit_response_size'], 'Read at most one extra byte to detect a clipped response.' );
		} finally {
			remove_filter( 'upload_size_limit', $tiny );
		}
		$parameters = array(
			'full_url'         => $photo,
			'import_signature' => $token,
		);
		$invalid    = $ajax( 'import', array( 'post_id' => '123456789123456789123456' ) + $parameters );
		$expect( true === ( $invalid['error'] ?? null ), 'An unrepresentable parent cannot become an unattached upload.' );
		$import = $ajax( 'import', array( 'post_id' => (string) $parent ) + $parameters );
		$expect( is_array( $import ) && ! $import['error'] && ! empty( $import['attachment_id'] ), 'A verified result becomes a WordPress attachment.' );
		$attachment = $import['attachment_id'];
		$file       = get_attached_file( $attachment );
		$expect( $import['url'] === wp_get_attachment_url( $attachment ) && $import['thumb'] === wp_get_attachment_image_url( $attachment, 'thumbnail' ) && $parent === wp_get_post_parent_id( $attachment ), 'The form uses the new local attachment URL and its post parent.' );
		$expect( 'https://cdn.pixabay.com/photo/river-test.png' === get_post_meta( $attachment, '_source_url', true ), 'Keep provenance without the provider query.' );
		$expect( ! is_file( $temp ) && is_file( $file ), 'The import has one permanent file after WordPress accepts it.' );
	} finally {
		remove_filter( 'pre_http_request', $intercept, PHP_INT_MAX );
		if ( $attachment ) {
			wp_delete_attachment( $attachment, true );
		}
		if ( $parent ) {
			wp_delete_post( $parent, true );
		}
	}
	$expect( ! is_file( $file ), 'Remove the test attachment and generated sizes.' );
};
