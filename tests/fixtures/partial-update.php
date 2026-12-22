<?php
/**
 * Exercise a partial widget edit before and after the normal WordPress save.
 * The seed reproduces a historical representation on this disposable draft.
 */
use SiteOrigin\Widgets\Catalog;

return static function ( $expect, $create, $actions ) {
	$class  = get_class( Catalog::widget( 'editor' ) );
	$editor = SiteOrigin_Widgets_Widget_Manager::get_widget_instance( $class );
	if ( ! $editor instanceof SiteOrigin_Widget ) {
		return;
	}
	$reader = SiteOrigin_Widgets_Bundle_AI_Exposure::single();
	$expect( $reader->validate_post_id( PHP_INT_MAX ) && $reader->validate_post_id( '7' ), 'Representable post identifiers can be read.' );
	$too_large = (string) PHP_INT_MAX . '8';
	$expect( ! $reader->validate_post_id( $too_large ) && ! $reader->validate_post_id( '07' ) && ! $reader->validate_post_id( true ), 'Only canonical positive integers identify a draft.' );
	$expect( is_wp_error( $actions->widget_get( array( 'post_id' => $too_large ) ) ) && is_wp_error( $reader->read_widgets( $too_large ) ), 'An oversized ID does not resolve to another post.' );
	$filter  = 'siteorigin_widgets_sanitize_instance_sow-editor';
	$earlier = array(
		'title'                => 'Evening tide',
		'text'                 => "<p>Find the cliffs.</p>\r\n[trail_height unit=\"m\"]\n<iframe src=\"/local-map\"></iframe>",
		'text_selected_editor' => 'tinymce',
		'autop'                => 1,
		'retired_control'      => 'old',
		'_sow_form_timestamp'  => 22,
	);
	$seed    = static function () use ( $earlier ) {
		return $earlier;
	};
	$attrs   = array(
		'widgetClass' => $class,
		'widgetData'  => $earlier,
	);
	$block   = get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' );
	add_filter( $filter, $seed, 100 );
	try {
		$id = $create( 'Partial draft changes', $block );
	} finally {
		remove_filter( $filter, $seed, 100 );
	}
	// A block theme can expose a virtual archive template for a page without
	// changing the selected template. This is how the WooCommerce Shop works.
	$archive = $create( 'Catalog with a virtual template', $block );
	update_post_meta( $archive, '_wp_page_template', 'selected-before-the-shop.php' );
	$virtual = static function ( $value, $post_id, $key, $single ) use ( $archive ) {
		if ( null === $value && $archive === (int) $post_id && '_wp_page_template' === $key ) {
			return $single ? 'archive-product' : array( 'archive-product' );
		}
		return $value;
	};
	$before  = get_post_field( 'post_content', $archive, 'raw' );
	$prior   = array_keys( wp_get_post_revisions( $archive ) );
	add_filter( 'get_post_metadata', $virtual, 10, 4 );
	try {
		$expect( 'archive-product' === get_post_meta( $archive, '_wp_page_template', true ), 'The shop sees a dynamic archive template.' );
		$revision = $actions->widget_update(
			array(
				'post_id'     => $archive,
				'widget_data' => array( 'title' => 'Riverside market' ),
			)
		);
	} finally {
		remove_filter( 'get_post_metadata', $virtual, 10 );
	}
	clean_post_cache( $archive );
	$after = get_post_field( 'post_content', $archive, 'raw' );
	$expect( ! is_wp_error( $revision ) && 'ok' === $revision['status'], 'A widget-only edit must not validate a virtual page template.' );
	$expect( $after !== $before && false !== strpos( $after, 'Riverside market' ), 'The requested content change is stored.' );
	$expect( 'selected-before-the-shop.php' === get_post_meta( $archive, '_wp_page_template', true ), 'The actual stored template survives the change.' );
	if ( wp_revisions_enabled( get_post( $archive ) ) ) {
		$recorded = false;
		foreach ( wp_get_post_revisions( $archive ) as $entry ) {
			if ( ! in_array( $entry->ID, $prior, true ) && $entry->post_content === $after ) {
				$recorded = true;
			}
		}
		$expect( $recorded, 'WordPress creates a matching revision after updating the widget.' );
	}

	$load = static function () use ( $id ) {
		return parse_blocks( get_post_field( 'post_content', $id, 'raw' ) )[0]['attrs']['widgetData'];
	};
	$expect( $load()['text'] === $earlier['text'] && $load()['autop'] === 1, 'A previous widget saved rich text and a numeric checkbox.' );
	$calls  = 0;
	$mutate = static function ( $values ) use ( &$calls ) {
		++$calls;
		$values['title'] .= ' (edited)';
		$values['text']   = 'Reformatted copy [trail_height]';
		$values['autop']  = false;
		unset( $values['retired_control'] );
		return $values;
	};
	$verify = static function ( $entry ) use ( $expect, $earlier, &$calls ) {
		$expect( 1 === $calls, 'Run the custom update handler exactly once.' );
		$expect( $entry['title'] === 'Low tide (edited)', 'Accept the returned title for an explicit edit.' );
		$expect( $entry['autop'] === 1 && $entry['text'] === $earlier['text'], 'An omitted checkbox and text retain their exact existing values.' );
		$expect( ! array_key_exists( 'retired_control', $entry ), 'A removed control stays removed.' );
		$expect( $entry['_sow_form_timestamp'] > $earlier['_sow_form_timestamp'], 'A successful change receives the validator timestamp.' );
	};
	add_filter( $filter, $mutate );
	try {
		$patch  = array( 'title' => 'Low tide' );
		$bridge = SiteOrigin_Widgets_Bundle_Widget_Block::single();
		$bridge->setup_rest_validation();
		$changed = $bridge->sanitize_widget_block_untrusted( $attrs, $patch );
		$verify( $changed['widgetData'] );
		$calls    = 0;
		$response = $actions->widget_update(
			array(
				'post_id'     => $id,
				'widget_data' => $patch,
			)
		);
		$expect( 'ok' === $response['status'] && $response['updated'], 'A single draft widget accepts a partial update.' );
		$verify( $load() );
		// Earlier filters may change the proposed body. Those versions must
		// take the ordinary validation path, even during a scoped patch.
		$calls  = 0;
		$adjust = static function ( $values, $input ) use ( $id ) {
			if ( (int) ( $input['ID'] ?? 0 ) === $id && 'revision' !== $values['post_type'] ) {
				$values['post_content'] = str_replace( 'North track (edited)', 'Trail to the north', $values['post_content'] );
			}
			return $values;
		};
		add_filter( 'wp_insert_post_data', $adjust, 17, 2 );
		try {
			$response = $actions->widget_update(
				array(
					'post_id'     => $id,
					'widget_data' => array( 'title' => 'North track' ),
				)
			);
			$expect( 'ok' === $response['status'] && 2 === $calls, 'A changed proposal goes through the widget validator.' );
			$expect( 'Trail to the north (edited)' === $load()['title'], 'The incoming replacement edit was validated.' );
		} finally {
			remove_filter( 'wp_insert_post_data', $adjust, 17 );
		}
		$calls     = 0;
		$submitted = $bridge->sanitize_widget_block_untrusted( $attrs, array( 'text' => $earlier['text'] ) );
		$expect( 1 === $calls && false === strpos( $submitted['widgetData']['text'], '[' ), 'An explicitly supplied value is filtered even when equal to its previous value.' );
		$expect( $submitted['widgetData']['title'] === $earlier['title'], 'An omitted title stays exact.' );
	} finally {
		remove_filter( $filter, $mutate );
	}

	$accordion = Catalog::widget( 'accordion' );
	if ( ! SiteOrigin_Widgets_Widget_Manager::get_widget_instance( get_class( $accordion ) ) ) {
		return;
	}
	$first  = array(
		'title'        => 'Marsh',
		'content_text' => '[marsh_map]',
		'autop'        => 1,
	);
	$second = array(
		'title'        => 'Lake',
		'content_text' => '[lake_map]',
		'autop'        => 0,
	);
	$source = array(
		'widgetClass' => get_class( $accordion ),
		'widgetData'  => array(
			'panels' => array(
				2 => $first,
				5 => $second,
			),
		),
	);
	$write  = static function ( $request ) use ( $bridge, $source ) {
		$attrs = $bridge->sanitize_widget_block_untrusted( $source, array( 'panels' => $request ) );
		return $attrs['widgetData']['panels'];
	};
	$rows   = $write( array( 5 => array( 'title' => 'Lagoon' ) ) );
	$expect( array( 2, 5 ) === array_keys( $rows ) && $rows[2] === $first, 'A partial update addresses the saved row by key.' );
	$expect( 'Lagoon' === $rows[5]['title'] && 0 === $rows[5]['autop'] && '[lake_map]' === $rows[5]['content_text'], 'Unsubmitted fields remain exact even in an edited row.' );
	$extra = $write( array( 1 => array( 'title' => 'Pier' ) ) );
	$expect( array( 2, 5, 1 ) === array_keys( $extra ) && 'Pier' === $extra[1]['title'] && empty( $extra[1]['content_text'] ), 'Appending a lower unused index never borrows a different panel.' );
	$expect( array() === $write( array() ), 'An explicit empty list removes all entries.' );
	$direct = $accordion->update( $source['widgetData'], array() );
	$expect( array( 0, 1 ) === array_keys( $direct['panels'] ), 'Normal form saves still use the order on screen.' );
};
