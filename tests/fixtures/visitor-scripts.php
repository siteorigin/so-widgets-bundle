<?php
/** Optional live controls can depend on the final filtered markup. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $expect ) {
	$original_styles  = wp_styles();
	$original_scripts = wp_scripts();
	$reset            = static function () use ( $original_styles, $original_scripts ) {
		$GLOBALS['wp_styles']  = clone $original_styles;
		$GLOBALS['wp_scripts'] = clone $original_scripts;
	};
	$headline         = Catalog::widget( 'headline' );
	$video            = Catalog::widget( 'video' );
	$blog             = Catalog::widget( 'blog' );
	$title            = array( 'headline' => array( 'text' => 'Coastal walks' ) );
	$film             = array( 'video' => array( 'self_sources' => array( array( 'self_video_fallback' => '/trail.mp4' ) ) ) );
	$listing          = array( 'posts' => 'post_type=post&posts_per_page=1' );
	try {
		$reset();
		$headline->html( $title );
		$expect( wp_style_is( 'sowb-front-headline' ) && ! wp_script_is( 'sowb-front' ), 'Static headings keep their style without FitText.' );
		$player = $video->html( $film );
		$expect( false !== strpos( $player, '<video' ) && ! wp_script_is( 'sowb-front' ), 'A standard player needs only native controls.' );
		foreach ( array( 'standard', 'grid' ) as $template ) {
			$loop = $blog->html( array( 'template' => $template ) + $listing );
			$expect( false !== strpos( $loop, 'sow-blog-layout-' . $template ) && ! wp_script_is( 'sowb-front' ), 'A noninteractive ' . $template . ' listing needs no script.' );
		}

		$headline->html( array( 'fittext' => true ) + $title, array(), true );
		$expect( ! wp_script_is( 'sowb-front' ), 'Static copies never enqueue widget scripts.' );
		$headline->html( array( 'fittext' => true ) + $title );
		$expect( wp_script_is( 'sowb-front' ), 'A later heading can request FitText.' );
		$headline->html( $title );
		$expect( wp_script_is( 'sowb-front' ), 'A plain heading cannot withdraw another widget’s controls.' );

		$reset();
		$wrapper = static function ( $data ) {
			$data['fit-text-compressor'] = 0.9;
			return $data;
		};
		add_filter( 'siteorigin_widgets_wrapper_data_sow-headline', $wrapper );
		try {
			$headline->html( $title );
			$expect( wp_script_is( 'sowb-front' ), 'A filtered heading can request FitText.' );
		} finally {
			remove_filter( 'siteorigin_widgets_wrapper_data_sow-headline', $wrapper );
		}

		$reset();
		$video->html( array( 'playback' => array( 'hide_controls' => true ) ) + $film );
		$expect( wp_script_is( 'sowb-front' ), 'The custom playback toggle requires its handler.' );
		$reset();
		add_filter( 'sow_video_show_cover_on_end', '__return_true' );
		try {
			$video->html( $film );
			$expect( wp_script_is( 'sowb-front' ), 'The optional cover reset requires its handler.' );
		} finally {
			remove_filter( 'sow_video_show_cover_on_end', '__return_true' );
		}

		foreach ( array( 'class="sow-blog-layout-masonry"', 'class="sow-portfolio-filter-terms"', 'data-sow-blog-scroll="list"', 'data-navigation="append"' ) as $attributes ) {
			$reset();
			$output = static function ( $html ) use ( $attributes ) {
				return '<div ' . $attributes . '>' . $html . '</div>';
			};
			add_filter( 'siteorigin_widgets_rendered_html_sow-blog', $output );
			try {
				$blog->html( $listing );
				$expect( wp_script_is( 'sowb-front' ), 'Preserve late listing controls for ' . $attributes . '.' );
			} finally {
				remove_filter( 'siteorigin_widgets_rendered_html_sow-blog', $output );
			}
		}

		$reset();
		Assets::frontend( 'headline' );
		$expect( wp_script_is( 'sowb-front' ), 'An explicit asset request does not require a matching render.' );
		$reset();
		$blog->register_template_assets();
		$expect( wp_script_is( 'sowb-front' ), 'Direct template requests retain the listing script.' );
	} finally {
		$GLOBALS['wp_styles']  = $original_styles;
		$GLOBALS['wp_scripts'] = $original_scripts;
	}
} )();
