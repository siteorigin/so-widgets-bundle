<?php
/** Real theme post format behavior on a disposable local WordPress installation. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Unwind;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'edit_posts' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	'siteorigin-unwind' !== get_template() || ! function_exists( 'siteorigin_unwind_get_image' ) ) {
	WP_CLI::error( 'Activate Unwind on a disposable loopback site.' );
}

$checks  = 0;
$expect  = static function ( $value, $label ) use ( &$checks ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}
	++$checks;
};
$session = wp_generate_uuid4();
$image   = home_url( '/' . $session . '-photo.png' );
$sibling = home_url( '/' . $session . '-tent.png' );
$native  = get_comment_delimited_block_content( 'core/image', array(), '<figure class="wp-block-image"><img src="' . esc_url( $sibling ) . '" alt="Shelter"/></figure>' );
$caption = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Coastal route</p>' );
$values  = array(
	'image_fallback' => $image,
	'url'            => '/walk/',
	'alt'            => 'Footpath',
);
$class   = 'SiteOrigin_Widget_Image_Widget';
$attrs   = array(
	'widgetClass' => $class,
	'widgetData'  => $values,
);
$blocks  = array(
	'named'   => get_comment_delimited_block_content( 'sowb/siteorigin-widget-image-widget', $attrs, '' ),
	'generic' => get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' ),
);
$layout  = static function ( $type, $data ) {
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
		'post_title'  => 'Unwind fixture ' . $session,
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
			$top  = siteorigin_unwind_get_image();
			$rest = apply_filters( 'the_content', siteorigin_unwind_strip_image( get_the_content() ) );
			$expect( 'only' === $placement ? ! $top : false !== strpos( $top, $sibling ), $label . 'only promotes a native picture.' );
			$expect( substr_count( $rest, $image ) === $count && false === strpos( $rest, $sibling ), $label . 'renders each live widget image once.' );
			$expect( substr_count( $rest, '/walk/' ) === $count && 1 === substr_count( $rest, 'Coastal route' ), $label . 'keeps links and native siblings.' );
			$expect( get_post_field( 'post_content', $id, 'raw' ) === $stored, $label . 'does not change the saved block.' );
		}
	}

	$format = '';
	$stored = $load( $blocks['named'] );
	$expect( $stored === get_the_content(), 'An ordinary post keeps the original saved picture.' );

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
		return 'siteorigin-corp';
	};
	add_filter( 'template', $theme );
	try {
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
WP_CLI::success( $checks . ' Unwind post format checks.' );
