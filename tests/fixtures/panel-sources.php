<?php
/**
 * A saved builder source can outlive either editor. Inactive text remains
 * available for future editing and must not be used as public content.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Collections;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( callable $check ) {
	$layout     = array(
		'grids'      => array( array( 'cells' => 1 ) ),
		'grid_cells' => array(
			array(
				'grid'   => 0,
				'weight' => 1,
			),
		),
		'widgets'    => array(
			array(
				'text'        => 'Nested route',
				'panels_info' => array(
					'class' => 'SiteOrigin_Widget_Button_Widget',
					'grid'  => 0,
					'cell'  => 0,
					'id'    => 2,
				),
			),
		),
	);
	$old        = 'Earlier notes [sowb_unused_walk]';
	$shortcodes = 0;
	add_shortcode(
		'sowb_unused_walk',
		static function () use ( &$shortcodes ) {
			++$shortcodes;
			return 'Previous walk';
		}
	);
	try {
		foreach ( array(
			'accordion'         => 'panels',
			'tabs'              => 'tabs',
			'anything-carousel' => 'items',
		) as $slug => $key ) {
			$widget     = Catalog::widget( $slug );
			$class      = get_class( $widget );
			$name       = 'siteorigin_widgets_' . str_replace( '-', '_', $slug );
			$suffix     = 'items' === $key ? '_item_content' : '_panel_content';
			$live       = $name . '_render' . $suffix;
			$static     = $name . '_portable' . $suffix;
			$entry      = array(
				'title'          => 'Latest guide',
				'content_type'   => 'layout',
				'content_text'   => $old,
				'content_layout' => $layout,
			);
			$input      = array( $key => array( $entry ) );
			$hook_count = 0;
			$live_calls = 0;
			$provider   = static function ( $body, $item, $instance ) use ( $check, $key, &$hook_count ) {
				++$hook_count;
				$check( 'layout' === $item['content_type'] && $item['title'] === $instance[ $key ][0]['title'], 'A static provider receives the item and containing instance.' );
				return '<p>Static guide</p>';
			};
			$observe    = static function ( $body ) use ( $check, &$live_calls ) {
				++$live_calls;
				$check( '' === $body, 'A live layout provider receives no inactive text.' );
				return $body;
			};
			add_filter( $live, $observe, -1000 );
			add_filter( $static, $provider, 999, 3 );
			try {
				$copy = siteorigin_widgets_render_fallback( $class, $input );
				$check( 1 === $hook_count && 0 === $live_calls && false !== strpos( $copy, 'Static guide' ), $slug . ' copies call only the dedicated provider.' );
				$check( false === strpos( $copy, 'Earlier notes' ) && false === strpos( $copy, 'Previous walk' ), 'No previous text appears in a public copy.' );
				$html = $widget->html( $input );
				$check( 1 === $hook_count && 1 === $live_calls && false === strpos( $html, 'Earlier notes' ), 'The live layout hook still runs once with the active source.' );
			} finally {
				remove_filter( $live, $observe, -1000 );
				remove_filter( $static, $provider, 999 );
			}
			if ( ! has_filter( $static ) ) {
				$check( '' === Collections::panel( $slug, $entry, $input, true ), 'Without a static layout provider the public body is empty.' );
			}
			foreach ( array( $layout, wp_json_encode( $layout ) ) as $source ) {
				$input[ $key ][0]['content_layout'] = $source;
				$saved                              = $widget->update_without_saving( $input );
				$check( 'layout' === ( $saved[ $key ][0]['content_type'] ?? null ), 'A fresh preview retains the selected source.' );
				$check( false === strpos( $widget->html( $saved, array(), true ), 'Earlier notes' ), 'A preview keeps inactive data out of the copy.' );
				$markup  = get_comment_delimited_block_content(
					Catalog::block( $class ),
					array(
						'widgetClass' => $class,
						'widgetData'  => $input,
					),
					''
				);
				$result  = parse_blocks( Blocks::rewrite( $markup ) )[0];
				$visible = $result['innerHTML'];
				$stored  = $result['attrs']['widgetData'][ $key ][0];
				$check( 'layout' === $stored['content_type'] && $old === $stored['content_text'], 'The block keeps both the selected source and inactive text in editor data.' );
				$check( is_string( $stored['content_layout'] ) === is_string( $source ), 'A saved layout retains its encoding.' );
				$tree = is_array( $source ) ? $stored['content_layout'] : json_decode( $stored['content_layout'], true );
				$check( 'Nested route' === $tree['widgets'][0]['text'] && ! isset( $tree['widgets'][0]['panels_info']['builder'] ), 'The copy has no effect on the stored child widget.' );
				$check( false === strpos( $visible, 'Earlier notes' ) && false === strpos( $visible, 'Previous walk' ), 'An inactive field stays out of the saved HTML.' );
			}
			$entry['content_type'] = 'text';
			$entry['content_text'] = 'New notes';
			$check( false !== strpos( Collections::panel( $slug, $entry, array( $key => array( $entry ) ), true ), 'New notes' ), 'Selecting the text source works independently of saved layout data.' );
		}
		$check( 0 === $shortcodes, 'The previous text is never expanded, even before the live provider runs.' );
	} finally {
		remove_shortcode( 'sowb_unused_walk' );
	}
};
