<?php
/** Exercise metadata independently of provider versions, including _fields data and an edit request without permission. */
use SiteOrigin\Widgets\SharedDescriptions;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $image, $path, $insert, $ref, $hidden, $dynamic, &$calls ) {
	rest_get_server();
	$check( PHP_INT_MAX === has_filter( 'rest_prepare_page', array( SharedDescriptions::class, 'response' ) ), 'Sanitize provider fields after the page response is complete.' );
	$check( PHP_INT_MAX === has_filter( 'rest_request_after_callbacks', array( SharedDescriptions::class, 'head' ) ), 'Handle the independent post metadata route.' );
	if ( false !== has_filter( 'rest_prepare_page', array( 'SiteOrigin\Premium\SearchMetadata', 'response' ) ) ) {
		return;
	}
	$fields   = array_fill_keys(
		array( 'yoast_head', 'yoast_head_json', 'aioseo_head', 'aioseo_head_json', 'aioseo_meta_data', '_aioseop_title', '_aioseop_description' ),
		'Spare sample'
	);
	$page     = array( 'post_type' => 'page' );
	$public   = get_post( $insert( $image( $path ), $page ) );
	$pattern  = $insert( $hidden( $image( $path ) ) );
	$private  = get_post( $insert( $dynamic . $ref( $pattern ), $page ) );
	$ordinary = get_post( $insert( $hidden( '<p>West</p>' ), $page ) );
	$before   = $calls;
	$user     = get_current_user_id();
	$sources  = array( $public, $private, $ordinary );
	try {
		foreach ( array( $user, 0 ) as $actor ) {
			wp_set_current_user( $actor );
			foreach ( $sources as $source ) {
				foreach ( array( 'view', 'edit', 'embed' ) as $context ) {
					$raw     = array(
						'id'    => $source->ID,
						'title' => array( 'rendered' => 'Public heading' ),
						'other' => array( 'description' => 'Preserved' ),
					);
					$request = new WP_REST_Request( 'GET', '/wp/v2/pages/' . $source->ID );
					$request->set_param( 'context', $context );
					$reply = new WP_REST_Response( $raw + $fields, 200, array( 'Vary' => 'Origin' ) );
					$reply->add_link( 'self', get_permalink( $source ) );
					$result = SharedDescriptions::response( $reply, $source, $request );
					$omit   = $source === $private && ( ! $actor || 'edit' !== $context );
					$check( $result->get_data() === ( $omit ? $raw : $raw + $fields ), 'Apply per-item metadata eligibility for ' . $context . ' and the actual reader.' );
					$check( $result->get_headers()['Vary'] === 'Origin' && ! empty( $result->get_links()['self'] ), 'Keep headers and navigation links untouched.' );
				}
			}
		}
	} finally {
		wp_set_current_user( $user );
	}
	$check( $calls === $before, 'REST eligibility does not render dynamic siblings.' );

	$original    = (object) array(
		'status' => 200,
		'html'   => 'Description',
		'json'   => array( 'sample' => 1 ),
		'label'  => 'Other',
	);
	$private_url = get_permalink( $private );
	$cases       = array(
		array( '/other/v1/get_head', $private_url, 200 ),
		array( '/yoast/v1/get_head_extra', $private_url, 200 ),
		array( '/yoast/v1/get_head', $private_url, 404 ),
		array( '/yoast/v1/get_head', array( $private_url ), 200 ),
		array( '/yoast/v1/get_head', 'https://elsewhere.invalid' . wp_parse_url( $private_url, PHP_URL_PATH ) . '?p=' . $private->ID, 200 ),
		array( '/yoast/v1/get_head', get_permalink( $public ), 200 ),
	);
	foreach ( $cases as $case ) {
		list( $route, $url, $status ) = $case;
		$request                      = new WP_REST_Request( 'GET', $route );
		$request->set_param( 'url', $url );
		$reply  = new WP_REST_Response( $original, $status );
		$result = SharedDescriptions::head( $reply, null, $request );
		$check( $result->get_data() === $original && $status === $reply->get_status(), 'Keep public, unrelated and unsuccessful lookups unchanged.' );
	}
	if ( get_option( 'permalink_structure' ) && $private->ID === url_to_postid( $private_url ) ) {
		foreach ( array( $original, (array) $original ) as $data ) {
			$request = new WP_REST_Request( 'GET', '/yoast/v1/Get_Head' );
			$request->set_param( 'url', $private_url . '?page_id=' . $public->ID . '#trail' );
			$request->set_param( 'context', 'edit' );
			$reply  = new WP_REST_Response( $data, 200 );
			$result = SharedDescriptions::head( $reply, null, $request )->get_data();
			$check(
				is_object( $data ) === is_object( $result ) && (array) $result === array(
					'status' => 200,
					'html'   => '',
					'json'   => array(),
					'label'  => 'Other',
				),
				'Use the path of the restricted page while preserving the response type.'
			);
			$check( 'Description' === $original->html && ! empty( $original->json ), 'Never change the provider object that may be reused by other consumers.' );
		}
	}
} )();
