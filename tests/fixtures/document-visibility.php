<?php
/** An active block editor extension is not a grant on an independent source post. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $legacy, $target, $expect ) {
	if ( has_filter( 'siteorigin_premium_document_visible' ) || has_filter( 'siteorigin_premium_block_visible' ) ) {
		return;
	}
	$record          = get_post_meta( $target, 'siteorigin_premium_meta', true );
	$previous        = $GLOBALS['post'] ?? null;
	$had_post        = array_key_exists( 'post', $GLOBALS );
	$GLOBALS['post'] = get_post( $target );
	$group           = get_comment_delimited_block_content(
		'core/group',
		array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
		'<div class="wp-block-group">' . $legacy . '</div>'
	);
	$visible         = static function ( $body ) {
		return false !== strpos( do_blocks( $body ), 'Explore the coast' );
	};
	$allow           = static function ( $available, $document ) use ( $target ) {
		return $available && $document instanceof WP_Post && $target === $document->ID;
	};
	try {
		$expect( $visible( $legacy ), 'Begin with a public document.' );
		update_post_meta(
			$target,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'page',
					'action' => 'hide',
				),
			)
		);
		$expect( ! $visible( $legacy ), 'A hidden page retains its source rule without a provider.' );
		add_filter( 'siteorigin_premium_block_visible', '__return_true' );
		$expect( ! $visible( $legacy ), 'A block grant cannot grant access to its source document.' );
		remove_filter( 'siteorigin_premium_block_visible', '__return_true' );
		add_filter( 'siteorigin_premium_document_visible', $allow, 10, 2 );
		$expect( $visible( $legacy ), 'A document grant restores the public widget on that page.' );
		$expect( ! $visible( $group ), 'A document grant cannot open a conditional ancestor.' );
		remove_filter( 'siteorigin_premium_document_visible', $allow );
		$expect( ! $visible( $legacy ), 'A past live decision is not reused after a provider change.' );
	} finally {
		remove_filter( 'siteorigin_premium_block_visible', '__return_true' );
		remove_filter( 'siteorigin_premium_document_visible', $allow );
		update_post_meta( $target, 'siteorigin_premium_meta', $record );
		if ( $had_post ) {
			$GLOBALS['post'] = $previous;
		} else {
			unset( $GLOBALS['post'] );
		}
	}
} )();
