<?php
/**
 * Exercise a selected media item that was public when the page was saved.
 * Keep a second public use in a core block on one page. Provider callbacks
 * can receive a previously indexed row before the current source is read.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $prefix, $key, $token, $legacy, $provider, callable $scan, callable $expect ) {
	$save   = static function ( $name, $content ) use ( $prefix, $key, $token, $expect ) {
		$page = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $prefix . '-' . $name,
				'post_title'   => 'Walk photograph ' . $name,
				'post_content' => wp_slash( $content ),
				'meta_input'   => array( $key => $token ),
			),
			true
		);
		$expect( ! is_wp_error( $page ) && $page, 'Create a local page for ' . $name . '.' );
		return $page;
	};
	$source = $save( 'media-source', '<p>Source notes</p>' );
	$upload = wp_upload_bits( $prefix . '-source-photo.png', null, file_get_contents( ABSPATH . 'wp-admin/images/w-logo-blue.png' ) );
	$expect( ! $upload['error'], 'A disposable media file is available.' );
	$id = wp_insert_attachment(
		array(
			'post_title'     => 'Walking map',
			'post_name'      => $prefix . '-photo',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image/png',
			'meta_input'     => array( $key => $token ),
		),
		$upload['file'],
		$source,
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		wp_delete_file( $upload['file'] );
		throw new RuntimeException( 'Unable to attach the sample image.' );
	}
	require_once ABSPATH . 'wp-admin/includes/image.php';
	wp_update_attachment_metadata( $id, wp_generate_attachment_metadata( $id, $upload['file'] ) );
	$url     = wp_get_attachment_url( $id );
	$class   = Catalog::all()['image'][0];
	$widget  = Blocks::rewrite(
		get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => array(
					'image' => $id,
					'size'  => 'full',
				),
			),
			''
		)
	);
	$sibling = get_comment_delimited_block_content(
		'core/image',
		array(),
		'<figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="An independent link"></figure>'
	);
	$records = array(
		'media-widget' => $save( 'media-widget', $legacy . $widget ),
		'media-shared' => $save( 'media-shared', $legacy . $widget . $sibling ),
	);
	$body    = get_post_field( 'post_content', $records['media-widget'], 'raw' );
	$expect( false !== strpos( $body, $url ), 'The original saved body includes the once-public attachment.' );
	$expect( in_array( $url, $scan( get_post( $records['media-widget'] ) ), true ), 'A public upload initially appears in the actual provider scanner.' );
	$changed = wp_update_post(
		array(
			'ID'            => $source,
			'post_password' => wp_generate_password(),
		),
		true
	);
	$expect( $changed === $source && get_post_field( 'post_content', $records['media-widget'], 'raw' ) === $body, 'A separate parent can change without resaving the widget page.' );
	$expect( ! in_array( $url, $scan( get_post( $records['media-widget'] ) ), true ), 'A later scan ignores the original copy of a protected source.' );

	$hooks   = array(
		'yoast'    => 'wpseo_sitemap_urlimages',
		'rankmath' => 'rank_math/sitemap/urlimages',
		'seopress' => 'seopress_sitemaps_single_img',
		'aioseo'   => 'aioseo_sitemap_images',
	);
	$hook    = $hooks[ $provider ];
	$visited = 0;
	$earlier = static function ( $entries ) use ( $provider, $url, &$visited ) {
		++$visited;
		if ( 'seopress' === $provider ) {
			if ( false === strpos( $entries, $url ) ) {
				$entries .= '<image:image><image:loc>' . esc_xml( $url ) . '</image:loc></image:image>';
			}
		} elseif ( 'aioseo' === $provider ) {
			if ( ! in_array( $url, $entries, true ) ) {
				$entries[] = $url;
			}
		} elseif ( ! in_array( $url, wp_list_pluck( $entries, 'src' ), true ) ) {
			$entries[] = array( 'src' => $url );
		}
		return $entries;
	};
	$result  = array();
	add_filter( $hook, $earlier, 19 );
	try {
		foreach ( $records as $name => $record ) {
			$previous = $visited;
			$images   = $scan( get_post( $record ) );
			$expect( $visited > $previous, 'The provider passes the previous image through its image hook.' );
			$expect( count( array_keys( $images, $url, true ) ) === ( 'media-shared' === $name ? 1 : 0 ), 'A stale ' . $provider . ' image survives only alongside a separate public use on ' . $name . '.' );
			$result[ $name ] = get_permalink( $record );
		}
	} finally {
		remove_filter( $hook, $earlier, 19 );
	}
	return $result;
};
