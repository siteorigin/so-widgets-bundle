<?php
/** Compare visible copy and image attributes on a real Media Library item. */
defined( 'WP_CLI' ) && WP_CLI || exit;

( static function ( $id, $widget, $check ) {
	$class   = get_class( $widget );
	$data    = array(
		'image'          => $id,
		'alt'            => 'Steep hillside',
		'url'            => '/trails/',
		'title'          => '',
		'title_position' => '',
	);
	$update  = static function ( $caption ) use ( $id ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $id,
					'post_title'   => 'Headland trail',
					'post_excerpt' => $caption,
				)
			)
		);
	};
	$version = static function ( $record ) use ( $class, $widget ) {
		return array(
			$widget->html( $record ),
			siteorigin_widgets_render_fallback( $class, $record ),
		);
	};
	$update( '' );
	foreach ( $version( $data ) as $html ) {
		$tag = new WP_HTML_Tag_Processor( $html );
		$check( $tag->next_tag( 'a' ) && '/trails/' === $tag->get_attribute( 'href' ), 'Retain the image destination.' );
		$check( $tag->next_tag( 'img' ) && 'Steep hillside' === $tag->get_attribute( 'alt' ) && 'Headland trail' === $tag->get_attribute( 'title' ), 'A hidden image title is available to overlays and stays distinct from alt text.' );
		$check( '' === trim( wp_strip_all_tags( $html ) ), 'A missing position cannot become a new caption.' );
	}
	$update( 'Sea cliffs & ferns' );
	foreach ( array( 'hidden', 'above', 'below' ) as $position ) {
		$row        = array(
			'title_position' => $position,
			'link_title'     => true,
		) + $data;
		$versions   = $version( $row );
		$source     = get_comment_delimited_block_content(
			\SiteOrigin\Widgets\Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $row,
			),
			''
		);
		$versions[] = parse_blocks( \SiteOrigin\Widgets\SavedCopies::inspect( $source, 0, 0, true )['content'] )[0]['innerHTML'];
		foreach ( $versions as $html ) {
			$tag = new WP_HTML_Tag_Processor( $html );
			$check( $tag->next_tag( 'img' ) && 'Sea cliffs & ferns' === $tag->get_attribute( 'title' ), 'An attachment caption takes priority over a bare attachment title.' );
			$visible = trim( html_entity_decode( wp_strip_all_tags( $html ) ) );
			$check( ( 'hidden' === $position ? '' : 'Sea cliffs & ferns' ) === $visible, 'Only the selected caption appears as visible text.' );
			if ( 'hidden' !== $position ) {
				$check( ( 'above' === $position ) === ( strpos( $html, '>Sea cliffs' ) < strpos( $html, '<img' ) ), 'Retain the selected position before or after the image.' );
				$check( 2 === substr_count( $html, 'href="/trails/"' ), 'Link the title separately from the thumbnail.' );
			}
		}
	}
	$data['title']          = 'Our route';
	$data['title_position'] = 'below';
	foreach ( $version( $data ) as $html ) {
		$check( 'Our route' === trim( wp_strip_all_tags( $html ) ), 'An explicit widget title takes precedence.' );
	}
} )( $attachment, $photo, $expect );
