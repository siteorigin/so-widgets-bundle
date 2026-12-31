<?php
/** The same selected IDs can be occupied on the destination before its WXR arrives. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $prefix, $item, $import, $read, $assert, &$seen ) {
	$old = array();
	foreach ( array( 'east', 'west', 'north', 'south', 'hidden' ) as $side ) {
		$id = wp_insert_post(
			array(
				'post_title'   => $prefix . 'existing-' . $side,
				'post_status'  => 'publish',
				'post_content' => '<p>Already present.</p>',
			)
		);
		$assert( $id && isset( $seen[ $id ] ), 'Allocate a local article for ' . $side . '.' );
		if ( 'north' === $side || 'south' === $side ) {
			$assert( wp_delete_post( $id, true ) && ! get_post( $id ), 'Free the ID for ' . $side . '.' );
		}
		$old[ $side ] = $id;
	}
	$article = static function ( $side ) use ( $old, $item ) {
		return $item( $old[ $side ], 'selected-' . $side, '<p>On the trail.</p>', 'post' );
	};
	$host    = max( $old ) + 100;
	$source  = static function ( $ids ) {
		$include = implode( ',', array( $ids['west'], $ids['north'], $ids['east'], $ids['south'] ) );
		return array(
			'blog'          => 'post_type=post&orderby=post__in&post__in=' . $include . '&additional=post__not_in%3D' . $ids['east'] . '%26order%3DASC',
			'post-carousel' => array(
				'orderby'      => 'post__in',
				'post__in'     => $include,
				'post__not_in' => (string) $ids['east'],
			),
			'recent-posts'  => array(
				'orderby'    => 'post__in',
				'post__in'   => array( $ids['west'], (string) $ids['north'], $ids['east'], $ids['south'] ),
				'additional' => array( 'post__not_in' => array( $ids['east'] ) ),
			),
		);
	};
	$block   = static function ( $slug, $query, $generic = false ) {
		$class = Catalog::all()[ $slug ][0];
		$field = 'recent-posts' === $slug ? 'recent_query' : 'posts';
		$data  = array( $field => $query );
		if ( 'blog' === $slug ) {
			$data['settings'] = array( 'content' => 'excerpt' );
		} elseif ( 'recent-posts' === $slug ) {
			$data['recent_settings'] = array( 'post_title' => true );
		}
		return get_comment_delimited_block_content(
			$generic ? 'sowb/widget-block' : Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $data,
			),
			''
		);
	};
	$body    = '';
	foreach ( $source( $old ) as $slug => $query ) {
		$body .= $block( $slug, $query ) . $block( $slug, $query, true );
	}
	$control   = array( 'post__in' => array( $old['east'], $old['hidden'], $old['west'] ) );
	$exclude   = array( 'post__not_in' => $old['east'] . ',' . $old['west'] );
	$localized = static function ( $ids ) {
		return wp_json_encode(
			array(
				'post__in' => array( $ids['west'], (string) $ids['east'], $ids['north'] ),
				'custom'   => '港の散歩 🚲 第４７章 \\u0047',
				'link'     => 'https://example.org/9/walks/',
			),
			JSON_PRETTY_PRINT
		);
	};
	$body     .= $block( 'blog', $control ) . $block( 'blog', $exclude ) . $block( 'blog', $localized( $old ) );
	$updates   = array();
	$count     = static function ( $id ) use ( &$updates ) {
		$updates[ $id ] = 1 + ( $updates[ $id ] ?? 0 );
	};
	$restrict  = static function ( $id, $source_id ) use ( $old ) {
		if ( (int) $source_id === $old['hidden'] ) {
			update_post_meta(
				$id,
				'siteorigin_premium_meta',
				array(
					'toggle_visibility' => array(
						'target' => 'page',
						'action' => 'hide',
					),
				)
			);
		}
	};
	add_action( 'wp_import_insert_post', $restrict, 20, 2 );
	add_action( 'post_updated', $count );
	try {
		$batch = $import(
			$article( 'east' ) . $article( 'north' ) .
			$item( $host, 'selector', $body ) .
			$item( $host + 1, 'same-id-selector', $block( 'blog', array( 'post__in' => $old['south'] ) ) ) .
			$article( 'west' ) . $article( 'south' ) . $article( 'hidden' )
		);
	} finally {
		remove_action( 'wp_import_insert_post', $restrict, 20 );
		remove_action( 'post_updated', $count );
	}
	$new = array();
	foreach ( $old as $side => $id ) {
		$new[ $side ] = $batch[ $id ];
		if ( 'north' === $side || 'south' === $side ) {
			$assert( $new[ $side ] === $id, 'An early or late available ID stays the same.' );
		} else {
			$assert( $new[ $side ] !== $id && '<p>Already present.</p>' === $read( $id ), 'The local article is unchanged.' );
		}
	}
	$assert( 1 === ( $updates[ $batch[ $host ] ] ?? 0 ) && empty( $updates[ $batch[ $host + 1 ] ] ), 'Change only the affected document, once.' );
	$blocks          = parse_blocks( $read( $batch[ $host ] ) );
	$position        = 0;
	$prior           = $GLOBALS['post'] ?? null;
	$GLOBALS['post'] = get_post( $batch[ $host ] );
	try {
		foreach ( $source( $new ) as $slug => $query ) {
			$key = 'recent-posts' === $slug ? 'recent_query' : 'posts';
			foreach ( array( 'named', 'generic' ) as $kind ) {
				$part  = $blocks[ $position++ ];
				$value = $part['attrs']['widgetData'][ $key ];
				$assert( $value === $query || ( is_string( $query ) && $value === str_replace( '&', '&amp;', $query ) ), 'Retain the selection representation in the ' . $kind . ' ' . $slug . ' block.' );
				$args = Queries::args( $value, false );
				$assert( array( $new['west'], $new['north'], $new['south'] ) === $args['post__in'], 'Apply the exclusion before the query in ' . $slug . '.' );
				$html = render_block( $part );
				$last = -1;
				foreach ( array( 'west', 'north', 'south' ) as $side ) {
					$at = strpos( $html, $prefix . 'selected-' . $side );
					$assert( false !== $at && $at > $last, 'Render the selected order in the ' . $kind . ' ' . $slug . ' block.' );
					$last = $at;
				}
				$assert( false === strpos( $html, $prefix . 'existing-' ) && false === strpos( $html, $prefix . 'selected-east' ), 'Omit the unrelated local titles and the excluded article.' );
			}
		}
	} finally {
		$GLOBALS['post'] = $prior;
	}
	$assert( $control === $blocks[6]['attrs']['widgetData']['posts'], 'A withheld destination prevents changing its entire selection.' );
	$assert( $new['east'] . ',' . $new['west'] === $blocks[7]['attrs']['widgetData']['posts']['post__not_in'], 'A stand-alone exclusion follows its imported posts.' );
	$assert( $localized( $new ) === $blocks[8]['attrs']['widgetData']['posts'], 'Preserve the exact escaped title and link in the JSON selection.' );

	// An unchanged, early destination is part of the final permission check too.
	$old['north'] = wp_insert_post(
		array(
			'post_title'  => $prefix . 'keep-permission',
			'post_status' => 'publish',
		)
	);
	$assert( $old['north'] && wp_delete_post( $old['north'], true ), 'Free a destination ID for the permission change.' );
	$reads  = 0;
	$deny   = static function ( $caps, $cap, $user, $args ) use ( &$reads, $old ) {
		if ( 'read_post' === $cap && $old['north'] === ( $args[0] ?? null ) && doing_action( 'import_end' ) && ++$reads > 1 ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	};
	$source = array( 'post__in' => array( $old['north'], $old['east'] ) );
	add_filter( 'map_meta_cap', $deny, PHP_INT_MAX, 4 );
	try {
		$denied = $import(
			$item( $old['north'], 'keep-north', '<p>Another article.</p>', 'post' ) .
			$item( $old['east'], 'move-east', '<p>Imported separately.</p>', 'post' ) .
			$item( $host + 200, 'last-minute', $block( 'blog', $source ) )
		);
	} finally {
		remove_filter( 'map_meta_cap', $deny, PHP_INT_MAX );
	}
	$blocks = parse_blocks( $read( $denied[ $host + 200 ] ) );
	$assert( $reads > 1 && $source === $blocks[0]['attrs']['widgetData']['posts'], 'A withdrawn permission on any member prevents a partial update.' );
} )();
