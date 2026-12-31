<?php
/**
 * Real WXR read, with WordPress supplying the image from an offline stream.
 * Run only in a disposable, local single site with the importing admin selected.
 * wp --user=builder --exec='define("WP_LOAD_IMPORTERS", true);' eval-file tests/wordpress-importer.php
 */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( 'local' !== wp_get_environment_type() || is_multisite() || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ||
	'127.0.0.1' !== wp_parse_url( home_url(), PHP_URL_HOST ) || ! current_user_can( 'manage_options' ) || ! current_user_can( 'import' ) ) {
	throw new RuntimeException( 'Use a disposable, offline loopback site as an administrator.' );
}
if ( ! class_exists( 'WP_Import', false ) ) {
	throw new RuntimeException( 'Activate WordPress Importer and run this check with --exec=\'define("WP_LOAD_IMPORTERS", true);\'.' );
}

$prefix   = 'sowb-wxr-' . strtolower( wp_generate_password( 14, false ) ) . '-';
$media    = home_url( '/' . $prefix . 'coast.png' );
$neighbor = null;
$seen     = array();
$requests = 0;
$count    = 0;
$assert   = static function ( $ok, $message ) use ( &$count ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$count;
};
if ( defined( 'DISALLOW_UNFILTERED_HTML' ) && DISALLOW_UNFILTERED_HTML ) {
	$assert( ! current_user_can( 'unfiltered_html' ) && has_filter( 'content_save_pre', 'wp_filter_post_kses' ), 'Apply normal WordPress HTML filtering during the import.' );
}
$stream  = static function ( $response, $args, $url ) use ( &$media, &$requests, &$neighbor ) {
	$file = $args['filename'] ?? '';
	if ( ( $media !== $url && $neighbor !== $url ) || empty( $args['stream'] ) || 'GET' !== $args['method'] || ! is_file( $file ) ||
		is_link( $file ) || 0 !== filesize( $file ) || realpath( dirname( $file ) ) !== realpath( get_temp_dir() ) ) {
		return new WP_Error( 'offline' );
	}
	++$requests;
	$bytes = file_get_contents( ABSPATH . WPINC . '/images/w-logo-blue.png' );
	if ( ! $bytes || file_put_contents( $file, $bytes ) !== strlen( $bytes ) ) {
		return new WP_Error( 'fixture' );
	}
	return array(
		'response' => array(
			'code'    => 200,
			'message' => 'OK',
		),
		'headers'  => array(
			'content-length' => (string) strlen( $bytes ),
			'content-type'   => 'image/png',
		),
		'body'     => '',
		'filename' => $file,
	);
};
$item    = static function ( $id, $name, $content = null, $post_type = 'page' ) use ( $prefix, &$media ) {
	$title = $prefix . $name;
	$page  = is_string( $content );
	$kind  = $page ? $post_type : 'attachment';
	$url   = $page ? home_url( '/' . $title . '/' ) : $media;
	return '<item><title>' . $title . '</title><link>' . $url . '</link><guid>' . $url . '</guid>' .
		'<dc:creator>river</dc:creator><content:encoded><![CDATA[' . $content . ']]></content:encoded><excerpt:encoded/>' .
		'<wp:post_id>' . $id . '</wp:post_id><wp:post_name>' . $title . '</wp:post_name><wp:post_type>' . $kind . '</wp:post_type>' .
		'<wp:post_date>2025-05-01 09:30:00</wp:post_date><wp:post_date_gmt>2025-05-01 09:30:00</wp:post_date_gmt>' .
		'<wp:post_modified>2025-05-01 09:30:00</wp:post_modified><wp:post_modified_gmt>2025-05-01 09:30:00</wp:post_modified_gmt>' .
		'<wp:comment_status>closed</wp:comment_status><wp:ping_status>closed</wp:ping_status>' .
		'<wp:post_parent>0</wp:post_parent><wp:post_password/><wp:menu_order>0</wp:menu_order><wp:is_sticky>0</wp:is_sticky>' .
		( $page ? '<wp:status>publish</wp:status>' : '<wp:status>inherit</wp:status><wp:attachment_url>' . $url . '</wp:attachment_url>' ) . '</item>';
};
$import  = static function ( $items, $origin = '' ) use ( $assert, $prefix ) {
	$site = $origin ? $origin : home_url();
	$xml  = '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:wp="http://wordpress.org/export/1.2/" ' .
		'xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:excerpt="http://wordpress.org/export/1.2/excerpt/" ' .
		'xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><title>Coast</title>' .
		'<wp:wxr_version>1.2</wp:wxr_version><wp:base_site_url>' . $site . '</wp:base_site_url>' .
		'<wp:base_blog_url>' . $site . '</wp:base_blog_url>' . $items . '</channel></rss>';
	$file = wp_tempnam( $prefix . 'transfer.xml' );
	$assert( $file && file_put_contents( $file, $xml ) === strlen( $xml ), 'Create the temporary WXR.' );
	$reader                    = new WP_Import();
	$reader->fetch_attachments = true;
	$reader->id                = wp_insert_attachment( array( 'post_title' => $prefix . 'input' ) );
	$assert( is_int( $reader->id ) && $reader->id, 'Give the importer its own temporary attachment.' );
	ob_start();
	try {
		$reader->import( $file, array( 'rewrite_urls' => (bool) $origin ) );
		return $reader->processed_posts;
	} finally {
		ob_end_clean();
		wp_delete_file( $file );
		remove_filter( 'import_post_meta_key', array( $reader, 'is_valid_meta_key' ) );
		remove_filter( 'http_request_timeout', array( $reader, 'bump_request_timeout' ) );
	}
};
$capture = static function ( $id ) use ( $prefix, &$seen ) {
	if ( 0 === strpos( get_post_field( 'post_title', $id, 'raw' ), $prefix ) ) {
		$seen[ $id ] = $id;
	}
};
$edit    = static function ( $id ) use ( $prefix ) {
	if ( is_int( $id ) && in_array( get_post_field( 'post_title', $id, 'raw' ), array( $prefix . 'stale', $prefix . 'moved-stale' ), true ) ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => 'Later edit ' . get_post_field( 'post_content', $id, 'raw' ),
				)
			)
		);
	}
};
$read    = static function ( $id ) {
	wp_cache_delete( $id, 'posts' );
	return get_post_field( 'post_content', $id, 'raw' );
};
$ids     = static function ( $source ) {
	$values = array();
	foreach ( BlockContent::tokens( $source ) as $token ) {
		$values[] = $token['attrs']['widgetData']['image'];
	}
	return $values;
};

