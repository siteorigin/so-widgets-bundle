<?php
/** Reader-facing pattern checks share the isolated posts in pattern-index.php. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $insert, $ref, $hidden, $dynamic, $image, $path, &$calls ) {
	$raw      = '<p>Orchard route</p>' . $dynamic . $image( $path );
	$source   = $insert( $raw );
	$parent   = $insert( $ref( $source ) );
	$left     = '<p>Start the walk</p>';
	$right    = '<p>Finish the walk</p>';
	$around   = static function ( $body ) use ( $left, $right ) {
		return do_blocks( $left . $body . $right );
	};
	$open     = static function ( $html ) use ( $check, $left, $right ) {
		$check( strpos( $html, $left ) !== false && strpos( $html, $right ) !== false, 'Adjacent paragraphs remain visible outside the synced pattern.' );
		$check( substr_count( $html, 'Orchard route' ) === 1 && substr_count( $html, 'Dynamic content' ) === 1 && substr_count( $html, 'Eastern shore' ) === 1, 'A permitted pattern renders its ordinary text, dynamic sibling and widget once.' );
	};
	$closed   = static function ( $html ) use ( $check, $left, $right ) {
		$check( strpos( $html, $left ) !== false && strpos( $html, $right ) !== false, 'Hiding a pattern does not hide adjacent paragraphs.' );
		$check( strpos( $html, 'Orchard route' ) === false && strpos( $html, 'Dynamic content' ) === false && strpos( $html, 'Eastern shore' ) === false, 'The restriction belongs to the source document, including native blocks inside it.' );
	};
	$settings = array(
		'toggle_visibility' => array(
			'action'   => 'show',
			'target'   => 'content',
			'advanced' => array( 'scheduling' => array( 'toggle_date_from' => '2099-01-01' ) ),
		),
	);
	// The original document-level provider evaluates a complete date range.
	// Without a provider, even one stored boundary needs a safe default.
	if ( has_filter( 'siteorigin_premium_document_visible' ) ) {
		$settings['toggle_visibility']['advanced']['scheduling']['toggle_date_to'] = '2099-02-01';
	}
	$before = get_post_field( 'post_content', $source, 'raw' );
	$calls  = 0;
	$open( $around( $ref( $parent ) ) );
	$check( $calls === 1, 'Live rendering visits a shared dynamic sibling once.' );
	update_post_meta( $source, 'siteorigin_premium_meta', $settings );
	$calls = 0;
	$closed( $around( $ref( $source ) ) );
	$closed( $around( $ref( $parent ) ) );
	$check( $calls === 0, 'References to an inaccessible document stop before dynamic block output.' );
	$parsed = parse_blocks( $ref( $source ) );
	$closed( $left . ( new WP_Block( reset( $parsed ) ) )->render() . $right );
	if ( ! has_filter( 'siteorigin_premium_document_visible' ) ) {
		// A live provider receives the pattern document, not the displayed page.
		$grant = static function ( $prior, $post ) use ( $source ) {
			return $prior && $post instanceof WP_Post && $post->ID === $source;
		};
		add_filter( 'siteorigin_premium_document_visible', $grant, 10, 2 );
		try {
			$open( $around( $ref( $parent ) ) );
			if ( ! has_action( 'wpseo_head' ) && ! has_filter( 'siteorigin_premium_block_visible' ) ) {
				// Open Graph is public even if its author is in the live audience.
				$inspect = static function () use ( $ref, $parent, $around, $closed, $hidden, $image, $path ) {
					$closed( $around( $ref( $parent ) ) );
					$closed( $around( $hidden( $image( $path ) ) ) );
				};
				add_filter( 'siteorigin_premium_block_visible', '__return_true' );
				add_action( 'wpseo_head', $inspect );
				try {
					do_action( 'wpseo_head' );
				} finally {
					remove_action( 'wpseo_head', $inspect );
					remove_filter( 'siteorigin_premium_block_visible', '__return_true' );
				}
				$open( $around( $ref( $parent ) ) );
			}
		} finally {
			remove_filter( 'siteorigin_premium_document_visible', $grant );
		}
		$closed( $around( $ref( $parent ) ) );
	}
	delete_post_meta( $source, 'siteorigin_premium_meta' );
	$check( get_post_field( 'post_content', $source, 'raw' ) === $before, 'Rendering did not rewrite pattern source or its saved widget settings.' );
	$open( $around( $ref( $parent ) ) );

	$password = $insert( $raw, array( 'post_password' => '0' ) );
	$check( '0' === get_post_field( 'post_password', $password, 'raw' ), 'An explicit zero is a real WordPress password.' );
	$calls = 0;
	$closed( $around( $ref( $password ) ) );
	$check( $calls === 0, 'Password-protected patterns never execute during normal rendering.' );

	if ( ! has_filter( 'siteorigin_premium_block_visible' ) ) {
		$calls = 0;
		$closed( $around( $ref( $source, array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ) ) ) );
		$closed( $around( $hidden( $ref( $source ) ) ) );
		$closed( $around( $hidden( '<!-- wp:group --><div class="wp-block-group">' . $ref( $parent ) . '</div><!-- /wp:group -->' ) ) );
		$check( $calls === 0, 'The absent provider cannot clear a reference rule or a conditional ancestor.' );
		$open( $around( $ref( $source, array( 'siteoriginPremium' => array( 'disable_mobile' => true ) ) ) ) );
	}
} )();
