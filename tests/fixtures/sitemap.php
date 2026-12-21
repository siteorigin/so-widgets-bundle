<?php
/**
 * Actual sitemap parsers may receive the post ID only after parsing content.
 * Use persisted, disposable pages so both the early and late filters see the
 * very same document, including a 1.x self-closing Image block.
 */
defined( 'WP_CLI' ) && WP_CLI || exit;

$scan = static function ( $page ) use ( $provider ): array {
	$images = array();
	if ( $provider === 'yoast' || $provider === 'rankmath' ) {
		$parser = $provider === 'yoast' ? new WPSEO_Sitemap_Image_Parser() : new RankMath\Sitemap\Image_Parser();
		$images = wp_list_pluck( $parser->get_images( $page ), 'src' );
	} elseif ( $provider === 'aioseo' ) {
		$record = static function ( $urls ) use ( &$images ) {
			$images = $urls;
			return $urls;
		};
		add_filter( 'aioseo_sitemap_images', $record, 999 );
		try {
			aioseo()->sitemap->image->scanPost( (object) array_intersect_key( $page->to_array(), array_flip( array( 'ID', 'post_type', 'post_content', 'post_excerpt', 'post_modified_gmt' ) ) ) );
		} finally {
			remove_filter( 'aioseo_sitemap_images', $record, 999 );
		}
	} elseif ( $provider === 'seopress' ) {
		$xml = apply_filters( 'seopress_sitemaps_single_img', '<url>', $page );
		$xml = apply_filters( 'seopress_sitemaps_single_img', $xml, $page );
		preg_match_all( '~<image:loc>(.*?)</image:loc>~', $xml, $paths );
		$images = $paths[1];
	}
	return array_map( 'wp_specialchars_decode', $images );
};

