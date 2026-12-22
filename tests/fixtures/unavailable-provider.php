<?php
/** Older extension blocks may retain HTML generated before their audience changed. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Indexing;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $dynamic, $ref, $insert, &$calls ) {
	$name     = 'sowb/test-former-provider';
	$registry = WP_Block_Type_Registry::get_instance();
	$check( ! $registry->is_registered( $name ), 'Use an isolated former provider.' );
	$rule   = array( 'disable_logged_out' => true );
	$layout = array(
		'widgets' => array(
			array(
				'panels_info' => array( 'style' => $rule ),
				'text'        => 'Regional hours',
			),
		),
	);
	$fields = array(
		'widgetClass' => 'Local_Former_Provider_Widget',
		'widgetData'  => array(
			'panels' => array(
				array(
					'content_type'   => 'layout',
					'content_layout' => wp_json_encode( $layout ),
				),
			),
		),
	);
	$source = static function ( $type, $attrs ) {
		return get_comment_delimited_block_content( $type, $attrs, '<p>Previous sample</p>' );
	};
	$old    = $source( Blocks::LEGACY, $fields );
	$named  = $source( $name, $fields );
	$live   = 0;
	$check( '' === do_blocks( $named ), 'Withhold the old copy of an absent widget when its nested layout has an audience.' );
	$check( '' === do_blocks( $old ), 'Withhold the old generic copy under the same rule.' );
	$permit = static function () {
		return true;
	};
	add_filter( 'siteorigin_premium_block_visible', $permit, PHP_INT_MAX, 0 );
	try {
		foreach ( array( $old, $named ) as $saved ) {
			$parsed = parse_blocks( $saved )[0];
			$check( '' === Indexing::content( $ref( $insert( $saved ) ) ), 'A protected reference cannot suggest indexing a stale widget when its renderer is absent.' );
			$check( '' === Indexing::content( $saved ), 'Do not pass unavailable protected widget HTML into shared search content.' );
			$check( 'BeforeAfter' === Indexing::withoutWidgets( 'Before' . $saved . 'After' ), 'Only the guarded fallback is removed from an image pre-scan.' );
			$check( '' === do_blocks( $saved ), 'A live block grant cannot authenticate a cached nested layout.' );
			$check( '' === ( new WP_Block( $parsed ) )->render(), 'A direct render still suppresses stale HTML.' );
			$check( '' === Blocks::render( $fields, '<p>Previous sample</p>', new WP_Block( $parsed ) ), 'A direct missing-widget callback does not restore an old private copy.' );
		}
		foreach ( array( Blocks::LEGACY, $name ) as $type ) {
			$stored = get_comment_delimited_block_content( $type, $fields, '<p>Previous sample</p>' . $dynamic );
			$before = $calls;
			$check( '' === Indexing::content( $stored ) && '' === Indexing::withoutWidgets( $stored ), 'Withhold unknown dynamic children in shared analysis.' );
			$check( '' === do_blocks( $stored ) && $before === $calls, 'A missing provider cannot execute old dynamic children.' );
			$check( '' === ( new WP_Block( parse_blocks( $stored )[0] ) )->render() && $before === $calls, 'Suppress stale children even during direct WP_Block rendering.' );
			$plain = array(
				'widgetClass' => $fields['widgetClass'],
				'widgetData'  => array( 'note' => 'Public' ),
			);
			$check( false !== strpos( do_blocks( $source( $type, $plain ) ), 'Previous sample' ), 'A public extension fallback stays readable without its original provider.' );
		}
		register_block_type(
			$name,
			array(
				'render_callback' => static function () use ( &$live ) {
					++$live;
					return '<p>Current provider</p>';
				},
			)
		);
		$check( false !== strpos( do_blocks( $named ), 'Current provider' ) && 1 === $live, 'A third-party dynamic block controls its own current rendering.' );
	} finally {
		remove_filter( 'siteorigin_premium_block_visible', $permit, PHP_INT_MAX );
		if ( $registry->is_registered( $name ) ) {
			unregister_block_type( $name );
		}
	}
} )();
