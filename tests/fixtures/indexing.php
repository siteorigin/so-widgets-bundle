<?php
/** Indexers must not republish a stale copy while a remote cache is cold. */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Indexing;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check ) {
	$widget = Catalog::all()['image'][0];
	$source = home_url( '/shore.png' );
	$other  = home_url( '/house.png' );
	$cdn    = 'https://static.example.org/dusk.png';
	$before = '<p>Public</p><img src="' . esc_url( $other ) . '" alt="Public">';
	$leaf   = static function ( $url ) use ( $widget ) {
		return get_comment_delimited_block_content(
			Catalog::block( $widget ),
			array(
				'widgetData'  => array(
					'image_fallback' => $url,
					'alt'            => 'Dune walk',
				),
				'widgetClass' => $widget,
			),
			'<p>Previous caption</p>'
		);
	};
	$body   = $before . $leaf( $source ) . $leaf( $source ) . $leaf( $cdn );
	$check( Indexing::withoutWidgets( $body ) === $before, 'The pre-scan preserves unrelated HTML exactly.' );
	$check( Indexing::withoutWidgets( 47 ) === 47, 'A provider can opt out with a non-string.' );
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Local sitemap example',
				'post_content' => $body,
			)
		)
	);
	$check( $id > 0, 'Create a disposable image page.' );
	$baseline = array(
		array(
			'src'     => $other,
			'caption' => 'Retain this one',
		),
	);
	$old      = $GLOBALS['post'] ?? null;
	try {
		$ready           = get_post( $id );
		$GLOBALS['post'] = $ready;
		$warnings        = array();
		set_error_handler(
			static function ( $level, $message ) use ( &$warnings ) {
				if ( false !== strpos( $message, 'representable as an int' ) ) {
					$warnings[] = $message;
					return true;
				}
				return false;
			}
		);
		try {
			foreach ( array( '0', '123456789123456789123456', '3e7' ) as $unavailable ) {
				$check( $baseline === Indexing::entries( $baseline, $unavailable ), 'An unknown ID does not change provider metadata.' );
				$check( '<url>' === Indexing::xmlImages( '<url>', $unavailable ), 'An unknown XML row cannot select the global post.' );
				$check( array( $other ) === Indexing::images( array( $other ), (object) array( 'ID' => $unavailable ) ), 'An unsupported scheduled scan ID does not use the current document.' );
			}
			$check( ! $warnings, 'Unsupported sitemap IDs do not trigger PHP conversion warnings.' );
		} finally {
			restore_error_handler();
			$GLOBALS['post'] = $old;
		}
		$styled = static function ( $row, $page ) use ( $id ) {
			if ( $page->ID === $id ) {
				$row['caption'] = 'Coast at dusk';
			}
			return $row;
		};
		add_filter( 'wpseo_xml_sitemap_img', $styled, 99, 2 );
		try {
			$entries = apply_filters( 'wpseo_sitemap_urlimages', $baseline, $id );
			$check(
				$entries === array_merge(
					$baseline,
					array(
						array(
							'src'     => $source,
							'caption' => 'Coast at dusk',
						),
					)
				),
				'Apply the plugin image filter once per local address.'
			);
			$check( apply_filters( 'wpseo_sitemap_urlimages', $entries, $id ) === $entries, 'Re-running the provider leaves its own image records in place.' );
		} finally {
			remove_filter( 'wpseo_xml_sitemap_img', $styled, 99 );
		}
		add_filter( 'rank_math/sitemap/include_external_image', '__return_true' );
		try {
			$entries = apply_filters( 'rank_math/sitemap/urlimages', $baseline, $id ); // phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math hook.
			$check( wp_list_pluck( $entries, 'src' ) === array( $other, $source, $cdn ), 'Rank Math can explicitly include a remote image.' );
		} finally {
			remove_filter( 'rank_math/sitemap/include_external_image', '__return_true' );
		}
		$entry              = array(
			'loc'    => get_permalink( $id ),
			'images' => array(
				array( 'image:loc' => $source ),
				array( 'image:loc' => $other ),
				array( 'image:loc' => $cdn ),
			),
		);
		$modified           = Indexing::remember( $entry, $id );
		$modified['images'] = array();
		$check( Indexing::listings( array( $modified ) ) === array( $modified ), 'An explicit per-page filter takes precedence over the widget projection.' );
		$check( get_post_field( 'post_content', $id, 'raw' ) === $ready->post_content, 'Image filters preserve the published document.' );
		update_post_meta(
			$id,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target' => 'content',
					'action' => 'hide',
				),
			)
		);
		// A Premium visibility change can independently remove the static HTML.
		$after_change = get_post_field( 'post_content', $id, 'raw' );
		$settings     = static function ( $raw ) {
			return array_map(
				static function ( $token ) {
					return $token['attrs']['widgetData'];
				},
				iterator_to_array( SiteOrigin\Widgets\BlockContent::tokens( $raw ) )
			);
		};
		$check( $settings( $after_change ) === $settings( $ready->post_content ), 'Changing visibility preserves the original widget settings.' );
		$GLOBALS['post'] = $ready;
		$check( Indexing::content( $ready->post_content ) === $before, 'A text-only hook inspects the matching global post and removes restricted widgets.' );
		$batch = Indexing::listings( array( Indexing::remember( $entry, $id ) ) );
		$check( $batch[0]['images'] === array( $entry['images'][1] ), 'A previously scanned image is removed on the next XML request when access changed.' );
		$xml   = '<url><image:image><image:loc>' . esc_xml( $source ) . '</image:loc></image:image></url><url>';
		$added = '<image:image><image:loc><![CDATA[' . $source . ']]></image:loc></image:image>';
		$check( Indexing::xmlImages( $xml . $added, $id ) === $xml, 'Only the current sitemap item is reconciled, even for CDATA values.' );
		$check( get_post_field( 'post_content', $id, 'raw' ) === $after_change, 'No search provider changed the saved post body.' );
	} finally {
		$GLOBALS['post'] = $old;
		wp_delete_post( $id, true );
	}
} )();

