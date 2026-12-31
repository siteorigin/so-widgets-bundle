<?php
/** Keep live articles in the page language and the translated heading in static copies. */
defined( 'WP_CLI' ) && WP_CLI || exit;
$choices = static function ( string $method, string $route, array $args ) use ( $expect ) {
	$query = new WP_REST_Request( $method, '/sowb/v2/' . $route );
	foreach ( $args as $name => $value ) {
		$query->set_param( $name, $value );
	}
	$response = rest_do_request( $query );
	$expect( $response->get_status() === 200, 'Language-specific ' . $route . ' request succeeds.' );
	return $response->get_data();
};
$listing = 'post_type=page&posts_per_page=6&post__in=' . implode( ',', $targets );
$terms   = array();
try {
	foreach ( $languages as $language => $copy ) {
		$term = wp_insert_term( 'Coast ' . $token . ' ' . $language, 'category', array( 'slug' => $prefix . '-' . $language ) );
		$expect( ! is_wp_error( $term ), 'Create translated category ' . $language );
		$terms[ $language ] = $term['term_id'];
		pll_set_term_language( $term['term_id'], $language );
	}
	pll_save_term_translations( $terms );
	foreach ( $languages as $language => $copy ) {
		$id     = $sites[ $language ];
		$search = array(
			'postId' => $id,
			'kind'   => 'terms',
			'query'  => 'Coast ' . $token,
		);
		$found  = $choices( 'GET', 'query-options', $search );
		$expect( wp_list_pluck( $found, 'value' ) === array( 'category:' . $prefix . '-' . $language ), 'Category results use the translation of the page being edited in ' . $language );
		$selection = array(
			'postId'    => $id,
			'kind'      => 'posts',
			'postTypes' => 'page',
			'selected'  => implode( ',', $targets ),
		);
		$found     = $choices( 'GET', 'query-options', $selection );
		$expect( wp_list_pluck( $found, 'value' ) === array( (string) $targets[ $language ] ), 'Selected post labels follow the document language.' );
		// A visitor requests the next batch outside of the original loop.
		$rows       = array(
			'post_type'      => 'page',
			'posts_per_page' => 1,
			'orderby'        => 'ID',
			'order'          => 'ASC',
			'post__in'       => array_values( array_merge( array_values( $targets ), array_values( $sites ) ) ),
		);
		$query_args = \SiteOrigin\Widgets\Queries::args( $rows, false, $id );
		$first      = \SiteOrigin\Widgets\CarouselPages::query( $query_args );
		$expect( count( $first->posts ) === 1 && $first->posts[0]->ID === $id && $first->max_num_pages === 2, 'The carousel starts with two items in the requested language.' );
		$uri = \SiteOrigin\Widgets\CarouselPages::source( array(), $query_args, $first );
		parse_str( wp_parse_url( $uri, PHP_URL_QUERY ) ?: '', $batch );
		$handle        = $batch['instance_hash'] ?? '';
		$previous_post = $GLOBALS['post'] ?? null;
		try {
			$GLOBALS['post'] = get_post( $sites[ $language === 'en' ? 'ar' : 'en' ] );
			$next            = \SiteOrigin\Widgets\CarouselPages::page( $handle, 2 );
			$expect( ! empty( $next['html'] ) && strpos( $next['html'], 'Trailhead ' . $token . ' ' . $language ) !== false && ! $next['more'], 'Loading the second carousel item preserves ' . $language );
		} finally {
			$GLOBALS['post'] = $previous_post;
			delete_transient( 'sow_inst[sow-post-carousel][' . $handle . ']' );
		}
		$size = $choices(
			'POST',
			'query-count',
			array(
				'postId' => $id,
				'query'  => $listing,
			)
		);
		$expect( $size['count'] === 1, 'The post count matches one translated item.' );
		$data    = array(
			'title'    => $copy[0],
			'posts'    => $listing,
			'template' => 'standard',
		);
		$preview = $choices(
			'POST',
			'preview',
			array(
				'postId'      => $id,
				'widgetClass' => 'SiteOrigin_Widget_Blog_Widget',
				'widgetData'  => $data,
			)
		);
		$body    = $widget_block( 'blog', $data );
		$saved   = $request( 'POST', $id, array( 'content' => $body ) );
		$live    = array(
			'preview'     => $preview['html'],
			'REST output' => $saved['content']['rendered'],
		);
		foreach ( $live as $label => $html ) {
			preg_match_all( '/Trailhead ' . $token . ' (en|fr|ar)/', wp_strip_all_tags( $html ), $visible );
			$expect( $visible[1] === array( $language ), 'Expected one listing in ' . $language . ' for ' . $label . ', observed ' . implode( ',', $visible[1] ) );
		}
		$static = array(
			'client fallback' => $preview['fallback'],
			'stored copy'     => $saved['content']['raw'],
			'analysis'        => \SiteOrigin\Widgets\Indexing::content( $body, get_post( $id ) ),
		);
		foreach ( $static as $label => $html ) {
			$expect( $copy[0] === trim( wp_strip_all_tags( $html ) ), 'Only the authored ' . $language . ' heading belongs in ' . $label . '.' );
		}
	}
} finally {
	foreach ( $terms as $language => $term_id ) {
		$term = get_term( $term_id, 'category' );
		if ( $term instanceof WP_Term && $term->slug === $prefix . '-' . $language ) {
			wp_delete_term( $term_id, 'category' );
		}
	}
}
