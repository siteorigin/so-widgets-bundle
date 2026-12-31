<?php
/** Exercise the upload created by tests/media.php. Use only the current test's attachment and temporary parent. */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Indexing;
use SiteOrigin\Widgets\PortableMedia;
use SiteOrigin\Widgets\SavedCopies;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( int $id, callable $expect ) {
	$listing  = 0;
	$neighbor = 0;
	$upload   = array();
	$parent   = wp_insert_post(
		array(
			'post_title'  => 'Uploaded for this walk',
			'post_status' => 'publish',
		),
		true
	);
	$expect( ! is_wp_error( $parent ) && $parent, 'Create the attachment parent.' );
	$change   = static function ( $target, array $updates ) use ( $expect ) {
		$stored = wp_update_post( array( 'ID' => $target ) + $updates, true );
		$expect( ! is_wp_error( $stored ) && (int) $stored === $target, 'Apply the test media state.' );
	};
	$status   = static function ( $restricted, $message ) use ( $id, $expect ) {
		$expect( $restricted === PortableMedia::restricted( $id ), $message );
		if ( is_callable( array( 'SiteOrigin\Panels\PortableMedia', 'restricted' ) ) ) {
			$expect( $restricted === SiteOrigin\Panels\PortableMedia::restricted( $id ), 'Matching Page Builder media policy. ' . $message );
		}
	};
	$policy   = array(
		'toggle_visibility' => array(
			'action' => 'hide',
			'target' => 'content',
		),
	);
	$external = 'https://image.example.test/standalone/view.png';
	$fallback = 'https://image.example.test/former-location.png';
	$caption  = 'Hidden cove caption';
	$alt      = 'Hidden footpath description';
	$widget   = Catalog::widget( 'image' );
	$body     = static function ( $content ) {
		return parse_blocks( $content )[0]['innerHTML'];
	};
	try {
		$status( false, 'An unattached upload can be used.' );
		$change(
			$id,
			array(
				'post_parent'  => $parent,
				'post_excerpt' => $caption,
			)
		);
		update_post_meta( $id, '_wp_attachment_image_alt', $alt );
		$status( false, 'Public source and public upload.' );
		$expect( PortableMedia::restricted( $parent ), 'An existing post is not a media attachment.' );
		$expect( ! PortableMedia::restricted( 0 ) && ! PortableMedia::restricted( PHP_INT_MAX ), 'An empty control or absent ID supports an imported fallback.' );
		$url   = wp_get_attachment_url( $id );
		$thumb = wp_get_attachment_image_url( $id, 'thumbnail' );
		$expect( $url && $thumb && $url !== $thumb, 'Use real upload and intermediate paths.' );
		$upload = wp_upload_bits( 'coast-' . wp_generate_password( 12, false, false ) . '.png', null, file_get_contents( ABSPATH . 'wp-admin/images/w-logo-blue.png' ) );
		$expect( ! $upload['error'], 'Prepare the independent public gallery image.' );
		$neighbor = wp_insert_attachment(
			array(
				'post_title'     => 'Coast',
				'post_excerpt'   => 'Public shore',
				'post_mime_type' => 'image/png',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			0,
			true
		);
		$expect( is_int( $neighbor ) && $neighbor > 0, 'Insert a public image outside the gated source.' );
		wp_update_attachment_metadata( $neighbor, wp_generate_attachment_metadata( $neighbor, $upload['file'] ) );
		$gallery        = require __DIR__ . '/fixtures/editor-gallery.php';
		$verify_gallery = $gallery( $id, $url, $thumb, $alt, $caption, $neighbor, $expect );
		$name           = basename( $url );
		$photo          = array(
			'image'          => $id,
			'image_fallback' => $fallback,
			'title_position' => 'below',
		);
		$block          = get_comment_delimited_block_content(
			Catalog::block( get_class( $widget ) ),
			array(
				'widgetClass' => get_class( $widget ),
				'widgetData'  => $photo,
			),
			''
		);
		$before         = Blocks::rewrite( $block );
		$expect( false !== strpos( $body( $before ), $name ) && false !== strpos( $body( $before ), $caption ), 'The initial public projection contains metadata.' );
		$expect( 0 === SavedCopies::inspect( $before )['stats']['restricted_media'], 'Public copies do not prompt for review.' );
		$change( $parent, array( 'post_status' => 'private' ) );
		$status( true, 'A private parent restricts this attachment.' );
		$verify_gallery();
		$report = SavedCopies::inspect( $before );
		$expect( 1 === $report['stats']['restricted_media'] && 1 === $report['stats']['present'] && ! $report['changed'] && $report['content'] === $before, 'Flag stale media without overwriting a previous copy.' );
		$after = Blocks::rewrite( $before, $before );
		$expect( parse_blocks( $before )[0]['attrs']['widgetData'] === parse_blocks( $after )[0]['attrs']['widgetData'], 'A visibility refresh preserves the source and its fallback URL.' );
		$expect( 0 === SavedCopies::inspect( $after )['stats']['restricted_media'], 'After a refresh no restricted media remain in the body.' );
		foreach ( array( $caption, $alt, $name, $fallback ) as $secret ) {
			$expect( false === strpos( $body( $after ), $secret ), 'No hidden media details in a public copy.' );
		}
		$expect( false !== strpos( do_blocks( $after ), $name ) && false !== strpos( $widget->html( $photo ), $name ), 'The active widget retains its original media behavior.' );
		$expect( false === strpos( Indexing::content( $before ), $name ), 'Search analysis refreshes old native copies before reading images.' );
		$expect(
			false !== strpos(
				$widget->html(
					array(
						'image'          => PHP_INT_MAX,
						'image_fallback' => $external,
					),
					array(),
					true
				),
				$external
			),
			'A missing imported attachment still has its own external source.'
		);

		// A local URL with an unrelated size suffix must never match by stem alone.
		$similar   = preg_replace( '/\.png$/i', '-111x149.png', $url );
		$same_path = wp_parse_url( $thumb, PHP_URL_PATH );
		$foreign   = 'https://remote.example.test' . $same_path;
		$blocked   = PortableMedia::blocked( array( $url, $thumb, $same_path, $thumb . '?version=3', $similar, $foreign ) );
		$expect( isset( $blocked[ $url ], $blocked[ $thumb ], $blocked[ $same_path ], $blocked[ $thumb . '?version=3' ] ), 'Exact files and known sizes resolve together.' );
		$expect( ! isset( $blocked[ $similar ] ) && ! isset( $blocked[ $foreign ] ), 'A similar filename and a foreign host have independent identities.' );
		$expect( ! PortableMedia::allowsUrl( $url ) && PortableMedia::allowsUrl( $external ), 'Standalone destination check agrees with the batch.' );
		$rich      = '<p>First</p><img class="wp-image-' . $id . '" alt="Former caption" src="' . $fallback . '"><a href="' . $url . '">Label</a><video poster="' . $thumb . '" src="' . $external . '"></video><img src="' . $foreign . '" srcset="' . $thumb . ' 120w, ' . $foreign . ' 300w"><p>Last</p>';
		$projected = PortableMedia::markup( $rich );
		$filtered  = SiteOrigin\Widgets\Render::portable( $rich );
		$expect( wp_kses_post( $filtered ) === $filtered && false === strpos( $filtered, $fallback ) && false === strpos( $filtered, $thumb ) && false === strpos( $filtered, 'Former caption' ), 'Removing restricted attributes also keeps the saved markup stable through KSES.' );
		$expect( false === strpos( $projected, $fallback ) && false === strpos( $projected, 'Former caption' ) && false === strpos( $projected, $url ) && false === strpos( $projected, $thumb ), 'The editor class, original URL, poster and source set are checked.' );
		$expect( false !== strpos( $projected, $foreign ) && false !== strpos( $projected, $external ) && false !== strpos( $projected, 'First' ) && false !== strpos( $projected, 'Last' ), 'Unrelated media and adjacent text survive.' );
		$expect( $projected === PortableMedia::markup( $projected ), 'A second media pass is stable.' );
		$expect( false === strpos( Catalog::widget( 'editor' )->html( array( 'text' => $rich ), array(), true ), $fallback ), 'A rich editor field uses the same decision.' );

		$grid   = array( 'images' => array( $photo, array( 'image_fallback' => $external ) ) );
		$output = Catalog::widget( 'image-grid' )->html( $grid, array(), true );
		$expect( false !== strpos( $output, $external ) && false === strpos( $output, $name ) && false === strpos( $output, $fallback ), 'A single restricted gallery entry leaves adjacent pictures.' );
		$expect( PortableMedia::stale( '<img src="' . $fallback . '">', 'image', $photo ), 'An earlier CDN fallback can be tied to its original media control.' );

		// Exercise every first-party media slot, including rarely used
		// icon files, marker images, posters and slider backgrounds.
		$paths    = static function ( $schema, $prefix = array() ) use ( &$paths ) {
			$found = array();
			foreach ( $schema as $key => $field ) {
				// Query controls can override a label or default without supplying a field type.
				$type    = $field['type'] ?? '';
				$current = array_merge( $prefix, array( $key ) );
				if ( 'media' === $type ) {
					$found[] = $current;
				} elseif ( ! empty( $field['fields'] ) ) {
					if ( 'repeater' === $type ) {
						$current[] = 0;
					}
					$found = array_merge( $found, $paths( $field['fields'], $current ) );
				}
			}
			return $found;
		};
		$examples = require __DIR__ . '/examples.php';
		$checked  = 0;
		foreach ( Catalog::all() as $slug => $spec ) {
			$schema = Catalog::schema( $slug );
			foreach ( $paths( $schema ) as $keys ) {
				++$checked;
				$entry                           = $examples[ $spec[1] ];
				$backup                          = $keys;
				$backup[ count( $backup ) - 1 ] .= '_fallback';
				_wp_array_set( $entry, $keys, $id );
				_wp_array_set( $entry, $backup, $fallback );
				$next = PortableMedia::project( $schema, $entry );
				$key  = $slug . ' ' . implode( '.', $keys );
				$expect( '' === _wp_array_get( $next, $keys ) && '' === _wp_array_get( $next, $backup ), $key . ' suppresses both the ID and fallback.' );
				$copy = Catalog::widget( $slug )->html( $entry, array(), true );
				$expect( false === strpos( $copy, $name ) && false === strpos( $copy, $fallback ), $key . ' omits the restricted source.' );
				$expect( $id === _wp_array_get( $entry, $keys ) && $fallback === _wp_array_get( $entry, $backup ), $key . ' input remains usable.' );
			}
		}
		$expect( $checked >= 22, 'The media fixture covers all built-in slots.' );
		$listing = wp_insert_post(
			wp_slash(
				array(
					'post_title'   => 'A public stop',
					'post_content' => $block,
					'post_status'  => 'publish',
				)
			),
			true
		);
		$expect( ! is_wp_error( $listing ) && $listing, 'Create a separate public listing.' );
		$expect( ! Indexing::entries( array(), $listing ), 'A public listing does not publish a private attachment in its image sitemap.' );
		$record  = (object) array( 'ID' => (string) $listing );
		$first   = array(
			'src'   => $url,
			'title' => 'Supplied caption',
		);
		$sibling = array(
			'src'   => $external,
			'title' => 'Unrelated link',
		);
		$prior   = array( $first, array( 'src' => $thumb ), $sibling, $first, $sibling );
		$expect( array_values( Indexing::entries( $prior, $record ) ) === array( $sibling, $sibling ), 'Keep unrelated provider fields and rows while removing earlier full-size and thumbnail records.' );
		$indexed = apply_filters( 'aioseo_sitemap_images', array( $thumb, $url, $external ), $record );
		$expect( array( $external ) === array_values( $indexed ), 'A provider that scanned the active widget first keeps only unrelated public entries.' );
		$listing_post                = get_post( $listing );
		$listing_post->post_content .= '<img src="' . $url . '" alt="A separately authored use">';
		$expect( array_values( Indexing::entries( $prior, $listing_post ) ) === array( $first, $sibling, $sibling ), 'A separate public use keeps the original provider caption once.' );
		$indexed = apply_filters( 'aioseo_sitemap_images', array( $thumb, $url, $external, $url ), $listing_post );
		$expect( 1 === count( array_keys( $indexed, $url, true ) ), 'A sibling core block retains the shared file once.' );
		$single = '<image:image><image:loc>' . esc_xml( $url ) . '</image:loc></image:image>';
		$expect( '<url>' . $single === Indexing::xmlImages( '<url>' . $single . $single, $listing_post ), 'One shared reference remains when a parser encountered both uses.' );
		$expect( in_array( $url, $indexed, true ) && ! in_array( $thumb, $indexed, true ), 'A separate core sibling stays outside the widget policy.' );

		$change(
			$parent,
			array(
				'post_status'   => 'publish',
				'post_password' => 'Hill walk',
			)
		);
		$status( true, 'Parent password protection applies even for an authenticated editor.' );
		$verify_gallery();
		$change( $parent, array( 'post_password' => '' ) );
		update_post_meta( $parent, 'siteorigin_premium_meta', $policy );
		$status( true, 'The Premium document policy on the source is respected.' );
		$verify_gallery();
		delete_post_meta( $parent, 'siteorigin_premium_meta' );
		update_post_meta( $id, 'siteorigin_premium_meta', $policy );
		$status( true, 'The attachment may have its own document policy.' );
		$verify_gallery();
		delete_post_meta( $id, 'siteorigin_premium_meta' );
		$change( $id, array( 'post_password' => 'Evening' ) );
		$status( true, 'The attachment password is independent of the parent.' );
		$verify_gallery();
		$change( $id, array( 'post_password' => '' ) );
		$change( $id, array( 'post_status' => 'private' ) );
		$status( true, 'The attachment itself may be private.' );
		$verify_gallery();
		$change( $id, array( 'post_status' => 'inherit' ) );
		$status( false, 'The public state becomes available again, with no request-wide visibility cache.' );
		$expect( false !== strpos( $body( Blocks::rewrite( $after, $after ) ), $name ), 'Re-saving a now-public picture restores the current image.' );
	} finally {
		wp_update_post(
			array(
				'ID'          => $id,
				'post_parent' => 0,
			)
		);
		if ( is_int( $listing ) && $listing ) {
			wp_delete_post( $listing, true );
		}
		if ( is_int( $neighbor ) && $neighbor ) {
			wp_delete_attachment( $neighbor, true );
		}
		if ( ! empty( $upload['file'] ) && is_file( $upload['file'] ) ) {
			wp_delete_file( $upload['file'] );
		}
		wp_delete_post( $parent, true );
	}
};