add_filter( 'pre_http_request', $stream, PHP_INT_MAX, 3 );
add_filter( 'pre_wp_mail', '__return_false' );
add_action( 'wp_insert_post', $capture );
add_action( 'add_attachment', $capture );
add_action( 'wp_import_insert_post', $edit, 20 );
try {
	$foreign = wp_insert_attachment(
		array(
			'post_title'     => $prefix . 'unrelated',
			'post_mime_type' => 'image/png',
			'post_status'    => 'inherit',
			'guid'           => home_url( '/' . $prefix . 'local.png' ),
		)
	);
	$assert( $foreign && isset( $seen[ $foreign ] ), 'Occupy the original attachment ID.' );
	$neighbor_file = wp_upload_bits( $prefix . 'local.png', null, file_get_contents( ABSPATH . WPINC . '/images/w-logo-gray-white-bg.png' ) );
	$assert( ! $neighbor_file['error'] && update_attached_file( $foreign, $neighbor_file['file'] ), 'The original ID points to another legitimate local photo.' );
	wp_update_attachment_metadata( $foreign, wp_generate_attachment_metadata( $foreign, $neighbor_file['file'] ) );
	$assert( wp_get_attachment_url( $foreign ) === $neighbor_file['url'], 'The other photo has a usable local URL.' );
	$class = Catalog::all()['image'][0];
	$attrs = array(
		'widgetClass' => $class,
		'widgetData'  => array(
			'image'          => $foreign,
			'image_fallback' => $media,
			'title'          => 'Lookout ' . $foreign,
			'url'            => '/trail/?walk=' . $foreign,
			'size'           => 'full',
		),
	);
	$plain = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Harbour ' . $foreign . ' / 旅</p>' );
	$body  = get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' ) . $plain .
		get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' );
	$file  = $item( $foreign, 'coast' );
	$from  = $foreign + 2;

	// Articles before the image, including an edit between insertion and backfill.
	$first   = $item( $from, 'first', $body );
	$batch   = $import( $first . $item( $from + 1, 'stale', $body ) . $file );
	$local   = $batch[ $foreign ] ?? 0;
	$article = $batch[ $from ] ?? 0;
	$assert( $local && $local !== $foreign && 'attachment' === get_post_type( $local ), 'The real importer maps the occupied ID.' );
	$assert( $article && isset( $seen[ $article ] ) && isset( $seen[ $local ] ), 'Record the two genuine insertions.' );
	$content = $read( $article );
	$assert( array( $local, $local ) === $ids( $content ), 'Named and generic blocks resolve the imported file.' );
	$assert( false !== strpos( $content, $plain ) && false !== strpos( $content, '/trail/?walk=' . $foreign ), 'Adjacent text, numbers and destinations survive.' );
	$assert( false !== strpos( $content, wp_get_attachment_url( $local ) ) && false === strpos( $content, $prefix . 'local.png' ), 'The public copy points to the imported file.' );
	$stale = $read( $batch[ $from + 1 ] );
	$assert( 0 === strpos( $stale, 'Later edit ' ) && array( $foreign, $foreign ) === $ids( $stale ), 'The import cannot overwrite an intervening edit.' );

	// The same WXR attachment now resolves by title and date without downloading.
	$assert(
		$article === wp_update_post(
			wp_slash(
				array(
					'ID'           => $article,
					'post_content' => $body,
				)
			)
		),
		'Make a separate local choice on the first page.'
	);
	$retained = $read( $article );
	$again    = $import( $file . $first . $item( $from + 2, 'second', $body ) );
	$assert( $again[ $foreign ] === $local && $again[ $from ] === $article && 1 === $requests, 'The importer reused the earlier records.' );
	$assert( $retained === $read( $article ), 'A reused page keeps its local settings.' );
	$assert( array( $local, $local ) === $ids( $read( $again[ $from + 2 ] ) ), 'A new page can reference the reused attachment.' );

	$missing = $import( $item( $from + 3, 'unmapped', $body ) );
	$assert( array( $foreign, $foreign ) === $ids( $read( $missing[ $from + 3 ] ) ), 'No earlier map carries over into an import without the attachment.' );

	// Retest decisions at import_end when the importer has finished inserting pages.
	foreach ( array( 'read_post', 'edit_post', 'import' ) as $index => $capability ) {
		$attempts = 0;
		$deny     = static function ( $caps, $cap, $user, $args ) use ( $capability, $local, &$attempts ) {
			if ( $capability === $cap && doing_action( 'import_end' ) && ( 'read_post' !== $cap || $local === ( $args[0] ?? null ) ) ) {
				++$attempts;
				return array( 'do_not_allow' );
			}
			return $caps;
		};
		add_filter( 'map_meta_cap', $deny, PHP_INT_MAX, 4 );
		try {
			$old    = $from + 4 + $index;
			$denied = $import( $file . $item( $old, 'lost-' . $capability, $body ) );
			$assert( $attempts && array( $foreign, $foreign ) === $ids( $read( $denied[ $old ] ) ), 'Respect a withdrawn ' . $capability . ' permission.' );
		} finally {
			remove_filter( 'map_meta_cap', $deny, PHP_INT_MAX );
		}
	}

	$user     = get_current_user_id();
	$sign_out = static function () {
		wp_set_current_user( 0 );
	};
	add_action( 'import_end', $sign_out, 1 );
	try {
		$changed = $import( $file . $item( $from + 7, 'changed-user', $body ) );
		$assert( ! get_current_user_id(), 'The importer never restores an earlier account.' );
	} finally {
		remove_action( 'import_end', $sign_out, 1 );
		wp_set_current_user( $user );
	}
	$assert( array( $foreign, $foreign ) === $ids( $read( $changed[ $from + 7 ] ) ), 'Do not change a post after the importing account changed.' );

	$resumed = $import( $file . $item( $from + 8, 'resumed', $body ) );
	$assert( array( $local, $local ) === $ids( $read( $resumed[ $from + 8 ] ) ) && 1 === $requests, 'A new import can resume without earlier hooks or extra downloads.' );

	// In 1.67 a generic block could be saved while the Image widget was
	// inactive. Its source flag described that installation, not this one.
	$marked  = get_comment_delimited_block_content( Blocks::LEGACY, array( 'widgetNotFound' => true ) + $attrs, '' );
	$batch   = $import( $file . $item( $from + 16, 'inactive', $marked ) );
	$content = $read( $batch[ $from + 16 ] );
	$stored  = parse_blocks( $content )[0];
	$assert( array( $local ) === $ids( $content ) && true === $stored['attrs']['widgetNotFound'], 'Preserve the old missing-widget flag while matching the built-in Image selection.' );
	foreach ( array( $stored['innerHTML'], do_blocks( $content ) ) as $rendered ) {
		$assert( false !== strpos( $rendered, wp_get_attachment_url( $local ) ) && false === strpos( $rendered, $neighbor_file['url'] ), 'Both live and saved images use the imported file, never the other photo.' );
	}

	// A literal gallery in prose and an adjacent native Shortcode block are
	// not attachment selectors, even if their numbers occur in this import.
	$gallery  = '[gallery ids="' . $foreign . '"]';
	$editor   = array(
		'widgetClass' => Catalog::all()['editor'][0],
		'widgetData'  => array( 'text' => $gallery . "\n\n[" . $gallery . ']' ),
	);
	$native   = get_comment_delimited_block_content( 'core/shortcode', array(), $gallery );
	$prose    = get_comment_delimited_block_content( Blocks::LEGACY, $editor, '' ) . $native;
	$batch    = $import( $file . $item( $from + 15, 'gallery', $prose ) );
	$content  = $read( $batch[ $from + 15 ] );
	$controls = parse_blocks( $content );
	$assert( $local === $batch[ $foreign ] && $editor['widgetData']['text'] === $controls[0]['attrs']['widgetData']['text'], 'An imported photo does not rewrite authored galleries or escaped examples.' );
	$assert( false !== strpos( $content, $native ), 'The neighboring native Shortcode block keeps its authored numbers.' );

	// The importer screen defaults to replacing the source domain. A native
	// image changes once before insertion and again in the SQL backfill.
	$origin   = 'https://example.invalid/old-site';
	$neighbor = $origin . '/images/' . $prefix . 'near.png';
	$media    = $neighbor;
	$second   = $item( $foreign + 1, 'near' );
	$media    = $origin . '/images/' . $prefix . 'moved.png';
	$moved    = str_replace( $attrs['widgetData']['image_fallback'], $media, $body );
	$native   = static function ( $src ) {
		return get_comment_delimited_block_content( 'core/image', array(), '<figure class="wp-block-image"><img alt="" src="' . $src . '"></figure>' );
	};
	$combo    = $native( $media ) . $moved . $native( $neighbor );
	$transfer = $import(
		$item( $from + 9, 'moved', $combo ) . $item( $from + 10, 'moved-stale', $combo ) .
		$item( $foreign, 'moved-image' ) . $second,
		$origin
	);
	$leading  = $transfer[ $foreign ];
	$trailing = $transfer[ $foreign + 1 ];
	$content  = $read( $transfer[ $from + 9 ] );
	$stale    = $read( $transfer[ $from + 10 ] );
	$assert( $leading && $trailing && $leading !== $foreign && $leading !== $trailing, 'Both moved files arrived despite occupied IDs.' );
	$assert( array( $leading, $leading ) === $ids( $content ), 'Native and widget URL rewrites retain the imported widget selections.' );
	$assert( 0 === strpos( $content, $native( wp_get_attachment_url( $leading ) ) ) && false !== strpos( $content, $native( wp_get_attachment_url( $trailing ) ) ), 'Keep both native images exactly as WordPress rewrote them.' );
	$assert( 0 === strpos( $stale, 'Later edit ' ) && array( $foreign, $foreign ) === $ids( $stale ), 'URL replacements cannot excuse an unrelated text edit.' );
	$neighbor = null;

	// A page with no media still receives a public copy before WordPress adds
	// its post metadata. Check that first write as well as the completed import.
	$button   = Catalog::all()['button'][0];
	$choice   = array(
		'widgetClass' => $button,
		'widgetData'  => array(
			'text' => 'Harbour walk',
			'url'  => '/bay/',
		),
	);
	$buttons  = get_comment_delimited_block_content( Blocks::LEGACY, $choice, '' ) . $plain .
		get_comment_delimited_block_content( Catalog::block( $button ), $choice, '' );
	$profiles = array(
		'guest'  => array(
			'target' => 'content',
			'action' => 'disable_logged_out',
		),
		'anyone' => array(
			'target' => 'content',
			'action' => 'show',
		),
		'roles'  => array(
			'target'   => 'page',
			'action'   => 'show',
			'advanced' => array( 'user_roles' => array( 'editor' ) ),
		),
		'off'    => array( 'target' => 'none' ),
	);
	$items    = '';
	$source   = array();
	foreach ( $profiles as $key => $rule ) {
		$source[ $key ] = $from + 11 + count( $source );
		$pair           = '<wp:postmeta><wp:meta_key>siteorigin_premium_meta</wp:meta_key><wp:meta_value><![CDATA[' .
			maybe_serialize( array( 'toggle_visibility' => $rule ) ) . ']]></wp:meta_value></wp:postmeta>';
		$items         .= str_replace( '</item>', $pair . '</item>', $item( $source[ $key ], $key, $buttons ) );
	}
	$initial = array();
	$observe = static function ( $id, $old ) use ( &$initial, $read ) {
		$initial[ $old ] = $read( $id );
	};
	add_action( 'wp_import_insert_post', $observe, 20, 2 );
	try {
		$batch = $import( $items );
	} finally {
		remove_action( 'wp_import_insert_post', $observe, 20 );
	}
	foreach ( $source as $key => $old ) {
		$id       = $batch[ $old ];
		$expected = in_array( $key, array( 'guest', 'roles' ), true ) ? 0 : 2;
		foreach ( array( $initial[ $old ], $read( $id ) ) as $version ) {
			$blocks = parse_blocks( $version );
			$assert( $expected === substr_count( $blocks[0]['innerHTML'] . $blocks[2]['innerHTML'], 'Harbour walk' ), 'Use the imported document audience for both widget copies on ' . $key . '.' );
			$assert( false !== strpos( $version, $plain ) && 'Harbour walk' === $blocks[0]['attrs']['widgetData']['text'] && 'Harbour walk' === $blocks[2]['attrs']['widgetData']['text'], 'Keep both editable Buttons and their native neighbor on ' . $key . '.' );
		}
		$assert( ! metadata_exists( 'post', $id, '_sow_import_restricted' ), 'The provisional import decision stays in memory.' );
	}

	// Free an ID that the importer can retain. Only pages preceding the attachment
	// should need a second save. Exercise an otherwise empty map and a mixed map.
	foreach ( array( 'only', 'mixed' ) as $case ) {
		$late = wp_insert_attachment( array( 'post_title' => $prefix . $case . '-reserve' ) );
		$assert( $late && isset( $seen[ $late ] ) && wp_delete_attachment( $late, true ) && ! get_post( $late ), 'Reserve a genuinely vacant source ID.' );
		$media                        = home_url( '/' . $prefix . $case . '.png' );
		$choice                       = array(
			'widgetClass' => $class,
			'widgetData'  => array(
				'image' => $late,
				'size'  => 'full',
			),
		);
		$pair                         = get_comment_delimited_block_content( Blocks::LEGACY, $choice, '' ) . $plain .
			get_comment_delimited_block_content( Catalog::block( $class ), $choice, '' );
		$other                        = $choice;
		$other['widgetData']['image'] = $local;
		$other['widgetData']['title'] = (string) $late;
		$unrelated                    = get_comment_delimited_block_content( Blocks::LEGACY, $other, '' );
		$rows                         = ( 'mixed' === $case ? $file : '' ) .
			$item( $late + 2, $case . '-before', $pair . ( 'mixed' === $case ? $body : '' ) ) .
			$item( $late + 3, $case . '-unrelated', $unrelated ) .
			$item( $late + 5, $case . '-hidden', get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $pair ) ) .
			$item( $late, $case ) .
			$item( $late + 4, $case . '-after', $pair );
		$updates                      = array();
		$record                       = static function ( $id ) use ( &$updates ) {
			if ( doing_action( 'import_end' ) ) {
				$updates[ $id ] = ( $updates[ $id ] ?? 0 ) + 1;
			}
		};
		add_action( 'pre_post_update', $record );
		try {
			$batch = $import( $rows );
		} finally {
			remove_action( 'pre_post_update', $record );
		}
		$assert( $late === ( $batch[ $late ] ?? 0 ) && 'attachment' === get_post_type( $late ), 'The real importer retained the attachment ID.' );
		$before  = $batch[ $late + 2 ];
		$ignore  = $batch[ $late + 3 ];
		$after   = $batch[ $late + 4 ];
		$hidden  = $batch[ $late + 5 ];
		$address = wp_get_attachment_url( $late );
		$assert( $address && 2 === substr_count( $read( $before ), $address ), 'Restore the two early copies when an image arrives later under its original ID.' );
		$assert( 2 === substr_count( $read( $after ), $address ), 'Pages inserted after the attachment already have their images.' );
		$assert( 1 === ( $updates[ $before ] ?? 0 ) && ! isset( $updates[ $after ] ) && ! isset( $updates[ $ignore ] ), 'One write to the early page only. A title with the same number is not a media selection.' );
		$assert( ! isset( $updates[ $hidden ] ) && false === strpos( $read( $hidden ), $address ) && array( $late, $late ) === $ids( $read( $hidden ) ), 'Hidden images retain their IDs without a new copy or post update.' );
		if ( 'mixed' === $case ) {
			$assert( array( $late, $late, $local, $local ) === $ids( $read( $before ) ), 'Refresh late images and changed IDs in one post update.' );
		}
	}
	require __DIR__ . '/fixtures/wordpress-importer-links.php';
	require __DIR__ . '/fixtures/wordpress-importer-queries.php';
	require __DIR__ . '/fixtures/wordpress-importer-author.php';
	require __DIR__ . '/fixtures/wordpress-importer-patterns.php';
} finally {
	remove_action( 'wp_import_insert_post', $edit, 20 );
	remove_action( 'wp_insert_post', $capture );
	remove_action( 'add_attachment', $capture );
	remove_filter( 'pre_wp_mail', '__return_false' );
	remove_filter( 'pre_http_request', $stream, PHP_INT_MAX );
	foreach ( array_reverse( $seen ) as $record ) {
		if ( 0 === strpos( get_post_field( 'post_title', $record, 'raw' ), $prefix ) ) {
			if ( 'attachment' === get_post_type( $record ) ) {
				wp_delete_attachment( $record, true );
			} else {
				wp_delete_post( $record, true );
			}
		}
	}
}
WP_CLI::success( $count . ' WordPress Importer checks passed.' );
