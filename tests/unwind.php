<?php
/** Real theme post format behavior on a disposable local WordPress installation. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\SavedCopies;
use SiteOrigin\Widgets\Unwind;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_posts' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! Unwind::supported() ) {
	WP_CLI::error( 'Activate Corp, North, Unwind or Vantage on a disposable loopback site.' );
}

$prefix      = str_replace( '-', '_', get_template() );
$read_image  = $prefix . '_get_image';
$strip_image = $prefix . '_strip_image';
$checks      = 0;
$expect      = static function ( $value, $label ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}
	++$checks;
};
$session     = wp_generate_uuid4();
$image       = home_url( '/' . $session . '-photo.png' );
$sibling     = home_url( '/' . $session . '-tent.png' );
$native      = get_comment_delimited_block_content( 'core/image', array(), '<figure class="wp-block-image"><img src="' . esc_url( $sibling ) . '" alt="Shelter"/></figure>' );
$caption     = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Coastal route</p>' );
$values      = array(
	'image_fallback' => $image,
	'url'            => '/walk/',
	'alt'            => 'Footpath',
);
$class       = 'SiteOrigin_Widget_Image_Widget';
$attrs       = array(
	'widgetClass' => $class,
	'widgetData'  => $values,
);
$blocks      = array(
	'named'   => get_comment_delimited_block_content( 'sowb/siteorigin-widget-image-widget', $attrs, '' ),
	'generic' => get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' ),
);
$layout      = static function ( $type, $data ) {
	return array(
		'grids'      => array( array( 'cells' => 1 ) ),
		'grid_cells' => array(
			array(
				'grid'   => 0,
				'weight' => 1,
			),
		),
		'widgets'    => array(
			$data + array(
				'panels_info' => array(
					'class' => $type,
					'grid'  => 0,
					'cell'  => 0,
					'id'    => 0,
				),
			),
			array(
				'text'        => '<p>View the cliffs</p>',
				'panels_info' => array(
					'class' => 'SiteOrigin_Widget_Editor_Widget',
					'grid'  => 0,
					'cell'  => 0,
					'id'    => 1,
				),
			),
		),
	);
};
if ( false !== has_filter( 'content_pagination', array( 'SiteOrigin\Panels\Unwind', 'pages' ) ) ) {
	$blocks['layout'] = get_comment_delimited_block_content( 'siteorigin-panels/layout-block', array( 'panelsData' => $layout( $class, $values ) ), '' );
	$blocks['mixed']  = $blocks['named'] . "\n\n" . $blocks['layout'];
}

$id = wp_insert_post(
	array(
		'post_type'   => 'post',
		'post_status' => 'draft',
		'post_title'  => 'Image post fixture ' . $session,
	)
);
$expect( $id, 'The disposable post was created.' );
$format       = 'image';
$terms        = static function ( $items, $object, $taxonomy ) use ( $id, &$format ) {
	// Avoid creating site-wide taxonomy terms for the temporary draft.
	if ( $id === $object && 'post_format' === $taxonomy ) {
		return $format ? array( (object) array( 'slug' => 'post-format-' . $format ) ) : array();
	}
	return $items;
};
$before_query = $GLOBALS['wp_query'];
$before_post  = $GLOBALS['post'] ?? null;
$load         = static function ( $source ) use ( $id, $expect ) {
	$expect(
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_content' => $source,
				)
			)
		) === $id,
		'The draft can be updated.'
	);
	$GLOBALS['wp_query'] = new WP_Query(
		array(
			'p'           => $id,
			'post_status' => 'draft',
		)
	);
	$GLOBALS['wp_query']->the_post();
	$expect( get_the_ID() === $id, 'The loop uses the intended draft.' );
	return get_post_field( 'post_content', $id, 'raw' );
};
add_filter( 'get_the_terms', $terms, 10, 3 );
try {
	foreach ( $blocks as $name => $block ) {
		$count = 'mixed' === $name ? 2 : 1;
		foreach ( array( 'only', 'first', 'last' ) as $placement ) {
			$label  = $name . ' ' . $placement . ' ';
			$source = ( 'first' === $placement ? $native . "\n\n" : '' ) . $block . "\n\n" . ( 'last' === $placement ? $native . "\n\n" : '' ) . $caption;
			$stored = $load( $source );
			$expect( substr_count( $stored, '<img ' ) === $count + (int) ( 'only' !== $placement ), $label . 'keeps all saved images.' );
			$top  = $read_image();
			$rest = apply_filters( 'the_content', $strip_image( get_the_content() ) );
			$expect( 'only' === $placement ? ! $top : false !== strpos( $top, $sibling ), $label . 'only promotes a native picture.' );
			$expect( substr_count( $rest, $image ) === $count && false === strpos( $rest, $sibling ), $label . 'renders each live widget image once.' );
			$expect( substr_count( $rest, '/walk/' ) === $count && 1 === substr_count( $rest, 'Coastal route' ), $label . 'keeps links and native siblings.' );
			if ( in_array( $name, array( 'named', 'generic' ), true ) ) {
				$expect( (int) ( 'first' !== $placement ) === substr_count( $stored, '<span>Open link</span>' ), $label . 'labels only an anchor whose image can move.' );
				$expect( false === strpos( $rest, 'Open link' ), $label . 'does not show a copy label while active.' );
				ob_start();
				get_template_part( 'vantage' === get_template() ? 'content' : 'template-parts/content', 'image' );
				$template = ob_get_clean();
				$expect( 1 === substr_count( $template, $image ) && false === strpos( $template, 'Open link' ), $label . 'renders one linked widget picture in the actual theme template.' );
				$expect( (int) ( 'only' !== $placement ) === substr_count( $template, $sibling ), $label . 'keeps the native picture count in the theme template.' );
			}
			$expect( get_post_field( 'post_content', $id, 'raw' ) === $stored, $label . 'does not change the saved block.' );
		}
	}

	// Page Builder can stay active while only Widgets Bundle is deactivated.
	// Its Layout copy then disappears from the raw pictures the theme can choose.
	$layout_copy = get_comment_delimited_block_content(
		'siteorigin-panels/layout-block',
		array(
			'panelsData' => $layout(
				$class,
				array(
					'url'            => '/cliff/',
					'image_fallback' => $sibling,
				)
			),
		),
		'<a href="/cliff/"><img src="' . esc_url( $sibling ) . '"></a>'
	);
	foreach ( array( 'named', 'generic' ) as $name ) {
		$type     = WP_Block_Type_Registry::get_instance()->get_registered( parse_blocks( $blocks[ $name ] )[0]['blockName'] );
		$callback = $type->render_callback;
		try {
			$type->render_callback = null;
			foreach ( array(
				$layout_copy . $blocks[ $name ],
				$blocks[ $name ] . $layout_copy,
				$native . $layout_copy . $blocks[ $name ],
				$layout_copy . $native . $blocks[ $name ],
			) as $order => $inside ) {
				$group  = get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . $inside . '</div>' );
				$stored = $load( $group );
				$leaves = parse_blocks( $stored )[0]['innerBlocks'];
				$body   = $leaves[ 1 === $order ? 0 : count( $leaves ) - 1 ]['innerHTML'];
				$expect( ( $order < 2 ) === ( false !== strpos( $body, '<span>Open link</span>' ) ), 'Only a native lead displaces a widget in mixed group ' . $name . ' ' . $order . '.' );
				if ( isset( $blocks['layout'] ) ) {
					$rendered = apply_filters( 'the_content', $strip_image( get_the_content() ) );
					$expect( false !== strpos( $rendered, 'href="/walk/"' ) && ( $order < 2 ) === ( false !== strpos( $rendered, '<span>Open link</span>' ) ), 'The widget destination stays usable after only Widgets Bundle is deactivated.' );
				}
			}
		} finally {
			$type->render_callback = $callback;
		}
	}

	foreach ( array( 'named', 'generic' ) as $name ) {
		$type     = WP_Block_Type_Registry::get_instance()->get_registered( parse_blocks( $blocks[ $name ] )[0]['blockName'] );
		$callback = $type->render_callback;
		foreach ( array(
			'above'  => true,
			'below'  => false,
			'hidden' => true,
		) as $position => $linked ) {
			$settings                = $attrs;
			$settings['widgetData'] += array(
				'title'          => 'Walk the coast',
				'title_position' => $position,
				'link_title'     => $linked,
			);
			$stored                  = $load( get_comment_delimited_block_content( $type->name, $settings, '' ) );
			$block                   = parse_blocks( $stored )[0];
			$expect( hash( 'sha256', $block['innerHTML'] ) === $block['attrs']['sowFallbackHash'], 'The copy fingerprint covers its visible label.' );
			try {
				$type->render_callback = null;
				$body                  = apply_filters( 'the_content', $strip_image( $stored ) );
				$expect( false !== strpos( $body, '<a href="/walk/"><span>Open link</span></a>' ), 'The displaced picture leaves a usable link.' );
				$expect( (int) ( 'hidden' !== $position ) === substr_count( $body, 'Walk the coast' ), 'Only a visible title appears, once.' );
				$expect( ( 'above' === $position ? 2 : 1 ) === substr_count( $body, 'href="/walk/"' ), 'The separate title link retains its original setting.' );
			} finally {
				$type->render_callback = $callback;
			}
		}
	}
	foreach ( array(
		'<a href="/walk/"><img src="/track.jpg">Map</a>',
		'<a title="href=/walk/"><img src="/track.jpg"></a>',
		'<a href=""><img src="/track.jpg"></a>',
		'<img src="/track.jpg"><a href="/camp/"><img src="/tent.jpg"></a>',
	) as $markup ) {
		$expect( $markup === Unwind::copies( $id )->widget( $markup, $class ), 'Preserve nonempty links, absent destinations and later pictures.' );
	}
	$pair = $blocks['generic'] . "\n\n" . $caption . "\n\n" . $blocks['named'];
	$expect( 1 === substr_count( $load( $pair ), '<span>Open link</span>' ), 'Two image widgets on one page share one promoted picture.' );
	$split = $blocks['named'] . "\n<!--nextpage-->\n" . $blocks['generic'];
	$expect( 2 === substr_count( $load( $split ), '<span>Open link</span>' ), 'Each page can promote a separate picture.' );

	// An administrator can also fill self-closing 1.x leaves explicitly.
	$save = array( Blocks::class, 'save' );
	remove_filter( 'wp_insert_post_data', $save, 18 );
	try {
		$expect( $load( $pair ) === $pair, 'The historical post has only the original block settings.' );
	} finally {
		add_filter( 'wp_insert_post_data', $save, 18, 3 );
	}
	$plan = SavedCopies::result( $id );
	$expect( ! is_wp_error( $plan ) && 2 === $plan['changed'] && ! $plan['applied'], 'Read-only review finds both missing Image copies.' );
	$copy = SavedCopies::result( $id, false, true, $plan['check'] );
	$expect( ! is_wp_error( $copy ) && $copy['applied'] && 1 === substr_count( get_post_field( 'post_content', $id, 'raw' ), '<span>Open link</span>' ), 'Selected preparation follows the same first-image rule.' );
	$undo = SavedCopies::result( $id, true, true );
	$expect( ! is_wp_error( $undo ) && $undo['applied'] && $pair === get_post_field( 'post_content', $id, 'raw' ), 'Restore recovers every original byte.' );

	$format = '';
	$stored = $load( $blocks['named'] );
	$expect( false === strpos( $stored, 'Open link' ) && $stored === get_the_content(), 'An ordinary post keeps the original saved picture.' );

	$format                 = 'image';
	$unknown                = $attrs;
	$unknown['widgetClass'] = 'Unavailable_Test_Image_Widget';
	$missing                = get_comment_delimited_block_content( Blocks::LEGACY, $unknown, '<img src="' . esc_url( $image ) . '">' );
	$source                 = get_post( $id );
	$source->post_content   = $missing;
	$expect( array( $missing ) === Unwind::pages( array( $missing ), $source ), 'Missing generic widgets keep the only picture they can display.' );
	$source->post_content = $stored;
	$pages                = array( $stored, $native . $stored . $caption, $missing );
	$slots                = Unwind::pages( $pages, $source );
	$expect( 3 === count( $slots ) && false === strpos( $slots[0], '<img ' ) && $native . $slots[0] . $caption === $slots[1] && $missing === $slots[2], 'Each addressed page keeps its place and exact sibling markup.' );

	$expect( $pages === array_map( array( Unwind::class, 'restore' ), $slots ), 'The template leaves the original fallback intact for the content filters.' );
	$owner = $GLOBALS['post'];
	try {
		$other           = clone $owner;
		$other->ID       = $owner->ID + 1;
		$GLOBALS['post'] = $other;
		$expect( $slots[0] === Unwind::restore( $slots[0] ), 'A different post cannot restore a picture from another loop.' );
	} finally {
		$GLOBALS['post'] = $owner;
	}

	$theme = static function () {
		return 'twentytwentyfive';
	};
	add_filter( 'template', $theme );
	try {
		$expect( $stored === $load( $blocks['named'] ), 'Other themes keep ordinary link markup even for Image posts.' );
		$expect( $pages === Unwind::pages( $pages, $source ), 'Switching to a different theme leaves the saved image intact.' );
	} finally {
		remove_filter( 'template', $theme );
	}

	$type     = WP_Block_Type_Registry::get_instance()->get_registered( 'sowb/siteorigin-widget-image-widget' );
	$callback = $type->render_callback;
	try {
		$type->render_callback = null;
		$expect( array( $stored ) === Unwind::pages( array( $stored ), $source ), 'An inactive renderer retains its saved picture.' );
		$expect( 1 === substr_count( apply_filters( 'the_content', $slots[0] ), $image ), 'A renderer withdrawn after the raw template read leaves the saved picture available.' );
	} finally {
		$type->render_callback = $callback;
	}

	// A REST insert has no ID or post_format term at wp_insert_post_data.
	// An ordinary nested insert from the same REST request must stay ordinary.
	$term    = get_term_by( 'slug', 'post-format-image', 'post_format' );
	$created = 0;
	$nested  = 0;
	$writes  = array();
	$record  = static function ( $post_id, $post ) use ( &$writes ) {
		if ( 'post' === $post->post_type ) {
			$writes[] = $post_id;
		}
	};
	$request = new WP_REST_Request( 'POST', '/wp/v2/posts' );
	$request->set_param( 'title', 'Image post ' . $session );
	$request->set_param( 'format', 'image' );
	$request->set_param( 'content', $blocks['named'] );
	$another = static function ( $prepared, $current ) use ( &$nested, $request, $session, $blocks ) {
		if ( $current === $request && ! $nested ) {
			$nested = wp_insert_post(
				wp_slash(
					array(
						'post_title'   => 'Ordinary post ' . $session,
						'post_content' => $blocks['named'],
						'post_status'  => 'draft',
					)
				)
			);
		}
		return $prepared;
	};
	add_filter( 'rest_pre_insert_post', $another, PHP_INT_MAX, 2 );
	add_action( 'wp_after_insert_post', $record, 10, 2 );
	try {
		$response = rest_do_request( $request );
		$created  = $response->get_data()['id'] ?? 0;
		$expect( $created && 'image' === get_post_format( $created ) && 201 === $response->get_status(), 'The new REST post has Image format.' );
		$expect( $nested && false === strpos( get_post_field( 'post_content', $nested, 'raw' ), 'Open link' ), 'The nested standard post does not inherit the outer format.' );
		$expect( 1 === substr_count( get_post_field( 'post_content', $created, 'raw' ), '<span>Open link</span>' ), 'New image posts save an accessible static link in the initial write.' );
		$expect( array( $nested, $created ) === $writes, 'Each new post has one write.' );
		foreach ( array( null, 'standard', 'image' ) as $change ) {
			$update = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $created );
			$update->set_param( 'content', $blocks['generic'] );
			if ( null !== $change ) {
				$update->set_param( 'format', $change );
			}
			$writes = array();
			$result = rest_do_request( $update );
			$expect( 200 === $result->get_status() && array( $created ) === $writes, 'One update saves the requested generic block.' );
			$expect( (int) ( 'standard' !== $change ) === substr_count( get_post_field( 'post_content', $created, 'raw' ), '<span>Open link</span>' ), 'The request overrides the stored format only when supplied.' );
		}
	} finally {
		remove_filter( 'rest_pre_insert_post', $another, PHP_INT_MAX );
		remove_action( 'wp_after_insert_post', $record );
		foreach ( array( $nested, $created ) as $cleanup ) {
			if ( $cleanup ) {
				wp_delete_post( $cleanup, true );
			}
		}
		if ( ! $term ) {
			$new_term = get_term_by( 'slug', 'post-format-image', 'post_format' );
			if ( $new_term && ! $new_term->count ) {
				wp_delete_term( $new_term->term_id, 'post_format' );
			}
		}
	}

	$get_video    = $prefix . '_get_video';
	$filter_video = $prefix . '_filter_video';
	if ( function_exists( $get_video ) && function_exists( $filter_video ) ) {
		$format  = 'video';
		$link    = 'https://www.youtube.com/watch?v=' . substr( $session, -11 );
		$embed   = static function ( $value, $url ) use ( $link ) {
			return $link === $url ? '<iframe src="/sample-film/"></iframe>' : false;
		};
		$offline = static function () {
			return new WP_Error( 'local_clip' );
		};
		$clip    = get_comment_delimited_block_content(
			'core/embed',
			array( 'url' => $link ),
			'<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . "\n" . $link . "\n" . '</div></figure>'
		);
		add_filter( 'pre_oembed_result', $embed, PHP_INT_MAX, 2 );
		add_filter( 'pre_http_request', $offline, PHP_INT_MAX );
		try {
			foreach ( array( 'named', 'generic' ) as $name ) {
				$linked = str_replace( '/walk/', $link, $blocks[ $name ] );
				foreach ( array( $clip . "\n\n" . $linked, $linked . "\n\n" . $clip ) as $order ) {
					$stored = $load( $order );
					$expect( 1 === substr_count( $stored, $clip ), 'A native clip beside a widget stays byte-exact.' );
					$expect( false !== strpos( $get_video( true ), '/sample-film/' ), 'The theme promotes the independent video.' );
					$body = apply_filters( 'the_content', $filter_video( get_the_content() ) );
					$expect( 1 === substr_count( $body, 'href="' . $link . '"' ), 'Promoting a video keeps links to the same address in either order.' );
					$expect( 1 === substr_count( html_entity_decode( $filter_video( $stored ) ), 'href="' . $link . '"' ), 'A saved fallback retains its own destination after promotion.' );
					$older = Unwind::pages( array( $order ), get_post( $id ) )[0];
					$expect( 1 === substr_count( apply_filters( 'the_content', $filter_video( $older ) ), 'href="' . $link . '"' ), 'A self-closing historical widget preserves its destination on read.' );
				}
			}
		} finally {
			remove_filter( 'pre_oembed_result', $embed, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $offline, PHP_INT_MAX );
		}
	}

	if ( 'vantage' === get_template() ) {
		$main   = $GLOBALS['wp_the_query'];
		$format = 'video';
		try {
			foreach ( array( 'named', 'generic' ) as $name ) {
				$load( $blocks[ $name ] . "\n\n" . $caption );
				$expect( null === Unwind::vantage( null ), 'Do not supply data to a separate query.' );
				$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
				$expect( null === vantage_filter_video( get_the_content() ), 'Vantage has no independent video to display.' );
				$expect( '' === Unwind::vantage( '' ) && 'Custom' === Unwind::vantage( 'Custom' ), 'An explicit replacement stays intact.' );
				ob_start();
				get_template_part( 'content', 'video' );
				$template = ob_get_clean();
				$expect( 1 === substr_count( $template, $image ) && 1 === substr_count( $template, 'Coastal route' ), 'The Vantage Video template preserves the widget and paragraph.' );
				$current                        = $GLOBALS['post'];
				$GLOBALS['post']                = clone $current;
				$GLOBALS['post']->post_password = '0';
				$expect( null === Unwind::vantage( null ), 'A password still withholds the document.' );
				$GLOBALS['post']                  = $current;
				$GLOBALS['wp_query']->in_the_loop = false;
				$expect( null === Unwind::vantage( null ), 'An unrelated null value outside the main loop stays null.' );
			}
			$load( $caption );
			$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
			$expect( null === Unwind::vantage( null ), 'Leave ordinary posts with no widget to their owner.' );
			$format = '';
			$load( $blocks['generic'] . $caption );
			$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
			$expect( null === Unwind::vantage( null ), 'Video recovery does not affect other post formats.' );
		} finally {
			$GLOBALS['wp_the_query'] = $main;
		}
	}

	if ( class_exists( 'SiteOrigin_Panels' ) && function_exists( 'siteorigin_unwind_render_video_format_content' ) ) {
		$format = 'video';
		$video  = home_url( '/' . $session . '.mp4' );
		$movie  = $layout(
			'SiteOrigin_Widget_Video_Widget',
			array(
				'host_type' => 'self',
				'video'     => array( 'self_sources' => array( array( 'self_video_fallback' => $video ) ) ),
			)
		);
		$load( get_comment_delimited_block_content( 'siteorigin-panels/layout-block', array( 'panelsData' => $movie ), '' ) . "\n\n" . $caption );
		$top = siteorigin_unwind_get_video( true );
		ob_start();
		siteorigin_unwind_render_video_format_content();
		$rest = ob_get_clean();
		$expect( 1 === substr_count( $top, '<video' ) && false !== strpos( $top, $video ), 'The video format can play the first widget separately.' );
		$expect( false === strpos( $rest, '<video' ) && 1 === substr_count( $rest, 'View the cliffs' ) && 1 === substr_count( $rest, 'Coastal route' ), 'The video body keeps the other widgets and sibling blocks.' );
	}
} finally {
	remove_filter( 'get_the_terms', $terms, 10 );
	$GLOBALS['post']     = $before_post;
	$GLOBALS['wp_query'] = $before_query;
	wp_delete_post( $id, true );
}
WP_CLI::success( $checks . ' ' . get_template() . ' post format checks.' );
