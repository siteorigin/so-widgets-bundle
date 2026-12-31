<?php
/** A selected post reference must be distinct from a numeric media field and an ordinary URL. */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ImportedLinks;
use SiteOrigin\Widgets\ImportedMedia;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$button  = Catalog::all()['button'][0];
	$image   = Catalog::all()['image'][0];
	$source  = 'post: 81';
	$map     = array(
		81      => 82,
		$source => 94,
	);
	$old     = array(
		'text' => $source,
		'url'  => $source,
	);
	$changed = array(
		'text' => $source,
		'url'  => 'post: 94',
	);
	$media   = array(
		'image' => '81',
		'url'   => $source,
	);
	$heard   = array();
	$plain   = static function ( int $id ) use ( &$heard ) {
		$heard[] = $id;
	};
	$listen  = static function ( $id ) use ( &$heard ) {
		$heard[] = $id;
	};

	foreach ( array( array(), array( 81 => 82 ) ) as $attachments ) {
		$check( $old === ImportedMedia::instance( $button, $old, $attachments, $plain ), 'Existing attachment observers still receive only integers.' );
		ImportedMedia::instance( $image, $media, $attachments, $plain );
	}
	$check( array( 81, 81 ) === $heard, 'The numeric callback never receives string destinations.' );
	$heard = array();
	$check( $old === ImportedMedia::instance( $button, $old, array( $source => 0 ), $listen ) && array( $source ) === $heard, 'Only explicit target keys request link observation.' );
	$check( $changed === ImportedMedia::instance( $button, $old, $map ), 'Do not replace matching Button text.' );
	$check(
		array(
			'image' => '82',
			'url'   => 'post: 94',
		) === ImportedMedia::instance( $image, $media, $map ),
		'Named and numeric keys select different data.'
	);
	foreach ( array(
		'/go/?page=81',
		'https://example.org/post: 81',
		'81',
		'post: 0',
		'post: 081',
		'post:81',
		'post: 81#place',
		'post: 81 ',
		'post: 123456789123456789123456',
		'[destination value="post: 81"]',
	) as $other ) {
		$data  = array( 'url' => $other );
		$heard = array();
		$check( $data === ImportedMedia::instance( $button, $data, $map + array( $other => 21 ), $listen ) && ! $heard, 'Only canonical controls match, even when map keys are malformed.' );
	}

	// An extension can add link controls or replace the built-in field.
	$replacement = static function ( $fields ) {
		$fields['url']    = array( 'type' => 'text' );
		$fields['custom'] = array( 'type' => 'link' );
		return $fields;
	};
	if ( isset( $GLOBALS['wp_widget_factory']->widgets[ $button ] ) ) {
		add_filter( 'siteorigin_widgets_form_options_sow-button', $replacement, 100 );
		try {
			$data = array(
				'url'    => $source,
				'custom' => $source,
			);
			$check( $data === ImportedMedia::instance( $button, $data, $map ), 'A replacement field and an add-on link cannot silently join a native transfer.' );
		} finally {
			remove_filter( 'siteorigin_widgets_form_options_sow-button', $replacement, 100 );
		}
	}

	$cards = 'SiteOrigin_Premium_Post_Carousel_Cards';
	if ( ! class_exists( $cards, false ) && ! isset( $GLOBALS['wp_widget_factory']->widgets[ $cards ] ) ) {
		$input        = array(
			'posts' => 'post__in=81&post__not_in=82',
			'other' => 'post__in=81',
		);
		$ids          = $map + array( 'post: 82' => 95 );
		$types        = array(
			'posts' => array( 'type' => 'posts' ),
			'other' => array( 'type' => 'posts' ),
		);
		$enroll_cards = static function () use ( &$types ) {
			return $types;
		};
		$opt          = 'siteorigin_widgets_import_dormant_cards_posts';
		$declare      = 'siteorigin_widgets_imported_post_fields';
		add_filter( $opt, '__return_false', PHP_INT_MAX );
		add_filter( $declare, $enroll_cards, PHP_INT_MAX );
		try {
			$check( $input === ImportedMedia::instance( $cards, $input, $ids ), 'A declaration alone cannot enroll an absent widget.' );
			add_filter( $opt, '__return_true', PHP_INT_MAX );
			$check( $input === ImportedMedia::instance( $cards, $input, $map ), 'An unmapped exclusion keeps the whole Cards selection unchanged.' );
			$expected = array( 'posts' => 'post__in=94&post__not_in=95' ) + $input;
			$check( $expected === ImportedMedia::instance( $cards, $input, $ids ), 'Only the verified dormant Cards selector participates in import.' );
			$make = static function ( $name, $settings, $flag = null ) use ( $cards ) {
				$attrs = array(
					'widgetClass' => $cards,
					'widgetData'  => $settings,
				);
				if ( null !== $flag ) {
					$attrs['widgetNotFound'] = $flag;
				}
				return 'Before' . get_comment_delimited_block_content( $name, $attrs, '<p>Existing copy</p>' ) . 'After';
			};
			foreach ( array( Blocks::LEGACY, Catalog::block( $cards ) ) as $name ) {
				$raw = $make( $name, $input );
				$check( $make( $name, $expected ) === ImportedMedia::blocks( $raw, $ids ), 'Remap a matching dormant Cards block without altering its copy or siblings.' );
				$check( $raw === ImportedMedia::blocks( $raw, $map ), 'Retain the complete original block when the destination list is partial.' );
				$check( ! iterator_count( BlockContent::tokens( $raw ) ), 'An importer declaration never turns on an inactive block.' );
			}
			$mismatch = $make( Catalog::block( $image ), $input );
			$check( $mismatch === ImportedMedia::blocks( $mismatch, $ids ), 'A different named block cannot use the Cards exception.' );
			$stale = $make( Blocks::LEGACY, $input, true );
			$check( $make( Blocks::LEGACY, $expected, true ) === ImportedMedia::blocks( $stale, $ids ), 'A generic Cards block marked missing in 1.67 keeps its marker and moves only the declared selector.' );
			$check( $stale === ImportedMedia::blocks( $stale, $map ), 'The old marker cannot authorize a partial selection.' );
			foreach ( array( $make( Blocks::LEGACY, $input, 'true' ), $make( Catalog::block( $cards ), $input, true ) ) as $unsupported ) {
				$check( $unsupported === ImportedMedia::blocks( $unsupported, $ids ), 'Only the original boolean flag on a generic block allows the exception.' );
			}
			$types['posts']['type'] = 'text';
			$check( $stale === ImportedMedia::blocks( $stale, $ids ), 'The generic migration still requires a declared posts control.' );
			$check( $input === ImportedMedia::instance( $cards, $input, $ids ), 'A different declaration keeps the dormant value intact.' );
		} finally {
			remove_filter( $opt, '__return_false', PHP_INT_MAX );
			remove_filter( $opt, '__return_true', PHP_INT_MAX );
			remove_filter( $declare, $enroll_cards, PHP_INT_MAX );
		}
	}

	$extensions = array(
		'custom_posts' => array( 'type' => 'posts' ),
		'embedded'     => array(
			'type'   => 'section',
			'fields' => array(
				'news'   => array(
					'type'  => 'widget',
					'class' => Catalog::all()['recent-posts'][0],
				),
				'button' => array(
					'type'  => 'widget',
					'class' => $button,
				),
			),
		),
	);
	$registered = static function ( $fields ) use ( $extensions ) {
		return $extensions + $fields;
	};
	$enroll     = static function ( $fields, $class ) use ( $image, $extensions ) {
		return $class === $image ? $extensions + $fields : $fields;
	};
	$input      = array(
		'custom_posts' => 'post__in=81',
		'embedded'     => array(
			'news'   => array( 'recent_query' => array( 'post__in' => '81' ) ),
			'button' => array( 'url' => 'post: 81' ),
		),
	);
	$expected   = array(
		'custom_posts' => 'post__in=94',
		'embedded'     => array(
			'news'   => array( 'recent_query' => array( 'post__in' => '94' ) ),
			'button' => array( 'url' => 'post: 94' ),
		),
	);
	if ( isset( $GLOBALS['wp_widget_factory']->widgets[ $image ] ) ) {
		add_filter( 'siteorigin_widgets_form_options_sow-image', $registered, 100 );
		try {
			$check( $input === ImportedMedia::instance( $image, $input, $map ), 'Registration alone never enrolls a provider in post matching.' );
			add_filter( 'siteorigin_widgets_imported_post_fields', $enroll, 10, 2 );
			$check( $expected === ImportedMedia::instance( $image, $input, $map ), 'Confirm declared post controls and embedded classes against the active schema.' );
			$check( $input === ImportedMedia::instance( $button, $input, $map ), 'A declaration does not apply to a different widget.' );
			remove_filter( 'siteorigin_widgets_form_options_sow-image', $registered, 100 );
			$check( $input === ImportedMedia::instance( $image, $input, $map ), 'A declaration cannot bring back absent controls.' );
			$extensions['custom_posts']['type']                = 'text';
			$extensions['embedded']['fields']['news']['class'] = $button;
			unset( $extensions['embedded']['fields']['button'] );
			$changed_form = static function ( $fields ) use ( $extensions ) {
				return $extensions + $fields;
			};
			add_filter( 'siteorigin_widgets_form_options_sow-image', $changed_form, 100 );
			$check( $input === ImportedMedia::instance( $image, $input, $map ), 'Changed field types and embedded classes veto a stale declaration.' );
		} finally {
			remove_filter( 'siteorigin_widgets_imported_post_fields', $enroll, 10 );
			remove_filter( 'siteorigin_widgets_form_options_sow-image', $registered, 100 );
			if ( isset( $changed_form ) ) {
				remove_filter( 'siteorigin_widgets_form_options_sow-image', $changed_form, 100 );
			}
		}
	}

	$post_id = wp_insert_post(
		array(
			'post_title'  => 'Link import test ' . wp_generate_password( 10, false ),
			'post_status' => 'publish',
			'post_type'   => 'page',
		)
	);
	$check( $post_id > 0, 'Create a disposable imported destination.' );
	try {
		$post   = get_post( $post_id );
		$item   = array(
			'post_id'   => 81,
			'post_type' => 'page',
		);
		$fields = array(
			'import_id'   => 81,
			'post_author' => $post->post_author,
			'post_type'   => 'page',
		);
		$stage  = static function ( $record, $input, $raw ) use ( $post_id ) {
			$links = new ImportedLinks();
			if ( $record ) {
				$links->created( $record );
			}
			$links->inserted( $post_id, 81, $input, $raw );
			$links->record( $post_id, $raw );
			return $links;
		};

		$before = get_num_queries();
		$links  = $stage( $post, $fields, $item );
		$check( array( $source => 0 ) === $links->probes() && $post_id === $links->target( $source ) && get_num_queries() === $before, 'Recording fresh destinations and collecting candidate keys do not query posts.' );
		$check( $links->valid( $source, $post_id ), 'A reviewed public page matches all insertion events.' );
		foreach ( array(
			array( null, $fields, $item ),
			array( $post, array( 'ID' => $post_id ) + $fields, $item ),
			array( $post, array( 'import_id' => 82 ) + $fields, $item ),
			array( $post, array( 'post_author' => $post->post_author + 1 ) + $fields, $item ),
			array( $post, $fields, array( 'post_id' => 82 ) + $item ),
			array( $post, $fields, array( 'post_type' => 'post' ) + $item ),
		) as $args ) {
			$check( ! $stage( ...$args )->probes(), 'Missing or mismatched public insert evidence is insufficient.' );
		}
		$conflict = $stage( $post, $fields, $item );
		$conflict->record( $post_id + 1, $item );
		$conflict->record( $post_id, $item );
		$check( ! $conflict->probes() && ! $conflict->valid( $source, $post_id ), 'Conflicting mappings stay ambiguous throughout this run.' );
		$check( ! $links->valid( $source, $post_id + 1 ) && ! $links->valid( 'post: 82', $post_id ), 'Every target belongs to one specific source.' );

		update_post_meta(
			$post_id,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'page',
					'action' => 'hide',
				),
			)
		);
		$check( ! $links->valid( $source, $post_id ), 'Shared destinations exclude conditional pages after metadata arrives.' );
		delete_post_meta( $post_id, 'siteorigin_premium_meta' );
		foreach ( array(
			array( 'post_password' => '0' ),
			array(
				'post_password' => '',
				'post_status'   => 'draft',
			),
		) as $change ) {
			$check( $post_id === wp_update_post( array( 'ID' => $post_id ) + $change ) && ! $links->valid( $source, $post_id ), 'Rechecking a withdrawn or password-protected destination prevents remapping.' );
		}
	} finally {
		wp_delete_post( $post_id, true );
	}
} )();
