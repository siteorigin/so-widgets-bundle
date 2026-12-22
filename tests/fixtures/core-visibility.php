<?php
/** Strict hidden state applies to complete blocks. Viewport arrays are still public. */
use SiteOrigin\Widgets\Audience;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Excerpt;
use SiteOrigin\Widgets\Indexing;
use SiteOrigin\Widgets\SavedCopies;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $insert, $ref, $image, $path ) {
	$disabled   = array( 'metadata' => array( 'blockVisibility' => false ) );
	$responsive = array( 'metadata' => array( 'blockVisibility' => array( 'viewport' => array( 'mobile' => false ) ) ) );
	$button     = static function ( $text, $attributes = array(), $fallback = '' ) {
		$class                     = Catalog::all()['button'][0];
		$attributes['widgetClass'] = $class;
		$attributes['widgetData']  = array(
			'text' => $text,
			'url'  => '/beach/',
		);
		return get_comment_delimited_block_content( Catalog::block( $class ), $attributes, $fallback );
	};
	$group      = static function ( $body, $attributes ) {
		return get_comment_delimited_block_content( 'core/group', $attributes, '<div class="wp-block-group">' . $body . '</div>' );
	};
	$direct     = $button( 'Concealed pier', $disabled );
	$child      = $group( $button( 'Concealed steps' ), $disabled );
	$outside    = $button( 'Public lookout', $responsive );
	$old        = get_comment_delimited_block_content(
		'sowb/widget-block',
		parse_blocks( $direct )[0]['attrs'],
		'<p>Concealed legacy preview</p>'
	);
	$raw        = $direct . $child . $outside;
	$check( Audience::hidden( array( 'metadata' => (object) $disabled['metadata'] ) ) && ! Audience::hidden( $responsive ), 'Read core metadata objects without hiding a viewport choice.' );
	foreach ( array( true, 'false', 0, '', array( 'mobile' => false ), null ) as $value ) {
		$check( ! Audience::hidden( array( 'metadata' => array( 'blockVisibility' => $value ) ) ), 'Only the literal boolean false withholds a block.' );
	}
	$review = SavedCopies::inspect( $raw, 0, get_current_user_id(), true );
	$check( 2 === $review['stats']['protected'] && 1 === $review['stats']['eligible'], 'Classify a hidden direct block and the descendant of a hidden Group before offering copies.' );
	$check( 0 === strpos( $review['content'], $direct . $child ), 'Preparing a public copy cannot modify a hidden block or its containing Group.' );
	$stored   = Blocks::rewrite( $raw, $raw, get_current_user_id() );
	$cache    = $button( 'Concealed old', $disabled, '<p>Concealed old preview</p>' );
	$inside   = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Concealed native paragraph</p>' );
	$previous = $cache . $group( $inside . $child, $disabled ) . $outside;
	$check( Excerpt::shared( $previous ) === $outside, 'Remove the hidden Group, native children and obsolete preview as one unit.' );
	$nested = $ref( $insert( $previous ) );
	$hidden = $ref( $insert( $button( 'Concealed pattern' ) ), $disabled );
	foreach ( array(
		'stored fallback'                   => $stored,
		'previously stored copy'            => Blocks::rewrite( $cache . $outside, $cache . $outside, get_current_user_id() ),
		'search projection'                 => Indexing::content( $previous ),
		'synced patterns'                   => Indexing::content( $hidden . $nested ),
		'live callbacks'                    => do_blocks( $raw ),
		'legacy generic widget'             => do_blocks( $old . $outside ),
		'an explicit hidden Group'          => do_blocks( $previous ),
		'a hidden pattern instance'         => do_blocks( $hidden . $outside ),
		'a pattern under a hidden ancestor' => do_blocks( $group( $ref( $insert( $button( 'Concealed reference' ) ) ), $disabled ) . $outside ),
	) as $kind => $html ) {
		$text = wp_strip_all_tags( $html );
		$check( false === strpos( $text, 'Concealed' ) && false !== strpos( $text, 'Public lookout' ), 'Honor strict visibility in ' . $kind . ' while retaining responsive content.' );
	}
	$parsed   = parse_blocks( $direct )[0];
	$instance = new WP_Block( $parsed );
	$visible  = $parsed['attrs'];
	unset( $visible['metadata'] );
	$check( '' === Blocks::render( $visible, 'Old', $instance ), 'Live attributes cannot expose a previously hidden direct widget.' );
	$check( '' === Blocks::render( $parsed['attrs'], 'Old', new WP_Block( parse_blocks( $outside )[0] ) ), 'A live hidden state supersedes saved viewport settings.' );
	$check( false === strpos( Indexing::content( $group( $image( $path ), $disabled ) ), $path ), 'Do not share a hidden widget image in a public projection.' );
} )();
