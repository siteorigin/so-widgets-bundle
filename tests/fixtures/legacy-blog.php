<?php
/** Synthetic file-backed HTTP fixture for older Premium's public Blog navigation. */
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use an administrator on a disposable local site.' );
}
$operation = $args[0] ?? '';
$marker    = $args[1] ?? '';
if ( ! preg_match( '/^sow-admin-blog-[a-f0-9]{20}$/D', $marker ) ) {
	WP_CLI::error( 'Provide a unique test prefix.' );
}
$meta = '_sow_test_blog';
if ( $operation === 'create' ) {
	$create = static function ( $type, $label, $content ) use ( $marker, $meta ) {
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => $type,
					'post_status'  => 'publish',
					'post_title'   => $marker . ' ' . $label,
					'post_content' => $content,
					'meta_input'   => array( $meta => $marker ),
				)
			),
			true
		);
		if ( is_wp_error( $id ) ) {
			WP_CLI::error( 'Cannot create fixture.' );
		}
		return $id;
	};
	$ids    = array();
	for ( $index = 1; $index <= 4; ++$index ) {
		$ids[] = $create( 'post', 'Route ' . $index, '<p>Stage ' . $index . '</p>' );
	}
	$source = '';
	$class  = 'SiteOrigin_Widget_Blog_Widget';
	foreach ( array( 'standard', 'links', 'load', 'infinite', 'disabled', 'masonry' ) as $mode ) {
		$source .= get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => array(
					'title'    => 'Schedule ' . $mode,
					'template' => $mode === 'masonry' ? 'masonry' : 'grid',
					'posts'    => 'post_type=post&posts_per_page=2&orderby=ID&order=ASC&post__in=' . implode( ',', $ids ),
					'settings' => array(
						'pagination'        => $mode === 'masonry' ? 'load' : $mode,
						'pagination_reload' => 'ajax',
						'content'           => 'excerpt',
					),
				),
				'sowVersion'  => 2,
			),
			''
		);
	}
	$page = $create( 'page', 'Index', $source );
	echo wp_json_encode(
		array(
			'page' => $page,
			'url'  => get_permalink( $page ),
		)
	);
	return;
}
$matches = get_posts(
	array(
		'post_type'        => array( 'page', 'post' ),
		'post_status'      => array( 'publish', 'private' ),
		'meta_key'         => $meta,
		'meta_value'       => $marker,
		'posts_per_page'   => 5,
		'suppress_filters' => true,
	)
);
foreach ( $matches as $post ) {
	if ( strpos( $post->post_title, $marker . ' ' ) !== 0 || get_post_meta( $post->ID, $meta, true ) !== $marker ) {
		continue;
	}
	if ( $operation === 'hide' && $post->post_type === 'page' ) {
		wp_update_post(
			array(
				'ID'          => $post->ID,
				'post_status' => 'private',
			)
		);
	} elseif ( $operation === 'clean' ) {
		wp_delete_post( $post->ID, true );
	}
}