$image           = includes_url( 'images/media/default.png' );
$other_image     = includes_url( 'images/media/audio.png' );
$native          = includes_url( 'images/media/video.png' );
$variant         = $image . '?lang=en&view=narrow';
$from_url        = static function ( $url ) use ( $widget_block ) {
	return $widget_block(
		'image',
		array(
			'image_fallback' => $url,
			'alt'            => 'Trail at dawn',
		),
		true
	);
};
$legacy          = $from_url( $image );
$group           = get_comment_delimited_block_content(
	'core/group',
	array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
	'<div class="wp-block-group">' . $from_url( $other_image ) . '</div>'
);
$plain           = '<p><img src="' . esc_url( $native ) . '" alt="Native block"></p>';
$cases           = array(
	'legacy'      => $legacy,
	'conditional' => $raw . $group,
	'duplicate'   => $legacy . $group . $raw . $legacy,
	'variants'    => $from_url( $variant ) . $from_url( $variant ) . $legacy,
	'document'    => $plain . $raw,
);
$pattern_sources = array(
	'synced' => get_comment_delimited_block_content( 'core/image', array(), $plain ) . $legacy . $group,
);
$layout_source   = includes_url( 'images/media/archive.png' );
if ( is_callable( array( 'SiteOrigin\Panels\Blocks', 'block' ) ) ) {
	$layout      = array(
		'widgets'    => array(
			array(
				'content'     => $plain,
				'panels_info' => array(
					'grid'  => 0,
					'cell'  => 0,
					'class' => 'WP_Widget_Custom_HTML',
				),
			),
		),
		'grid_cells' => array(
			array(
				'weight' => 1,
				'grid'   => 0,
			),
		),
		'grids'      => array( array( 'cells' => 1 ) ),
	);
	$image_class = SiteOrigin\Widgets\Catalog::all()['image'][0];
	$stale       = get_comment_delimited_block_content(
		SiteOrigin\Widgets\Catalog::block( $image_class ),
		array(
			'widgetData'  => array( 'image_fallback' => $image ),
			'widgetClass' => $image_class,
			'sowVersion'  => 2,
		),
		'<img src="' . esc_url( $other_image ) . '" alt="Old copy">'
	);
	if ( in_array( $provider, array( 'yoast', 'rankmath' ), true ) ) {
		$cases['mixed'] = serialize_block( SiteOrigin\Panels\Blocks::block( $layout ) ) . $stale . $legacy;
	}
	$layout['widgets'][0]['content'] = str_replace( $native, $layout_source, $plain );
	$panel                           = SiteOrigin\Panels\Blocks::block( $layout );
	$pattern_sources['mixed-synced'] = get_comment_delimited_block_content( $panel['blockName'], $panel['attrs'], '' ) . $pattern_sources['synced'];
}
foreach ( $pattern_sources as $name => $pattern ) {
	$slug = $prefix . '-pattern-' . $name;
	$keep = static function ( $post ) use ( $slug, $pattern ) {
		if ( 'wp_block' === $post['post_type'] && $post['post_name'] === $slug ) {
			$post['post_content'] = wp_slash( $pattern );
		}
		return $post;
	};
	add_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
	try {
		$record = wp_insert_post(
			array(
				'post_type'    => 'wp_block',
				'post_name'    => $slug,
				'post_title'   => 'Shared walk ' . $name,
				'post_content' => wp_slash( $pattern ),
				'post_status'  => 'publish',
				'meta_input'   => array( $key => $token ),
			),
			true
		);
	} finally {
		remove_filter( 'wp_insert_post_data', $keep, PHP_INT_MAX );
	}
	$expect( ! is_wp_error( $record ) && get_post_field( 'post_content', $record, 'raw' ) === $pattern, 'Use a published pattern with the original serialized content.' );
	$cases[ $name ] = get_comment_delimited_block_content( 'core/block', array( 'ref' => $record ), '' );
}
$expect( count( array_keys( $scan( get_post( $id ) ), $image, true ) ) === 1, 'Current block images are present once.' );
if ( $provider === 'rankmath' && is_callable( array( 'RankMath\Sitemap\Cache', 'invalidate_storage' ) ) ) {
	// CLI does not load the admin cache watcher on every provider version.
	RankMath\Sitemap\Cache::invalidate_storage( 'page' );
}
$sitemaps = array( 'current' => get_permalink( $id ) );
foreach ( $cases as $case => $document ) {
	$slug     = $prefix . '-sitemap-' . $case;
	$preserve = static function ( $post ) use ( $document, $slug ) {
		if ( $post['post_name'] === $slug ) {
			$post['post_content'] = wp_slash( $document );
		}
		return $post;
	};
	add_filter( 'wp_insert_post_data', $preserve, PHP_INT_MAX );
	try {
		$fixture_id = wp_insert_post(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_title'  => 'Image listing',
				'post_name'   => $slug,
				'meta_input'  => array( $key => $token ),
			),
			true
		);
	} finally {
		remove_filter( 'wp_insert_post_data', $preserve, PHP_INT_MAX );
	}
	$expect( ! is_wp_error( $fixture_id ), 'A local sitemap example was saved.' );
	$sitemaps[ $case ] = get_permalink( $fixture_id );
	$expect( get_post_field( 'post_content', $fixture_id, 'raw' ) === $document, 'The parser receives the original ' . $case . ' block structure.' );
	if ( $case === 'document' ) {
		update_post_meta(
			$fixture_id,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'content',
					'action' => 'hide',
				),
			)
		);
	}
	$images = $scan( get_post( $fixture_id ) );
	if ( $case === 'document' ) {
		$expect( ! in_array( $image, $images, true ), 'Visibility metadata can change independently of a cached page.' );
		if ( $provider !== 'seopress' ) {
			$expect( in_array( $native, $images, true ), 'The image scanner retains unrelated markup.' );
		}
	} else {
		$expect( count( array_keys( $images, $image, true ) ) === 1, 'Sitemaps include a single unmodified image in the ' . $case . ' document.' );
		$expect( ! in_array( $other_image, $images, true ), 'Restricted images in nested Groups are omitted from public sitemaps.' );
		if ( $case === 'mixed' ) {
			$expect( count( array_keys( $images, $native, true ) ) === 1, 'A mixed page retains the adjacent Page Builder image exactly once.' );
		}
		if ( isset( $pattern_sources[ $case ] ) ) {
			$expect( count( array_keys( $images, $native, true ) ) === 1, 'The synced pattern retains its core image once.' );
			if ( 'mixed-synced' === $case ) {
				$expect( count( array_keys( $images, $layout_source, true ) ) === 1, 'The synced pattern retains its Page Builder image once.' );
			}
		}
		if ( $case === 'variants' ) {
			$expect( count( array_keys( $images, $variant, true ) ) === 1, 'An image URL with a query string is represented once.' );
		}
	}
}
$media_cases = require __DIR__ . '/sitemap-media.php';
$sitemaps   += $media_cases( $prefix, $key, $token, $legacy, $provider, $scan, $expect );
