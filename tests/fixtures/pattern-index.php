<?php
/** Saved synced patterns are separate documents, not additional editor markup. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Indexing;
use SiteOrigin\Widgets\IndexPatterns;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$records = array();
	$insert  = static function ( $body, $settings = array() ) use ( &$records, $check ) {
		$id = wp_insert_post(
			wp_slash(
				(array) $settings + array(
					'post_title'   => 'Shared trails',
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_content' => $body,
				)
			)
		);
		$check( $id > 0, 'Save the synced pattern sample.' );
		$records[] = $id;
		return $id;
	};
	$ref     = static function ( $id, $attrs = array() ) {
		return get_comment_delimited_block_content( 'core/block', array( 'ref' => $id ) + $attrs, '' );
	};
	$image   = static function ( $url ) {
		$class = Catalog::all()['image'][0];
		return get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass'  => $class,
				'widgetData'   => array(
					'image_fallback' => $url,
					'alt'            => 'Eastern shore',
				),
				'widgetMarkup' => '<p>Old data</p>',
			),
			''
		);
	};
	$text    = get_comment_delimited_block_content(
		'core/paragraph',
		array(
			'metadata' => array(
				'name'     => 'Region',
				'bindings' => array( '__default' => array( 'source' => 'core/pattern-overrides' ) ),
			),
		),
		'<p>River district</p>'
	);
	$hidden  = static function ( $body ) {
		return get_comment_delimited_block_content(
			'core/group',
			array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
			'<div class="wp-block-group">' . $body . '</div>'
		);
	};
	$path    = home_url( '/estuary.png' );
	$canal   = home_url( '/canal.png' );
	$private = home_url( '/crossing.png' );
	$photo   = get_comment_delimited_block_content( 'core/image', array(), '<figure><img src="' . esc_url( $canal ) . '" alt="Towpath"></figure>' );
	$dynamic = get_comment_delimited_block_content( 'sowb-test/counter', array(), '' );
	$calls   = 0;
	$action  = static function () use ( &$calls ) {
		++$calls;
		return 'Dynamic content';
	};
	try {
		$pattern   = $insert( $text . $dynamic . $photo . $image( $path ) . $hidden( $image( $private ) ) );
		$nested    = $insert( $ref( $pattern ) );
		$untouched = $ref( $insert( $text ) );
		$closed    = $insert( $image( $private ) );
		$draft     = $insert( $image( $private ), array( 'post_status' => 'draft' ) );
		$locked    = $insert( $image( $private ), array( 'post_password' => 'pattern-test' ) );
		update_post_meta(
			$closed,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'content',
					'action' => 'hide',
				),
			)
		);
		$one   = $ref( $pattern, array( 'content' => array( 'Region' => array( 'content' => 'Mountain pass' ) ) ) );
		$body  = '<p>River start</p>' . $one . $ref( $nested ) . $hidden( $ref( $pattern ) ) .
			$ref( $draft ) . $ref( $locked ) . $ref( $closed ) . $untouched . '<p>River end</p>';
		$id    = $insert( $body, array( 'post_type' => 'page' ) );
		$saved = get_post_field( 'post_content', $pattern, 'raw' );
		$page  = get_post( $id );
		register_block_type( 'sowb-test/counter', array( 'render_callback' => $action ) );
		foreach ( array( 'block', 'core/block' ) as $spelling ) {
			$reference = "<!--\n\twp:$spelling\n" . wp_json_encode( array( 'ref' => $pattern ) ) . "\r\n/-->";
			$check( IndexPatterns::possible( $reference ) && substr_count( Indexing::content( $reference ), 'Eastern shore' ) === 1, 'Multiline pattern delimiters including explicit core namespace.' );
			$alternate = $insert( $reference, array( 'post_type' => 'page' ) );
			$check( count( Indexing::entries( array(), $alternate ) ) === 2, 'Sitemap images for a page containing only a multiline pattern.' );
			$entry = Indexing::remember(
				array(
					'loc'    => get_permalink( $alternate ),
					'images' => array(),
				),
				$alternate
			);
			$check( count( Indexing::listings( array( $entry ) )[0]['images'] ) === 2, 'AIOSEO includes multiline pattern candidates during bulk lookup.' );
		}
		$check( ! IndexPatterns::possible( '<!-- wp:blockquote {"text":"block"} /-->' ), 'A longer block name cannot match a synced pattern.' );
		$result = Indexing::content( $page->post_content, $page );
		$check( substr_count( $result, 'Eastern shore' ) === 2 && substr_count( $result, 'Towpath' ) === 2, 'A shared pattern can be used repeatedly through different parents.' );
		$check( substr_count( $result, 'Mountain pass' ) === 1 && substr_count( $result, 'River district' ) === 1, 'Pattern text bindings apply to an individual occurrence.' );
		$check( strpos( $result, 'Old data' ) === false && strpos( $result, $private ) === false, 'Use current public settings without protected or stale markup.' );
		$check( strpos( $result, '<p>River start</p>' ) === 0 && substr( $result, -16 ) === '<p>River end</p>', 'Text around a synced pattern is byte-preserved.' );
		$check( strpos( $result, $untouched ) !== false && Indexing::content( $untouched ) === $untouched, 'An unrelated pattern retains its original reference.' );
		$ids = array( $path, $canal );
		$check( array_diff( wp_list_pluck( Indexing::entries( array(), $id ), 'src' ), $ids ) === array(), 'Restricted and unpublished patterns do not contribute image URLs.' );
		$check( count( Indexing::entries( array(), $id ) ) === 2, 'Native widget and static sibling sources appear once each.' );
		$xml = Indexing::xmlImages( '<url>', $page );
		$check( substr_count( $xml, $path ) === 1 && substr_count( $xml, $canal ) === 1 && strpos( $xml, $private ) === false, 'SEOPress receives active pattern images, without duplicates.' );
		$check( count( Indexing::images( array(), $page ) ) === 2, 'Partial provider scans can use a reference-only page.' );
		$entry = array(
			'loc'    => get_permalink( $id ),
			'images' => array( array( 'image:loc' => $private ) ),
		);
		$batch = Indexing::listings( array( Indexing::remember( $entry, $id ) ) );
		$check( count( $batch[0]['images'] ) === 2 && ! in_array( $private, wp_list_pluck( $batch[0]['images'], 'image:loc' ), true ), 'A stale cache entry is replaced at sitemap time.' );
		$check( $calls === 0, 'Indexing static siblings does not invoke a dynamic block callback.' );
		$check( get_post_field( 'post_content', $pattern, 'raw' ) === $saved && get_post_field( 'post_content', $id, 'raw' ) === $page->post_content, 'Indexing cannot update a pattern or its host page.' );
		$cycle = $insert( $image( $canal ) );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $cycle,
					'post_content' => $image( $canal ) . $ref( $cycle ),
				)
			)
		);
		$check( substr_count( Indexing::content( $ref( $cycle ) . $ref( $cycle ) ), 'Eastern shore' ) === 2, 'A circular path is bounded without dropping a repeated sibling.' );
		$check( substr_count( IndexPatterns::view( str_repeat( $ref( $cycle ), 257 ), false )->body, 'wp:sowb/' ) === 256, 'Bound the total references considered in one analysis.' );
		$bad = $ref( (string) $pattern ) . $ref( $id ) . $ref( -1 );
		$check( Indexing::content( $bad ) === $bad, 'Only positive integer references to published wp_block posts can be resolved.' );
		require __DIR__ . '/pattern-live.php';
		require __DIR__ . '/widget-excerpts.php';
		require __DIR__ . '/block-permissions.php';
		require __DIR__ . '/legacy-visibility.php';
		require __DIR__ . '/group-visibility.php';
		require __DIR__ . '/summary-source.php';
		require __DIR__ . '/shared-descriptions.php';
		require __DIR__ . '/shared-response.php';
		require __DIR__ . '/core-visibility.php';
		require __DIR__ . '/unavailable-provider.php';
	} finally {
		if ( WP_Block_Type_Registry::get_instance()->is_registered( 'sowb-test/counter' ) ) {
			unregister_block_type( 'sowb-test/counter' );
		}
		foreach ( array_reverse( $records ) as $id ) {
			wp_delete_post( $id, true );
		}
	}
} )();
