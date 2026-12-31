<?php
/** Attachment remapping must be a single field-aware substitution. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImportedMedia;
use SiteOrigin\Widgets\WordPressImport;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$fields = array(
		'import_id'    => 81,
		'post_content' => '<!-- wp:sowb/widget-block /-->',
	);
	$record = array(
		'post_id'  => 81,
		'postmeta' => array( array( 'key' => 'siteorigin_premium_meta' ) ),
	);
	foreach ( array(
		array( 'toggle_visibility' => 'unknown' ),
		array(
			'toggle_visibility' => array(
				'target'   => 'page',
				'action'   => 'show',
				'advanced' => 'unknown',
			),
		),
		array(
			'toggle_visibility' => array(
				'target' => 'content',
				'status' => 'hide',
			),
		),
		array(
			'toggle_visibility' => array(
				'target'   => 'page',
				'action'   => 'show',
				'advanced' => array( 'scheduling' => array( 'toggle_date_from' => '2050-01-01' ) ),
			),
		),
	) as $entry ) {
		$record['postmeta'][0]['value'] = maybe_serialize( $entry );
		$check( ! empty( WordPressImport::visibility( $fields, $record )['_sow_import_restricted'] ), 'Unreadable and restricted WXR rules withhold the first saved copy.' );
	}
	foreach ( array(
		array( 'ID' => 82 ),
		array( 'import_id' => 82 ),
		array( 'post_content' => '<!-- wp:paragraph --><p>Ordinary text</p><!-- /wp:paragraph -->' ),
	) as $control ) {
		$input = $control + $fields;
		$check( $input === WordPressImport::visibility( $input, $record ), 'WXR decisions are local to the incoming widget page.' );
	}
	$record['postmeta'][0]['value'] = maybe_serialize( array( 'other' => array( 'target' => 'content' ) ) );
	$check( $fields === WordPressImport::visibility( $fields, $record ), 'Unrelated fields in a Premium document do not hide the widget.' );

	$map      = array(
		81 => 82,
		82 => 93,
	);
	$portable = array(
		'title'          => '81',
		'url'            => '/places?view=81',
		'image_fallback' => 'https://example.org/81.png',
		'custom'         => array( 'image' => 81 ),
	);
	$sample   = static function ( $one, $two ) use ( $portable ) {
		$button = array(
			'text'        => '81',
			'button_icon' => array( 'icon' => $one ),
		);
		$clip   = array(
			'file' => $two,
			'url'  => '81',
		);
		return array(
			'image'          => array( 'image' => $one ) + $portable,
			'image-grid'     => array(
				'images' => array(
					9  => array( 'image' => $two ),
					14 => array( 'image' => $one ),
				),
			),
			'price-table'    => array(
				'columns' => array(
					6 => array(
						'image' => $one,
						'price' => 82,
					),
				),
			),
			'testimonial'    => array(
				'testimonials' => array(
					array(
						'image' => $one,
						'name'  => '81',
					),
				),
			),
			'features'       => array(
				'features' => array(
					2 => array(
						'icon_image' => $one,
						'icon'       => 82,
					),
				),
			),
			'button'         => $button,
			'button-grid'    => array( 'buttons' => array( 5 => array( 'widget' => $button ) ) ),
			'cta'            => array( 'button' => $button ),
			'slider'         => array(
				'frames' => array(
					array(
						'background_image'  => $one,
						'foreground_image'  => $two,
						'background_videos' => array( $clip ),
					),
				),
			),
			'hero'           => array(
				'frames' => array(
					array(
						'buttons'    => array( array( 'button' => $button ) ),
						'background' => array(
							'image'  => $one,
							'videos' => array( $clip ),
						),
					),
				),
			),
			'google-map'     => array(
				'settings' => array( 'fallback_image' => $one ),
				'markers'  => array(
					'marker_icon'      => $one,
					'marker_positions' => array( array( 'custom_marker_icon' => $two ) ),
				),
			),
			'post-carousel'  => array(
				'default_thumbnail' => $two,
				'posts'             => 'post__in=81,82',
			),
			'recent-posts'   => array( 'recent_design' => array( 'list_style' => array( 'image' => $two ) ) ),
			'video'          => array(
				'video' => array(
					'self_sources' => array( 4 => array( 'self_video' => $two ) ),
					'self_video'   => $one,
					'self_poster'  => $two,
				),
			),
			'simple-masonry' => array( 'items' => array( 7 => array( 'image' => $two ) ) ),
		);
	};
	$before   = $sample( '81', 82 );
	$after    = $sample( '82', 93 );
	foreach ( $before as $slug => $instance ) {
		$class = Catalog::all()[ $slug ][0];
		$check( $after[ $slug ] === ImportedMedia::instance( $class, $instance, $map ), 'Only declared attachment selections change for ' . $slug . '.' );
	}
	$class = Catalog::all()['image'][0];
	foreach ( array( '81.png', '810', '81.0', '-81', '81e0', false, null, 81.0, 0, -81, str_repeat( '8', 32 ), array( 81 ) ) as $other ) {
		$data = array( 'image' => $other );
		$check( $data === ImportedMedia::instance( $class, $data, $map ), 'Do not coerce an unrecognized media selection.' );
	}
	$check( array( 'image' => '81' ) === ImportedMedia::instance( $class, array( 'image' => '81' ), array( 81 => 0 ) ), 'An unavailable upload cannot clear an original field.' );

	$extension = new class() extends SiteOrigin_Widget {
		public function __construct() {
			parent::__construct( 'sow-import-test', 'Import fixture' );
		}
		public function get_widget_form() {
			return array(
				'image'  => array( 'type' => 'text' ),
				'url'    => array( 'type' => 'link' ),
				'list'   => array( 'type' => 'multiple_media' ),
				'order'  => array( 'type' => 'multiple-media' ),
				'action' => array(
					'type'     => 'multiple_media',
					'repeater' => array( 'field' => 'items' ),
				),
			);
		}
		public function update( $new_instance, $old_instance, $form_type = 'widget' ) {
			throw new RuntimeException( 'Remapping must not invoke a widget validator.' );
		}
	};
	$custom    = get_class( $extension );
	$input     = array(
		'image'  => 82,
		'url'    => 'post: 81',
		'list'   => array(
			7  => 81,
			9  => '82',
			10 => 81,
		),
		'order'  => ' 81, 82, 502,81',
		'action' => '81,82',
	);
	$check( $input === ImportedMedia::instance( $custom, $input, $map ), 'Class availability alone is not registration.' );
	$GLOBALS['wp_widget_factory']->widgets[ $custom ] = $extension;
	try {
		$seen    = array();
		$observe = static function ( $source ) use ( &$seen ) {
			$seen[] = $source;
		};
		$check( $input === ImportedMedia::instance( $custom, $input, array(), $observe ) && array( 81, 82, 81, 81, 82, 502, 81 ) === $seen, 'The observer sees only real media fields, in source order, even without remapping.' );
		$expected          = $input;
		$expected['list']  = array(
			7  => 82,
			9  => '93',
			10 => 82,
		);
		$expected['order'] = ' 82, 93, 502,82';
		$check( $expected === ImportedMedia::instance( $custom, $input, $map + array( 'post: 81' => 93 ) ), 'Explicitly registered multiple selectors keep string shapes and repeated selections.' );
		$check( array( 'order' => '[82,"93"]' ) === ImportedMedia::instance( $custom, array( 'order' => '[81,"82"]' ), $map ), 'Preserve numeric strings inside an encoded selection.' );
	} finally {
		unset( $GLOBALS['wp_widget_factory']->widgets[ $custom ] );
	}

	$prefix = "<!-- wp:group -->\r\n<div class=\"wp-block-group\">";
	$suffix = "</div>\n<!-- /wp:group -->\n<em>81</em>";
	$attrs  = array(
		'widgetClass' => $class,
		'widgetData'  => $before['image'] + array( 'shapes' => (object) array() ),
	);
	$legacy = get_comment_delimited_block_content( Blocks::LEGACY, $attrs, '' );
	$named  = get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '<span>Old copy 81</span>' );
	$opaque = get_comment_delimited_block_content( 'core/code', array(), $legacy );
	$missed = get_comment_delimited_block_content(
		Blocks::LEGACY,
		array(
			'widgetClass'    => 'Historical_Unavailable_Travel_Widget',
			'widgetNotFound' => true,
		) + $attrs,
		''
	);
	$source = $prefix . $legacy . $named . $suffix . $opaque . $missed;
	$result = ImportedMedia::blocks( $source, $map );
	$check( $source !== $result && 0 === strpos( $result, $prefix ) && false !== strpos( $result, $suffix . $opaque . $missed ), 'Code samples, missing providers and adjacent bytes are untouched.' );
	$check( false !== strpos( $result, '<span>Old copy 81</span>' ) && 2 === substr_count( $result, '"image":"82"' ), 'Remap generic and named attributes without invoking a renderer.' );
	$check( substr_count( $source, '"shapes":{}' ) === substr_count( $result, '"shapes":{}' ), 'Keep empty object types through the import.' );
	$check( $source === ImportedMedia::blocks( $source, array( 500 => 82 ) ), 'A document with no matching selection is byte-identical.' );

	$stale = get_comment_delimited_block_content( Blocks::LEGACY, array( 'widgetNotFound' => true ) + $attrs, '' );
	$moved = parse_blocks( ImportedMedia::blocks( $stale, $map ) )[0]['attrs'];
	$check( true === $moved['widgetNotFound'] && $after['image'] === array_intersect_key( $moved['widgetData'], $before['image'] ), 'A known built-in retains the old inactive flag but resolves its declared photo.' );
	$registered = $GLOBALS['wp_widget_factory']->widgets[ $class ] ?? null;
	try {
		unset( $GLOBALS['wp_widget_factory']->widgets[ $class ] );
		$offline = parse_blocks( ImportedMedia::blocks( $stale, $map ) )[0]['attrs'];
		$check( $offline === $moved, 'Unavailable built-ins have the same declared photo without a registered widget or active provider.' );
	} finally {
		if ( $registered ) {
			$GLOBALS['wp_widget_factory']->widgets[ $class ] = $registered;
		}
	}
	foreach ( array(
		array( 'widgetNotFound' => 'unknown' ),
		array(
			'widgetNotFound' => true,
			'widgetClass'    => 'Historical_Unavailable_Travel_Widget',
		),
	) as $unresolved ) {
		$block = get_comment_delimited_block_content( Catalog::block( $class ), $unresolved + $attrs, '' );
		$check( $block === ImportedMedia::blocks( $block, $map ), 'Leave malformed markers and conflicting classes intact.' );
	}
	$refresh = false;
	$late    = static function ( $id ) {
		return 81 === $id;
	};
	$check( $source === ImportedMedia::blocks( $source, array(), $late, $refresh ) && $refresh, 'A later file triggers a refresh without rewriting the original selection.' );
	$refresh = false;
	$check( $result === ImportedMedia::blocks( $result, array(), $late, $refresh ) && ! $refresh, 'Unrelated settings, code and unavailable providers cannot schedule a refresh.' );

	$visibility = array();
	$report     = static function ( $id, $displayed ) use ( &$visibility ) {
		$visibility[] = array( $id, $displayed );
		return true;
	};
	$hidden     = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $legacy ) .
		get_comment_delimited_block_content( Blocks::LEGACY, array( 'siteoriginPremium' => array( 'disable_logged_in' => true ) ) + $attrs, '' );
	$output     = ImportedMedia::blocks( $hidden, $map, $report, $refresh );
	$check( ! $refresh && array( array( 81, false ), array( 81, false ) ) === $visibility && 2 === substr_count( $output, '"image":"82"' ), 'Hidden ancestors and direct controls still remap without requesting a public copy.' );

	$nested = array(
		'grids'      => array( array( 'cells' => 1 ) ),
		'grid_cells' => array(
			array(
				'grid'   => 0,
				'weight' => 1,
			),
		),
		'widgets'    => array(
			array(
				'image'       => 81,
				'panels_info' => array(
					'class' => $class,
					'id'    => 81,
				),
			),
		),
		'opaque'     => (object) array( '0' => (object) array() ),
	);
	$layout = array( 'frames' => array( array( 'content' => wp_json_encode( array( 'panels_data' => wp_json_encode( $nested ) ) ) ) ) );
	$mapped = ImportedMedia::instance( Catalog::all()['layout-slider'][0], $layout, $map );
	if ( is_callable( array( SiteOrigin\Panels\ImportedMedia::class, 'layout' ) ) ) {
		if ( ( new ReflectionMethod( SiteOrigin\Panels\ImportedMedia::class, 'layout' ) )->getNumberOfParameters() > 2 ) {
			$seen = array();
			$check( $layout === ImportedMedia::instance( Catalog::all()['layout-slider'][0], $layout, array(), $observe ) && array( 81 ) === $seen, 'Carry the observer through a nested Layout Builder and back to the Image widget.' );
		}
		$background            = $nested;
		$background['widgets'] = array();
		$background['grids'][0]['style']['background_image_attachment'] = 81;
		$slider     = Catalog::all()['layout-slider'][0];
		$control    = array(
			'widgetClass' => $slider,
			'widgetData'  => array( 'frames' => array( array( 'content' => array( 'panels_data' => $background ) ) ) ),
		);
		$block      = get_comment_delimited_block_content( Catalog::block( $slider ), $control, '' );
		$visibility = array();
		$refresh    = false;
		$output     = ImportedMedia::blocks( $block, $map, $report, $refresh );
		$check( ! $refresh && ! in_array( array( 81, true ), $visibility, true ) && false !== strpos( $output, '"background_image_attachment":82' ), 'A nested builder background is a real media selection but does not appear in the static copy.' );

		$doc = json_decode( json_decode( $mapped['frames'][0]['content'] )->panels_data );
		$check( 82 === $doc->widgets[0]->image && 81 === $doc->widgets[0]->panels_info->id && '{"0":{}}' === wp_json_encode( $doc->opaque ), 'Page Builder maps nested media without changing placement or keyed objects.' );
	} else {
		$check( $mapped === $layout, 'The missing layout provider retains the original nested document.' );
	}
} )();
