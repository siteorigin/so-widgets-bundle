<?php
/** Use the temporary real attachment prepared for the media suite. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\SavedCopies;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $id, $url, $thumb, $alt, $caption, $neighbor, $expect ) {
	$editor  = Catalog::widget( 'editor' );
	$gallery = '[gallery link="file" columns="2" ids="' . $id . ', ' . $id . ', 0"]';
	$photo   = '<a href="/ridge/"><img class="wp-image-' . $id . '" src="' . esc_url( $url ) . '" width="140" alt="Lookout" /></a>';
	$art     = '[caption id="attachment_' . $id . '" width="140"]' . $photo . ' <em>Ridge view</em>[/caption]';
	$remote  = 'https://out.example.test/older-photo.jpg';
	$older   = '[wp_caption id="attachment_' . $id . '" caption="Cloudy walk"]<img src="' . $remote . '" />[/wp_caption]';
	$source  = implode( "\n\n", array( 'Opening', $gallery, $art, $older, 'After' ) );
	$block   = get_comment_delimited_block_content(
		Catalog::block( get_class( $editor ) ),
		array(
			'widgetClass' => get_class( $editor ),
			'widgetData'  => array(
				'text'  => $source,
				'autop' => true,
			),
		),
		''
	);
	$saved   = Blocks::rewrite( $block );
	$parsed  = parse_blocks( $saved )[0];
	$expect( $source === $parsed['attrs']['widgetData']['text'], 'Editor media shortcodes are editable after the save.' );
	$expect( false === strpos( $saved, '[gallery' ) && false !== strpos( $saved, '\u005Bgallery' ), 'A theme cannot lift a slideshow from a saved widget comment when the plugin is off.' );
	$group  = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $block );
	$review = SavedCopies::inspect( $group );
	$expect( $group === $review['content'] && 1 === $review['stats']['gallery_settings'] && 1 === $review['stats']['protected'], 'The review counts settings without unprotecting the group.' );
	$prepared = SavedCopies::inspect( $group, 0, 0, true );
	$expect( 1 === $prepared['changed'] && str_replace( '[gallery', '\u005Bgallery', $group ) === $prepared['content'], 'Preparing a hidden group changes only the opening bracket in its widget settings.' );
	$expect( $saved === Blocks::rewrite( $saved, $saved ), 'Static gallery and linked captions are stable on repeated saves.' );
	foreach ( array( $parsed['innerHTML'], do_shortcode( $parsed['innerHTML'] ) ) as $copy ) {
		$expect( 3 === substr_count( $copy, '<img ' ) && false !== strpos( $copy, 'src="' . $thumb . '"' ) && false !== strpos( $copy, 'href="' . $url . '"' ), 'A real thumbnail links to the full image only once.' );
		$expect( false !== strpos( $copy, $alt ) && false !== strpos( $copy, $caption ), 'The gallery retains the public media description and caption.' );
		$expect( false !== strpos( $copy, '<em>Ridge view</em>' ) && false !== strpos( $copy, '/ridge/' ) && false !== strpos( $copy, 'Cloudy walk' ), 'Classic captions keep their labels, links and inline formatting.' );
		$expect( false === strpos( $copy, 'attachment_' ) && false === strpos( $copy, 'gallery link=' ) && false === strpos( $copy, '<p><div' ), 'The readable body has no caption or gallery instructions and no block inside a paragraph.' );
	}

	$plain    = static function ( $text ) use ( $editor ) {
		return $editor->html(
			array(
				'text'  => $text,
				'autop' => false,
			),
			array(),
			true
		);
	};
	$external = $plain( $older );
	$expect( false !== strpos( $external, 'wp-image-' . $id ), 'The attachment ID can still identify an offloaded caption in a saved copy.' );
	$none = $plain( '[gallery size="full" link="none" ids="' . $id . '"]' );
	$expect( false !== strpos( $none, 'src="' . $url . '"' ) && false === strpos( $none, '<a ' ), 'Size and link selection are independent.' );
	foreach ( array( '[' . $gallery . ']', '<pre>' . $gallery . '</pre>', '<code>' . $gallery . '</code>', '<a href="/example/">' . $gallery . '</a>', '[gallery]', '[gallery orderby="rand" ids="' . $id . '"]', '[gallery ids="' . $id . ',alias"]' ) as $example ) {
		$copy = $plain( $example );
		$expect( false === strpos( $copy, '<img' ) && false !== strpos( $copy, 'gallery' ), 'Explicit escapes, samples, implicit, unordered or malformed galleries stay inert.' );
	}
	$example = '<code>' . $art . '</code>';
	$expect( false !== strpos( $plain( $example ), 'caption id=' ) && false !== strpos( $plain( '[' . $art . ']' ), 'caption id=' ), 'Authored caption examples do not turn into embeds.' );

	$hits  = 0;
	$other = static function () use ( &$hits ) {
		++$hits;
		return '<strong>Different provider</strong>';
	};
	foreach ( array(
		'gallery'    => $gallery,
		'caption'    => $art,
		'wp_caption' => $older,
	) as $tag => $text ) {
		$owner = $GLOBALS['shortcode_tags'][ $tag ];
		add_shortcode( $tag, $other );
		try {
			$expect( false !== strpos( $plain( $text ), $tag . ' ' ), 'An independent handler controls its own shortcode.' );
		} finally {
			add_shortcode( $tag, $owner );
		}
	}
	foreach ( array(
		'post_gallery'           => $gallery,
		'shortcode_atts_gallery' => $gallery,
		'img_caption_shortcode'  => $art,
		'shortcode_atts_caption' => $older,
		'pre_do_shortcode_tag'   => $gallery,
		'do_shortcode_tag'       => $art,
	) as $hook => $text ) {
		add_filter( $hook, $other );
		try {
			$expect( false !== strpos( $plain( $text ), '&#x5B;' ), 'A provider filtering core media retains its own instructions.' );
		} finally {
			remove_filter( $hook, $other );
		}
	}
	$expect( 0 === $hits, 'Creating the copy never executes a registered handler or a shortcode filter.' );

	$mixed        = '[gallery ids="' . $neighbor . ',' . $id . '" link="none" size="full"]';
	$pair         = $plain( $mixed );
	$neighbor_url = wp_get_attachment_url( $neighbor );
	$expect( 2 === substr_count( $pair, '<img ' ) && strpos( $pair, $neighbor_url ) < strpos( $pair, $url ), 'Selected photos follow the explicit order, independent of upload time.' );
	$expect( false !== strpos( $pair, 'Public shore' ) && false !== strpos( $pair, $caption ), 'Both captions are included before the access change.' );

	return static function () use ( $saved, $parsed, $expect, $alt, $caption, $url, $thumb, $remote, $plain, $mixed, $neighbor_url, $external ) {
		$expect( \SiteOrigin\Widgets\PortableMedia::markup( $external ) !== $external, 'An offloaded caption is independently recognizable after a visibility change.' );
		$pair = $plain( $mixed );
		$expect( 1 === substr_count( $pair, '<img ' ) && false !== strpos( $pair, $neighbor_url ) && false !== strpos( $pair, 'Public shore' ) && false === strpos( $pair, $caption ), 'An adjacent independently public image stays visible without a restricted caption.' );
		$expect( 1 === SavedCopies::inspect( $saved )['stats']['restricted_media'], 'An old gallery reports changed attachment access.' );
		$after = parse_blocks( Blocks::rewrite( $saved, $saved ) )[0];
		$expect( $parsed['attrs']['widgetData'] === $after['attrs']['widgetData'], 'Withholding a gallery never changes the editable shortcode.' );
		$copy = $after['innerHTML'];
		foreach ( array( $alt, $caption, $url, $thumb, $remote, 'Ridge view', 'Cloudy walk', 'Lookout', '<img', '/ridge/' ) as $hidden ) {
			$expect( false === strpos( $copy, $hidden ), 'Hide all media and captions owned by the restricted selection.' );
		}
		$expect( false !== strpos( $copy, 'Opening' ) && false !== strpos( $copy, 'After' ), 'Surrounding public prose stays readable.' );
	};
};
