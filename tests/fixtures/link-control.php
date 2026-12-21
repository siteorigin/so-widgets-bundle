<?php
/** Restricted content selection through an authenticated REST request. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( callable $expect ) {
	$control = array(
		'type'           => 'link',
		'readonly'       => true,
		'single'         => true,
		'published_only' => true,
		'post_types'     => array( 'page' ),
	);
	$public  = Assets::publicFields( array( 'destination' => $control ) );
	$expect( $public['destination'] === $control, 'The public definition passes post types and selection limits to the editor.' );
	$expect( array( 'type' => 'link' ) === Assets::linkControl( array( 'post_types' => array() ) ), 'A blank type list keeps the normal link search.' );
	$expect( array( 'type' => 'link' ) === Assets::linkControl( array( 'post_types' => false ) ), 'An old unset post type control remains valid.' );
	$link = SiteOrigin_Widget_Field_Factory::single()->create_field( 'destination', $control, Catalog::widget( 'button' ) );
	ob_start();
	try {
		$link->render( 'post: 13' );
		$fragment = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	$parser = new WP_HTML_Tag_Processor( $fragment );
	$expect( $parser->next_tag( array( 'class_name' => 'sowb-mount' ) ) && 'link' === $parser->get_attribute( 'data-sow-type' ), 'A PHP link field mounts its picker beside the original named control.' );
	$expect( $control === json_decode( $parser->get_attribute( 'data-link-settings' ), true ), 'The PHP field and React form carry the same link controls.' );
	$expect( $parser->next_tag( 'input' ) && true === $parser->get_attribute( 'readonly' ) && 'post: 13' === $parser->get_attribute( 'value' ), 'The PHP output keeps its selected target and read-only input.' );
	$expect( '13' === Values::field( '13', $control ) && 'post: 13' === Values::field( 'post:13', $control ), 'Saved bare IDs and selected posts remain distinct from URL hostnames.' );
	$url = 'https://example.test/already-selected/';
	$expect( $url === Values::field( $url, $control ), 'An imported URL remains available until edited.' );

	$ids    = array();
	$token  = 'sowb' . wp_generate_password( 12, false );
	$search = static function ( array $params ) use ( $expect, $token ) {
		$request = new WP_REST_Request( 'GET', '/sowb/v2/links' );
		foreach ( $params + array( 'query' => $token ) as $key => $value ) {
			$request->set_param( $key, $value );
		}
		$result = rest_do_request( $request );
		$expect( 200 === $result->get_status(), 'The editor can search with the field’s constraints.' );
		return wp_list_pluck( $result->get_data(), 'id' );
	};
	$extra  = static function ( $rows ) use ( &$ids ) {
		foreach ( array( 'protected', 'draft', 'story' ) as $key ) {
			$rows[] = array(
				'value' => $ids[ $key ],
				'label' => 'Related result',
			);
		}
		return $rows;
	};
	try {
		foreach ( array(
			'page'      => array(),
			'story'     => array( 'post_type' => 'post' ),
			'draft'     => array( 'post_status' => 'draft' ),
			'protected' => array( 'post_password' => wp_generate_password() ),
		) as $key => $opts ) {
			$ids[ $key ] = wp_insert_post(
				$opts + array(
					'post_type'   => 'page',
					'post_status' => 'publish',
					'post_title'  => $token . ' ' . $key,
				)
			);
		}
		$normal = $search( array() );
		$expect( in_array( $ids['story'], $normal, true ) && in_array( $ids['page'], $normal, true ), 'A regular link field keeps both public post types.' );
		$pages = $search( array( 'postTypes' => 'page' ) );
		$expect( in_array( $ids['protected'], $pages, true ) && ! in_array( $ids['story'], $pages, true ), 'Page-only search still includes pages the editor can manage.' );
		$limited = array(
			'postTypes'     => 'page',
			'publishedOnly' => true,
		);
		$expect( array( $ids['page'] ) === $search( $limited ), 'A published-only page control omits drafts, password-protected pages and posts.' );
		$expect( array() === $search( array( 'postTypes' => 'unavailable' ) ), 'An unavailable explicit type cannot broaden the request.' );
		foreach ( $ids as $key => $id ) {
			$selected = $search(
				$limited + array(
					'query'    => '',
					'selected' => (string) $id,
				)
			);
			$expect( ( 'page' === $key ? array( $id ) : array() ) === $selected, 'A reopened selection respects the same status and type rules.' );
		}
		add_filter( 'siteorigin_widgets_search_posts_results', $extra );
		$expect( array( $ids['page'] ) === $search( $limited ), 'Extensions can still supply labels without introducing ineligible choices.' );
	} finally {
		remove_filter( 'siteorigin_widgets_search_posts_results', $extra );
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
	}
};