// An empty AIOSEO batch may omit an entire page of saved scanner rows.
// Restore only the exact public use that overlaps an unavailable widget.
( static function () use ( $check ) {
	$class   = Catalog::all()['image'][0];
	$content = '';
	$public  = array();
	foreach ( array( 'group', 'image', 'hidden', 'wrapped', 'bound', 'foreign', 'raw', 'excluded', 'missing' ) as $name ) {
		$url      = home_url( '/' . $name . '-projection.png' );
		$content .= get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass'       => $class,
				'widgetData'        => array( 'image_fallback' => $url ),
				'siteoriginPremium' => array( 'disable_widget' => true ),
			),
			''
		);
		$figure   = '<figure class="wp-block-image"><img src="' . esc_url( $url ) . '" alt="Separate use"></figure>';
		$image    = get_comment_delimited_block_content( 'core/image', array(), $figure );
		switch ( $name ) {
			case 'group':
				$content .= get_comment_delimited_block_content( 'core/group', array(), $image . $image );
				$public[] = $url;
				break;
			case 'image':
				$content .= "<!--\nwp:core/image -->" . $figure . '<!-- /wp:core/image -->';
				$public[] = $url;
				break;
			case 'hidden':
				$content .= get_comment_delimited_block_content( 'core/group', array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ), $image );
				break;
			case 'wrapped':
				$content .= '[toggle_visibility]' . $image . '[/toggle_visibility]';
				break;
			case 'bound':
				$metadata = array( 'bindings' => array( 'url' => array( 'source' => 'core/post-meta' ) ) );
				$content .= get_comment_delimited_block_content( 'core/image', array( 'metadata' => $metadata ), $figure );
				break;
			case 'foreign':
				$content .= get_comment_delimited_block_content( 'test/unknown', array(), $image );
				break;
			case 'raw':
				$content .= $figure;
				break;
			case 'excluded':
				$content .= str_replace( '<img ', '<img data-sitemapexclude="1" ', $image );
				break;
		}
	}
	$content .= get_comment_delimited_block_content( 'core/image', array(), '<figure><img src="/unrelated.png"></figure>' );
	$id       = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'AIOSEO empty batch',
				'post_content' => $content,
			)
		)
	);
	$check( $id > 0, 'Create a disposable page with shared image URLs.' );
	try {
		$listing = static function ( $rows ) use ( $id ) {
			$entry = Indexing::remember(
				array(
					'loc'    => get_permalink( $id ),
					'images' => $rows,
				),
				$id
			);
			return Indexing::listings( array( $entry ) )[0]['images'];
		};
		$check( $public === wp_list_pluck( $listing( array() ), 'image:loc' ), 'An empty scan recovers visible core Image siblings once and skips unrelated markup, hidden groups and bindings.' );
		$stored = array(
			array(
				'image:loc' => home_url( '/unrelated.png' ),
				'caption'   => 'Previously scanned',
			),
		);
		$check( $stored === $listing( $stored ), 'A nonempty AIOSEO scan keeps its own core media choices and captions.' );
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => wp_generate_password(),
			)
		);
		$check( ! $listing( array() ), 'A protected page supplies no missing core-image rows.' );
	} finally {
		wp_delete_post( $id, true );
	}
} )();
