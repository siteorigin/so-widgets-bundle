<?php
/** Use loopback for real guest requests. The edit comparison runs in the authorized test user's context. */
defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $id, $case, $context ) use ( &$errors, $labels, $provider ) {
	static $ordinary;
	$fields = array_fill_keys(
		array( 'yoast_head', 'yoast_head_json', 'aioseo_head', 'aioseo_head_json', 'aioseo_meta_data', '_aioseop_title', '_aioseop_description' ),
		true
	);
	$expect = in_array( $provider, array( 'yoast', 'aioseo' ), true );
	if ( ! $expect && ! in_array( $case, array( 'public', 'groupPhoto', 'wholeCustom' ), true ) ) {
		return array();
	}
	$route = rest_get_route_for_post( $id );
	$url   = rest_url( $route );
	if ( 0 !== strpos( $url, home_url( '/' ) ) ) {
		throw new RuntimeException( 'Use the same loopback origin for REST and page requests.' );
	}
	$public = in_array( $case, array( 'public', 'device', 'responsive' ), true );
	if ( 'groupPhoto' === $case ) {
		$url = add_query_arg( '_fields', 'id,title,' . implode( ',', array_keys( $fields ) ), $url );
	}
	$data = json_decode( file_get_contents( $url, false, $context, 0, 2097152 ), true );
	if ( ! is_array( $data ) || $id !== ( $data['id'] ?? 0 ) || empty( $data['title']['rendered'] ) ) {
		throw new RuntimeException( 'The guest response did not preserve ID and title for ' . $case );
	}
	$extra  = array_intersect_key( $data, $fields );
	$result = array();
	foreach ( $extra as $name => $value ) {
		$result[ $name ] = $labels( wp_json_encode( $value ) );
	}
	if ( $public && $expect && ! $extra ) {
		$errors[] = 'missing ordinary guest provider fields ' . $case;
	}
	if ( ! $public && $extra ) {
		$errors[] = 'guest metadata ' . $case;
	}
	if ( in_array( $case, array( 'public', 'wholeCustom', 'group' ), true ) ) {
		$edit = new WP_REST_Request( 'GET', $route );
		$edit->set_param( 'context', 'edit' );
		$response      = rest_do_request( $edit );
		$editable      = $response->get_data();
		$editor_fields = array_keys( array_intersect_key( $editable, $fields ) );
		if ( $response->is_error() || ( $expect && ! $editor_fields ) || ( $editable['content']['raw'] ?? '' ) !== get_post_field( 'post_content', $id, 'raw' ) ) {
			$errors[] = 'editor fields ' . $case;
		}
		$result['editor'] = $editor_fields;
	}
	if ( 'public' === $case ) {
		$ordinary = $id;
	} elseif ( 'wholeCustom' === $case && $expect ) {
		$collection = add_query_arg(
			array(
				'include' => $id . ',' . $ordinary,
				'orderby' => 'include',
				'_fields' => 'id,' . implode( ',', array_keys( $fields ) ),
			),
			rest_url( dirname( $route ) )
		);
		if ( 0 !== strpos( $collection, home_url( '/' ) ) ) {
			throw new RuntimeException( 'The collection must use the same loopback origin.' );
		}
		$items = json_decode( file_get_contents( $collection, false, $context, 0, 2097152 ), true );
		if ( ! is_array( $items ) || array( $id, $ordinary ) !== array_column( $items, 'id' ) ||
			array_intersect_key( $items[0], $fields ) || ! array_intersect_key( $items[1], $fields ) ) {
			$errors[] = 'mixed response collection';
		}
	}
	return $result;
};
