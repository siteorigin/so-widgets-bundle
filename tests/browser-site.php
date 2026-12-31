<?php
/**
 * Create or clean up isolated browser fixtures in a disposable WordPress site.
 * This file runs only through WP-CLI and does not access existing post data.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

$action  = $args[0] ?? '';
$session = $args[1] ?? '';
$host    = wp_parse_url( home_url(), PHP_URL_HOST );
if ( ! in_array( $host, array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! current_user_can( 'manage_options' ) || ! preg_match( '/^[a-f0-9]{16}$/D', $session ) ) {
	WP_CLI::error( 'Use an administrator on a local disposable installation.' );
}

if ( 'inactive-audience' === $action ) {
	if ( defined( 'SOW_BUNDLE_DIR' ) ) {
		WP_CLI::error( 'Deactivate Widgets Bundle before checking companion hooks.' );
	}
	$watchers = array(
		'panels'     => is_callable( array( 'SiteOrigin\\Panels\\Audience', 'beforeBlock' ) ) && false !== has_filter( 'pre_render_block', array( 'SiteOrigin\\Panels\\Audience', 'preRenderPattern' ) ),
		'premium'    => false !== has_filter( 'pre_render_block', array( 'SiteOrigin\\Premium\\Documents', 'beforeBlock' ) ),
		'visibility' => (bool) has_filter( 'siteorigin_premium_block_visible' ),
	);
	echo wp_json_encode( $watchers );
	return;
}

$prefix = 'sowb-browser-' . $session . '-';
if ( 'contributor' === $action || 'cleanup' === $action ) {
	require __DIR__ . '/fixtures/contributor.php';
	if ( 'contributor' === $action ) {
		return;
	}
}
$modes    = array( 'upgrade', 'conversion', 'blank', 'archive', 'audience', 'layouts', 'controls', 'static', 'single', 'accounts', 'ordinary', 'fonts', 'typography', 'appearance', 'contact-options', 'slide-sizing', 'copies', 'media-review', 'gallery-copy', 'bakery-review' );
$articles = array( 'North', 'East', 'West', 'South' );
$paths    = array( 'Cliff paths', 'Marsh walks', 'Forest paths' );
$bakery   = SiteOrigin_Widgets_Bundle_Visual_Composer::single();
if ( $action === 'bakery' ) {
	$encoded    = $args[2] ?? '';
	$attributes = $bakery::decode( $encoded );
	if ( ( $attributes['widget_class'] ?? '' ) !== get_class( Catalog::widget( 'button' ) ) ) {
		WP_CLI::error( 'Use the Button fixture.' );
	}
	echo wp_json_encode(
		array(
			'data' => $attributes['widget_data'],
			'html' => do_shortcode( '[siteorigin_widget_vc so_widget_data="' . $bakery::encode( $attributes ) . '"]' ),
		)
	);
	return;
}
$snapshot_keys = array( 'siteorigin_widgets_active', 'siteorigin_installer', 'siteorigin_widgets_load_google_fonts', 'siteorigin_css_mode' );
$breakpoints   = array();
foreach ( array( 'headline', 'author-box', 'features' ) as $module ) {
	if ( Catalog::widget( $module ) ) {
		$key             = 'so_widget_settings[' . get_class( Catalog::widget( $module ) ) . ']';
		$breakpoints[]   = $key;
		$snapshot_keys[] = $key;
	}
}
if ( $action === 'responsive' ) {
	$saved = get_transient( $prefix . 'preferences' );
	if ( ! is_array( $saved ) || array_diff( $breakpoints, array_keys( $saved ) ) ) {
		WP_CLI::error( 'Back up the temporary widget settings first.' );
	}
	foreach ( $breakpoints as $key ) {
		$current                          = (array) get_option( $key, array() );
		$current['responsive_breakpoint'] = '635px';
		update_option( $key, $current );
	}
	return;
}
if ( $action === 'settings' ) {
	$snapshot = array();
	foreach ( $snapshot_keys as $name ) {
		$snapshot[ $name ] = get_option( $name, null );
	}
	if ( ! set_transient( $prefix . 'preferences', $snapshot, HOUR_IN_SECONDS ) ) {
		WP_CLI::error( 'Could not retain the original local settings.' );
	}
	echo wp_json_encode(
		array(
			'visible'     => ! class_exists( 'SiteOrigin_Panels' ) || ! class_exists( 'SiteOrigin_Premium' ),
			'enabled'     => (bool) get_option( 'siteorigin_installer', true ),
			'fonts'       => siteorigin_widgets_can_load_google_fonts(),
			'css_control' => ! function_exists( 'siteorigin_panels_css_mode' ),
			'css_choice'  => SiteOrigin\Widgets\CssMode::preference() ?: 'auto',
		)
	);
	return;
}
if ( 'summary-seed' === $action || 'summary-cleanup' === $action ) {
	$gate   = '[toggle_visibility logged="in"]MembersDock[/toggle_visibility]';
	$inside = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Harbor ' . $gate . ' Path</p>' );
	foreach ( array( 'editor', 'button' ) as $slug ) {
		$class   = Catalog::all()[ $slug ][0];
		$inside .= get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => array( 'text' => 'editor' === $slug ? 'North ' . $gate . ' Shore' : 'Free ' . $gate . ' Pier' ),
			),
			''
		);
	}
	$group = get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . $inside . '</div>' );
	$ids   = array();
	foreach ( array(
		'auto'   => '',
		'manual' => 'Hill ' . $gate . ' Cove',
		'empty'  => $gate,
	) as $key => $summary ) {
		$name = $prefix . 'summary-' . $key;
		if ( 'summary-cleanup' === $action ) {
			$page = get_page_by_path( $name, OBJECT, array( 'post' ) );
			if ( $page && $session === get_post_meta( $page->ID, '_sowb_browser_test', true ) ) {
				wp_delete_post( $page->ID, true );
			}
			continue;
		}
		$id = wp_insert_post(
			wp_slash(
				array(
					'post_name'    => $name,
					'post_title'   => 'Trail conditions',
					'post_type'    => 'post',
					'post_status'  => 'publish',
					'post_content' => $group,
					'post_excerpt' => $summary,
					'meta_input'   => array( '_sowb_browser_test' => $session ),
				)
			),
			true
		);
		if ( is_wp_error( $id ) || get_post_field( 'post_name', $id, 'raw' ) !== $name ) {
			WP_CLI::error( 'Could not create a local summary fixture.' );
		}
		$ids[ $key ] = $id;
	}
	echo wp_json_encode( $ids );
	return;
}
if ( $action === 'cleanup' || $action === 'restore' ) {
	$snapshot = get_transient( $prefix . 'preferences' );
	if ( is_array( $snapshot ) ) {
		foreach ( $snapshot_keys as $name ) {
			if ( array_key_exists( $name, $snapshot ) ) {
				if ( $snapshot[ $name ] === null ) {
					delete_option( $name );
				} else {
					update_option( $name, $snapshot[ $name ] );
				}
			}
		}
		wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
		delete_transient( $prefix . 'preferences' );
	}
	if ( $action === 'restore' ) {
		return;
	}
	foreach ( array( 'media', 'legacy-motion', 'motion', 'sheltered' ) as $suffix ) {
		$media = get_page_by_path( $prefix . $suffix, OBJECT, 'attachment' );
		if ( $media && get_post_meta( $media->ID, '_sowb_browser_test', true ) === $session ) {
			wp_delete_attachment( $media->ID, true );
		}
	}
	foreach ( array_merge( $modes, $articles ) as $mode ) {
		$post = get_page_by_path( $prefix . strtolower( $mode ), OBJECT, array( 'page', 'post' ) );
		if ( $post && get_post_meta( $post->ID, '_sowb_browser_test', true ) === $session ) {
			wp_delete_post( $post->ID, true );
		}
	}
	foreach ( array_keys( $paths ) as $index ) {
		$term = get_term_by( 'slug', $prefix . 'trail-' . $index, 'category' );
		if ( $term && get_term_meta( $term->term_id, '_sowb_browser_test', true ) === $session ) {
			wp_delete_term( $term->term_id, 'category' );
		}
	}
	return;
}
if ( $action !== 'seed' ) {
	WP_CLI::error( 'Unknown browser test operation.' );
}

// Use WordPress's own local logo as a disposable Media Library item.
require_once ABSPATH . 'wp-admin/includes/image.php';
$file = wp_upload_bits( $prefix . 'media.png', null, file_get_contents( ABSPATH . 'wp-admin/images/w-logo-blue.png' ) );
if ( ! empty( $file['error'] ) ) {
	WP_CLI::error( 'A writable uploads directory is required.' );
}
$media = wp_insert_attachment(
	array(
		'post_name'      => $prefix . 'media',
		'post_title'     => 'Blue trail marker',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
		'meta_input'     => array(
			'_sowb_browser_test'       => $session,
			'_wp_attachment_image_alt' => 'Turn at the blue marker',
		),
	),
	$file['file']
);
wp_update_attachment_metadata( $media, wp_generate_attachment_metadata( $media, $file['file'] ) );

// Create two actual attachments through WordPress, preserving the earlier
// text/plain metadata on the first. Exercise this only with Lottie enabled.
$motion = array();
if ( ! empty( SiteOrigin_Widgets_Bundle::single()->get_active_widgets()['lottie-player'] ) ) {
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	foreach ( array( 'legacy-motion', 'motion' ) as $suffix ) {
		$filename = $prefix . $suffix . '.json';
		$path     = wp_tempnam( $filename );
		copy( __DIR__ . '/fixtures/motion.json', $path );
		$entry = media_handle_sideload(
			array(
				'name'     => $filename,
				'type'     => 'application/json',
				'tmp_name' => $path,
				'size'     => filesize( $path ),
				'error'    => 0,
			),
			0,
			null,
			array(
				'post_name'  => $prefix . $suffix,
				'meta_input' => array( '_sowb_browser_test' => $session ),
			)
		);
		if ( is_wp_error( $entry ) ) {
			wp_delete_file( $path );
			WP_CLI::error( $entry );
		}
		if ( $suffix === 'legacy-motion' ) {
			wp_update_post(
				array(
					'ID'             => $entry,
					'post_mime_type' => 'text/plain',
				)
			);
		}
		$motion[] = array(
			'id'   => $entry,
			'url'  => wp_get_attachment_url( $entry ),
			'type' => get_post_mime_type( $entry ),
		);
	}
}

// Seed the same data shapes as earlier versions, before v2 save hooks run.
remove_filter( 'wp_insert_post_data', array( Blocks::class, 'save' ), 18 );
$legacy_file = getenv( 'SOWB_TEST_LEGACY' );
$legacy      = $legacy_file ? json_decode( file_get_contents( $legacy_file ), true ) : array();
$items       = require __DIR__ . '/examples.php';
$article_ids = array();
foreach ( $articles as $place ) {
	$article_ids[] = wp_insert_post(
		array(
			'post_title'   => 'Trail ' . $place,
			'post_content' => 'Follow the river to the footbridge.',
			'post_name'    => $prefix . strtolower( $place ),
			'post_type'    => 'post',
			'post_status'  => 'publish',
			'meta_input'   => array( '_sowb_browser_test' => $session ),
		)
	);
}
set_post_thumbnail( $article_ids[0], $media );
$path_terms = array();
foreach ( $paths as $index => $path ) {
	$term = wp_insert_term( $path . ' ' . $session, 'category', array( 'slug' => $prefix . 'trail-' . $index ) );
	if ( is_wp_error( $term ) ) {
		WP_CLI::error( 'Could not prepare portfolio filters.' );
	}
	add_term_meta( $term['term_id'], '_sowb_browser_test', $session, true );
	$path_terms[] = (int) $term['term_id'];
	wp_set_post_terms( $article_ids[ $index + 1 ], array( (int) $term['term_id'] ), 'category', true );
}
$items['sow-recent-posts']['recent_query']                       = 'post__in=' . $article_ids[0] . '&posts_per_page=1';
$items['sow-recent-posts']['recent_settings']                    = array(
	'new_window'     => true,
	'post_title'     => true,
	'featured_image' => true,
	'post_content'   => 'excerpt',
	'read_more'      => true,
	'read_more_text' => 'See the trail',
);
$items['sow-recent-posts']['recent_design']                      = array(
	'list_style'     => array(
		'icon'     => 'image',
		'image'    => $media,
		'max_size' => '22px',
		'indent'   => '13px',
	),
	'featured_image' => array(
		'placement' => 'below',
		'gutter'    => '11px',
	),
	'read_more'      => array(
		'color'       => '#334455',
		'color_hover' => '#335599',
		'top_margin'  => '9px',
	),
);
$items['sow-layout-slider']['controls']                          = array(
	'autoplay' => false,
	'speed'    => 0,
);
$items['sow-layout-slider']['frames'][0]['content']['widgets'][] = array(
	'panels_info' => array(
		'class' => 'SiteOrigin_Widget_Video_Widget',
		'grid'  => 0,
		'cell'  => 0,
		'id'    => 1,
	),
	'video'       => array( 'self_sources' => array( array( 'self_video_fallback' => home_url( '/sowb-test-frame.webm' ) ) ) ),
	'playback'    => array( 'loop' => true ),
);
$items['sow-layout-slider']['frames'][]                          = array( 'content' => array() );
$items['sow-hero']['controls']                                   = array(
	'autoplay' => false,
	'speed'    => 0,
	'unmute'   => true,
);
$items['sow-hero']['frames'][0]['background']['videos']          = array(
	array(
		'url'      => 'https://www.youtube-nocookie.com/embed/ACoastalWay',
		'autoplay' => true,
	),
);
$items['sow-hero']['frames'][0]['background']['loop_background_videos']   = true;
$items['sow-hero']['frames'][0]['background']['background_video_opacity'] = 65;
$items['sow-hero']['frames'][]                         = array( 'content' => '<h2>Sunset over the waves</h2>' );
$items['sow-video']['video']['self_sources']           = array( array( 'self_video_fallback' => home_url( '/sowb-test-frame.webm' ) ) );
$items['sow-video']['playback']                        = array(
	'hide_controls' => true,
	'loop'          => true,
);
$items['sow-slider']['controls']                       = array(
	'autoplay'                => false,
	'speed'                   => 0,
	'unmute'                  => true,
	'unmute_position'         => 'top_left',
	'background_video_mobile' => false,
);
$items['sow-slider']['frames'][0]['background_videos'] = array(
	array(
		'url'      => home_url( '/sowb-test-frame.webm' ),
		'format'   => 'video/webm',
		'autoplay' => false,
	),
);
$items['sow-post-carousel']['posts']                   = 'posts_per_page=1&posts_limit=3&orderby=post__in&post__in=' . implode( ',', $article_ids );
$items['sow-post-carousel']['default_thumbnail']       = $media;
$items['sow-post-carousel']['design']                  = array(
	'item_title' => array(
		'tag'   => 'h6',
		'font'  => 'Georgia',
		'size'  => '24px',
		'color' => '#236389',
	),
	'thumbnail'  => array(
		'thumbnail_overlay_hover_color'   => '#295533',
		'thumbnail_overlay_hover_opacity' => 0.3,
	),
);
$items['sow-post-carousel']['carousel_settings']       = array(
	'autoplay' => 'off',
	'loop'     => false,
);
$contents      = array_fill_keys( $modes, '' );
$classes       = array();
$default_image = includes_url( 'images/media/default.png' );
foreach ( Catalog::all() as $slug => $definition ) {
	list( $class, $id ) = $definition;
	$classes[ $slug ]   = $class;
	$data               = map_deep(
		$items[ $id ],
		static function ( $item ) use ( $default_image ) {
			if ( $item === '/coast.jpg' ) {
				return $default_image;
			}
			return in_array( $item, array( '/coast.mp4', '/coast.json' ), true ) ? '' : $item;
		}
	);
	if ( $slug === 'lottie-player' ) {
		$data['file_fallback'] = home_url( '/sowb-test-motion.json' );
		$data['controls']      = true;
		$data['autoplay']      = false;
	}
	$attrs = array(
		'widgetClass'  => $class,
		'widgetData'   => $data,
		'widgetMarkup' => $legacy[ $id ] ?? '<p>Earlier preview</p>',
		'widgetIcons'  => array(),
	);
	$name  = $slug === 'button' ? Blocks::LEGACY : Catalog::block( $class );
	if ( $slug === 'button' ) {
		$attrs['anchor']    = 'visit-the-bay';
		$attrs['className'] = 'route-link';
	}
	$content              = get_comment_delimited_block_content( $name, $attrs, '' ) . "\n\n";
	$contents['upgrade'] .= $content;
	if ( in_array( $slug, array( 'button', 'editor', 'image' ), true ) ) {
		$contents['conversion'] .= $content;
	}
}
foreach ( array( 'Lato:700italic', 'Lato:300', 'Lato:700italic' ) as $i => $family ) {
	$contents['fonts'] .= get_comment_delimited_block_content(
		Catalog::block( $classes['button'] ),
		array(
			'widgetClass' => $classes['button'],
			'widgetData'  => array(
				'text'   => 'Saved family ' . $i,
				'url'    => '/walk/',
				'design' => array( 'font' => $family ),
			),
		),
		''
	);
}
$reviews  = array();
$features = array();
foreach ( array( 'Dunes', 'Pines', 'Lagoon', 'Bluff' ) as $index => $name ) {
	$reviews[]  = array(
		'name'     => 'Guide ' . $name,
		'location' => $name,
		'image'    => $media,
		'text'     => str_repeat( 'Excellent picnic spots. ', $index === 0 ? 5 : 1 ),
	);
	$features[] = array(
		'title'           => $name,
		'icon_image'      => $media,
		'icon_image_size' => 'full',
		'text'            => 'Shaded path.',
	);
}
$typography = array(
	'headline'    => array(
		'headline'     => array(
			'text'         => 'Trail notes',
			'font'         => 'Georgia',
			'align'        => 'left',
			'mobile_align' => 'right',
			'margin'       => '12px',
			'line_height'  => '42',
			'font_size'    => '38px',
		),
		'sub_headline' => array(
			'text'         => 'Coastal paths',
			'align'        => 'right',
			'mobile_align' => 'center',
		),
		'divider'      => array(
			'style'        => 'solid',
			'thickness'    => 3,
			'margin'       => '11px',
			'width'        => '65%',
			'align'        => 'left',
			'mobile_align' => 'right',
		),
	),
	'author-box'  => array(
		'settings' => array(
			'avatar'         => true,
			'link_name'      => true,
			'link_all_posts' => true,
		),
		'design'   => array(
			'avatar' => array(
				'border_radius' => 16,
				'position'      => 'right',
				'size'          => 68,
			),
			'name'   => array(
				'color'         => '#124367',
				'font'          => 'Georgia',
				'margin_bottom' => '17px',
				'color_hover'   => '#119944',
			),
			'all'    => array(
				'size'        => '17px',
				'spacing'     => '7px 18px',
				'color'       => '#a84323',
				'color_hover' => '#b84133',
			),
		),
	),
	'features'    => array(
		'features'               => $features,
		'responsive'             => true,
		'icon_size'              => '32px',
		'icon_size_custom'       => true,
		'icon_spacing'           => '12px',
		'per_row'                => 3,
		'container_size'         => '56px',
		'feature_spacing'        => '14px 34px',
		'feature_spacing_mobile' => '17px',
	),
	'testimonial' => array(
		'testimonials' => $reviews,
		'design'       => array(
			'padding'                     => 8,
			'equalize_testimonial_height' => true,
			'user_position'               => 'left',
			'layout'                      => 'side',
			'image'                       => array(
				'image_shape' => 'round',
				'image_size'  => 54,
			),
		),
		'settings'     => array(
			'per_line'   => 3,
			'responsive' => array(
				'tablet' => array(
					'width'      => 780,
					'image_size' => 45,
					'per_line'   => 2,
				),
				'mobile' => array(
					'width'      => 460,
					'image_size' => 33,
					'per_line'   => 1,
				),
			),
		),
	),
);
foreach ( $typography as $slug => $configuration ) {
	$attrs                   = array(
		'widgetClass' => $classes[ $slug ],
		'widgetData'  => $configuration,
	);
	$contents['typography'] .= get_comment_delimited_block_content( Catalog::block( $classes[ $slug ] ), $attrs, '' ) . "\n";
}

$contents['appearance'] = require __DIR__ . '/appearance.php';
$contents['ordinary']   = '<!-- wp:paragraph --><p>Ordinary WordPress text</p><!-- /wp:paragraph -->';
for ( $i = 1; $i <= 10; ++$i ) {
	foreach ( array( 'button', 'editor' ) as $slug ) {
		$attrs        = array(
			'widgetClass' => $classes[ $slug ],
			'widgetData'  => $slug === 'button' ? array(
				'text' => 'Trail guide ' . $i,
				'url'  => '/walk/',
			) : array( 'text' => 'Trail notes ' . $i ),
		);
		$widget_block = get_comment_delimited_block_content( Catalog::block( $classes[ $slug ] ), $attrs, '' ) . "\n";
		if ( 1 === $i && 'button' === $slug ) {
			$contents['single'] = $widget_block;
		}
		$contents['static'] .= $widget_block;
	}
}
// A real edit must preserve unavailable fields, even when a historic
// associative array becomes a dense list after moving or deleting a row.
$accounts = array();
foreach ( array(
	2  => 'trails',
	7  => 'bikes',
	13 => 'routes',
) as $index => $label ) {
	$accounts[ $index ] = array(
		'name'          => 'instagram',
		'url'           => 'https://example.org/' . $label,
		'icon_color'    => '#321c54',
		'provider_data' => array(
			'list'    => sprintf( '%03d', $index ),
			'visible' => 'routes' !== $label,
		),
	);
}
$contents['accounts'] = get_comment_delimited_block_content(
	Catalog::block( $classes['social-media-buttons'] ),
	array(
		'widgetClass' => $classes['social-media-buttons'],
		'widgetData'  => array( 'networks' => $accounts ),
	),
	''
);

// Earlier Hero documents kept measurements in design. Layout Slider later
// split padding by device and changed the name of the extra top padding.
$old_slides = array(
	'hero'          => array(
		'frames'   => array( array( 'content' => '<h2>Harbour</h2><p>Morning</p>' ) ),
		'controls' => array( 'autoplay' => false ),
		'design'   => array(
			'width'             => 81,
			'width_unit'        => '%',
			'height'            => '340px',
			'height_responsive' => '230px',
			'padding'           => '12px',
			'extra_top_padding' => '7px',
			'padding_sides'     => '16px',
			'vertically_align'  => false,
			'heading_font'      => 'Lato:700italic',
			'heading_size'      => '24px',
			'text_font'         => 'Work Sans:300',
			'text_size'         => '16px',
			'fittext'           => false,
		),
	),
	'layout-slider' => array(
		'frames'   => array( array( 'content' => array() ), array( 'content' => array() ) ),
		'controls' => array(
			'speed'    => 175,
			'autoplay' => false,
		),
		'layout'   => array(
			'desktop'          => array(
				'height'            => '320px',
				'padding'           => '15px',
				'extra_top_padding' => '6px',
			),
			'mobile'           => array(
				'height_responsive' => '0px',
				'padding'           => '9px',
				'extra_top_padding' => '4px',
				'padding_sides'     => '0px',
			),
			'vertically_align' => true,
		),
	),
	'slider'        => array(
		'frames' => array( array( 'background_image_fallback' => home_url( '/sowb-test-wide.svg' ) ) ),
		'design' => array(
			'height'            => '',
			'height_responsive' => '114px',
		),
	),
);
foreach ( $old_slides as $slug => $slide_data ) {
	$attrs                     = array(
		'widgetClass' => $classes[ $slug ],
		'widgetData'  => $slide_data,
	);
	$contents['slide-sizing'] .= get_comment_delimited_block_content( Catalog::block( $classes[ $slug ] ), $attrs, '' ) . "\n";
}
$button_styles = array(
	array(
		'styled'                 => true,
		'background_color'       => '#116699',
		'background_color_hover' => '#28aa7b',
		'border_color_hover'     => '#213243',
		'text_color_hover'       => '#ffffff',
		'background_gradient'    => 12,
		'inset_highlight'        => 60,
	),
	array(
		'styled'              => true,
		'background_gradient' => 0,
		'inset_highlight'     => 0,
	),
	array( 'styled' => false ),
);
foreach ( $button_styles as $index => $appearance ) {
	$attrs   = array(
		'widgetClass' => $classes['contact'],
		'widgetData'  => array(
			'title'    => 'Booking ' . $index,
			'settings' => array(
				'to'          => 'bookings@example.test',
				'submit_text' => 'Request booking ' . $index,
			),
			'design'   => array(
				'labels' => array(
					'position' => 'left',
					'width'    => '25%',
				),
				'submit' => $appearance,
				'fields' => array( 'max_width' => '170px' ),
			),
			'fields'   => array(
				array(
					'type'     => 'checkboxes',
					'label'    => 'Agreement',
					'options'  => array(
						array( 'value' => 'I accept the <a href="/terms/" target="_blank">conditions</a> <strong>today</strong>.' ),
						array( 'value' => 'Acacia & Pine' ),
					),
					'required' => array( 'required' => true ),
				),
				array(
					'type'     => 'checkboxes',
					'label'    => 'Transport',
					'options'  => array( array( 'value' => 'Ferry' ) ),
					'required' => array(
						'required'        => true,
						'missing_message' => 'Choose transport',
					),
				),
				array(
					'label' => 'Route',
					'type'  => 'text',
				),
			),
		),
	);
	$booking = get_comment_delimited_block_content( Catalog::block( $classes['contact'] ), $attrs, '' ) . "\n";
	if ( empty( $contents['contact-options'] ) ) {
		$duplicate_booking = $booking;
	}
	$contents['contact-options'] .= $booking;
}
$choices                      = array(
	'widgetClass' => $classes['contact'],
	'widgetData'  => array(
		'title'    => 'Choose a route',
		'settings' => array( 'to' => 'bookings@example.test' ),
		'design'   => array(
			'labels' => array( 'size' => '18px' ),
			'submit' => array(
				'font_size' => '0px',
				'styled'    => true,
			),
		),
		'fields'   => array(
			array(
				'type'            => 'select',
				'label'           => 'Routes',
				'multiple_select' => true,
				'options'         => array(
					array( 'value' => 'Rock pool' ),
					array( 'value' => '0' ),
					array( 'value' => 'Acacia & Pine' ),
					array( 'value' => 'Cove' ),
				),
				'required'        => array( 'required' => true ),
			),
			array(
				'type'     => 'checkboxes',
				'label'    => 'Transport',
				'options'  => array( array( 'value' => 'Ferry' ) ),
				'required' => array(
					'required'        => true,
					'missing_message' => 'Select a service',
				),
			),
		),
	),
);
$contents['contact-options'] .= get_comment_delimited_block_content( Catalog::block( $classes['contact'] ), $choices, '' ) . "\n";
$contents['contact-options'] .= $duplicate_booking;
// Page Builder 2 stored blank controls explicitly for several widget families.
$blank = array(
	'contact'   => array(
		'title'  => 'Ask about the bay',
		'design' => array( 'labels' => array( 'position' => 'left' ) ),
		'fields' => array(
			array(
				'type'  => 'text',
				'label' => 'متى',
			),
			array(
				'type'  => 'text',
				'label' => 'متى',
			),
			array(
				'type'     => 'checkboxes',
				'label'    => 'Which trail?',
				'options'  => array( array( 'value' => 'Coast' ) ),
				'required' => array(
					'required'        => true,
					'missing_message' => 'Select a trail',
				),
			),
		),
	),
	'headline'  => array(
		'headline'     => array(
			'text'         => 'Harbour walk',
			'align'        => '',
			'mobile_align' => '',
		),
		'sub_headline' => array(
			'text'         => 'The coastal path',
			'align'        => '',
			'mobile_align' => '',
		),
		'divider'      => array( 'style' => '' ),
	),
	'image'     => array(
		'image_fallback' => home_url( '/sowb-test-wide.svg' ),
		'title'          => 'The trail',
		'alt'            => 'Wide beach',
		'bound'          => '',
		'title_position' => '',
	),
	'accordion' => array(
		'panels' => array(
			array(
				'title'         => 'Before you go',
				'content_text'  => 'Bring water.',
				'initial_state' => '',
			),
			array(
				'title'         => 'Conditions 東京',
				'content_text'  => 'Check the tide.',
				'initial_state' => 'closed',
			),
			array(
				'title'         => 'Contact',
				'content_text'  => 'Visit reception.',
				'initial_state' => 'open',
			),
		),
	),
);
foreach ( $blank as $slug => $item ) {
	$contents['blank'] .= get_comment_delimited_block_content(
		Catalog::block( $classes[ $slug ] ),
		array(
			'widgetClass' => $classes[ $slug ],
			'widgetData'  => $item,
		),
		''
	) . "\n";
}
// Identical instances expose shared-style pagination regressions.
$archive              = array(
	'widgetClass' => $classes['blog'],
	'widgetData'  => array(
		'template' => 'standard',
		'posts'    => 'posts_per_page=1&offset=1&orderby=post__in&post__in=' . implode( ',', $article_ids ),
		'design'   => array(
			'pagination' => array(
				'width'         => '54px',
				'border_radius' => '12px',
			),
		),
	),
);
$contents['archive']  = str_repeat( get_comment_delimited_block_content( Catalog::block( $classes['blog'] ), $archive, '' ) . "\n\n", 2 );
$portfolio            = array(
	'widgetClass' => $classes['blog'],
	'widgetData'  => array(
		'template' => 'portfolio',
		'posts'    => 'posts_per_page=3&orderby=post__in&post__in=' . implode( ',', $article_ids ),
		'settings' => array(
			'filter_categories'    => true,
			'featured_image_empty' => false,
		),
	),
);
$contents['archive'] .= get_comment_delimited_block_content( Catalog::block( $classes['blog'] ), $portfolio, '' );
foreach ( array( 'standard', 'grid', 'alternate', 'offset', 'masonry', 'portfolio' ) as $layout ) {
	$demo                 = array(
		'widgetClass' => $classes['blog'],
		'widgetData'  => array(
			'template' => $layout,
			'posts'    => 'posts_per_page=2&orderby=post__in&post__in=' . implode( ',', array_slice( $article_ids, 0, 2 ) ),
			'settings' => array(
				'featured_image_empty' => false,
				'featured_image'       => true,
				'date'                 => true,
				'columns'              => 2,
				'tag'                  => 'h4',
				'author'               => false,
			),
			'design'   => array(
				'post'           => array( 'border' => '#e6e6e6' ),
				'title'          => array( 'font_size' => '21px' ),
				'featured_image' => array(
					'hover_overlay_color'  => '#faf4d9',
					'post_title_font_size' => '21px',
				),
			),
		),
	);
	$contents['layouts'] .= get_comment_delimited_block_content( Catalog::block( $classes['blog'] ), $demo, '' ) . "\n";
}
$records              = array(
	'map'   => (object) array( 'a' ),
	'list'  => array( 'a' ),
	'empty' => (object) array(),
	'none'  => array(),
);
$contents['audience'] = get_comment_delimited_block_content(
	Blocks::LEGACY,
	array(
		'widgetClass'       => $classes['button'],
		'widgetData'        => array(
			'text'               => 'Initial route',
			'optional_extension' => $records,
			'url'                => '/routes',
		),
		'siteoriginPremium' => array(
			'disable_logged_out' => true,
			'records'            => $records,
		),
	),
	''
);
$buttons              = array(
	array(
		'widget' => array(
			'text' => 'Grid default',
			'url'  => '/default',
		),
	),
	array(
		'widget' => array(
			'text'   => 'Grid explicit',
			'url'    => '/override',
			'design' => array(
				'align'        => 'justify',
				'mobile_align' => 'center',
				'theme'        => 'atom',
				'width'        => '120px',
			),
		),
	),
);
$controls             = array(
	'tabs'                 => array(
		'tabs'   => array(
			array(
				'title'        => 'Foreshore',
				'content_text' => 'Beach',
			),
			array(
				'title'        => 'Hilltop 東京',
				'content_text' => 'Trail',
			),
		),
		'design' => array(
			'tabs_container' => array( 'border_width' => '2px 4px 3px 1px' ),
			'tabs'           => array(
				'border_width'       => '1px 2px 3px 4px',
				'border_hover_width' => '5px 6px 7px 8px',
				'border_hover_color' => '#124488',
			),
			'panels'         => array( 'border_width' => '8px 4px 6px 2px' ),
		),
	),
	'accordion'            => array(
		'panels' => array(
			array(
				'title'         => 'Coast',
				'content_text'  => 'Lagoon',
				'initial_state' => 'open',
			),
		),
		'design' => array(
			'heading' => array( 'border_width' => '3px 4px 2px 1px' ),
			'panels'  => array( 'border_width' => '1px 3px 2px 4px' ),
		),
	),
	'button-grid'          => array(
		'layout'  => array(
			'desktop' => array(
				'columns'   => 2,
				'alignment' => 'right',
				'gap'       => '20px 14px',
			),
			'mobile'  => array(
				'columns'   => 1,
				'alignment' => 'left',
				'gap'       => '8px 4px',
			),
		),
		'buttons' => $buttons,
	),
	'button'               => array(
		'text'   => 'Sibling',
		'url'    => '/sibling',
		'design' => array( 'mobile_align' => 'justify' ),
	),
	'cta'                  => array(
		'title'  => 'A custom heading',
		'design' => array(
			'fonts'  => array(
				'title_tag'         => 'h2',
				'title_font_size'   => '22px',
				'title_font_family' => 'Lato:700italic',
			),
			'layout' => array(
				'desktop' => 'left',
				'mobile'  => 'below',
			),
		),
		'button' => array(
			'text' => 'Join today',
			'url'  => '/join',
		),
	),
	'social-media-buttons' => array(
		'design'   => array(
			'theme'        => 'wire',
			'align'        => 'center',
			'mobile_align' => 'right',
			'hover'        => true,
			'padding'      => '1',
			'icon_size'    => '1.3',
			'margin'       => '0.1',
			'rounding'     => '0.25',
		),
		'networks' => array(
			array(
				'name' => 'phone',
				'url'  => 'tel:+27212345',
			),
			array(
				'name' => 'rss',
				'url'  => '/feed-one/',
			),
			array(
				'name'               => 'phone',
				'url'                => '+27 212 345',
				'icon_title'         => 'Call again',
				'icon_color'         => '#831234',
				'button_color'       => '#fefcfe',
				'border_color'       => '#d11543',
				'border_hover_color' => '#5678ab',
				'button_color_hover' => '#ee3344',
				'icon_color_hover'   => '#228933',
			),
			array(
				'name' => 'envelope',
				'url'  => 'trails@example.test',
			),
		),
	),
);
$contents['controls'] = '';
foreach ( $controls as $slug => $configuration ) {
	$attrs                 = array(
		'widgetClass' => $classes[ $slug ],
		'widgetData'  => $configuration,
	);
	$contents['controls'] .= get_comment_delimited_block_content( Catalog::block( $classes[ $slug ] ), $attrs, '' ) . "\n";
}
$archived           = static function ( $label, $legacy = false ) use ( $classes ) {
	$class = $classes['button'];
	$name  = $legacy ? Blocks::LEGACY : Catalog::block( $class );
	$data  = array(
		'widgetClass'  => $class,
		'widgetData'   => array(
			'text'     => $label,
			'url'      => '/high-tide/',
			'settings' => (object) array(),
		),
		'widgetMarkup' => '<p>Out of date label</p>',
	);
	return "<!--\n\twp:" . $name . "\n" . serialize_block_attributes( $data ) . "\n/-->";
};
$contents['copies'] = get_comment_delimited_block_content(
	'core/group',
	array(),
	'<div class="wp-block-group">' . $archived( 'Waves at high tide', true ) . "\n\n" .
	get_comment_delimited_block_content(
		'core/group',
		array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
		'<div class="wp-block-group">' . $archived( 'Protected shore' ) . '</div>'
	) . "\n\n" . $archived( 'The public estuary' ) . '</div>'
);
// Seed one stale copy while the source is public, then change its status.
// The copies tool must report the issue without modifying the existing body.
$private_upload = wp_upload_bits( $prefix . 'sheltered.png', null, file_get_contents( ABSPATH . 'wp-admin/images/w-logo-blue.png' ) );
if ( ! empty( $private_upload['error'] ) ) {
	WP_CLI::error( 'Unable to create the restricted-media fixture.' );
}
$private_media = wp_insert_attachment(
	array(
		'post_name'      => $prefix . 'sheltered',
		'post_title'     => 'Sheltered bay',
		'post_mime_type' => 'image/png',
		'post_status'    => 'inherit',
		'meta_input'     => array(
			'_sowb_browser_test'       => $session,
			'_wp_attachment_image_alt' => 'Only on the sheltered path',
		),
	),
	$private_upload['file']
);
wp_update_attachment_metadata( $private_media, wp_generate_attachment_metadata( $private_media, $private_upload['file'] ) );
$form                     = array(
	'widgetClass' => $classes['image-grid'],
	'widgetData'  => array(
		'images' => array(
			array(
				'image'          => $private_media,
				'image_fallback' => 'https://images.example.test/sheltered.png',
			),
			array(
				'image' => $media,
				'alt'   => 'The open path is still available',
			),
		),
	),
);
$contents['media-review'] = Blocks::rewrite( get_comment_delimited_block_content( Catalog::block( $classes['image-grid'] ), $form, '' ) );
wp_update_post(
	array(
		'ID'          => $private_media,
		'post_status' => 'private',
	)
);

$gallery_text             = '<div class="trail-copy"><p>[gallery link="file" ids="' . $private_media . ',' . $media . '"]</p>' .
	'<p>[caption id="attachment_' . $media . '" width="80"]<a href="/turn/"><img src="' . esc_url( $file['url'] ) . '" alt="Route symbol" width="80" /></a> Blue route[/caption]</p>' .
	'<table class="times"><tr><td>Noon</td></tr></table><ul><li>East<li>West</ul></div>';
$contents['gallery-copy'] = Blocks::rewrite(
	get_comment_delimited_block_content(
		Catalog::block( $classes['editor'] ),
		array(
			'widgetClass' => $classes['editor'],
			'widgetData'  => array(
				'text'  => $gallery_text,
				'autop' => false,
			),
		),
		''
	)
);

$contents['bakery-review'] = '[siteorigin_widget_vc so_widget_data="sowb-synthetic-review" /]';
$posts                     = array();
foreach ( $contents as $mode => $content ) {
	$page = array(
		'post_type'    => 'page',
		'post_title'   => 'SiteOrigin browser test ' . $mode,
		'post_name'    => $prefix . $mode,
		'post_content' => $content,
		'post_status'  => 'bakery-review' === $mode ? 'draft' : 'publish',
		'meta_input'   => array( '_sowb_browser_test' => $session ),
	);
	$key  = wp_insert_post( wp_slash( $page ), true );
	if ( is_wp_error( $key ) ) {
		WP_CLI::error( $key->get_error_message() );
	}
	if ( 'appearance' === $mode ) {
		$assigned = wp_set_object_terms( $key, $path_terms, 'category' );
		if ( is_wp_error( $assigned ) ) {
			WP_CLI::error( $assigned->get_error_message() );
		}
	}
	$posts[ $mode ] = array(
		'id'  => $key,
		'url' => get_permalink( $key ),
	);
}
$link_control = SiteOrigin_Widget_Field_Factory::single()->create_field(
	'destination',
	array(
		'type'           => 'link',
		'label'          => 'Saved destination',
		'readonly'       => true,
		'single'         => true,
		'post_types'     => array( 'page' ),
		'published_only' => true,
	),
	Catalog::widget( 'button' )
);
ob_start();
try {
	$link_control->render( (string) $posts['blank']['id'] );
	$link_field = ob_get_contents();
} finally {
	ob_end_clean();
}
echo wp_json_encode(
	array(
		'link'             => $link_field,
		'posts'            => $posts,
		'classes'          => $classes,
		'appearance_count' => substr_count( $contents['appearance'], '<!-- wp:sowb/' ),
		'visibility'       => (bool) has_filter( 'siteorigin_premium_block_visible' ),
		'articles'         => $article_ids,
		'media'            => $media,
		'motion'           => $motion,
		'author'           => wp_get_current_user()->display_name,
		'category'         => get_the_category( $article_ids[0] )[0]->name,
		'bakery'           => $bakery->siteorigin_widget_form(
			array(),
			$bakery::encode(
				array(
					'widget_class' => $classes['button'],
					'widget_data'  => array(
						'text'   => 'First &amp; last [1]',
						'url'    => home_url( '/orchard/' ),
						'design' => array( 'button_color' => '#24734f' ),
					),
				)
			)
		),
	)
);
