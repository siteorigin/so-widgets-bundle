<?php
/** Select Content stores “post: ID”. A public copy needs the final permalink, too. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $prefix, $item, $import, $assert, $read, $foreign, $file, $local, &$seen ) {
	$class   = Catalog::all()['button'][0];
	$button  = static function ( $id ) use ( $class ) {
		$attrs = array(
			'widgetClass' => $class,
			'widgetData'  => array(
				'text' => 'Visit ' . $id,
				'url'  => 'post: ' . $id,
			),
		);
		return get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' ) .
			get_comment_delimited_block_content( 'core/paragraph', array(), '<p>post: ' . $id . '</p>' ) .
			get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' );
	};
	$cases   = array(
		'moved-first' => 'post',
		'moved-last'  => 'page',
		'same-first'  => 'page',
		'same-last'   => 'post',
	);
	$sources = array();
	foreach ( $cases as $case => $type ) {
		$id = wp_insert_post(
			array(
				'post_title'  => $prefix . 'neighbor-' . $case,
				'post_status' => 'publish',
				'post_type'   => $type,
			)
		);
		$assert( $id && isset( $seen[ $id ] ), 'Reserve a neighboring post.' );
		$sources[ $case ] = $id;
		if ( 0 === strpos( $case, 'same' ) ) {
			$assert( wp_delete_post( $id, true ) && ! get_post( $id ), 'The importer can retain this ID.' );
		}
	}

	$before = '';
	$after  = '';
	$hosts  = '';
	$pages  = array();
	$base   = max( $sources ) + 10;
	foreach ( $cases as $case => $type ) {
		$old         = $sources[ $case ];
		$destination = $item( $old, 'dest-' . $case, '<p>Destination</p>', $type );
		if ( '-first' === substr( $case, -6 ) ) {
			$before .= $destination;
		} else {
			$after .= $destination;
		}
		$pages[ $case ] = $base + count( $pages );
		$hosts         .= $item( $pages[ $case ], 'host-' . $case, $button( $old ) );
	}
	$updates = array();
	$updated = static function ( $id ) use ( &$updates ) {
		if ( doing_action( 'import_end' ) ) {
			$updates[ $id ] = ( $updates[ $id ] ?? 0 ) + 1;
		}
	};
	add_action( 'post_updated', $updated );
	try {
		$batch = $import( $before . $hosts . $after );
	} finally {
		remove_action( 'post_updated', $updated );
	}
	foreach ( $sources as $case => $old ) {
		$host   = $batch[ $pages[ $case ] ];
		$target = $batch[ $old ];
		$assert( ( 0 === strpos( $case, 'same' ) ) === ( $target === $old ), 'The intended page ID moved or stayed in place.' );
		$assert( ( 'same-first' === $case ? 0 : 1 ) === ( $updates[ $host ] ?? 0 ), 'One update for a changed or late destination only.' );
		$body   = $read( $host );
		$blocks = parse_blocks( $body );
		$assert( '<p>post: ' . $old . '</p>' === $blocks[1]['innerHTML'], 'Leave neighboring prose unchanged.' );
		foreach ( array( $blocks[0], $blocks[2] ) as $block ) {
			$instance = $block['attrs']['widgetData'];
			$assert( 'post: ' . $target === $instance['url'] && 'Visit ' . $old === $instance['text'], 'Only the selected URL changes.' );
			$link = 'href="' . esc_url( get_permalink( $target ) ) . '"';
			$assert( false !== strpos( $block['innerHTML'], $link ) && false !== strpos( render_block( $block ), $link ), 'The live and saved Button links reach the imported page.' );
		}
	}

	// The importer can return an existing destination on a later run. Its ID alone is not proof.
	$old    = $sources['moved-first'];
	$reused = $import(
		$item( $old, 'dest-moved-first', '<p>Destination</p>', 'post' ) .
		$item( $base + 10, 'host-reused', $button( $old ) )
	);
	$assert( $reused[ $old ] === $batch[ $old ], 'WordPress matched an existing local post.' );
	$blocks = parse_blocks( $read( $reused[ $base + 10 ] ) );
	$assert( 'post: ' . $old === $blocks[0]['attrs']['widgetData']['url'], 'Do not guess a link from a reused article.' );

	// Recheck target access once the post save filters have run.
	$target   = 0;
	$observed = 0;
	$remember = static function ( $id, $from ) use ( $old, &$target ) {
		if ( $old === (int) $from ) {
			$target = $id;
		}
	};
	$deny     = static function ( $caps, $cap, $user, $args ) use ( &$target, &$observed ) {
		if ( 'read_post' === $cap && $target && $target === ( $args[0] ?? null ) && doing_action( 'import_end' ) && ++$observed > 1 ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	};
	add_action( 'wp_import_insert_post', $remember, 20, 2 );
	add_filter( 'map_meta_cap', $deny, PHP_INT_MAX, 4 );
	try {
		$denied = $import( $item( $old, 'new-destination', '<p>Temporary destination</p>' ) . $item( $base + 11, 'denied-host', $button( $old ) ) );
	} finally {
		remove_action( 'wp_import_insert_post', $remember, 20 );
		remove_filter( 'map_meta_cap', $deny, PHP_INT_MAX );
	}
	$blocks = parse_blocks( $read( $denied[ $base + 11 ] ) );
	$assert( $observed > 1 && 'post: ' . $old === $blocks[0]['attrs']['widgetData']['url'], 'A withdrawn target permission must prevent the final update.' );

	// All bundled Link controls, including nested Buttons, on the same page
	// as a remapped image. The second Button Grid URL is an ordinary path.
	$paths    = array(
		'button-grid'    => array( 'buttons.0.widget.url' ),
		'cta'            => array( 'button.url' ),
		'features'       => array( 'features.0.more_url' ),
		'google-map'     => array( 'settings.destination_url' ),
		'headline'       => array( 'headline.destination_url', 'sub_headline.destination_url' ),
		'hero'           => array( 'frames.0.buttons.0.button.url', 'frames.0.background.url' ),
		'icon'           => array( 'url' ),
		'image-grid'     => array( 'images.0.url' ),
		'image'          => array( 'url' ),
		'layout-slider'  => array( 'frames.0.background.url' ),
		'lottie-player'  => array( 'url' ),
		'price-table'    => array( 'columns.0.url' ),
		'simple-masonry' => array( 'items.0.url' ),
		'slider'         => array( 'frames.0.url' ),
	);
	$examples = ( static function () {
		return require dirname( __DIR__ ) . '/examples.php';
	} )();
	$address  = '/trip/?ref=' . $old;
	$examples['sow-button-grid']['buttons'][1]['widget']['url'] = $address;
	$examples['sow-image']['image']                             = $foreign;
	$examples['sow-hero']['frames'][0]['content']               = '<p>[buttons]</p>';
	$examples['sow-layout-slider']['frames'][0]['background']['image_fallback'] = '/coast.jpg';
	$body = '';
	foreach ( $paths as $slug => $fields ) {
		list( $widget, $id_base ) = Catalog::all()[ $slug ];
		$data                     = $examples[ $id_base ];
		foreach ( $fields as $field ) {
			$current = &$data;
			foreach ( explode( '.', $field ) as $step ) {
				$current = &$current[ $step ];
			}
			$current = 'post: ' . $old;
			unset( $current );
		}
		$body .= get_comment_delimited_block_content(
			Catalog::block( $widget ),
			array(
				'widgetClass' => $widget,
				'widgetData'  => $data,
			),
			''
		);
	}
	$batch  = $import( $item( $base + 20, 'linked-widgets', $body ) . $file . $item( $old, 'new-walk', '<p>New walk</p>' ) );
	$blocks = parse_blocks( $read( $batch[ $base + 20 ] ) );
	$assert( count( $blocks ) === count( $paths ) && $batch[ $old ] !== $old, 'Move the selected page and preserve all the linked widgets.' );
	$address_new = esc_url( get_permalink( $batch[ $old ] ) );
	$address_old = esc_url( get_permalink( $old ) );
	foreach ( array_keys( $paths ) as $index => $slug ) {
		$block = $blocks[ $index ];
		$data  = $block['attrs']['widgetData'];
		foreach ( $paths[ $slug ] as $field ) {
			$value = $data;
			foreach ( explode( '.', $field ) as $step ) {
				$value = $value[ $step ];
			}
			$assert( 'post: ' . $batch[ $old ] === $value, 'Move the declared Link setting ' . $slug . '.' . $field );
		}
		foreach ( array( $block['innerHTML'], render_block( $block ) ) as $markup ) {
			$assert( false !== strpos( $markup, $address_new ) && false === strpos( $markup, $address_old ), 'Match the chosen destination in both copies of ' . $slug . '.' );
		}
		if ( 'button-grid' === $slug ) {
			$assert( $address === $data['buttons'][1]['widget']['url'], 'An ordinary path keeps its numeric query argument.' );
		}
		if ( 'image' === $slug ) {
			$assert( $local === $data['image'], 'Map the image and link independently.' );
		}
	}
} )();
