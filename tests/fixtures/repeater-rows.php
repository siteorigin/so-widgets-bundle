<?php
/** Existing add-on metadata follows the account, even if controls are unavailable. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$widget = Catalog::widget( 'social-media-buttons' );
	$trail  = array(
		'name'   => 'instagram',
		'url'    => 'https://example.org/trails',
		'vendor' => array(
			'list'  => '001',
			'share' => false,
		),
	);
	$bikes  = array(
		'name'   => 'instagram',
		'url'    => 'https://example.org/bikes',
		'vendor' => array(
			'list'  => '002',
			'share' => true,
		),
	);
	$news   = array(
		'name'   => 'twitter',
		'url'    => 'https://example.org/news',
		'vendor' => array(
			'list'  => '003',
			'share' => false,
		),
	);
	$before = array(
		2  => $trail,
		9  => $bikes,
		17 => $news,
	);
	$rows   = static function ( $items ) {
		return array( 'networks' => $items );
	};
	$save   = static function ( $items ) use ( $widget, $rows, $before ) {
		return $widget->update( $rows( $items ), $rows( $before ) )['networks'];
	};
	$check( array() === $save( array() ), 'Explicitly clearing every account removes every row.' );
	$check( $bikes['vendor'] === $save( array( $bikes ) )[0]['vendor'], 'Removing an earlier account does not strand later data.' );
	$inputs = array(
		array(
			'name'   => 'linkedin',
			'url'    => 'https://example.org/company',
			'vendor' => $news['vendor'],
		),
		array(
			'name' => 'x-twitter',
			'url'  => $news['url'],
		),
		array(
			'name'       => 'instagram',
			'url'        => $bikes['url'],
			'icon_color' => '#215321',
		),
		array(
			'name'       => 'instagram',
			'url'        => $trail['url'],
			'icon_color' => '#123456',
			'vendor'     => array( 'list' => 'altered' ),
		),
	);
	$after  = $save( $inputs );
	$check( count( $after ) === 4 && ! isset( $after[0]['vendor'] ), 'Inserting a different provider does not copy extension fields.' );
	$check( 'x-twitter' === $after[1]['name'] && $news['vendor'] === $after[1]['vendor'], 'A renamed account type retains its matching URL.' );
	$check( $bikes['vendor'] === $after[2]['vendor'] && '#215321' === $after[2]['icon_color'], 'Two accounts with one provider keep their distinct data as controls change.' );
	$check( $trail['vendor'] === $after[3]['vendor'] && '#123456' === $after[3]['icon_color'], 'A posted extension property cannot replace a value on a restored account.' );
	$check( $news['vendor'] === $save( array( array( 'name' => 'x-twitter' ) ) )[0]['vendor'], 'A sparse form can identify a unique provider.' );
	$check( ! isset( $save( array( array( 'name' => 'instagram' ) ) )[0]['vendor'] ), 'A repeated name alone cannot identify an account.' );
	$check(
		! isset(
			$save(
				array(
					array(
						'name' => 'x-twitter',
						'url'  => 'https://example.org/replacement',
					),
				)
			)[0]['vendor']
		),
		'A different URL cannot inherit data by name alone.'
	);
	$copy = array(
		'name' => 'instagram',
		'url'  => $bikes['url'],
	);
	$check( ! array_column( $save( array( $copy, $copy ) ), 'vendor' ), 'Two indistinguishable new rows cannot claim a single prior row.' );
	$copy['icon_color'] = '#0088zz';
	$clean              = $save( array( $copy ) )[0];
	$check( '' === $clean['icon_color'] && $bikes['vendor'] === $clean['vendor'], 'Normal field validation still applies to known controls.' );
	$block    = static function ( $items ) use ( $widget, $rows ) {
		$class = get_class( $widget );
		return get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $rows( $items ),
			),
			''
		);
	};
	$document = Blocks::rewrite( $block( $inputs ), $block( $before ) );
	$data     = parse_blocks( $document )[0]['attrs']['widgetData'];
	$check( $after === $data['networks'], 'Native Gutenberg saves use the same account matches as classic widget forms.' );
	$check( $document === Blocks::rewrite( $document, $document ), 'Opening and saving the reordered block again is stable.' );

	// Other repeaters preserve only exact, unchanged values actually submitted.
	$fields                      = array(
		'frames' => array(
			'type'   => 'repeater',
			'fields' => array( 'label' => array( 'type' => 'text' ) ),
		),
	);
	$before                      = array(
		'frames' => array(
			array(
				'label' => 'One',
				'addon' => array( 'key' => 12 ),
			),
			array(
				'label' => 'Two',
				'addon' => array( 'key' => 17 ),
			),
		),
	);
	$after                       = array( 'frames' => array_reverse( $before['frames'] ) );
	$after['frames'][0]['label'] = 'First';
	$check( $after === Values::clean( $fields, $after, $before ), 'A moved repeater row can keep unchanged extension fields while editing a control.' );
	$after['frames'][0]['addon']['key'] = 88;
	$check( ! isset( Values::clean( $fields, $after, $before )['frames'][0]['addon'] ), 'An altered unregistered field cannot be saved after moving.' );
} )();
