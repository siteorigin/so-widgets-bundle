<?php
/** Local file cleanup and rebuild receipts, before loading any second cache provider. */
defined( 'WP_CLI' ) && WP_CLI && defined( 'SOWB_LOCAL_CACHE_HANDLERS' ) || exit;

( static function () use ( $compat, $id, $name, $expect ) {
	global $wpdb;

	$key   = SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_OPTION;
	$limit = SiteOrigin_Widgets_Bundle_Compatibility::CLEARED_STYLESHEETS_LIMIT;
	$expect( 'siteorigin_widgets_cleared_stylesheets' === $key && 10000 === $limit, 'Keep the public receipt option and limit.' );
	$expect( null === get_option( $key, null ), 'Start with a disposable site without a live receipt.' );
	$expect( has_action( 'siteorigin_widgets_stylesheet_added', array( $compat, 'stylesheet_added' ) ) === 10, 'Support three write arguments.' );
	$expect( has_action( 'siteorigin_widgets_stylesheet_cleared', array( $compat, 'record_cleared_stylesheets' ) ) === 11, 'Record only after the provider returns.' );

	$root = trailingslashit( sys_get_temp_dir() ) . 'sowb-' . wp_generate_uuid4();
	$dir  = $root . '/siteorigin-widgets';
	$expect( mkdir( $root, 0700 ) && mkdir( $dir, 0700 ), 'Create isolated upload storage.' );
	$uploads  = static function ( $info ) use ( $root ) {
		$info['path']    = $root;
		$info['basedir'] = $root;
		$info['error']   = false;
		return $info;
	};
	$removed  = array();
	$observer = static function ( $files ) use ( &$removed ) {
		$removed[] = $files;
	};
	$blocked  = static function ( $path ) use ( $dir ) {
		return $dir . '/retained.css' === $path ? '' : $path;
	};
	$clear    = static function ( $deleted ) {
		do_action( 'siteorigin_widgets_stylesheet_cleared', $deleted );
		return SOWB_Cache_Observer::take();
	};
	$added    = static function ( $file, $written ) {
		do_action( 'siteorigin_widgets_stylesheet_added', $file, array(), $written );
		return SOWB_Cache_Observer::take();
	};
	$domain   = array(
		'minify' => array( 'css' ),
		'rocket' => array( null ),
	);
	$post     = array( 'rocket' => array( $id ) );
	$file     = $name . '.css';
	$other    = 'sow-testimonials-current-95af-' . $id . '.css';
	add_filter( 'upload_dir', $uploads, PHP_INT_MAX );
	add_filter( 'wp_delete_file', $blocked );
	add_action( 'siteorigin_widgets_stylesheet_cleared', $observer, 12 );
	try {
		$expect( $root === wp_get_upload_dir()['basedir'], 'Isolate the cache fixture.' );
		SiteOrigin_Widget::clear_file_cache( true );
		$expect( ! $removed && ! SOWB_Cache_Observer::take(), 'Empty directories cannot cause a site-wide purge.' );
		$expect( mkdir( $dir . '/folder.css', 0700 ), 'Prepare a non-file entry.' );
		foreach ( array( $file, $other, 'legacy.css', 'retained.css', 'unrelated.txt' ) as $item ) {
			$expect( 4 === file_put_contents( $dir . '/' . $item, '.a{}' ), 'Prepare a legacy entry.' );
			touch( $dir . '/' . $item, time() - 1209600 );
		}
		if ( function_exists( 'symlink' ) && '/' === DIRECTORY_SEPARATOR ) {
			$expect( symlink( $dir . '/unrelated.txt', $dir . '/alias.css' ), 'Prepare a symbolic link.' );
		}
		SiteOrigin_Widgets_Bundle::clear_file_cache();
		SiteOrigin_Widgets_Bundle::single()->clear_widget_cache( null, array( 'type' => 'plugin' ) );
		$expect( ! $removed && is_file( $dir . '/' . $file ) && ! SOWB_Cache_Observer::take(), 'Normal maintenance preserves an old rollback file.' );
		SiteOrigin\Widgets\CssMode::invalidate();
		$expect( array( array() ) === $removed && is_file( $dir . '/' . $file ) && $domain === SOWB_Cache_Observer::take(), 'Mode changes purge HTML and retain older files.' );
		$removed = array();
		SiteOrigin_Widget::clear_file_cache( true );
		$expect( 1 === count( $removed ) && $domain === SOWB_Cache_Observer::take(), 'One explicit cleanup invokes one domain purge.' );
		$expected = array( $file, $other, 'legacy.css' );
		$names    = $removed[0];
		sort( $expected );
		sort( $names );
		$expect( $expected === $names, 'Pass only the successful stylesheet basenames to observers.' );
		$expect( is_file( $dir . '/retained.css' ) && is_file( $dir . '/unrelated.txt' ) && is_dir( $dir . '/folder.css' ), 'Retain the failed deletion, unrelated files and directories.' );
		if ( function_exists( 'symlink' ) && '/' === DIRECTORY_SEPARATOR ) {
			$expect( is_link( $dir . '/alias.css' ), 'Preserve symbolic links.' );
		}
		SiteOrigin_Widget::clear_file_cache( true );
		$expect( 1 === count( $removed ) && ! SOWB_Cache_Observer::take(), 'No second purge when only unrelated or blocked files remain.' );
		$receipt = get_option( $key );
		$expect( 2 === count( $receipt ) && ! array_diff( $receipt, array( $file, $other ) ), 'Record the post-bound files for a complete purge.' );
		$expect( ! isset( wp_load_alloptions()[ $key ] ), 'Keep the list out of autoloaded options.' );

		$writes  = 0;
		$monitor = static function ( $value ) use ( &$writes ) {
			++$writes;
			return $value;
		};
		add_filter( 'pre_update_option_' . $key, $monitor );
		try {
			$expect( ! $added( $file, true ) && ! $added( 'widgets/' . $other, true ), 'An unchanged successful rebuild avoids a redundant post purge.' );
			$expect( $post === $added( 'sow-icon-fresh-' . $id . '.css', true ), 'Changed settings still purge the post.' );
			$expect( $post === $added( $name, true ), 'A handle alone cannot confirm a file rebuild.' );
			$expect( 2 === file_put_contents( $dir . '/' . $file, '.a' ), 'Simulate an incomplete file write.' );
			foreach ( array( false, null, 1, 'true' ) as $failed ) {
				$expect( $post === $added( $file, $failed ), 'Unknown and failed writes purge the post.' );
			}
			do_action( 'siteorigin_widgets_stylesheet_added', $file, array() );
			$expect( $post === SOWB_Cache_Observer::take(), 'Honor the original two-argument action.' );
			$compat->stylesheet_added( $file );
			$expect( $post === SOWB_Cache_Observer::take(), 'Public callback defaults cannot imply success.' );
			$expect( 0 === $writes && $receipt === get_option( $key ), 'A stylesheet write never edits the option.' );
		} finally {
			remove_filter( 'pre_update_option_' . $key, $monitor );
		}

		$new = 'sow-caption-new-' . $id . '.css';
		$clear( array( $new, $new, 'bare.css', null, array() ) );
		$expect( array( $new, $other ) === get_option( $key ), 'Merge fresh names first and remove entries that have returned to disk.' );
		$compat->record_cleared_stylesheets( array( $new ) );
		$expect( null === get_option( $key, null ), 'Consume a domain result at most once.' );
		$clear( array( $new ) );
		$compat->record_cleared_stylesheets();
		$expect( null === get_option( $key, null ), 'A direct callback with no prior clear cannot inherit a hook result.' );
		foreach ( array( false, null, 1 ) as $result ) {
			$clear( array( $new ) );
			SOWB_Cache_Observer::$domainResult = $result;
			$clear( array( $new ) );
			$expect( null === get_option( $key, null ) && $post === $added( $new, true ), 'An unconfirmed domain purge removes the stale receipt.' );
			SOWB_Cache_Observer::$domainResult = true;
		}

		// Existing and missing IDs must have the same bounded lookup cost.
		$missing = 1 + (int) $wpdb->get_var( "SELECT MAX(ID) FROM {$wpdb->posts}" );
		$files   = array( $new );
		for ( $i = 0; $i < $limit + 11; $i++ ) {
			$files[] = 'sow-icon-synthetic-' . ( $missing + $i ) . '.css';
		}
		$lookups = array();
		$observe = static function ( $sql ) use ( &$lookups, $wpdb ) {
			if ( false !== strpos( $sql, ' FROM ' . $wpdb->posts . ' ' ) ) {
				$lookups[] = preg_match( '/SELECT ID FROM .* WHERE ID IN \(([0-9, ]+)\)/', $sql, $ids ) ? count( explode( ',', $ids[1] ) ) : 0;
			}
			return $sql;
		};
		add_filter( 'query', $observe );
		$previous = wp_suspend_cache_addition( true );
		try {
			$clear( $files );
			$expect( array_fill( 0, 10, 1000 ) === $lookups, 'Read at most 10,000 distinct post IDs in 1,000-ID queries.' );
			$expect( array( $new ) === get_option( $key ), 'Keep only the one existing post even with cache additions suspended.' );
			$lookups = array();
			foreach ( $files as $number => $item ) {
				$files[ $number ] = 'sow-header-rebuild-' . $number . '-' . $id . '.css';
			}
			$clear( $files );
			$expect( array( 1 ) === $lookups, 'Look up an ID shared by many stylesheets only once.' );
			$expect( array_slice( $files, 0, $limit ) === get_option( $key ), 'Limit the option to 10,000 names in clear order.' );
		} finally {
			wp_suspend_cache_addition( $previous );
			remove_filter( 'query', $observe );
		}
	} finally {
		remove_action( 'siteorigin_widgets_stylesheet_cleared', $observer, 12 );
		remove_filter( 'upload_dir', $uploads, PHP_INT_MAX );
		remove_filter( 'wp_delete_file', $blocked );
		delete_option( $key );
		foreach ( new DirectoryIterator( $dir ) as $entry ) {
			if ( ! $entry->isDot() ) {
				if ( $entry->isLink() || $entry->isFile() ) {
					unlink( $entry->getPathname() );
				} else {
					rmdir( $entry->getPathname() );
				}
			}
		}
		rmdir( $dir );
		rmdir( $root );
	}
} )();
