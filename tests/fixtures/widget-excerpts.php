<?php
/** Keep hidden source text out of excerpts, including supplied posts from a different loop. */
use SiteOrigin\Widgets\Posts;
use SiteOrigin\Widgets\WidgetDocuments;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $check, $insert, $ref, $image, $path, $dynamic, &$calls ) {
	$widget   = static function ( $post_id ) use ( $path, $image ) {
		$block  = parse_blocks( $image( $path ) )[0];
		$native = new WP_Block( $block, array( 'postId' => $post_id ) );
		$html   = call_user_func( $native->block_type->render_callback, $block['attrs'], '', $native );
		return false !== strpos( $html, 'Eastern shore' );
	};
	$saved    = $GLOBALS['post'] ?? null;
	$had      = array_key_exists( 'post', $GLOBALS );
	$private  = array(
		'toggle_visibility' => array(
			'target' => 'content',
			'action' => 'hide',
		),
	);
	$pattern  = $insert( $image( $path ) );
	$nested   = $ref( $insert( $ref( $pattern ) ) );
	$guest    = $insert( '<p>Neighboring loop</p>', array( 'post_type' => 'page' ) );
	$fragment = static function ( $source ) {
		// A visibility provider may choose to replace every fragment for its
		// current article. Only our own filter can promise to leave this alone.
		return has_filter( 'siteorigin_premium_document_visible' ) ? WidgetDocuments::content( $source ) : apply_filters( 'the_content', $source );
	};
	$allowed  = static function ( $names ) {
		$names[] = 'sowb-test/counter';
		$names[] = 'core/block';
		return $names;
	};
	add_filter( 'excerpt_allowed_blocks', $allowed );
	try {
		$inner  = $insert( '<!-- wp:paragraph --><p>Hidden creek</p><!-- /wp:paragraph -->' . $dynamic . $image( $path ) );
		$public = $insert( '<!-- wp:paragraph --><p>Public creek</p><!-- /wp:paragraph -->' . $ref( $insert( $ref( $inner ) ) ), array( 'post_type' => 'page' ) );
		$host   = get_post( $public );
		$check( false !== strpos( get_the_excerpt( $host ), 'Hidden creek' ), 'A theme can include the resolved synced pattern in an excerpt.' );
		update_post_meta( $inner, 'siteorigin_premium_meta', $private );
		$calls   = 0;
		$excerpt = get_the_excerpt( $host );
		$check( false !== strpos( $excerpt, 'Public creek' ) && false === strpos( $excerpt, 'Hidden creek' ) && ! $calls, 'Restricting a nested pattern preserves the public host excerpt.' );

		foreach ( array( $image( $path ), $nested ) as $source ) {
			$body = '<!-- wp:paragraph --><p>Windmill path</p><!-- /wp:paragraph -->' . $dynamic . $source;
			$id   = $insert( $body, array( 'post_type' => 'page' ) );
			$post = get_post( $id );
			$body = $post->post_content;
			// Page Builder 2 also asks core for the current loop's content.
			Posts::withPost(
				$GLOBALS['wp_query'],
				get_post( $guest ),
				static function () use ( $check, $post, $body, $id, $private, &$calls, $guest ) {
					$check( false !== strpos( get_the_excerpt( $post ), 'Windmill path' ), 'A visible page has an ordinary excerpt.' );
					$check( WidgetDocuments::contains( $body ), 'A native widget is recognized directly and through a nested pattern.' );
					$check( ! WidgetDocuments::contains( $GLOBALS['post']->post_content ), 'An unrelated page remains outside the widget guard.' );
					update_post_meta( $id, 'siteorigin_premium_meta', $private );
					$calls = 0;
					$check( '' === get_the_excerpt( $post ), 'A previously public automatic excerpt is withheld on an explicit WP_Post.' );
					$manual               = clone $post;
					$manual->post_excerpt = 'Turn at the footbridge';
					$check( '' === get_the_excerpt( $manual ), 'A manual excerpt cannot bypass the same decision.' );
					$check( 0 === $calls, 'An excerpt cannot execute dynamic content for a withheld page.' );
					$check( get_the_ID() === $guest && false !== strpos( get_the_excerpt(), 'Neighboring loop' ), 'An explicit excerpt preserves the global post and the other loop.' );
				}
			);
			Posts::withPost(
				$GLOBALS['wp_query'],
				$post,
				static function () use ( $check, $post, $body, $id, $guest, $widget, $fragment, &$calls ) {
					$check( false !== strpos( get_the_excerpt( $guest ), 'Neighboring loop' ) && get_the_ID() === $id, 'An explicit public excerpt remains available while the global loop is hidden.' );
					$check( false !== strpos( $fragment( '<p>Unrelated product</p>' ), 'Unrelated product' ), 'An unrelated fragment does not inherit the current page guard.' );
					$html = apply_filters( 'the_content', $body );
					$check( false === strpos( $html, 'Windmill path' ) && false === strpos( $html, 'Eastern shore' ) && 0 === $calls, 'The hidden source stops before widgets and sibling dynamic blocks run.' );

					if ( ! has_filter( 'siteorigin_premium_document_visible' ) ) {
						$notice = static function ( $html ) {
							return '' === trim( $html ) ? 'Join the hiking club' : $html;
						};
						add_filter( 'the_content', $notice, 99 );
						try {
							$check( false !== strpos( apply_filters( 'the_content', $body ), 'Join the hiking club' ), 'A later visibility message reaches the visitor.' );
						} finally {
							remove_filter( 'the_content', $notice, 99 );
						}
						$grant = static function ( $prior, $doc ) use ( $id ) {
							return $prior && $doc instanceof WP_Post && $doc->ID === $id;
						};
						add_filter( 'siteorigin_premium_document_visible', $grant, 10, 2 );
						try {
							$check( false !== strpos( get_the_excerpt( $post ), 'Windmill path' ), 'An explicit grant is live for its recipient.' );
							$check( WidgetDocuments::withheld( $post, true ), 'A recipient grant cannot become a shared preview.' );
						} finally {
							remove_filter( 'siteorigin_premium_document_visible', $grant );
						}
					}
					delete_post_meta( $id, 'siteorigin_premium_meta' );
					$check( false !== strpos( get_the_excerpt( $post ), 'Windmill path' ), 'Removing a restriction restores the excerpt in the same request.' );
					$check(
						$id === wp_update_post(
							array(
								'ID'            => $id,
								'post_password' => '0',
							),
							true
						),
						'Password-protect the temporary article.'
					);
					$calls = 0;
					$check( '' === get_the_excerpt( $post ) && 0 === $calls, 'A cached post object cannot lose the new zero password.' );
					$check( ! $widget( $id ), 'A direct callback honors a zero password in the actual block context.' );
					$check( $body === get_post_field( 'post_content', $id, 'raw' ), 'None of the display decisions change the saved widget settings.' );
				}
			);
		}
		$private_id   = $insert(
			'<p>Quarry</p>' . $dynamic . $image( $path ),
			array(
				'post_type'   => 'post',
				'post_status' => 'private',
			)
		);
		$user_id      = get_current_user_id();
		$private_post = get_post( $private_id );
		$check( $widget( (string) $private_id ), 'A signed-in reader with permission can render the current private post in a block.' );
		$check( false !== strpos( get_the_excerpt( $private_post ), 'Quarry' ) && WidgetDocuments::withheld( $private_post, true ), 'A permitted editor can review private text without including it in sharing tags.' );
		try {
			wp_set_current_user( 0 );
			$calls = 0;
			$check( ! $widget( $private_id ), 'The same block context cannot grant private access to a guest.' );
			$check( '' === get_the_excerpt( $private_post ) && 0 === $calls, 'A guest cannot read an explicitly supplied private article.' );
		} finally {
			wp_set_current_user( $user_id );
		}

		$opening = '<!-- wp:paragraph --><p>High moor</p><!-- /wp:paragraph -->' . $dynamic;
		$next    = '<!-- wp:paragraph --><p>Low moor</p><!-- /wp:paragraph -->' . $image( $path );
		foreach ( array( '<!--more-->', '<!-- wp:more --><!--more--><!-- /wp:more -->', '<!--nextpage-->' ) as $split ) {
			$id = $insert( $opening . $split . $next, array( 'post_type' => 'post' ) );
			update_post_meta( $id, 'siteorigin_premium_meta', $private );
			$GLOBALS['post'] = get_post( $id );
			$part            = get_the_content( 'Up next', false, $GLOBALS['post'] );
			$check( false !== strpos( $part, 'High moor' ), 'Core provides the first part of the split post.' );
			$calls = 0;
			$html  = apply_filters( 'the_content', $part );
			$check( false === strpos( $html, 'High moor' ) && ! $calls, 'Core split-post output respects the source document audience ' . $split );
			$check( false !== strpos( $fragment( $opening . 'Another route' ), 'Another route' ), 'A private split post does not absorb another loop.' );
		}

		// Corp, Unwind and Vantage replace core's fragment link. A theme can
		// also wrap it, change the text or remove all link-specific classes.
		$links  = 0;
		$custom = static function ( $original, $label ) use ( &$links ) {
			++$links;
			return '<div class="entry-foot"><a href="/walks/"><span>' . esc_html( $label ) . '</span></a></div>';
		};
		add_filter( 'the_content_more_link', $custom, 99, 2 );
		try {
			$id = $insert( $opening . '<section>Walking <!--more-->further</section>' . $next, array( 'post_type' => 'post' ) );
			update_post_meta( $id, 'siteorigin_premium_meta', $private );
			$GLOBALS['post'] = get_post( $id );
			$first           = get_the_content( 'Continue', false, $GLOBALS['post'] );
			$second          = get_the_content( 'Go on', false, $GLOBALS['post'] );
			$check( 2 === $links && false !== strpos( $first, 'Continue' ) && false !== strpos( $second, 'Go on' ), 'Core applies two different theme links to the same teaser.' );
			$plain = get_the_content( '', false, $GLOBALS['post'] );
			$check( '' === WidgetDocuments::content( $plain ), 'Core also balances a teaser when the theme requests no link.' );
			foreach ( array( $first, $second ) as $part ) {
				$calls = 0;
				$check( '' === WidgetDocuments::content( $part ) && ! $calls, 'Theme link replacements and balanced HTML preserve the document audience.' );
				$other = str_replace( '/walks/', '/places/', $part );
				$check( $other === WidgetDocuments::content( $other ), 'A different link sharing the opening belongs to another loop.' );
			}
			$check( 2 === $links, 'Matching the document never runs a theme link filter a second time.' );
			delete_post_meta( $id, 'siteorigin_premium_meta' );
			$check( $first === WidgetDocuments::content( $first ), 'Lifting the rule immediately restores the original theme HTML.' );
		} finally {
			remove_filter( 'the_content_more_link', $custom, 99 );
		}
	} finally {
		remove_filter( 'excerpt_allowed_blocks', $allowed );
		if ( $had ) {
			$GLOBALS['post'] = $saved;
		} else {
			unset( $GLOBALS['post'] );
		}
	}
} )();
