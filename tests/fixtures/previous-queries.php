<?php
/** Existing 1.x post selectors must still work after disabling and re-enabling their provider. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $check, $admin, $author, $selected ) {
	$enabled  = true;
	$control  = static function ( $form ) use ( &$enabled ) {
		$fields = &$form['settings']['fields'];
		if ( $enabled ) {
			$fields['recent_posts']        = array( 'type' => 'checkbox' );
			$fields['recent_posts_widget'] = array(
				'type'   => 'widget',
				'class'  => 'SiteOrigin_Widget_Recent_Posts_Widget',
				'fields' => array( 'book_label' => array( 'type' => 'text' ) ),
			);
		} else {
			unset( $fields['recent_posts'], $fields['recent_posts_widget'] );
		}
		return $form;
	};
	$hook     = 'siteorigin_widgets_form_options_sow-author-box';
	$widget   = Catalog::widget( 'author-box' );
	$class    = get_class( $widget );
	$cards    = 'SiteOrigin_Premium_Post_Carousel_Cards';
	$query    = 'post_type=post&post__in=' . implode( ',', $selected ) . '&post__not_in=' . end( $selected );
	$extra    = 'orderby=post__in&posts_per_page=1';
	$queries  = array(
		$query,
		array(
			'post_type'  => 'post',
			'post__in'   => $selected,
			'additional' => $extra,
		),
	);
	$document = '';
	$expected = array();
	$id       = 0;
	add_filter( $hook, $control, PHP_INT_MAX );
	try {
		wp_set_current_user( $admin );
		foreach ( $queries as $selection ) {
			foreach ( array( Blocks::LEGACY, Catalog::block( $class ) ) as $block ) {
				$instance   = array(
					'settings' => array(
						'link_name'           => true,
						'recent_posts'        => true,
						'recent_posts_widget' => array(
							'recent_query' => $selection,
							'book_label'   => 'The Cape',
						),
					),
				);
				$document  .= get_comment_delimited_block_content(
					$block,
					array(
						'widgetClass' => $class,
						'widgetData'  => $instance,
					),
					''
				);
				$expected[] = array( 'settings', $selection );
			}
		}
		foreach ( array( Blocks::LEGACY, Catalog::block( $cards ) ) as $block ) {
			$card_query = Blocks::LEGACY === $block ? $query : 'post_type=post&post__in=' . reset( $selected );
			$document  .= get_comment_delimited_block_content(
				$block,
				array(
					'widgetClass' => $cards,
					'widgetData'  => array( 'posts' => $card_query ),
				),
				'<p>Original cards</p>'
			);
			$expected[] = array( 'posts', $card_query );
		}

		$id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'post',
					'post_title'   => 'Temporary previous selectors',
					'post_author'  => $author,
					'post_status'  => 'draft',
					'post_content' => $document,
				)
			)
		);
		$check( $id > 0, 'Store registered post selectors before an optional provider is switched off.' );
		$enabled                         = false;
		$input                           = array(
			'settings' => array(
				'recent_posts_widget' => array(
					'recent_query' => $query,
					'book_label'   => 'Routes',
				),
			),
		);
		$edited                          = $input;
		$edited['settings']['link_name'] = true;
		$check( $input['settings']['recent_posts_widget'] === $widget->update( $edited, $input )['settings']['recent_posts_widget'], 'An unrelated edit keeps an identical dormant selector, including its plain separators.' );
		$check( ! isset( $widget->update( $edited, array() )['settings']['recent_posts_widget'] ), 'A new instance still requires the field provider.' );
		$edited['settings']['recent_posts_widget']['recent_query'] = 'post_type=post&post__in=1';
		$check( ! isset( $widget->update( $edited, $input )['settings']['recent_posts_widget'] ), 'A different dormant selector still requires the field provider.' );
		$edited['settings']['recent_posts_widget'] = array(
			'recent_query' => wp_kses_post( $query ),
			'book_label'   => 'Other',
		);
		$check( ! isset( $widget->update( $edited, $input )['settings']['recent_posts_widget'] ), 'An escaped delimiter cannot admit another edited value in the dormant control.' );
		$markup = 'post_type=post&example=<strong>Text</strong>';
		$clean  = wp_kses_post( $markup );
		$check( $clean === Queries::retained( $clean, $markup ), 'An HTML string cannot restore its old delimiters.' );
		$check( 's=Rock&amp;Roll' === Queries::retained( 's=Rock&amp;Roll', 's=Rock&Roll' ), 'Ampersands inside a search term are never decoded.' );

		foreach ( array( $admin, $author ) as $role ) {
			wp_set_current_user( $role );
			$before = parse_blocks( get_post_field( 'post_content', $id, 'raw' ) );
			foreach ( $expected as $index => $entry ) {
				if ( 'settings' === $entry[0] ) {
					$before[ $index ]['attrs']['widgetData']['settings']['link_name'] = $role === $author;
				}
			}
			$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
			$request->set_body_params( array( 'content' => serialize_blocks( $before ) ) );
			$check( 200 === rest_do_request( $request )->get_status(), 'Edit a neighboring Author Box control through the WordPress REST controller.' );
			clean_post_cache( $id );
			$after = parse_blocks( get_post_field( 'post_content', $id, 'raw' ) );
			foreach ( $expected as $index => $entry ) {
				$data = $after[ $index ]['attrs']['widgetData'];
				if ( 'settings' === $entry[0] ) {
					$child = $data['settings']['recent_posts_widget'] ?? array();
					$check( ( $role === $author ) === $data['settings']['link_name'], 'The unrelated control really changed.' );
					$check( 'The Cape' === ( $child['book_label'] ?? null ) && $entry[1] === ( $child['recent_query'] ?? null ), 'Inactive Recent Posts preserves its selector and adjacent label for both roles.' );
				} else {
					$check( $entry[1] === $data['posts'], 'A saved Cards selector keeps its original delimiters.' );
					if ( ! Blocks::resolve( $after[ $index ]['blockName'], $after[ $index ]['attrs'] ) ) {
						$check( '<p>Original cards</p>' === $after[ $index ]['innerHTML'], 'Keeping a selector leaves the missing widget copy intact.' );
					}
				}
			}
		}
		// The two Author Box pairs have identical generic and named copies
		// but distinct selectors. WordPress escapes all of them during a move.
		$moved   = array_reverse( $after );
		$outside = get_comment_delimited_block_content( 'example/list', array( 'posts' => $query ), '' );
		$request->set_body_params( array( 'content' => serialize_blocks( $moved ) . $outside ) );
		$check( 200 === rest_do_request( $request )->get_status(), 'A filtered author can reverse the old blocks without form identifiers.' );
		clean_post_cache( $id );
		$result = parse_blocks( get_post_field( 'post_content', $id, 'raw' ) );
		foreach ( array_reverse( $expected ) as $index => $entry ) {
			$data   = $result[ $index ]['attrs']['widgetData'];
			$actual = 'posts' === $entry[0] ? $data['posts'] : ( $data['settings']['recent_posts_widget']['recent_query'] ?? null );
			$check( $entry[1] === $actual && $result[ $index ]['blockName'] === $moved[ $index ]['blockName'], 'Each moved selector follows its original block and role.' );
		}
		$outside = parse_blocks( wp_kses_post( $outside ) );
		$check( end( $result ) === $outside[0], 'The neighboring non-widget block keeps the standard WordPress filtering.' );

		$enabled  = true;
		$restored = $widget->update( $input, $input );
		$check( $query === $restored['settings']['recent_posts_widget']['recent_query'], 'After reactivation the ordinary embedded widget validator still reads the saved selector.' );
		$changed = 'post_type=post&amp;post__in=' . end( $selected );
		$edited['settings']['recent_posts_widget']['recent_query'] = $changed;
		foreach ( array( $input, array() ) as $prior ) {
			$saved = $widget->update( $edited, $prior )['settings']['recent_posts_widget'];
			$check( $changed === $saved['recent_query'] && 'Other' === $saved['book_label'], 'Once registered the active child accepts new selections and preserves authored separators.' );
		}
	} finally {
		remove_filter( $hook, $control, PHP_INT_MAX );
		wp_set_current_user( $admin );
		if ( $id ) {
			wp_delete_post( $id, true );
		}
	}
};
