<?php
/** Request-only WordPress CLI fixture for testing isolated activation profiles. */
defined( 'WP_CLI' ) && WP_CLI || exit;

WP_CLI::add_wp_hook(
	'siteorigin_widgets_active_widgets',
	static function ( $active ) {
		$profile = getenv( 'SOWB_TEST_CROP_PROFILE' );
		if ( ! in_array( $profile, array( 'all', 'none', 'blog', 'post-carousel', 'recent-posts' ), true ) ) {
			return $active;
		}
		foreach ( array( 'blog', 'post-carousel', 'recent-posts' ) as $slug ) {
			$active[ $slug ] = $profile === 'all' || $profile === $slug;
		}
		return $active;
	},
	99
);
