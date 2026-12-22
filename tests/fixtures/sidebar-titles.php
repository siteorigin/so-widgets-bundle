<?php
/** Dynamic titles and portable equivalents on the two widget block names. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\SavedCopies;

return static function ( $expect ) {
	$editor   = Catalog::widget( 'editor' );
	$class    = get_class( $editor );
	$instance = array(
		'title' => 'Cape path',
		'text'  => '<p>Carry water</p>',
	);
	$marker   = array( '_sow_plain_title' => true );
	$updated  = $editor->update( $instance, array() );
	$expect( $updated === $editor->update( $updated + $marker, $updated + $marker ), 'A title marker cannot change field values or timestamps.' );
	$expect( ! isset( $editor->update( $instance + $marker, array() )['_sow_plain_title'] ), 'The widget form validator drops block presentation state.' );
	$area  = static function ( $source ) {
		return apply_filters( 'widget_block_content', $source, array( 'content' => $source ), new WP_Widget_Block() );
	};
	$check = static function ( $output, $heading, $context ) use ( $expect ) {
		$expect( false !== strpos( $output, 'Cape path' ) && false !== strpos( $output, 'Carry water' ), 'Title and text at ' . $context . '.' );
		$expect( $heading === ( false !== strpos( $output, 'widget-title' ) ), 'Title style at ' . $context . '.' );
	};
	foreach ( array( Blocks::LEGACY, Catalog::block( $class ) ) as $name ) {
		$make = static function ( $value ) use ( $name, $class ) {
			return get_comment_delimited_block_content(
				$name,
				array(
					'widgetClass' => $class,
					'widgetData'  => $value,
				),
				''
			);
		};
		$raw  = $make( $instance + $marker );
		$check( do_blocks( $raw ), true, 'an ordinary post' );
		$check( $area( $make( $instance ) ), true, 'an untouched widget' );
		$check( $area( $raw ), false, 'a marked widget' );
		$wrapped = static function ( $body ) use ( $raw ) {
			return 'sowb-article' === $body ? apply_filters( 'the_content', $raw ) : $body;
		};
		add_filter( 'widget_block_content', $wrapped, 2 );
		try {
			$check( $area( 'sowb-article' ), true, 'an article printed inside a sidebar' );
		} finally {
			remove_filter( 'widget_block_content', $wrapped, 2 );
		}
		$embedded = static function ( $body ) use ( $area, $raw ) {
			return 'sowb-area' === $body ? $area( $raw ) : $body;
		};
		add_filter( 'the_content', $embedded, 2 );
		try {
			$check( apply_filters( 'the_content', 'sowb-area' ), false, 'a sidebar printed inside an article' );
		} finally {
			remove_filter( 'the_content', $embedded, 2 );
		}
		$other  = array( 'content' => $make( $instance ) );
		$prior  = array( 4 => $other );
		$values = Blocks::saveArea( array( array( 'content' => $raw ) ) + $prior, $prior );
		$expect( $other === $values[4], 'An edit leaves an untouched neighboring block exactly as stored.' );
		$saved = parse_blocks( $values[0]['content'] )[0];
		$expect( true === $saved['attrs']['widgetData']['_sow_plain_title'], 'The marker survives a real block save.' );
		$check( $saved['innerHTML'], false, 'a saved sidebar copy' );
		$check( parse_blocks( Blocks::rewrite( $raw ) )[0]['innerHTML'], true, 'a saved post copy' );
		$prepared = SavedCopies::inspect( $raw, 0, 0, true );
		$check( parse_blocks( $prepared['content'] )[0]['innerHTML'], false, 'a prepared legacy sidebar copy' );
		$exclude = static function ( $previous, $type, $input ) use ( $class ) {
			return $previous || ( $class === $type && 'Cape path' === ( $input['title'] ?? '' ) );
		};
		add_filter( 'siteorigin_widgets_block_exclude_widget', $exclude, 20, 3 );
		try {
			$check( $area( $raw ), true, 'an extension with live titles' );
		} finally {
			remove_filter( 'siteorigin_widgets_block_exclude_widget', $exclude, 20 );
		}
	}
	foreach ( array( 'blog', 'post-carousel', 'contact', 'recent-posts' ) as $slug ) {
		$widget = Catalog::widget( $slug );
		$expect( $widget && ! Blocks::areaTitle( $widget, $marker ), 'Always-rendered widgets keep headings, including ' . $slug . '.' );
	}
};
