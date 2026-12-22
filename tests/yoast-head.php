<?php
/**
 * Exercise Yoast's public head route with real local indexables.
 * Run via WP-CLI on an isolated loopback site with post name permalinks.
 */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! defined( 'WPSEO_VERSION' ) || 'local' !== wp_get_environment_type() || ! current_user_can( 'manage_options' ) ||
	! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL || ! get_option( 'permalink_structure' ) ||
	! preg_match( '~^http://127\.0\.0\.1:[1-9]\d{3,4}$~D', home_url() ) ) {
	throw new RuntimeException( 'Use Yoast on a disposable loopback site with pretty permalinks.' );
}
$token    = strtolower( wp_generate_password( 14, false ) );
$marker   = 'Cliffs' . $token;
$slug     = 'wb-yoast-' . $token . '-';
$ids      = array();
$failures = array();
$button   = Catalog::all()['button'][0];
$widget   = get_comment_delimited_block_content(
	Catalog::block( $button ),
	array(
		'widgetClass' => $button,
		'widgetData'  => array(
			'text' => 'Next view',
			'url'  => '/valley/',
		),
	),
	''
);
$text     = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>' . $marker . ' summer dates</p>' );
$group    = static function ( $inner, $attrs ) {
	return get_comment_delimited_block_content( 'core/group', $attrs, '<div class="wp-block-group">' . $inner . '</div>' );
};
$deny     = array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) );
$cases    = array(
	'public'       => $text . $widget,
	'group'        => $group( $text, $deny ) . $widget,
	'whole'        => $text . $widget,
	'saved'        => $text . $widget,
	'reviewed'     => $text . $widget,
	'nested'       => $group( $text . $widget, $deny ),
	'mobile'       => $group( $text, array( 'metadata' => array( 'blockVisibility' => array( 'viewport' => array( 'mobile' => false ) ) ) ) ) . $widget,
	'hidden'       => $group( $text, array( 'metadata' => array( 'blockVisibility' => false ) ) ) . $widget,
	'ordinary'     => $text,
	'alias-public' => $text . $widget,
	'alias-hidden' => $group( $text . $widget, $deny ),
	'alias-saved'  => $text . $widget,
);
// Yoast normalizes indexable URLs to the site's host and path, dropping
// the local server port. Match that format for these sample rows only.
$target   = static function ( $link, $id ) use ( $slug ) {
	if ( 0 === strpos( (string) get_post_field( 'post_name', $id, 'raw' ), $slug ) && 0 === strpos( $link, home_url( '/' ) ) ) {
		$prefix = false !== strpos( $link, $slug . 'alias-' ) ? utf8_uri_encode( '/café' ) : '';
		return 'http://127.0.0.1' . $prefix . wp_parse_url( $link, PHP_URL_PATH );
	}
	return $link;
};
$enable   = static function () {
	return true;
};
$mode     = 'Yoast\WP\SEO\should_index_indexables';
$endpoint = rest_url( 'yoast/v1/get_head' );
if ( 0 !== strpos( $endpoint, home_url( '/' ) ) ) {
	throw new RuntimeException( 'REST must be served by the same loopback origin.' );
}
$context = stream_context_create(
	array(
		'http' => array(
			'follow_location' => 0,
			'timeout'         => 35,
		),
	)
);
try {
	$repository = YoastSEO()->classes->get( Yoast\WP\SEO\Repositories\Indexable_Repository::class );
	foreach ( $cases as $name => $html ) {
		add_filter( $mode, $enable );
		add_filter( 'page_link', $target, 99, 2 );
		try {
			$id = wp_insert_post(
				wp_slash(
					array(
						'post_type'    => 'page',
						'post_name'    => $slug . $name,
						'post_title'   => 'Lakeside ' . $name . ' ' . $token,
						'post_status'  => 'publish',
						'post_content' => $html,
						'meta_input'   => in_array( $name, array( 'saved', 'reviewed', 'alias-saved' ), true )
							? array(
								'_yoast_wpseo_metadesc' => 'Schedule' . $token,
								'_yoast_wpseo_opengraph-description' => 'Schedule' . $token,
							)
							: array(),
					)
				),
				true
			);
			if ( is_wp_error( $id ) || ! $id ) {
				throw new RuntimeException( 'Cannot save a Yoast test page.' );
			}
			$ids[ $name ] = $id;
			$record       = $repository->find_by_id_and_type( $id, 'post' );
			// Apply the audience change *after* the provider indexed a public page.
			if ( in_array( $name, array( 'whole', 'saved', 'alias-saved' ), true ) ) {
				update_post_meta(
					$id,
					'siteorigin_premium_meta',
					array(
						'toggle_visibility' => array(
							'target' => 'page',
							'action' => 'disable_logged_out',
						),
					)
				);
			}
			if ( ! $record || (int) $record->object_id !== $id ) {
				throw new RuntimeException( 'No matching local indexable.' );
			}
		} finally {
			remove_filter( 'page_link', $target, 99 );
			remove_filter( $mode, $enable );
		}
	}
	foreach ( $ids as $name => $id ) {
		$allowed = in_array( $name, array( 'public', 'ordinary', 'mobile', 'reviewed', 'alias-public' ), true );
		$other   = $ids[ $allowed ? 'whole' : 'public' ];
		$url     = get_permalink( $id );
		if ( 0 !== strpos( $url, home_url( '/' ) . $slug ) ) {
			throw new RuntimeException( 'An indexable is missing its full loopback URL.' );
		}
		if ( 0 === strpos( $name, 'alias-' ) ) {
			// This translated URL belongs to the provider. Core cannot map it to an ID.
			$url = home_url( '/café' . wp_parse_url( $url, PHP_URL_PATH ) );
			if ( url_to_postid( $url ) ) {
				throw new RuntimeException( 'The sample alias should be addressable only through the provider.' );
			}
		}
		foreach ( array(
			'path'  => $url,
			'query' => $url . '?p=' . $other . '&page_id=' . $other . '#timetable',
			'mixed' => $url,
		) as $form => $requested ) {
			$target_route = 'mixed' === $form ? str_replace( '/yoast/v1/get_head', '/yoast/v1/Get_Head', $endpoint ) : $endpoint;
			$link         = add_query_arg( 'url', rawurlencode( $requested ), $target_route );
			$result       = json_decode( file_get_contents( $link, false, $context, 0, 2097152 ), true );
			if ( ! is_array( $result ) || 200 !== ( $result['status'] ?? 0 ) ) {
				throw new RuntimeException( 'No live Yoast metadata for ' . $name . '/' . $form );
			}
			$has_html = ! empty( $result['html'] );
			$has_json = ! empty( $result['json'] );
			$shown    = false !== strpos( wp_json_encode( $result ), $marker );
			$saved    = false !== strpos( wp_json_encode( $result ), 'Schedule' . $token );
			WP_CLI::log( wp_json_encode( compact( 'name', 'form', 'allowed', 'has_html', 'has_json', 'shown', 'saved' ) ) );
			if ( $allowed !== $has_html || $allowed !== $has_json || ( ! $allowed && $shown ) || ( ( 'reviewed' === $name ) !== $saved ) ) {
				$failures[] = $name . '/' . $form;
			}
		}
	}
} finally {
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
}
if ( $failures && 'observe' !== ( $args[0] ?? 'verify' ) ) {
	throw new RuntimeException( 'Unexpected metadata for ' . implode( ', ', $failures ) );
}
