<?php
/** A Gutenberg document with no Page Builder layouts uses the WB analysis view. */
defined( 'WP_CLI' ) && WP_CLI || exit;

$store_pattern = static function ( $body, $kind ) use ( $key, $token, $prefix, $expect ) {
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => $kind,
				'post_status'  => $kind === 'page' ? 'draft' : 'publish',
				'post_title'   => 'Trail stops ' . $kind,
				'post_name'    => $prefix . '-stops-' . $kind,
				'post_content' => $body,
				'meta_input'   => array( $key => $token ),
			)
		)
	);
	$expect( $id > 0, 'Save an editable page and shared block for the pattern editor check.' );
	return $id;
};
$paragraph     = static function ( $value, $attributes = array() ) {
	return get_comment_delimited_block_content( 'core/paragraph', $attributes, '<p>' . esc_html( $value ) . '</p>' );
};
$text          = $paragraph(
	'Original trail',
	array(
		'metadata' => array(
			'name'     => 'Trail',
			'bindings' => array( '__default' => array( 'source' => 'core/pattern-overrides' ) ),
		),
	)
);
$button        = $widget_block(
	'button',
	array(
		'text' => 'Download the trail guide',
		'url'  => '/guide/',
	)
);
$record        = $store_pattern( $text . "\n\n" . $button, 'wp_block' );
$shared        = static function ( $label ) use ( $record ) {
	return get_comment_delimited_block_content(
		'core/block',
		array(
			'ref'     => $record,
			'content' => array( 'Trail' => array( 'content' => $label ) ),
		),
		''
	);
};
// A published pattern may still be conditional when the original
// add-on is inactive. Exercise both a direct reference and a nested one.
$gated = $store_pattern(
	$paragraph( 'Staff only boardwalk' ) . "\n\n" .
	$widget_block(
		'button',
		array(
			'text' => 'Subscribers route guide',
			'url'  => '/private-guide/',
		)
	),
	'wp_block'
);
update_post_meta(
	$gated,
	'siteorigin_premium_meta',
	array(
		'toggle_visibility' => array(
			'target' => 'content',
			'action' => 'disable_logged_out',
		),
	)
);
$denied         = get_comment_delimited_block_content( 'core/block', array( 'ref' => $gated ), '' );
$nest           = $store_pattern( $paragraph( 'Public boardwalk' ) . "\n\n" . $denied, 'wp_block' );
$pattern_editor = $store_pattern(
	implode(
		"\n\n",
		array(
			$paragraph( 'The first lookout' ),
			$shared( 'Bay crossing' ),
			$widget_block( 'editor', array( 'text' => '<p>Take a break at the lake</p>' ) ),
			$shared( 'Clifftop path' ),
			get_comment_delimited_block_content(
				'core/group',
				array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
				'<div class="wp-block-group">' . $shared( 'Private entrance' ) . '</div>'
			),
			$denied,
			get_comment_delimited_block_content( 'core/block', array( 'ref' => $nest ), '' ),
			$paragraph( 'The final lookout' ),
		)
	),
	'page'
);
