<?php
/** A public read must use the same text whether core or a widget owns the summary. */
use SiteOrigin\Widgets\BlogParts;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Excerpt;
use SiteOrigin\Widgets\Posts;
use SiteOrigin\Widgets\RecentPosts;
use SiteOrigin\Widgets\SharedDescriptions;
use SiteOrigin\Widgets\SummarySource;
use SiteOrigin\Widgets\WidgetDocuments;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $insert ) {
	$label    = 'MemberCrossing';
	$start    = '[toggle_visibility logged="in"]';
	$stop     = '[/toggle_visibility]';
	$gate     = $start . $label . $stop;
	$author   = get_current_user_id();
	$owner    = $GLOBALS['shortcode_tags']['toggle_visibility'] ?? null;
	$widget   = static function ( $slug, $text ) {
		$class = Catalog::all()[ $slug ][0];
		return get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => array( 'text' => $text ),
			),
			''
		);
	};
	$article  = static function ( $text, $summary = '' ) use ( $insert ) {
		$id = $insert(
			$text,
			array(
				'post_type'    => 'post',
				'post_excerpt' => $summary,
			)
		);
		return get_post( $id );
	};
	$read     = static function ( $item, $edit = false ) use ( $check ) {
		$request = new WP_REST_Request( 'GET', '/wp/v2/posts/' . $item->ID );
		$request->set_param( 'context', $edit ? 'edit' : 'view' );
		$request->set_param( '_fields', 'content,excerpt' );
		$response = rest_do_request( $request );
		$check( 200 === $response->get_status(), 'Read the requested post context through core REST.' );
		return $response->get_data();
	};
	$public   = static function ( $text, $first, $last, $part ) use ( $label, $check ) {
		$a = strpos( $text, $first );
		$b = strpos( $text, $last );
		$check( false !== $a && $b > $a, 'Both neighbors survive in ' . $part );
		$check( false === strpos( $text, $label ), 'Do not disclose conditional text in ' . $part );
	};
	$mount    = static function ( $item ) {
		$query                    = new WP_Query();
		$GLOBALS['wp_query']      = $query;
		$GLOBALS['wp_the_query']  = $query;
		$GLOBALS['post']          = $item;
		$query->post              = $item;
		$query->queried_object    = $item;
		$query->queried_object_id = $item->ID;
		$query->is_singular       = true;
		$query->setup_postdata( $item );
	};
	$previous = array();
	foreach ( array( 'post', 'wp_query', 'wp_the_query', 'id', 'authordata', 'currentday', 'currentmonth', 'page', 'pages', 'multipage', 'more', 'numpages' ) as $key ) {
		$previous[ $key ] = $GLOBALS[ $key ] ?? null;
	}

	try {
		$manual        = 'River ' . $gate . ' Island';
		$native        = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Bridge ' . $gate . ' Canal</p>' );
		$plain         = $widget( 'button', 'Trailhead' );
		$inside        = $native . $widget( 'editor', 'Tide ' . $gate . ' Pool' ) . $widget( 'button', 'North ' . $gate . ' South' );
		$group         = get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . $inside . '</div>' );
		$sample        = $article( $group, $manual );
		$automatic     = $article( $group );
		$only          = $article( $plain, $gate );
		$manual_blocks = array();
		foreach ( array(
			array( 'metadata' => array( 'blockVisibility' => false ) ),
			array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
		) as $rule ) {
			$masked = get_comment_delimited_block_content( 'core/group', $rule, '<div><p>' . $label . '</p></div>' );
			foreach ( array(
				$masked,
				$start . $label . get_comment_delimited_block_content( 'core/group', $rule, $stop . $label ),
				get_comment_delimited_block_content( 'core/group', $rule, $label . $start ) . $label . $stop,
			) as $region ) {
				$raw_summary = 'Cliff ' . $region . ' Bay';
				$item        = $article( $plain, $raw_summary );
				$check( $raw_summary === $read( $item, true )['excerpt']['raw'], 'Preserve imported markup in an editable summary.' );
				$check( SharedDescriptions::restricted( false, $item, $item->post_content ), 'Imported blocks can give the manual summary an independent visibility rule.' );
				$manual_blocks[] = $item;
			}
		}
		$blank_block = $article( $plain, $masked );
		$before      = $article( 'Harbor ' . $start . $label . '<!--more EastGate-->FerryTicket' . $stop . ' Town' . $plain );
		$paged       = $article( 'Harbor ' . $start . $label . '<!--nextpage-->FerryTicket' . $stop . ' Town' . $plain );
		$check( SharedDescriptions::restricted( false, $only, $only->post_content ), 'An explicit gated summary needs a public sharing check even on a plain widget post.' );
		$editable = $read( $sample, true );
		$check( $sample->post_content === $editable['content']['raw'] && $manual === $editable['excerpt']['raw'], 'Authorized readers keep both original fields.' );

		wp_set_current_user( 0 );
		foreach ( array( $sample, $automatic ) as $current ) {
			$mount( $current );
			$auto  = $current === $automatic;
			$begin = $auto ? 'Bridge' : 'River';
			$end   = $auto ? 'Canal' : 'Island';
			$body  = apply_filters( 'the_content', $current->post_content );
			$public( $body, 'Bridge', 'Canal', 'the mixed Group' );
			$public( $body, 'Tide', 'Pool', 'the Editor body in the mixed Group' );
			$public( get_the_excerpt( $current ), $begin, $end, 'core excerpt' );
			$public( BlogParts::content( array( 'content' => 'full' ), $current ), 'Bridge', 'Canal', 'Blog full post' );
			$public( BlogParts::excerpt( array( 'trim_manual_excerpt' => true ), $current ), $begin, $end, 'trimmed Blog excerpt' );
			$public( BlogParts::excerpt( array(), $current ), $begin, $end, 'ordinary Blog excerpt' );
			ob_start();
			try {
				RecentPosts::current( 'post_content', array( 'post_content' => true ) );
				$public( ob_get_contents(), $begin, $end, 'Recent Posts' );
			} finally {
				ob_end_clean();
			}
			$data = $read( $current );
			$check( ! isset( $data['content']['raw'] ) && ! isset( $data['excerpt']['raw'] ), 'Anonymous readers receive no raw post fields.' );
			$public( $data['content']['rendered'], 'Bridge', 'Canal', 'REST content' );
			$public( $data['content']['rendered'], 'Tide', 'Pool', 'REST Editor body' );
			$public( $data['excerpt']['rendered'], $begin, $end, 'REST excerpt' );
		}
		foreach ( $manual_blocks as $item ) {
			$mount( $item );
			$public( get_the_excerpt( $item ), 'Cliff', 'Bay', 'the imported excerpt' );
			$public( $read( $item )['excerpt']['rendered'], 'Cliff', 'Bay', 'the imported REST excerpt' );
			$public( Posts::excerpt( $item, 55, '…' ), 'Cliff', 'Bay', 'the trimmed article summary' );
			$public( Posts::excerpt( $item, 55, '…', false ), 'Cliff', 'Bay', 'the full article summary' );
		}
		// The opening and closing tags are lost to separate Groups, with
		// a third hidden Group in between and a cut on the second page.
		$hidden             = static function ( $text ) {
			return get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $text );
		};
		$pages              = array(
			2 => 'Coast ' . $hidden( $label . $start ),
			5 => $label . $hidden( $label ) . '<!--more Member Teaser-->' . $label,
			8 => $hidden( $stop . $label ) . ' Headland' . $plain,
		);
		$copy               = clone $sample;
		$copy->post_content = implode( '<!--nextpage-->', $pages );
		$check(
			array(
				2 => 'Coast ',
				5 => '<!--more-->',
				8 => ' Headland' . $plain,
			) === Excerpt::pages( $pages, $copy ),
			'Crossing controls keep the page keys, public neighbors and a neutral More marker.'
		);
		$wrapped = 'Coast ' . $start . 'Lighthouse' . $hidden( $label ) . 'Hike' . $stop . ' Headland';
		$check( 'Coast  Headland' === Excerpt::article( $wrapped ), 'Shared summaries omit an intact outer pair.' );
		$check( 'Coast ' . ( $owner ? $start . 'LighthouseHike' . $stop : '' ) . ' Headland' === Excerpt::article( $wrapped, true ), 'A complete outer pair remains available to its active provider.' );
		$mount( $blank_block );
		$check( '' === get_the_excerpt( $blank_block ) && '' === Posts::excerpt( $blank_block, 55, '…' ), 'An intentionally blank block summary stays blank.' );
		$mount( $only );
		$check( '' === get_the_excerpt( $only ) && '' === Posts::excerpt( $only, 55, '…' ), 'An empty filtered manual excerpt cannot turn into an automatic one.' );
		$check( '' === trim( wp_strip_all_tags( $read( $only )['excerpt']['rendered'] ) ), 'A fully gated REST summary is empty.' );
		$copy               = clone $only;
		$copy->post_excerpt = '0';
		$check( '0' === Posts::excerpt( $copy, 10, '…' ), 'A literal zero remains a manual summary.' );
		$copy->post_content = 'Native only';
		$check( $manual === WidgetDocuments::beforeExcerpt( $manual, $copy ), 'Leave a post without widgets to its own provider.' );
		require __DIR__ . '/summary-pages.php';

		// The tag is not reserved. Other shortcode providers retain their
		// own attributes and decide how to render a live article.
		$calls = 0;
		add_shortcode(
			'toggle_visibility',
			static function () use ( &$calls ) {
				++$calls;
				return 'IndependentOwner';
			}
		);
		$mount( $sample );
		$check( $manual === get_the_excerpt( $sample ) && $manual === Posts::excerpt( $sample, 55, '…', false ), 'Leave independently owned manual excerpts intact.' );
		$check( $manual === SummarySource::article( $manual, true ) && ! $calls, 'No custom shortcode runs to inspect a source.' );
		$body = apply_filters( 'the_content', $sample->post_content );
		$check( false !== strpos( $body, 'IndependentOwner' ) && $calls > 0, 'The independent provider still renders live text.' );
		$check( preg_match( '/Tide\s*IndependentOwner\s*Pool/', $body ), 'Independent tags in the Editor text keep both outer words.' );
		$check( $manual === get_post_field( 'post_excerpt', $sample->ID, 'raw' ) && $sample->post_content === get_post_field( 'post_content', $sample->ID, 'raw' ), 'All original settings and text remain stored.' );
	} finally {
		if ( $owner ) {
			add_shortcode( 'toggle_visibility', $owner );
		} else {
			remove_shortcode( 'toggle_visibility' );
		}
		wp_set_current_user( $author );
		foreach ( $previous as $key => $value ) {
			$GLOBALS[ $key ] = $value;
		}
	}
} )();
