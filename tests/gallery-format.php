<?php
/** Real Gallery templates and Editor blocks in a disposable WordPress site. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ThemeGallery;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'publish_posts' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! ThemeGallery::supported() || ! Catalog::widget( 'editor' ) || 'gallery_shortcode' !== ( $GLOBALS['shortcode_tags']['gallery'] ?? '' ) ) {
	WP_CLI::error( 'Activate Corp, North, Unwind or Vantage and the SiteOrigin Editor on a disposable local site with the core gallery shortcode.' );
}

$count     = 0;
$expect    = static function ( $value, string $label ) use ( &$count ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}
	++$count;
};
$strip     = str_replace( '-', '_', get_template() ) . '_strip_gallery';
$owner     = get_current_user_id();
$before    = $GLOBALS['post'] ?? null;
$query     = $GLOBALS['wp_query'];
$token     = 'sowb-gallery-' . wp_generate_uuid4();
$term      = get_term_by( 'slug', 'post-format-gallery', 'post_format' );
$post_id   = 0;
$images    = array();
$urls      = array();
$offline   = static function () {
	return new WP_Error( 'local_example' );
};
$widget    = static function ( string $text, bool $generic = false, array $settings = array() ): string {
	$class = get_class( Catalog::widget( 'editor' ) );
	return get_comment_delimited_block_content(
		$generic ? Blocks::LEGACY : Catalog::block( $class ),
		$settings + array(
			'widgetClass' => $class,
			'widgetData'  => array(
				'text'  => "Widget start\n\n" . $text . "\n\nWidget end",
				'autop' => true,
			),
		),
		''
	);
};
$paragraph = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>Public trail</p>' );
$srcs      = static function ( string $html ): array {
	preg_match_all( '~<img\b[^>]*?\ssrc=["\']([^"\']+)~i', $html, $matches );
	return $matches[1];
};
$read      = static function ( string $source ) use ( &$post_id, $strip, $owner, $expect ) {
	$expect(
		$post_id === wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $source,
				)
			)
		),
		'Save the gallery source.'
	);
	$stored = get_post_field( 'post_content', $post_id, 'raw' );
	wp_set_current_user( 0 );
	try {
		$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $post_id ) );
		$GLOBALS['wp_query']->the_post();
		$expect( $post_id === get_the_ID() && 'gallery' === get_post_format(), 'Read the right Gallery article as a visitor.' );
		$top  = get_post_gallery( $post_id, false );
		$all  = get_post_galleries( $post_id, true );
		$raw  = get_the_content();
		$body = apply_filters( 'the_content', $strip( $raw ) );
		ob_start();
		try {
			get_template_part( 'vantage' === get_template() ? 'content' : 'template-parts/content', 'gallery' );
			$rendered = ob_get_contents();
		} finally {
			ob_end_clean();
		}
		$expect( $stored === get_post_field( 'post_content', $post_id, 'raw' ), 'Read-only projection preserves the saved source.' );
		return compact( 'stored', 'top', 'all', 'raw', 'body', 'rendered' );
	} finally {
		wp_set_current_user( $owner );
	}
};

add_filter( 'pre_http_request', $offline, PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
try {
	$post_id = wp_insert_post(
		array(
			'post_type'      => 'post',
			'post_status'    => 'publish',
			'post_title'     => $token,
			'comment_status' => 'closed',
		)
	);
	$expect( $post_id && ! is_wp_error( set_post_format( $post_id, 'gallery' ) ), 'Create a temporary Gallery post.' );
	foreach ( array(
		'native' => $post_id,
		'widget' => 0,
	) as $key => $parent ) {
		$id = wp_insert_attachment(
			array(
				'post_title'     => $token . '-' . $key,
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/png',
			),
			false,
			$parent
		);
		$expect( $id, 'Create synthetic gallery media.' );
		$images[ $key ] = $id;
		$file           = $token . '/' . $key . '.png';
		update_post_meta( $id, '_wp_attached_file', $file );
		update_post_meta(
			$id,
			'_wp_attachment_metadata',
			array(
				'file'   => $file,
				'width'  => 320,
				'height' => 200,
				'sizes'  => array(),
			)
		);
		$urls[ $key ] = wp_get_attachment_url( $id );
	}
	$quoted            = '[gallery ids="' . $images['widget'] . '"]';
	$bare              = '[gallery ids=' . $images['widget'] . ']';
	$native            = '[gallery ids="' . $images['native'] . '"]';
	$block             = get_comment_delimited_block_content( 'core/shortcode', array(), $native );
	$paragraph_gallery = get_comment_delimited_block_content( 'core/paragraph', array(), '<p>' . $native . '</p>' );
	$native_image      = get_comment_delimited_block_content( 'core/image', array( 'id' => $images['native'] ), '<figure class="wp-block-image"><img src="' . esc_url( $urls['native'] ) . '" alt=""></figure>' );
	$core              = get_comment_delimited_block_content( 'core/gallery', array(), '<figure class="wp-block-gallery has-nested-images">' . $native_image . '</figure>' );
	foreach ( array( false, true ) as $generic ) {
		foreach ( array( $quoted, $bare, '[gallery]' ) as $text ) {
			$result = $read( $widget( $text, $generic ) . "\n\n" . $paragraph );
			$photo  = '[gallery]' === $text ? $urls['native'] : $urls['widget'];
			$expect( false === $result['top'] && ! $result['all'], 'A widget setting is never a separate theme slideshow.' );
			$expect( array( $photo ) === $srcs( $result['body'] ), 'The Editor renders its own gallery once.' );
			$expect( 1 === count( array_keys( $srcs( $result['rendered'] ), $photo, true ) ), 'One image remains in the template.' );
			$expect( parse_blocks( $result['stored'] )[0]['attrs'] === parse_blocks( $result['raw'] )[0]['attrs'], 'The in-memory block has its exact settings.' );
		}

		$entry = $widget( $quoted, $generic );
		foreach ( array( $block, $native, $paragraph_gallery, '[gallery]' ) as $native_gallery ) {
			foreach ( array( $entry . "\n\n" . $native_gallery, $native_gallery . "\n\n" . $entry ) as $source ) {
				$result = $read( $source . "\n\n" . $paragraph );
				$expect( array( $urls['native'] ) === $result['top']['src'], 'A native gallery remains available before or after a widget.' );
				$expect( 1 === count( $result['all'] ) && array( $urls['native'] ) === $srcs( reset( $result['all'] ) ), 'The native HTML list matches the array list.' );
				$expect( array( $urls['widget'] ) === $srcs( $result['body'] ), 'Only the native shortcode is lifted out of the body.' );
				$expect( false !== strpos( $result['body'], 'Public trail' ) && false !== strpos( $result['body'], 'Widget end' ), 'Keep both surrounding texts.' );
			}
		}
		foreach ( array( $entry . $core, $core . $entry ) as $source ) {
			$result = $read( $source );
			$expect( array( $urls['native'] ) === $result['top']['src'] && 1 === count( $result['all'] ), 'A native Gallery block retains its place and attachment.' );
		}
		$rule   = array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) );
		$scoped = $widget( $bare, $generic, $rule );
		$group  = get_comment_delimited_block_content( 'core/group', $rule, '<div class="wp-block-group">' . $widget( $bare, $generic ) . '</div>' );
		$hidden = $widget( $bare, $generic, array( 'metadata' => array( 'blockVisibility' => false ) ) );
		foreach ( array( $scoped, $group, $hidden ) as $restricted ) {
			$result = $read( $restricted . $paragraph . $block );
			$expect( array( $urls['native'] ) === $result['top']['src'], 'A withheld gallery cannot take the place of a native gallery.' );
			$expect( false === strpos( $result['rendered'], $urls['widget'] ) && false === strpos( $result['body'], 'Widget start' ), 'The gallery follows its widget or parent audience.' );
			$expect( false !== strpos( $result['rendered'], 'Public trail' ), 'A public sibling remains readable.' );
		}
	}

	// Native galleries on either side retain their original keys. Page Builder
	// can remove its own positions independently after this filter.
	$sequence = $block . $widget( $quoted ) . $widget( $bare, true ) . $block;
	$result   = $read( $sequence );
	$expect( array( 0, 3 ) === array_keys( $result['all'] ), 'Native entries keep their original shortcode ordinals.' );
	$expect( 2 === count( array_keys( $srcs( $result['body'] ), $urls['widget'], true ) ), 'Both independent widget instances display once.' );

	$custom = static function ( $settings ) {
		return '<strong>Custom route ' . esc_html( $settings['ids'] ?? 'all' ) . '</strong>';
	};
	try {
		add_shortcode( 'gallery', $custom );
		$result = $read( $widget( $quoted ) . $paragraph );
		$expect( 1 === substr_count( $result['body'], 'Custom route ' . $images['widget'] ), 'An independent gallery renderer receives the original quoted value in the widget.' );
		remove_shortcode( 'gallery' );
		$result = $read( $widget( $quoted ) . $paragraph );
		$expect( false === $result['top'] && false !== strpos( $result['body'], 'Widget end' ), 'An unavailable owner does not hide adjacent text.' );
	} finally {
		add_shortcode( 'gallery', 'gallery_shortcode' );
	}
	$other = static function () {
		return 'twentytwentyfive';
	};
	add_filter( 'template', $other );
	try {
		$source                = $widget( $bare );
		$control               = clone get_post( $post_id );
		$control->post_content = $source;
		$expect(
			array( $source ) === ThemeGallery::pages( array( $source ), $control ) &&
			array( 'unchanged' ) === ThemeGallery::galleries( array( 'unchanged' ), $control ),
			'An unrelated theme keeps original widget bytes and gallery output.'
		);
	} finally {
		remove_filter( 'template', $other );
	}

	update_post_meta(
		$post_id,
		'siteorigin_premium_meta',
		array(
			'toggle_visibility' => array(
				'target' => 'content',
				'action' => 'disable_logged_out',
			),
		)
	);
	$result = $read( $widget( $bare ) . $paragraph . $block );
	$expect( false === $result['top'] && ! $result['all'] && ! $srcs( $result['body'] ), 'The source document can withhold all galleries.' );
	$expect( false === strpos( $result['rendered'], $urls['native'] ) && false === strpos( $result['rendered'], $urls['widget'] ), 'The theme honors the same document decision.' );
} finally {
	wp_set_current_user( $owner );
	$GLOBALS['wp_query'] = $query;
	$GLOBALS['post']     = $before;
	foreach ( $images as $image ) {
		wp_delete_attachment( $image, true );
	}
	if ( $post_id ) {
		wp_delete_post( $post_id, true );
	}
	if ( ! $term ) {
		$new_term = get_term_by( 'slug', 'post-format-gallery', 'post_format' );
		if ( $new_term && ! $new_term->count ) {
			wp_delete_term( $new_term->term_id, 'post_format' );
		}
	}
	remove_filter( 'pre_http_request', $offline, PHP_INT_MAX );
	remove_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
}
WP_CLI::success( $count . ' ' . get_template() . ' gallery format checks.' );
