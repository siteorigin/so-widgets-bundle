<?php
defined( 'WP_CLI' ) && WP_CLI || exit;

$layout_data = array(
	'posts'    => array(
		'post__in'       => array( $ids[0] ),
		'posts_per_page' => 1,
	),
	'settings' => array(
		'content'              => 'excerpt',
		'featured_image_empty' => false,
		'excerpt_length'       => 2,
		'read_more'            => true,
		'read_more_text'       => 'Continue here',
		'tag'                  => 'h4',
		'author'               => false,
	),
);
$local_image = static function () {
	return '<img src="/coast.png" alt="Coast">';
};
add_filter( 'siteorigin_widgets_blog_featured_image_fallback', $local_image, 15 );
try {
	foreach ( array( 'modern', 'legacy' ) as $mode ) {
		$select_layout_mode = static function () use ( $mode ) {
			return $mode;
		};
		add_filter( 'siteorigin_css_mode', $select_layout_mode, 999 );
		try {
			foreach ( array( 'standard', 'grid', 'offset', 'alternate', 'portfolio', 'masonry' ) as $layout ) {
				$layout_data['template'] = $layout;
				$path                    = $archive->get_template( $layout_data );
				$expect( basename( $path ) === $layout . '.php' && is_file( $path ), 'A real template exists for ' . $layout );
				$markup = $archive->html( $layout_data );
				$contains( $markup, 'sow-blog-layout-' . $layout, 'Layout wrapper retained for ' . $layout );
				$contains( $markup, '<h4 class="sow-entry-title"', 'Heading level honored by ' . $layout );
				$contains( $markup, 'alt="Coast"', 'Featured image provider honored by ' . $layout );
				if ( $layout === 'portfolio' ) {
					$contains( $markup, 'sow-entry-project-type', 'The portfolio overlay identifies the project type.' );
					$expect( strpos( $markup, 'Original article' ) === false, 'Portfolio does not render the full article.' );
				} else {
					$contains( $markup, 'Original article...', 'Trimmed excerpt in ' . $layout );
					$contains( $markup, 'Continue here', 'Separate action in ' . $layout );
					if ( 'offset' === $layout && 'legacy' === $mode ) {
						$contains( $markup, '<time class="entry-date published updated" datetime="' . get_the_date( 'c', $ids[0] ) . '"', 'Classic Offset associates the historical metadata classes with the publication date.' );
						$expect( 1 === substr_count( $markup, '<time ' ), 'Classic Offset renders the publication date only once.' );
					} else {
						$contains( $markup, '<time class="updated" datetime="' . get_the_modified_date( 'c', $ids[0] ) . '"', 'The modified date is available in ' . $layout );
					}
					$contains( $markup, 'sow-blog-content-wrapper', 'Content area of ' . $layout );
				}
				if ( $layout === 'offset' ) {
					$contains( $markup, 'sow-blog-entry-offset', 'Offset metadata uses its own column.' );
					$expect( substr_count( $markup, 'sow-entry-categories' ) === 1, 'Offset categories are rendered only once.' );
				}
				if ( $layout === 'masonry' ) {
					$expect( substr_count( $markup, 'sow-entry-categories' ) === 1, 'Masonry renders one list of categories.' );
					if ( 'legacy' === $mode ) {
						$expect( strpos( $markup, 'sow-entry-categories' ) > strpos( $markup, 'sow-entry-meta' ), 'Classic Masonry locates categories in the byline.' );
					} else {
						$expect( strpos( $markup, 'sow-entry-categories' ) < strpos( $markup, 'sow-blog-content-wrapper' ), 'Modern Masonry places the categories on an existing image.' );
					}
				}
			}
		} finally {
			remove_filter( 'siteorigin_css_mode', $select_layout_mode, 999 );
		}
	}

	$theme   = static function ( $path, $data ) {
		return $data['template'] === 'bird-guide' ? __DIR__ . '/blog-theme.php' : $path;
	};
	$offer   = static function ( $choices ) {
		$choices['bird-guide'] = array(
			'label'  => 'Bird guide',
			'values' => array( 'settings' => array( 'columns' => 2 ) ),
		);
		return $choices;
	};
	$wrapper = static function ( $styles ) {
		return array( 'background-color' => '#f1f5fa' ) + $styles;
	};
	add_filter( 'siteorigin_widgets_blog_custom_template', '__return_true' );
	add_filter( 'siteorigin_widgets_blog_templates', $offer );
	add_filter( 'siteorigin_widgets_blog_template_file', $theme, 10, 2 );
	add_filter( 'siteorigin_widgets_blog_content_wrapper_styles', $wrapper );
	try {
		$form = $archive->get_widget_form();
		$expect( $form['template']['options']['bird-guide']['label'] === 'Bird guide' && $form['template']['options']['bird-guide']['values']['settings']['columns'] === 2, 'A custom preset reaches the editor.' );
		$layout_data['template'] = 'bird-guide';
		$theme_markup            = $archive->html( $layout_data );
		$contains( $theme_markup, 'class="theme-entry" data-entry="' . $ids[0] . '" data-length="2"', 'The custom template sees the current post and excerpt length.' );
		$contains( $theme_markup, 'background-color:#f1f5fa', 'A custom content-wrapper style passes through the shared helper.' );
		$contains( $theme_markup, 'padding:13px', 'The theme wrapper retains its inline padding.' );
		$contains( $theme_markup, 'margin-top:9px', 'A caller can adjust the content top margin.' );
		$contains( $theme_markup, 'Continue here', 'The custom template can call the standard theme action.' );
	} finally {
		remove_filter( 'siteorigin_widgets_blog_templates', $offer );
		remove_filter( 'siteorigin_widgets_blog_template_file', $theme );
		remove_filter( 'siteorigin_widgets_blog_custom_template', '__return_true' );
		remove_filter( 'siteorigin_widgets_blog_content_wrapper_styles', $wrapper );
	}
	// A new form in 1.x offered defaults, but an older Gutenberg block
	// could have been saved before ever opening that form.
	$classic = static function () {
		return 'legacy';
	};
	add_filter( 'siteorigin_css_mode', $classic, 999 );
	try {
		$projects = array(
			'template' => 'portfolio',
			'posts'    => $layout_data['posts'],
			'settings' => array(
				'tag'                  => 'h4',
				'columns'              => 3,
				'categories'           => true,
				'featured_image_size'  => array( 225, 165 ),
				'featured_image_empty' => false,
			),
			'design'   => array(
				'featured_image' => array(
					'border_color'             => '#c4d7d8',
					'hover_overlay_color'      => 'rgba(255,255,255,0.85)',
					'divider_border_thickness' => '2px',
				),
			),
		);
		$project  = $archive->html( $projects );
		$contains( $project, '--sow-blog-track:32.94%', 'Portfolio reserves the historic gutter even with fewer posts than columns.' );
		$contains( $project, 'class="sow-entry-thumbnail" style="width:225px', 'An explicit crop limits the project preview width.' );
		$contains( $project, '--sow-project-border:#c4d7d8', 'Portfolio restores the hover border.' );
		$contains( $project, '--sow-project-overlay:rgba(', 'An explicit translucent project fill remains available.' );
		$contains( $project, 'border-width:2px', 'The Portfolio divider draws both edges.' );
		$contains( $project, 'class="sow-entry-link-overlay"', 'The project supplies a single linked overlay.' );
		$contains( $project, 'aria-label="' . esc_attr( wp_strip_all_tags( get_the_title( $ids[0] ) ) ) . '"', 'A project link has the accessible name of its post.' );
		$expect( substr_count( $project, '<a ' ) === 1 && strpos( $project, '<h4 class="sow-entry-title"><a ' ) === false, 'Portfolio avoids a duplicate title link inside the overlay.' );
		$waterfall = $archive->html(
			array(
				'template' => 'masonry',
				'posts'    => $layout_data['posts'],
				'settings' => array(
					'columns'        => 2,
					'featured_image' => true,
					'categories'     => true,
				),
			)
		);
		$contains( $waterfall, '--sow-blog-track:49%', 'Masonry leaves the saved two-column gutter.' );
		$contains( $waterfall, 'sow-masonry-item', 'The original Masonry item selector is available.' );
		$expect( strpos( $waterfall, 'sow-entry-categories' ) > strpos( $waterfall, 'sow-entry-meta' ), 'Classic Masonry categories remain in the byline instead of appearing on top of the image.' );

		foreach ( array( 'standard', 'grid', 'alternate', 'offset', 'masonry' ) as $layout ) {
			$source = array(
				'template' => $layout,
				'posts'    => $layout_data['posts'],
			);
			$block  = array( 'sow_block' => true );
			$raw    = $archive->html( $source );
			$contains( $raw, 'Original article 0', 'Direct widget keeps its full article for ' . $layout );
			$contains( $raw, 'alt="Coast"', 'Direct widget keeps the featured image in ' . $layout );
			$native = $archive->html( $source, $block );
			$expect( false === strpos( $native, 'Original article' ) && false === strpos( $native, 'alt="Coast"' ) && false === strpos( $native, 'sow-entry-date' ), 'An untouched block does not turn on hidden content or post metadata in ' . $layout );
			$contains( $native, '<p>...</p>', 'The historic missing excerpt length keeps its trim marker in ' . $layout );
			if ( 'grid' === $layout ) {
				$contains( $native, '--sow-cols:1', 'An untouched grid uses a single track.' );
			}
			$source['settings'] = array(
				'content'        => 'excerpt',
				'excerpt_length' => 0,
				'read_more'      => true,
				'featured_image' => true,
				'read_more_text' => 'Next walk',
			);
			$zero               = $archive->html( $source, $block );
			$contains( $zero, 'alt="Coast"', 'An explicit image choice wins on ' . $layout );
			$contains( $zero, 'Next walk', 'A zero-length block can keep its link in ' . $layout );
			$expect( false === strpos( $zero, '...' ) && false === strpos( $zero, 'Original article' ), 'An explicit zero is distinct from an omitted length in ' . $layout );
			$source['settings']['excerpt_length'] = 2;
			$contains( $archive->html( $source, $block ), 'Original article...', 'A saved length still limits ' . $layout );
		}
	} finally {
		remove_filter( 'siteorigin_css_mode', $classic, 999 );
	}
	// Older templates sometimes enable their local settings again at teardown.
	$double_setup = static function ( $markup ) use ( $archive ) {
		$archive->override_read_more( array( 'excerpt_length' => 8 ) );
		$archive->override_read_more( array( 'excerpt_length' => 3 ) );
		return $markup;
	};
	add_filter( 'siteorigin_widgets_template_html_sow-blog', $double_setup );
	try {
		$archive->override_read_more( array( 'excerpt_length' => 17 ) );
		try {
			$archive->html( $layout_data );
			$expect( $archive->alter_excerpt_length( 13 ) === 17, 'A nested custom template restores the surrounding excerpt settings.' );
		} finally {
			$archive->override_read_more( array(), false );
		}
		$archive->html( $layout_data );
		$expect( ! has_filter( 'the_content_more_link', array( $archive, 'alter_read_more_link' ) ), 'Local read-more settings do not reach unrelated posts.' );
	} finally {
		remove_filter( 'siteorigin_widgets_template_html_sow-blog', $double_setup );
	}
	$expect( ! has_filter( 'excerpt_length', array( $archive, 'alter_excerpt_length' ) ), 'Template filters do not survive rendering.' );
	$expect( ! has_filter( 'excerpt_more', array( $archive, 'alter_excerpt_more_indicator' ) ), 'The theme excerpt suffix is restored after rendering.' );
	$contains( $archive->html( $layout_data ), 'sow-blog-layout-standard', 'Unknown templates revert to the standard view.' );
} finally {
	remove_filter( 'siteorigin_widgets_blog_featured_image_fallback', $local_image, 15 );
}
$layout_data['template']              = 'standard';
$layout_data['settings']['content']   = 'full';
$layout_data['settings']['read_more'] = false;
wp_update_post(
	array(
		'ID'           => $ids[0],
		'post_content' => '<!-- wp:paragraph --><p>The old stone walls.</p><!-- /wp:paragraph --><!-- wp:more --><!--more--><!-- /wp:more --><!-- wp:paragraph --><p>The hill beyond.</p><!-- /wp:paragraph -->',
	)
);
$split = $archive->html( $layout_data );
$contains( $split, 'The old stone walls.', 'The leading block remains visible before the More separator.' );
$contains( $split, 'Continue here', 'A full-content More marker is independent of the excerpt link setting.' );
$expect( strpos( $split, 'The hill beyond' ) === false, 'The extended body is reserved for the post itself.' );
$layout_data['settings']['content']        = 'excerpt';
$layout_data['settings']['excerpt_length'] = 0;
$empty                                     = $archive->html( $layout_data );
$expect( strpos( $empty, 'The old stone' ) === false && strpos( $empty, '...' ) === false, 'An explicit zero-length automatic excerpt produces no text or trim marker.' );
$restricted = array(
	'toggle_visibility' => array(
		'target' => 'content',
		'action' => 'disable_logged_out',
	),
);
update_post_meta( $ids[0], 'siteorigin_premium_meta', $restricted );
$expect( strpos( $archive->html( $layout_data, array(), true ), 'Carousel history 0' ) === false, 'Audience-specific posts stay out of portable archive lists.' );
