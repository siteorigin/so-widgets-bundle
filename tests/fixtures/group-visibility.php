<?php
/** Excerpt collection flattens Group blocks before it asks WordPress to render their children. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $image, $path, $insert, $dynamic, $ref, &$calls ) {
	$paragraph  = static function ( $name ) {
		return get_comment_delimited_block_content( 'core/paragraph', array(), '<p>' . $name . '</p>' );
	};
	$group      = static function ( $text, $settings ) {
		return get_comment_delimited_block_content( 'core/group', array( 'siteoriginPremium' => $settings ), '<div class="wp-block-group">' . $text . '</div>' );
	};
	$left       = $paragraph( 'North pier' );
	$right      = $paragraph( 'South pier' );
	$inner      = $paragraph( 'Closed harbor' ) . $dynamic . $image( $path );
	$denied     = array( 'disable_row' => true );
	$protected  = $group( $group( $inner, array() ), $denied );
	$check_text = static function ( $output ) use ( $check ) {
		$north = strpos( $output, 'North pier' );
		$check( false !== $north && strpos( $output, 'South pier' ) > $north, 'The two visible paragraphs remain in their original order.' );
		$check( false === strpos( $output, 'Closed harbor' ) && false === strpos( $output, 'Dynamic content' ) && false === strpos( $output, 'Eastern shore' ), 'Plain text and dynamic widgets inside a restricted Group stay hidden.' );
	};
	$allow      = static function ( $names ) {
		return array_merge( $names, array( 'sowb-test/counter', 'core/block' ) );
	};
	add_filter( 'excerpt_allowed_blocks', $allow );
	$pages   = array();
	$record  = null;
	$capture = static function ( $parts, $article ) use ( &$pages, &$record ) {
		if ( $article instanceof WP_Post && $article->ID === $record && doing_filter( 'get_the_excerpt' ) ) {
			$pages = $parts;
		}
		return $parts;
	};
	add_filter( 'content_pagination', $capture, PHP_INT_MAX, 2 );
	try {
		$raw    = $left . $protected . $right;
		$record = $insert( $raw, array( 'post_type' => 'post' ) );
		$post   = get_post( $record );
		$calls  = 0;
		$check_text( do_blocks( $raw ) );
		$check( ! $calls, 'The denied Group terminates before children run.' );
		$parsed = parse_blocks( $protected )[0];
		$check( '' === ( new WP_Block( $parsed ) )->render() && ! $calls, 'A direct Group render cannot bypass the ancestor decision.' );
		$check_text( get_the_excerpt( $post ) );
		$check( $pages === array( $left . $right ) && ! $calls, 'The standard excerpt receives the exact public block bytes, without a hidden callback.' );
		$check( $post->post_content === get_post_field( 'post_content', $record, 'raw' ), 'Excerpt filtering preserves the caller and stored content.' );

		$shared  = $ref( $insert( $image( $path ) ) );
		$section = $group( $paragraph( 'Closed harbor' ) . $dynamic, $denied );
		$record  = $insert( $left . $section . $shared . $right, array( 'post_type' => 'post' ) );
		$calls   = 0;
		$check_text( wp_strip_all_tags( get_the_excerpt( $record ) ) );
		$check( $pages === array( $left . $shared . $right ) && ! $calls, 'An indirect widget document also keeps its public pattern reference intact.' );

		$split  = $group( $inner . '<!--nextpage-->' . $paragraph( 'Closed harbor' ) . $dynamic, $denied );
		$record = $insert( $left . $split . $right, array( 'post_type' => 'post' ) );
		$calls  = 0;
		get_the_excerpt( $record );
		$check( $pages === array( $left, $right ) && ! $calls, 'A Group spanning a page break leaves both surrounding pages intact.' );
		$generated = generate_postdata( get_post( $record ) );
		$check( $generated['pages'] === array( $left, $right ), 'A reader opening the second page cannot enter the middle of a hidden Group.' );

		$record                  = $insert( $left . $image( $path ) . $right, array( 'post_type' => 'post' ) );
		$projected               = get_post( $record );
		$projected->post_content = str_replace( 'siteoriginPremium', 'siteorigin\\u0050remium', $raw );
		$check_text( get_the_excerpt( $projected ) );
		$check( $pages === array( $left . $right ), 'A valid escaped settings key carries the same visibility.' );

		if ( ! shortcode_exists( 'toggle_visibility' ) ) {
			$opening                 = '[toggle_visibility action="disable_logged_out"]';
			$closing                 = '[/toggle_visibility]';
			$projected->post_content = $left . $opening . $inner . '<!--nextpage-->' . $paragraph( 'Closed harbor' ) . $closing . $right;
			$generated               = generate_postdata( $projected );
			$check( $generated['pages'] === array( $left, $right ), 'An unavailable shortcode provider does not expose content across a page break.' );
			$projected->post_content = $left . $opening . $inner . $closing . $right;
			$calls                   = 0;
			$check_text( get_the_excerpt( $projected ) );
			$check( ! $calls && $pages === array( $left . $right ), 'Without a provider, a hidden shortcode region never runs its widget or dynamic sibling.' );
			$last            = $GLOBALS['post'] ?? null;
			$had_post        = array_key_exists( 'post', $GLOBALS );
			$GLOBALS['post'] = $projected;
			try {
				$check_text( apply_filters( 'the_content', $projected->post_content ) );
				$check( ! $calls, 'Applying the_content directly cannot run a protected shortcode region.' );
			} finally {
				if ( $had_post ) {
					$GLOBALS['post'] = $last;
				} else {
					unset( $GLOBALS['post'] );
				}
			}
		}

		$open   = $group( $paragraph( 'Market open' ) . $image( $path ), array( 'disable_mobile' => true ) );
		$record = $insert( $left . $open, array( 'post_type' => 'post' ) );
		$check( false !== strpos( get_the_excerpt( $record ), 'Market open' ), 'Presentation settings do not change the excerpt audience.' );
	} finally {
		remove_filter( 'excerpt_allowed_blocks', $allow );
		remove_filter( 'content_pagination', $capture, PHP_INT_MAX );
	}
} )();
