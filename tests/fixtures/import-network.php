<?php
/** Standalone WordPress Importer callbacks must stay on the originating site. */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImportedAuthor;
use SiteOrigin\Widgets\WordPressImport;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( false === has_action( 'import_start', array( WordPressImport::class, 'start' ) ) ) {
	return;
}

( static function () use ( $expect, $visit, $highest, $other, $main, $temp, $account ) {
	$asset = wp_insert_attachment(
		array(
			'post_title'     => 'Import sample',
			'post_status'    => 'inherit',
			'post_mime_type' => 'image/png',
			'guid'           => home_url( '/sowb-import-test.png' ),
		)
	);
	$expect( is_int( $asset ) && $asset > 0, 'Create the local attachment.' );
	$old    = $asset + 100;
	$class  = Catalog::all()['image'][0];
	$source = get_comment_delimited_block_content(
		Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => array( 'image' => $old ),
		),
		''
	);
	try {
		$write   = wp_slash(
			ImportedAuthor::mark(
				array(
					'ID'           => $asset,
					'post_content' => $source,
				)
			)
		);
		$matches = static function () use ( $write ) {
			return ImportedAuthor::matches( $write );
		};
		$expect( $matches() && ! $visit( $other, $matches ) && $matches(), 'The importer marker recognizes only the original site and switch stack.' );

		foreach ( array( 'site', 'account', 'attachment', 'conflict', 'nested' ) as $case ) {
			$id     = max( $highest(), $visit( $other, $highest ) ) + 5;
			$fields = array(
				'import_id'    => $id,
				'post_title'   => 'Import network ' . $case,
				'post_content' => $source,
				'post_author'  => $account,
				'post_status'  => 'draft',
				'post_type'    => 'page',
			);
			$state  = static function () use ( $id ) {
				global $wpdb;
				clean_post_cache( $id );
				return array(
					get_post_field( 'post_content', $id, 'raw' ),
					$wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_parent=%d AND post_type='revision'", $id ) ),
				);
			};
			$visit(
				$other,
				static function () use ( $fields, $expect, $id ) {
					$expect( $id === wp_insert_post( wp_slash( $fields ) ), 'Insert the same post ID on the other site.' );
				}
			);
			$remote = $visit( $other, $state );
			do_action( 'import_start' );
			$page = wp_insert_post( wp_slash( $fields ) );
			$expect( $page === $id, 'Insert the actual host.' );
			$before = $state();
			$file   = array(
				'post_type' => 'attachment',
				'post_id'   => $old,
			);
			do_action( 'wp_import_insert_post', $id, $id, $fields );
			apply_filters( 'wp_import_post_meta', array(), $asset, $file );
			if ( 'nested' === $case ) {
				do_action( 'import_start' );
				apply_filters( 'wp_import_post_meta', array(), $id, $file );
				do_action( 'import_end' );
			} elseif ( 'conflict' === $case ) {
				apply_filters( 'wp_import_post_meta', array(), $id, $file );
			}
			$changed   = false;
			$interrupt = static function ( $target ) use ( $id, $case, $other, $temp, &$changed ) {
				if ( $target === $id ) {
					$changed = true;
					if ( 'site' === $case ) {
						switch_to_blog( $other );
					} elseif ( 'account' === $case ) {
						wp_set_current_user( $temp );
					}
				}
			};
			$deny      = static function ( $caps, $cap, $user, $args ) use ( $asset, $case, &$changed ) {
				return 'attachment' === $case && $changed && 'read_post' === $cap && $asset === ( $args[0] ?? 0 ) ? array( 'do_not_allow' ) : $caps;
			};
			add_filter( 'map_meta_cap', $deny, PHP_INT_MAX, 4 );
			add_action( 'pre_post_update', $interrupt, 20 );
			try {
				do_action( 'import_end' );
				$expect( ( 'conflict' !== $case ) === $changed, 'Only an unambiguous mapping reaches the save.' );
				$expect( $main === get_current_blog_id() && ! ms_is_switched(), 'Restore the site after an interrupted import.' );
				$expect( ( 'account' === $case ? $temp : $account ) === get_current_user_id(), 'Never switch accounts back.' );
				$expect( $remote === $visit( $other, $state ), 'No post or revision changes on the neighboring site.' );
				$after = $state();
				if ( 'nested' === $case ) {
					$tokens = iterator_to_array( BlockContent::tokens( $after[0] ), false );
					$expect( $asset === $tokens[0]['attrs']['widgetData']['image'], 'The nested import has its own attachment map.' );
				} else {
					$expect( $before === $after, 'No post or revision changes after a switch or conflicting map.' );
				}
			} finally {
				remove_filter( 'map_meta_cap', $deny, PHP_INT_MAX );
				remove_action( 'pre_post_update', $interrupt, 20 );
				while ( ms_is_switched() ) {
					restore_current_blog();
				}
				wp_set_current_user( $account );
				wp_delete_post( $page, true );
			}
		}
	} finally {
		wp_delete_attachment( $asset, true );
	}
} )();
