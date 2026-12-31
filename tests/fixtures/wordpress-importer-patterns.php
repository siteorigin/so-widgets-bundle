<?php
/** Use a real WordPress XML import to move a pattern and the page linked by its Button. */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\PatternChecklist;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $prefix, $item, $import, $assert, $read, &$seen, &$media ) {
	$review = new PatternChecklist();
	$review->source( 72, 80, false, array( 73 ) );
	$review->source( 73, 74, true, array() );
	$review->source( 74, 75, false, array() );
	$review->source( 76, 76, true, array() );
	$review->source( 77, 78, false, array( 78 ) );
	$review->source( 78, 79, false, array( 77 ) );
	$references = array(
		91 => array( 74, 76, 77, 78, 79 ),
		92 => array( 72, 72 ),
		93 => array( 73 ),
	);
	$assert( array( 92, 93 ) === $review->affected( $references ), 'Only link new hosts with a moved widget pattern or its wrapper.' );
	$assert( ! $review->affected( array_slice( $references, 0, 1 ) ), 'Unchanged, omitted, native and cyclic patterns alone need no widget notice.' );
	$ids = array();
	foreach ( array( 'leaf', 'group', 'article', 'page', 'plain', 'draft', 'locked', 'loop', 'edited', 'extra', 'later' ) as $key ) {
		$id = wp_insert_post(
			array(
				'post_type'    => in_array( $key, array( 'article', 'page', 'extra', 'later' ), true ) ? 'page' : 'wp_block',
				'post_status'  => 'publish',
				'post_title'   => $prefix . 'existing-' . $key,
				'post_content' => 'Keep local ' . $key,
			)
		);
		$assert( $id && isset( $seen[ $id ] ), 'Reserve the existing pattern or page.' );
		$ids[ $key ] = $id;
	}

	$ref     = static function ( $id ) {
		return '<!-- wp:block {"ref":' . $id . '} /-->';
	};
	$button  = static function ( $name ) use ( $ids ) {
		return get_comment_delimited_block_content(
			$name,
			array(
				'widgetClass' => Catalog::all()['button'][0],
				'widgetData'  => array(
					'text' => 'Read article ' . $ids['article'],
					'url'  => 'post: ' . $ids['article'],
				),
			),
			''
		);
	};
	$codes   = static function ( $body ) {
		$numbers = array();
		foreach ( BlockContent::referencesIn( $body ) as $entry ) {
			$numbers[] = $entry['attrs']['ref'] ?? null;
		}
		return $numbers;
	};
	$first   = $button( Blocks::LEGACY );
	$second  = $button( Catalog::block( Catalog::all()['button'][0] ) );
	$example = '<!-- wp:code --><pre>' . $ref( $ids['leaf'] ) . '</pre><!-- /wp:code -->';
	$details = '<!-- wp:block {"content":{"Name":{"content":"Section ' . $ids['group'] . '"}},"ref":' . $ids['group'] . '} /-->';
	$origin  = 'https://example.invalid/old-patterns';
	$media   = $origin . '/images/' . $prefix . 'woodland.png';
	$photo   = max( $ids ) + 204;
	$image   = static function ( string $src ) {
		return get_comment_delimited_block_content( 'core/image', array(), '<figure class="wp-block-image"><img alt="" src="' . $src . '"></figure>' );
	};
	$native  = $image( $media );
	$main    = $native . get_comment_delimited_block_content( 'core/group', array(), $ref( $ids['group'] ) . $details ) . $example;
	$held    = $ref( $ids['plain'] ) . $ref( $ids['draft'] ) . $ref( $ids['locked'] ) . $ref( $ids['loop'] ) . $ref( $ids['edited'] );
	$draft   = $item( $ids['draft'], 'draft-pattern', $first, 'wp_block' );
	$locked  = $item( $ids['locked'], 'locked-pattern', $second, 'wp_block' );
	$batch   = $item( $ids['page'], 'pattern-user', $main ) .
		$item( $ids['later'], 'another-editor', $main ) .
		$item( $ids['extra'], 'other-user', $held ) .
		$item( $ids['leaf'], 'pattern-leaf', $native . $first, 'wp_block' ) .
		$item( $ids['group'], 'pattern-pair', $native . $second . $ref( $ids['leaf'] ), 'wp_block' ) .
		$item( $ids['plain'], 'pattern-plain', '<p>Original native text</p>', 'wp_block' ) .
		str_replace( '<wp:status>publish', '<wp:status>draft', $draft ) .
		str_replace( '<wp:post_password/>', '<wp:post_password>0</wp:post_password>', $locked ) .
		$item( $ids['loop'], 'pattern-loop', $first . $ref( $ids['loop'] ), 'wp_block' ) .
		$item( $ids['edited'], 'pattern-edit', $first, 'wp_block' ) .
		$item( $ids['article'], 'pattern-article', '<p>Article destination</p>' ) .
		$item( $photo, 'pattern-cover' );

	$updates  = array();
	$prior    = array();
	$inserted = static function ( $id, $old ) use ( $read, $ids, &$prior ) {
		$prior[ $old ] = $read( $id );
		if ( (int) $old === $ids['later'] ) {
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => 'Later edit ' . $prior[ $old ],
					)
				)
			);
		} elseif ( (int) $old === $ids['edited'] ) {
			wp_update_post(
				array(
					'ID'           => $id,
					'post_content' => 'An independent edit',
				)
			);
		}
	};
	$saved    = static function ( $id ) use ( &$updates ) {
		if ( doing_action( 'import_end' ) ) {
			$updates[ $id ] = ( $updates[ $id ] ?? 0 ) + 1;
		}
	};
	add_action( 'wp_import_insert_post', $inserted, 30, 2 );
	add_action( 'post_updated', $saved );
	$callbacks = array();
	$observed  = array();
	foreach ( array( 5, 20, 21 ) as $priority ) {
		$callbacks[ $priority ] = static function () use ( &$observed, $priority ) {
			$observed[] = $priority;
		};
		add_action( 'import_end', $callbacks[ $priority ], $priority );
	}
	try {
		$map = $import( $batch, $origin );
	} finally {
		remove_action( 'wp_import_insert_post', $inserted, 30 );
		remove_action( 'post_updated', $saved );
		foreach ( $callbacks as $priority => $callback ) {
			remove_action( 'import_end', $callback, $priority );
		}
	}
	$assert( array_keys( $callbacks ) === $observed, 'Other importers still receive every import_end priority.' );
	foreach ( $ids as $key => $source ) {
		$assert( ! empty( $map[ $source ] ) && $source !== $map[ $source ] && 'Keep local ' . $key === $read( $source ), 'The importer must not overwrite the local ' . $key . '.' );
	}
	$page     = $read( $map[ $ids['page'] ] );
	$group    = $map[ $ids['group'] ];
	$leaf     = $map[ $ids['leaf'] ];
	$picture  = $image( wp_get_attachment_url( $map[ $photo ] ) );
	$before   = $prior[ $ids['page'] ];
	$rest     = substr( $before, strpos( $before, '<!-- wp:group' ) );
	$expected = $picture . str_replace( '"ref":' . $ids['group'], '"ref":' . $group, $rest );
	$assert( $page === $expected, 'Preserve the imported photo, override and example, changing only the two group references.' );
	$assert( 'Later edit ' . $picture . $rest === $read( $map[ $ids['later'] ] ), 'An image substitution cannot excuse an independent page edit.' );
	$assert( array( $leaf ) === $codes( $read( $group ) ), 'A pattern can refer to a previously imported child.' );
	foreach ( array( $group, $leaf ) as $owner ) {
		$assert( 0 === strpos( $read( $owner ), $picture ), 'Keep the native photo when updating a pattern with a Button.' );
		$tokens = iterator_to_array( BlockContent::tokens( $read( $owner ) ) );
		$assert( 1 === count( $tokens ) && 'post: ' . $map[ $ids['article'] ] === $tokens[0]['attrs']['widgetData']['url'], 'The Button in the pattern must select the new destination.' );
	}
	if ( ! is_callable( array( 'SiteOrigin\Panels\ImportedMedia', 'register' ) ) ) {
		$assert( 1 === ( $updates[ $group ] ?? 0 ), 'Combine the Button and child pattern changes into one update.' );
	}
	$assert( $prior[ $ids['extra'] ] === $read( $map[ $ids['extra'] ] ), 'Skip native, draft, password, recursive and independently changed patterns.' );
	$assert( 'An independent edit' === $read( $map[ $ids['edited'] ] ), 'The original importer must not erase a later edit.' );
	$assert( 1 === ( $updates[ $map[ $ids['page'] ] ] ?? 0 ), 'Resolve both references in a single save.' );
} )();
