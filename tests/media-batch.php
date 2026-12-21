<?php
/**
 * Measure rendering and public-copy reads for independent Media Library
 * records with synthetic metadata. Run on a disposable loopback installation.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Indexing;
use SiteOrigin\Widgets\MediaBatch;
use SiteOrigin\Widgets\SavedCopies;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! current_user_can( 'upload_files' ) || ! current_user_can( 'delete_posts' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use an isolated loopback WordPress installation with uploads enabled.' );
}

$checks  = 0;
$expect  = static function ( $condition, $message ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$images  = array();
$ids     = array();
$folder  = 'sowb-media-batch-' . wp_generate_uuid4();
$stat    = array();
$records = 12;
try {
	for ( $i = 1; $i <= $records; $i++ ) {
		$id = wp_insert_attachment(
			array(
				'post_title'     => 'Coastal trail ' . $i,
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/png',
			),
			false,
			0,
			true
		);
		$expect( $id && ! is_wp_error( $id ), 'Record a synthetic image.' );
		$ids[] = $id;
		$file  = $folder . '/trail-' . $i . '.png';
		update_post_meta( $id, '_wp_attached_file', $file );
		update_post_meta(
			$id,
			'_wp_attachment_metadata',
			array(
				'file'   => $file,
				'width'  => 1200,
				'height' => 800,
				'sizes'  => array(
					'medium' => array(
						'file'      => 'trail-' . $i . '-300x200.png',
						'width'     => 300,
						'height'    => 200,
						'mime-type' => 'image/png',
					),
				),
			)
		);
		$images[] = array(
			'image' => $i % 2 ? (string) $id : $id,
			'alt'   => 'Walk ' . $i,
			'size'  => 'full',
		);
	}
	$make    = static function ( $slug, $data ) {
		$class = get_class( Catalog::widget( $slug ) );
		return get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $data,
			),
			''
		);
	};
	$blocks  = implode(
		"\n",
		array_map(
			static function ( $image ) use ( $make ) {
				return $make( 'image', $image );
			},
			$images
		)
	);
	$blocks  = '<!-- wp:group --><div class="wp-block-group">' . $blocks . '</div><!-- /wp:group -->';
	$grid    = array( 'images' => $images );
	$masonry = array( 'items' => $images );
	$slider  = array(
		'frames' => array_map(
			static function ( $image ) {
				return array(
					'background_image'      => $image['image'],
					'background_image_type' => 'cover',
				);
			},
			$images
		),
	);
	$render  = array(
		'blocks'      => static function () use ( $blocks ) {
			return apply_filters( 'the_content', $blocks );
		},
		'widget_area' => static function () use ( $blocks ) {
			return apply_filters( 'widget_block_content', $blocks );
		},
		'grid'        => static function () use ( $grid ) {
			return Catalog::widget( 'image-grid' )->html( $grid );
		},
		'masonry'     => static function () use ( $masonry ) {
			return Catalog::widget( 'simple-masonry' )->html( $masonry );
		},
		'slider'      => static function () use ( $slider ) {
			return Catalog::widget( 'slider' )->html( $slider );
		},
		'copy'        => static function () use ( $blocks ) {
			return Blocks::rewrite( $blocks, $blocks );
		},
		'tools'       => static function () use ( $blocks ) {
			return SavedCopies::inspect( $blocks, 0, 0, true )['content'];
		},
		'analysis'    => static function () use ( $blocks ) {
			return Indexing::content( $blocks );
		},
	);
	$analyze = static function ( $html ) {
		$tags    = new WP_HTML_Tag_Processor( $html );
		$results = array();
		while ( $tags->next_tag( 'IMG' ) ) {
			$results[] = array(
				$tags->get_attribute( 'src' ),
				$tags->get_attribute( 'srcset' ),
				$tags->get_attribute( 'alt' ),
				$tags->get_attribute( 'width' ),
				$tags->get_attribute( 'height' ),
			);
		}
		return $results;
	};
	$flush   = static function () use ( $ids ) {
		foreach ( $ids as $id ) {
			wp_cache_delete( $id, 'posts' );
			wp_cache_delete( $id, 'post_meta' );
		}
	};
	$measure = static function ( $call ) {
		$counts = array(
			'posts'     => 0,
			'metadata'  => 0,
			'ownership' => 0,
		);
		$read   = static function ( $sql ) use ( &$counts ) {
			global $wpdb;
			if ( false !== stripos( $sql, 'SELECT' ) ) {
				if ( false !== strpos( $sql, "meta_key = '_wp_attached_file' AND meta_value IN" ) ) {
					++$counts['ownership'];
				} elseif ( false !== strpos( $sql, 'FROM ' . $wpdb->posts ) ) {
					++$counts['posts'];
				} elseif ( false !== strpos( $sql, 'FROM ' . $wpdb->postmeta ) ) {
					++$counts['metadata'];
				}
			}
			return $sql;
		};
		add_filter( 'query', $read );
		try {
			$body = $call();
		} finally {
			remove_filter( 'query', $read );
		}
		return array( $body, $counts );
	};
	foreach ( $render as $name => $call ) {
		$reference = $call();
		$flush();
		list( $cold, $first ) = $measure( $call );
		list( $warm, $again ) = $measure( $call );
		$stat[ $name ]        = array( array_sum( $first ), array_sum( $again ) );
		$expect( $analyze( $reference ) === $analyze( $cold ) && $analyze( $cold ) === $analyze( $warm ), 'Image source, dimensions, responsive candidates and text agree on ' . $name );
		foreach ( range( 1, $records ) as $number ) {
			$expect( false !== strpos( $cold, $folder . '/trail-' . $number . '.' ) || false !== strpos( $cold, $folder . '/trail-' . $number . '-' ), $name . ' includes image ' . $number );
		}
		$copy = in_array( $name, array( 'copy', 'tools', 'analysis' ), true );
		$expect( $first['posts'] <= 1 && $first['metadata'] <= 1, 'A cold ' . $name . ' resolves the media in one post and one metadata batch.' );
		$expect( ! $again['posts'] && ! $again['metadata'], 'A warm ' . $name . ' reuses both WordPress caches.' );
		$expect( $first['ownership'] === (int) $copy && $again['ownership'] === (int) $copy, 'Only a public copy needs one file ownership query on ' . $name . '.' );
		if ( $copy ) {
			$expect( $cold === $warm, 'Static content stays byte-identical across cache states on ' . $name . '.' );
		}
	}

	// A document may contain references that look like images in code, a
	// hidden ancestor, an add-on or a plain heading field. Do not infer IDs.
	$hidden    = '<!-- wp:group {"siteoriginPremium":{"disable_widget":true}} --><div>' . $blocks . '</div><!-- /wp:group -->';
	$positions = array(
		'ordinary copy'          => '<p>Example</p>',
		'custom settings'        => $make(
			'button',
			array(
				'image' => $ids[0],
				'other' => array( 'image' => $ids[1] ),
			)
		),
		'URL pair'               => $make( 'image-grid', array( 'images' => array( array( 'image' => 'https://media.example.test/2.jpg' ), array( 'image_fallback' => '/uploads/1.jpg' ) ) ) ),
		'conditional content'    => $hidden,
		'code'                   => '<!-- wp:code --><pre><code>' . $blocks . '</code></pre><!-- /wp:code -->',
		'raw HTML'               => '<!-- wp:html -->' . $blocks . '<!-- /wp:html -->',
		'preformatted'           => '<!-- wp:preformatted -->' . $blocks . '<!-- /wp:preformatted -->',
		'Page Builder body'      => '<!-- wp:siteorigin-panels/layout -->' . $blocks . '<!-- /wp:siteorigin-panels/layout -->',
		'repeated single record' => $make( 'image', $images[0] ) . $make( 'image', $images[0] ),
	);
	$flush();
	foreach ( $positions as $kind => $source ) {
		list( $unchanged, $queries ) = $measure(
			static function () use ( $source ) {
				return MediaBatch::beforeBlocks( $source );
			}
		);
		$expect( $source === $unchanged && 0 === array_sum( $queries ), 'No preloading or mutation for ' . $kind . '.' );
	}
	foreach ( $ids as $id ) {
		$expect( ! wp_cache_get( $id, 'posts' ), 'Unrelated blocks do not prime a candidate ID.' );
	}
	list( $read_only, $queries ) = $measure(
		static function () use ( $blocks ) {
			return SavedCopies::inspect( $blocks );
		}
	);
	$expect( $records === $read_only['stats']['eligible'] && 0 === array_sum( $queries ), 'Reviewing unprepared blocks leaves images untouched.' );
	$collected = MediaBatch::document( $blocks );
	$expect( array_values( $collected ) === $ids, 'Recognize positive numeric strings and integers in source order.' );
	$imports = require __DIR__ . '/fixtures/imported-media-ids.php';
	$imports( $ids, $make, $expect );
	$alias = static function ( $image, $id ) use ( $ids ) {
		if ( $image && $id === $ids[1] ) {
			$image[0] = home_url( '/translated-trip.png' );
		}
		return $image;
	};
	add_filter( 'wp_get_attachment_image_src', $alias, 99, 2 );
	try {
		$expect( false !== strpos( $render['blocks'](), '/translated-trip.png' ), 'Translated source URL filters still run with primed posts.' );
	} finally {
		remove_filter( 'wp_get_attachment_image_src', $alias, 99 );
	}
} finally {
	foreach ( $ids as $id ) {
		delete_post_meta( $id, '_wp_attached_file' );
		delete_post_meta( $id, '_wp_attachment_metadata' );
		wp_delete_attachment( $id, true );
	}
}
WP_CLI::success( $checks . ' media batch checks, cold and warm queries ' . wp_json_encode( $stat ) );
