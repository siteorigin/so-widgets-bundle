<?php
/** Exercise the actual Video format helpers in Unwind with local player replies. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Rollback;
use SiteOrigin\Widgets\SavedCopies;
use SiteOrigin\Widgets\Unwind;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_posts' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	'siteorigin-unwind' !== get_template() || ! function_exists( 'siteorigin_unwind_render_video_format_content' ) ||
	! Catalog::widget( 'video' ) || ! Catalog::widget( 'button' ) || ! Catalog::widget( 'image' ) ) {
	WP_CLI::error( 'Activate Unwind, Video Player, Button and Image on a disposable local installation.' );
}

$count                = 0;
$expect               = static function ( $result, string $label ) use ( &$count ) {
	if ( ! $result ) {
		throw new RuntimeException( $label );
	}
	++$count;
};
$owner                = get_current_user_id();
$before               = $GLOBALS['post'] ?? null;
$query                = $GLOBALS['wp_query'];
$term                 = get_term_by( 'slug', 'post-format-video', 'post_format' );
$post_id              = 0;
$token                = 'sowb-video-' . wp_generate_uuid4();
$photo                = home_url( '/' . $token . '.png' );
$file                 = home_url( '/' . $token . '.mp4' );
$target               = home_url( '/' . $token . '/' );
$hosted               = 'https://www.youtube.com/watch?v=' . substr( $token, -11 );
$defaults             = wp_embed_defaults( $hosted );
$defaults['discover'] = false;
$transient            = 'sowb_player_' . md5( wp_json_encode( array( $hosted, $defaults, get_locale() ) ) );
$core                 = 'https://www.youtube.com/watch?v=native12345';
$seen                 = array();
$embed                = static function ( $output, $url ) use ( &$seen, $core, $hosted ) {
	$seen[] = $url;
	if ( in_array( $url, array( $core, $hosted ), true ) ) {
		$path = $core === $url ? '/native-player/' : '/widget-player/';
		return '<iframe src="' . esc_url( home_url( $path ) ) . '"></iframe>';
	}
	return false;
};
$offline              = static function () {
	return new WP_Error( 'local_video_fixture' );
};
$widget               = static function ( $slug, $values, $generic ) {
	$class = get_class( Catalog::widget( $slug ) );
	return get_comment_delimited_block_content(
		$generic ? Blocks::LEGACY : Catalog::block( $class ),
		array(
			'widgetClass' => $class,
			'widgetData'  => $values,
		),
		''
	);
};
$caption              = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Outside paragraph</p>' );
$native               = get_comment_delimited_block_content(
	'core/embed',
	array( 'url' => $core ),
	'<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . "\n" . $core . "\n" . '</div></figure>'
);
$read                 = static function ( $content, $visible = true ) use ( $owner, &$post_id, $expect, $caption, &$seen ) {
	$expect(
		$post_id === wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $content . "\n\n" . $caption,
				)
			)
		),
		'Save the selected video article.'
	);
	$stored = get_post_field( 'post_content', $post_id, 'raw' );
	wp_set_current_user( 0 );
	try {
		$seen                = array();
		$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $post_id ) );
		$GLOBALS['wp_query']->the_post();
		$expect( get_the_ID() === $post_id && 'video' === get_post_format(), 'Read the selected article as a visitor.' );
		$top = siteorigin_unwind_get_video( true );
		$raw = get_the_content();
		ob_start();
		try {
			siteorigin_unwind_render_video_format_content();
			$body = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		$expect( get_post_field( 'post_content', $post_id, 'raw' ) === $stored, 'The theme reads the saved source without modifying it.' );
		$expect( (int) $visible === substr_count( $body, 'Outside paragraph' ), 'A native sibling follows only the document rule.' );
		return compact( 'top', 'body', 'stored', 'raw' );
	} finally {
		wp_set_current_user( $owner );
	}
};

add_filter( 'pre_http_request', $offline, PHP_INT_MAX );
add_filter( 'pre_oembed_result', $embed, PHP_INT_MAX, 2 );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
try {
	$post_id = wp_insert_post(
		array(
			'post_title'     => $token,
			'post_status'    => 'publish',
			'comment_status' => 'closed',
		)
	);
	$expect( $post_id && ! is_wp_error( set_post_format( $post_id, 'video' ) ), 'Create a temporary Video post.' );
	$control = $read( $native );
	$expect( false !== strpos( $control['top'], '/native-player/' ) && $control['raw'] === $control['stored'], 'The theme keeps full control over a native clip.' );

	foreach ( array( false, true ) as $generic ) {
		$button  = $widget(
			'button',
			array(
				'text' => 'Coast',
				'url'  => $target,
			),
			$generic
		);
		$picture = $widget(
			'image',
			array(
				'image_fallback' => $photo,
				'url'            => $target,
			),
			$generic
		);
		$player  = $widget(
			'video',
			array(
				'host_type' => 'self',
				'video'     => array( 'self_sources' => array( array( 'self_video_fallback' => $file ) ) ),
			),
			$generic
		);
		$movie   = $widget(
			'video',
			array(
				'host_type' => 'external',
				'video'     => array( 'external_video' => $hosted ),
				'playback'  => array( 'oembed' => true ),
			),
			$generic
		);
		foreach ( array( $button, $picture, $player, $movie ) as $block ) {
			$page = $read( $block );
			$expect( ! $page['top'] && ! array_diff( $seen, $movie === $block ? array( $hosted ) : array() ), 'The theme never looks up widget settings or a portable link as its promoted video.' );
			$expect( parse_blocks( $page['stored'] )[0]['attrs'] === parse_blocks( $page['raw'] )[0]['attrs'], 'Each dynamic block retains the same decoded attributes.' );
			$expect( ! preg_match( '~https?://~i', $page['stored'] ) && $page['stored'] === $page['raw'], 'Fresh Video-post widgets keep addresses intact without a loader.' );
			$copy = parse_blocks( $page['stored'] )[0];
			$expect( hash( 'sha256', $copy['innerHTML'] ) === $copy['attrs']['sowFallbackHash'], 'Fingerprint the actual saved HTML.' );
			$expect( 1 === Rollback::inspect( $page['stored'] )['changed'], 'The encoded copy remains recognizable for a downgrade.' );
			$expect( false !== strpos( $copy['innerHTML'], ':&#x2F;/' ), 'The encoded address is independent of WordPress version.' );
			$registered = WP_Block_Type_Registry::get_instance()->get_registered( $copy['blockName'] );
			$callback   = $registered->render_callback;
			try {
				$registered->render_callback = null;
				$inactive                    = html_entity_decode( do_blocks( siteorigin_unwind_filter_video( $page['stored'] ) ) );
				$destination                 = $player === $block ? $file : ( $movie === $block ? $hosted : $target );
				$expect( false !== strpos( $inactive, '"' . $destination . '"' ), 'A theme filter and inactive widget leave the original link or local movie playable.' );
			} finally {
				$registered->render_callback = $callback;
			}
			if ( $block === $button || $block === $picture ) {
				$expect( 1 === substr_count( $page['body'], 'href="' . $target . '"' ), 'A link remains usable.' );
				$expect( (int) ( $block === $picture ) === substr_count( $page['body'], $photo ), 'The widget image appears exactly once when configured.' );
			} elseif ( $player === $block ) {
				$expect( 1 === substr_count( $page['body'], '<video' ) && false !== strpos( $page['body'], $file ), 'A self-hosted clip stays playable in the widget.' );
			} else {
				$expect( 1 === substr_count( $page['body'], '/widget-player/' ), 'The external player keeps the configured widget wrapper.' );
			}
		}
		foreach ( array( $native . "\n\n" . $button, $button . "\n\n" . $native ) as $source ) {
			$page = $read( $source );
			$expect( 1 === substr_count( $page['raw'], $native ) && 1 === substr_count( $page['top'], '/native-player/' ), 'The native player can still be promoted in either order.' );
			$expect( false === strpos( $page['body'], '/native-player/' ) && 1 === substr_count( $page['body'], 'href="' . $target . '"' ), 'Only the promoted video is removed.' );
			$expect( ! array_diff( $seen, array( $core ) ), 'A page with a native video never attempts to embed the widget button URL.' );
		}
		$same = str_replace( $target, $core, $button );
		$page = $read( $native . "\n\n" . $same );
		$expect( 1 === substr_count( $page['top'], '/native-player/' ) && 1 === substr_count( $page['body'], 'href="' . $core . '"' ), 'Removing a featured video does not remove a button linking to the same clip.' );
		foreach ( array(
			array( 'metadata' => array( 'blockVisibility' => false ) ),
			array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
		) as $rule ) {
			$group = get_comment_delimited_block_content( 'core/group', $rule, '<div class="wp-block-group">' . $movie . '</div>' );
			$page  = $read( $group );
			$expect( ! $page['top'] && ! $seen && false === strpos( $page['body'], '/widget-player/' ), 'A hidden Group has no featured video or player.' );
		}
		if ( class_exists( 'SiteOrigin_Panels' ) ) {
			$layout = get_comment_delimited_block_content(
				'siteorigin-panels/layout-block',
				array(
					'panelsData' => array(
						'grids'      => array( array( 'cells' => 1 ) ),
						'grid_cells' => array(
							array(
								'grid'   => 0,
								'weight' => 1,
							),
						),
						'widgets'    => array(
							array(
								'panels_info' => array(
									'class' => 'SiteOrigin_Widget_Video_Widget',
									'grid'  => 0,
									'cell'  => 0,
									'id'    => 0,
								),
								'host_type'   => 'self',
								'video'       => array( 'self_sources' => array( array( 'self_video_fallback' => $file ) ) ),
							),
							array(
								'panels_info' => array(
									'class' => 'SiteOrigin_Widget_Editor_Widget',
									'grid'  => 0,
									'cell'  => 0,
									'id'    => 1,
								),
								'text'        => '<p>Hiking route</p>',
							),
						),
					),
				),
				''
			);
			$page   = $read( $layout . "\n\n" . $button );
			$expect( 1 === substr_count( $page['top'], '<video' ) && false !== strpos( $page['top'], $file ), 'A lead Layout player still belongs to the theme.' );
			$expect( 1 === substr_count( $page['body'], 'href="' . $target . '"' ) && 1 === substr_count( $page['body'], 'Hiking route' ) && false === strpos( $page['body'], '<video' ), 'Both the remaining layout and subsequent widget survive removal of the promoted player.' );
		}
		$page       = $read( $button );
		$block      = parse_blocks( $page['stored'] )[0];
		$registered = WP_Block_Type_Registry::get_instance()->get_registered( $block['blockName'] );
		$callback   = $registered->render_callback;
		try {
			$registered->render_callback = null;
			$expect( array( $page['stored'] ) === Unwind::pages( array( $page['stored'] ), get_post( $post_id ) ), 'A missing renderer leaves the fallback to its owner.' );
			$expect( 1 === substr_count( html_entity_decode( do_blocks( $page['raw'] ) ), 'href="' . $target . '"' ), 'If the renderer is withdrawn after pagination the fallback still has its original link.' );
		} finally {
			$registered->render_callback = $callback;
		}
		$source = get_post( $post_id );
		$legacy = Unwind::pages( array( $button ), $source )[0];
		$expect( false === strpos( $legacy, $target ) && parse_blocks( $legacy )[0]['attrs'] === parse_blocks( $button )[0]['attrs'], 'A historical self-closing block keeps its original attributes.' );
		$html = get_comment_delimited_block_content( 'core/html', array(), '<a href="' . $target . '">Native</a>' );
		$expect( array( $html . $legacy ) === Unwind::pages( array( $html . $button ), $source ), 'Explicit HTML outside a widget remains byte-exact.' );
		$example   = get_comment_delimited_block_content( 'core/code', array(), '<pre><code>' . $button . '</code></pre>' );
		$unknown   = get_comment_delimited_block_content(
			Blocks::LEGACY,
			array(
				'widgetClass' => 'Unavailable_Test_Widget',
				'widgetData'  => array( 'url' => $target ),
			),
			$target
		);
		$untouched = array( $example, $unknown );
		$expect( $untouched === Unwind::pages( $untouched, $source ), 'Code samples and unavailable widget owners are independent of the theme adapter.' );

		// Review an article created before Unwind could recognize the saved URLs.
		$old    = Blocks::rewrite( $button, $button );
		$edited = str_replace( '>Coast<', '>Changed<', $old );
		$expect( $old !== $edited && false !== strpos( $old, $target ), 'Prepare historic generated and edited bodies.' );
		$hidden  = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $movie );
		$history = $native . "\r\n" . $old . $hidden . $player . $edited . $unknown;
		$save    = array( Blocks::class, 'save' );
		remove_filter( 'wp_insert_post_data', $save, 18 );
		try {
			$expect(
				$post_id === wp_update_post(
					wp_slash(
						array(
							'ID'           => $post_id,
							'post_content' => $history,
						)
					)
				),
				'Save the older article exactly.'
			);
		} finally {
			add_filter( 'wp_insert_post_data', $save, 18, 3 );
		}
		$review = SavedCopies::result( $post_id );
		$expect( 4 === $review['changed'] && 3 === $review['stats']['video_urls'] && 1 === $review['stats']['eligible'], 'Count existing and protected URL updates separately from the missing self-hosted player.' );
		$expect( $history === get_post_field( 'post_content', $post_id, 'raw' ), 'The initial review leaves the article unchanged.' );
		set_post_format( $post_id, 'standard' );
		$changed = SavedCopies::result( $post_id, false, true, $review['check'] );
		$expect( is_wp_error( $changed ) && $history === get_post_field( 'post_content', $post_id, 'raw' ), 'A format change requires a new review.' );
		set_post_format( $post_id, 'video' );
		$expect( SavedCopies::result( $post_id, false, true, $review['check'] )['applied'], 'Apply the selected Video article.' );
		$prepared = get_post_field( 'post_content', $post_id, 'raw' );
		$expect( 0 === strpos( $prepared, $native . "\r\n" ) && substr( $prepared, -strlen( $unknown ) ) === $unknown, 'Keep native and unavailable blocks exact.' );
		$expect(
			false === strpos( $prepared, $hosted ) && 1 === substr_count( substr( $prepared, 0, -strlen( $unknown ) ), $target ) &&
			false !== strpos( $prepared, parse_blocks( $edited )[0]['innerHTML'] ),
			'Protect hidden settings without changing edited HTML.'
		);
		$expect( 2 === Rollback::inspect( $prepared )['changed'], 'Both unchanged generated copies have valid fingerprints after review.' );
		$expect( ! SavedCopies::result( $post_id )['changed'], 'A second review recognizes an already prepared article.' );
		$expect( SavedCopies::result( $post_id, true, true )['applied'] && $history === get_post_field( 'post_content', $post_id, 'raw' ), 'Restore the exact original Video article.' );
	}

	// Role filtering runs before wp_insert_post_data. Repeat the update with
	// a freshly serialized copy, as would occur after editing another block.
	$author = wp_insert_user(
		array(
			'user_login' => $token,
			'user_pass'  => wp_generate_password(),
			'role'       => 'author',
		)
	);
	$expect( is_int( $author ), 'Create a local Author.' );
	$created = 0;
	try {
		wp_set_current_user( $author );
		$expect( ! current_user_can( 'unfiltered_html' ), 'Use ordinary filtered writes.' );
		$input = $button . $player . $picture . $movie;
		foreach ( array( 'video', null, 'standard', 'video' ) as $format ) {
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts' . ( $created ? '/' . $created : '' ) );
			if ( null !== $format ) {
				$request->set_param( 'format', $format );
			}
			$request->set_param( 'content', $input );
			$request->set_param( 'title', $token );
			$request->set_param( 'status', 'publish' );
			$result = rest_do_request( $request );
			$expect( ( $created ? 200 : 201 ) === $result->get_status(), 'Save the Video article through REST as an Author.' );
			$created = $result->get_data()['id'];
			$stored  = get_post_field( 'post_content', $created, 'raw' );
			$expect( ( 'standard' === $format ) === (bool) preg_match( '~https?://~i', $stored ), 'Format selection only changes address encoding on Unwind Video posts.' );
			$expect( 4 === Rollback::inspect( $stored )['changed'], 'All four fingerprints survive the filtered REST write.' );
			$markup = implode( '', array_column( parse_blocks( $stored ), 'innerHTML' ) );
			foreach ( array( $target, $photo, $file, $hosted ) as $url ) {
				$expect( false !== strpos( html_entity_decode( $markup ), '"' . $url . '"' ), 'Keep the active link or playback destination in the saved HTML.' );
			}
			$input = serialize_blocks( parse_blocks( $stored ) );
		}
	} finally {
		wp_set_current_user( $owner );
		if ( $created ) {
			wp_delete_post( $created, true );
		}
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $author );
	}
	update_post_meta(
		$post_id,
		'siteorigin_premium_meta',
		array(
			'toggle_visibility' => array(
				'target' => 'content',
				'action' => 'disable_logged_out',
			),
		)
	);
	$page = $read( $native . "\n\n" . $movie, false );
	$expect( ! $page['top'] && ! $seen && false === strpos( $page['body'], '-player/' ), 'A whole-document rule withholds native and widget video together.' );
} finally {
	wp_set_current_user( $owner );
	$GLOBALS['wp_query'] = $query;
	$GLOBALS['post']     = $before;
	if ( $post_id ) {
		wp_delete_post( $post_id, true );
	}
	if ( ! $term ) {
		$new_term = get_term_by( 'slug', 'post-format-video', 'post_format' );
		if ( $new_term && ! $new_term->count ) {
			wp_delete_term( $new_term->term_id, 'post_format' );
		}
	}
	delete_transient( $transient );
	remove_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
	remove_filter( 'pre_oembed_result', $embed, PHP_INT_MAX );
	remove_filter( 'pre_http_request', $offline, PHP_INT_MAX );
}
WP_CLI::success( $count . ' ' . get_template() . ' video format checks.' );
