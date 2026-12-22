<?php
/** A Premium 1.x content notice must not replace an excerpt pulled from a second post. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $image, $path, $insert, $active, $reader, $original ) {
	$widget    = $image( $path );
	$settings  = array( 'post_type' => 'page' );
	$published = '<!-- wp:paragraph --><p>Ferry service</p><!-- /wp:paragraph -->';
	$other     = $insert( $published, $settings );
	$gallery   = $insert( $published . $widget, $settings );
	$manual    = $insert( $published . $widget, array( 'post_excerpt' => 'Ask at the desk' ) + $settings );
	$short     = $insert( '<p>Ferry service</p><p>Saturday Sunday Tuesday</p>' . $widget, $settings );
	$blank     = $insert( $widget, $settings );
	$secret    = get_comment_delimited_block_content(
		'core/group',
		array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
		'<div><!-- wp:paragraph --><p>Old timetable</p><!-- /wp:paragraph --></div>'
	);
	$mixed     = $insert( $secret . $published . $widget, $settings );
	$zero      = $insert( $published, array( 'post_password' => '0' ) + $settings );
	$hidden    = $insert( '<p>Orchard</p>' . $widget, $settings );
	$host      = $insert( '<p>Original page</p>' . $widget, $settings );
	$pattern   = $insert( $widget );
	$shared    = $insert( get_comment_delimited_block_content( 'core/block', array( 'ref' => $pattern ), '' ), $settings );
	$current   = $GLOBALS['post'] ?? null;
	$cache     = $active->premiumMeta;
	$length    = static function () {
		return 3;
	};
	$tail      = static function () {
		return '...';
	};
	$counter   = 0;
	$trim      = static function ( $summary ) use ( &$counter ) {
		++$counter;
		return $summary;
	};
	$prior     = has_filter( 'siteorigin_panels_filter_content_enabled', '__return_false' );
	add_filter( 'excerpt_length', $length, 999 );
	add_filter( 'excerpt_more', $tail, 999 );
	add_filter( 'wp_trim_excerpt', $trim, 999 );
	try {
		foreach ( array( $host, $shared ) as $source ) {
			$rule = array(
				'target' => 'content',
				'action' => 'disable_logged_out',
			) + $original;
			foreach ( array( $source, $hidden ) as $id ) {
				update_post_meta( $id, 'siteorigin_premium_meta', array( 'toggle_visibility' => $rule ) );
			}
			$GLOBALS['post'] = get_post( $source );
			wp_set_current_user( 0 );
			$active->load_meta();
			$before  = $active->premiumMeta;
			$counter = 0;
			$check( 'Ferry service' === get_the_excerpt( $other ), 'A public native excerpt is independent of a hidden widget host.' );
			$check( 1 === $counter, 'The public excerpt filter runs once.' );
			$check( 'Ferry service' === get_the_excerpt( $gallery ), 'A guest can read a public paragraph alongside a widget.' );
			$check( 'Ask at the desk' === get_the_excerpt( $manual ), 'Keep a manual excerpt of another post.' );
			$check( 'Ferry service Saturday...' === get_the_excerpt( $short ), 'A scoped summary uses the theme length and marker.' );
			$check( '' === get_the_excerpt( $blank ), 'An image-only source cannot fall back to the outer notice.' );
			$check( 'Ferry service' === get_the_excerpt( $mixed ), 'A neighboring restricted Group stays outside the summary.' );
			$check( '' === get_the_excerpt( $zero ), 'Keep a password of zero effective even for a native-only excerpt.' );
			$check( '' === get_the_excerpt( $hidden ), 'A second private article remains unavailable.' );
			$check( '' === get_the_excerpt(), 'The current restricted article remains unavailable.' );
			$check( $before === $active->premiumMeta && $source === get_the_ID(), 'Retain the original Premium loop state.' );
			$check( $prior === has_filter( 'siteorigin_panels_filter_content_enabled', '__return_false' ), 'Do not disable Page Builder for a subsequent loop.' );
			wp_set_current_user( $reader );
		}
	} finally {
		wp_set_current_user( $reader );
		$GLOBALS['post']     = $current;
		$active->premiumMeta = $cache;
		remove_filter( 'excerpt_length', $length, 999 );
		remove_filter( 'excerpt_more', $tail, 999 );
		remove_filter( 'wp_trim_excerpt', $trim, 999 );
		if ( false === $prior ) {
			remove_filter( 'siteorigin_panels_filter_content_enabled', '__return_false' );
		}
	}
} )();
