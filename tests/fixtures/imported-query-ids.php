<?php
/** Post selectors can contain lists exported by another site or integer width. */
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( array $ids, callable $lookup, callable $request, callable $expect ) {
	$max      = (string) PHP_INT_MAX;
	$next     = substr( $max, 0, -1 ) . '8';
	$huge     = '123456789123456789123456';
	$warnings = array();
	set_error_handler(
		static function ( $level, $message ) use ( &$warnings ) {
			if ( false !== strpos( $message, 'representable as an int' ) || false !== strpos( $message, 'loses precision' ) ) {
				$warnings[] = $message;
				return true;
			}
			return false;
		}
	);
	try {
		foreach ( array( $next, $huge ) as $invalid ) {
			$expect( array() === $lookup( 'post__in=' . $invalid ), 'An unrepresentable post selection returns no results.' );
			$expect( array() === $lookup( wp_json_encode( array( 'post__in' => array( $invalid ) ) ) ), 'An invalid JSON selection is not expanded to every post.' );
			$expect(
				array( $ids[3], $ids[2] ) === $lookup(
					array(
						'post__in'     => '00' . $ids[3] . ', ' . $invalid . ', ' . $ids[0] . ', ' . $ids[2],
						'post__not_in' => array( $invalid, $ids[0] ),
						'orderby'      => 'post__in',
					)
				),
				'Valid selections retain their order, leading zeros and exclusions.'
			);
			$expect( array() === $lookup( array( 'p' => $invalid ) ), 'A missing direct post does not return the latest posts.' );
			$expect( array() === $lookup( array( 'author__in' => array( $invalid ) ) ), 'An invalid author selection does not become a query for every author.' );
			$expect( array() === $lookup( array( 'tag__and' => array( 1, $invalid ) ) ), 'An impossible required term yields no posts.' );
			$labels = $request( 'posts', 'post', '', $invalid . ', 00' . $ids[1] );
			$expect( array( (string) $ids[1] ) === wp_list_pluck( $labels->get_data(), 'value' ), 'Post selector labels resolve only the representable IDs.' );
			foreach ( array( 'posts', 'authors' ) as $kind ) {
				$only = $request( $kind, 'post', '', $invalid );
				$expect( 200 === $only->get_status() && array() === $only->get_data(), 'Unavailable options do not turn into an unfiltered lookup.' );
			}
			foreach ( array( 'fonts', 'links', 'preview', 'query-options', 'query-count' ) as $route ) {
				$method = in_array( $route, array( 'preview', 'query-count' ), true ) ? 'POST' : 'GET';
				$call   = new WP_REST_Request( $method, '/sowb/v2/' . $route );
				$call->set_param( 'postId', $invalid );
				$call->set_param( 'query', 'Walks' );
				$call->set_param( 'kind', 'posts' );
				$call->set_param( 'widgetClass', 'SiteOrigin_Widget_Button_Widget' );
				$call->set_param( 'widgetData', array( 'text' => 'Next walk' ) );
				$response = rest_do_request( $call );
				$expect( 400 === $response->get_status() && isset( $response->get_data()['data']['params']['postId'] ), 'The ' . $route . ' endpoint validates the document ID before converting it.' );
			}
		}
		$lists = Queries::args(
			array(
				'author'              => '1, -5, ' . $huge . ',2',
				'cat'                 => '4,-8,-' . $huge,
				'post_parent__in'     => array( '0', $ids[1] ),
				'category__not_in'    => array( -9, $huge ),
				'posts_limit'         => $huge,
				'date_type'           => 'relative',
				'date_query_relative' => array(
					'from' => array(
						'value' => $huge,
						'unit'  => 'days',
					),
				),
			),
			false
		);
		$expect( '1,-5,2' === $lists['author'] && '4,-8' === $lists['cat'], 'Signed author and category lists retain their exclusions.' );
		$expect( array( 0, $ids[1] ) === $lists['post_parent__in'] && array( 9 ) === $lists['category__not_in'], 'Parent zero selects top-level content and term lists still use absolute IDs.' );
		$expect( 1000000 === $lists['posts_limit'] && current_datetime()->modify( '-9999 days' )->format( 'Y-m-d' ) === $lists['date_query']['after'], 'The output limit and relative date are bounded before integer conversion.' );
		$expect( array( PHP_INT_MAX ) === Queries::args( 'post__in=' . $max, false )['post__in'], 'The largest supported value remains distinguishable from an unavailable ID.' );
	} finally {
		restore_error_handler();
	}
	$expect( ! $warnings, 'No integer warnings occur while interpreting a saved list or resolving post names.' );
};
