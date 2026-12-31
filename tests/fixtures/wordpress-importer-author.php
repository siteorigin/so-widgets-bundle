<?php
/** A dormant, opted-in Author Box child survives only the matching WXR validations. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImportedAuthor;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $prefix, $item, $import, $read, $assert, &$seen ) {
	$name        = 'SiteOrigin_Widget_Author_Box_Widget';
	$widget      = Catalog::widget( $name );
	$dormant     = static function ( $fields ) {
		unset( $fields['settings']['fields']['recent_posts'], $fields['settings']['fields']['recent_posts_widget'] );
		return $fields;
	};
	$declaration = static function ( $fields, $class ) use ( $name ) {
		if ( $name === $class ) {
			$fields['settings']['fields']['recent_posts_widget'] = array(
				'type'  => 'widget',
				'class' => 'SiteOrigin_Widget_Recent_Posts_Widget',
			);
		}
		return $fields;
	};
	$author      = static function ( $query ) {
		return array(
			'settings' => array(
				'recent_posts'        => true,
				'recent_posts_widget' => array(
					'recent_query'    => $query,
					'recent_settings' => array(
						'post_title'     => true,
						'date'           => true,
						'featured_image' => true,
						'post_content'   => 'excerpt',
						'unknown'        => 'ignore',
					),
					'recent_design'   => array(
						'post'  => array( 'bottom_margin' => '12px' ),
						'title' => array( 'color' => '#036699' ),
					),
					'unknown'         => 'ignore',
				),
			),
		);
	};
	$block       = static function ( $query, $generic = false ) use ( $name, $author ) {
		return get_comment_delimited_block_content(
			$generic ? Blocks::LEGACY : Catalog::block( $name ),
			array(
				'widgetClass' => $name,
				'widgetData'  => $author( $query ),
			),
			''
		);
	};
	$from        = wp_insert_post(
		array(
			'post_title'   => $prefix . 'existing-author-target',
			'post_status'  => 'publish',
			'post_content' => '<p>Existing page.</p>',
		)
	);
	$assert( $from && isset( $seen[ $from ] ), 'Occupy a selected article ID.' );
	$host     = $from + 100;
	$selector = 'post_type=post&post__in=' . $from;
	$default  = 'posts_per_page=5';
	$partial  = array( 'post__in' => array( $from, $host + 100 ) );
	$body     = $block( $selector ) . $block( $selector, true ) . $block( $default ) . $block( 'post__in=bad' ) . $block( $partial );
	$fields   = array(
		'import_id'    => $host,
		'post_content' => $body,
	);
	$marked   = wp_slash( ImportedAuthor::mark( $fields ) );
	$assert( ImportedAuthor::matches( $marked ), 'The marker recognizes the importer input after WordPress slashing.' );
	foreach ( array(
		'ID'                 => $host,
		'import_id'          => $host + 1,
		'post_content'       => 'Changed',
		'_sow_author_import' => true,
	) as $key => $change ) {
		$assert( ! ImportedAuthor::matches( array( $key => $change ) + $marked ), 'A different ' . $key . ' cannot enable the import path.' );
	}
	$wrong = apply_filters( 'wp_import_post_data_processed', $fields, array( 'post_id' => $host + 1 ) );
	$assert( ! isset( $wrong['_sow_author_import'] ), 'Ignore a mismatched WXR item.' );
	$user = get_current_user_id();
	try {
		wp_set_current_user( 0 );
		$assert( ! ImportedAuthor::matches( $marked ), 'Changing account cancels the marker.' );
	} finally {
		wp_set_current_user( $user );
	}
	$hook    = 'siteorigin_widgets_form_options_sow-author-box';
	$write   = static function () use ( $author, $widget, $selector ) {
		return $widget->update( $author( $selector ), array() );
	};
	$approve = static function () {
		return true;
	};
	$decline = static function () {
		return false;
	};
	add_filter( $hook, $dormant, PHP_INT_MAX );
	add_filter( 'siteorigin_widgets_imported_post_fields', $declaration, PHP_INT_MAX, 2 );
	add_filter( 'siteorigin_widgets_import_dormant_author_posts', $decline, PHP_INT_MAX );
	add_filter( 'sowb_test_nested_write', $write );
	try {
		$assert( ! isset( ImportedAuthor::during( $write )['settings']['recent_posts_widget'] ), 'Without opt-in a dormant control is unregistered.' );
		remove_filter( 'siteorigin_widgets_import_dormant_author_posts', $decline, PHP_INT_MAX );
		add_filter( 'siteorigin_widgets_import_dormant_author_posts', $approve, PHP_INT_MAX );
		$assert( ! isset( $write()['settings']['recent_posts_widget'] ), 'Ordinary widget saves still need their provider.' );
		ImportedAuthor::during(
			static function () use ( $write, $assert ) {
				$assert( isset( ImportedAuthor::during( $write )['settings']['recent_posts_widget'] ), 'Allow a verified nested validation.' );
				$assert( ! isset( apply_filters( 'sowb_test_nested_write', null )['settings']['recent_posts_widget'] ), 'An unrelated callback is outside the verification scope.' );
				$assert( isset( $write()['settings']['recent_posts_widget'] ), 'Resume the outer validation.' );
			}
		);
		foreach ( array( '{"post__in":[1],"post__in":[2]}', 'post__in=17,-2', 'post__in=17&post_parent=42' ) as $ambiguous ) {
			$invalid = ImportedAuthor::during(
				static function () use ( $widget, $author, $ambiguous ) {
					return $widget->update( $author( $ambiguous ), array() );
				}
			);
			$assert( false === $invalid['settings']['recent_posts'] && ! isset( $invalid['settings']['recent_posts_widget'] ), 'An ambiguous selector leaves the feed off.' );
		}
		$batch = $import( $item( $host, 'author-page', $body ) . $item( $from, 'author-target', '<p>Intended article.</p>', 'post' ) );
		$assert( ! isset( $write()['settings']['recent_posts_widget'] ), 'Import completion releases the validation scope.' );
	} finally {
		remove_filter( 'sowb_test_nested_write', $write );
		remove_filter( $hook, $dormant, PHP_INT_MAX );
		remove_filter( 'siteorigin_widgets_imported_post_fields', $declaration, PHP_INT_MAX );
		remove_filter( 'siteorigin_widgets_import_dormant_author_posts', $decline, PHP_INT_MAX );
		remove_filter( 'siteorigin_widgets_import_dormant_author_posts', $approve, PHP_INT_MAX );
	}
	$assert( $batch[ $from ] !== $from, 'The selected article moved.' );
	$assert( ! metadata_exists( 'post', $batch[ $host ], '_sow_author_import' ), 'The marker is not post metadata.' );
	$blocks = parse_blocks( $read( $batch[ $host ] ) );
	foreach ( $blocks as $index => $part ) {
		$settings = $part['attrs']['widgetData']['settings'];
		$child    = $settings['recent_posts_widget'] ?? array();
		if ( 3 === $index ) {
			$assert( empty( $settings['recent_posts'] ) && ! $child, 'A damaged selection cannot turn into the default feed.' );
			continue;
		}
		$assert( true === $settings['recent_posts'] && ! isset( $child['unknown'] ) && ! isset( $child['recent_settings']['unknown'] ), 'Keep the toggle and reject unregistered values.' );
		$assert( true === $child['recent_settings']['featured_image'] && true === $child['recent_settings']['date'] && 'excerpt' === $child['recent_settings']['post_content'], 'Retain registered article choices.' );
		$assert( '12px' === $child['recent_design']['post']['bottom_margin'] && '#036699' === $child['recent_design']['title']['color'], 'Retain validated design choices.' );
		$value = $child['recent_query'];
		if ( 4 === $index ) {
			$assert( $partial === $value, 'A partial mapping leaves the original selection together.' );
		} elseif ( 2 === $index ) {
			$assert( $default === $value, 'The standard recent feed does not require selected articles.' );
		} else {
			$assert( 'post_type=post&post__in=' . $batch[ $from ] === str_replace( '&amp;', '&', $value ), 'Both block types follow the intended imported article.' );
		}
	}
	$assert( 5 === count( $blocks ), 'The import kept all five cases.' );
} )();
