<?php
/** Compare public listings with the same posts after access changes. */
use SiteOrigin\Widgets\CarouselTheme;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Queries;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $expect ) {
	$tag          = 'sowb_listing_' . wp_generate_password( 9, false );
	$calls        = 0;
	$images       = 0;
	$replacements = 0;
	$permitted    = false;
	$title_grant  = false;
	$received     = array();
	$id           = wp_insert_post(
		array(
			'post_title'            => 'West bank trails',
			'post_content'          => 'The new shoreline [' . $tag . ']',
			'post_excerpt'          => 'A manual summary',
			'post_content_filtered' => 'An earlier rendering',
			'post_status'           => 'publish',
		)
	);
	$expect( $id > 0, 'Create one isolated public article.' );
	$target     = get_permalink( $id );
	$cached     = new WP_Query(
		array(
			'post__in'            => array( $id ),
			'ignore_sticky_posts' => true,
		)
	);
	$old        = $cached->posts[0];
	$allow      = static function ( $prior, $source ) use ( &$permitted, $id ) {
		return $source instanceof WP_Post && $id === $source->ID ? $permitted : $prior;
	};
	$title_only = static function ( $prior, $post ) use ( $id, &$received, &$title_grant ) {
		if ( $post instanceof WP_Post && $post->ID === $id ) {
			$received[] = $post->post_content . $post->post_excerpt . $post->post_content_filtered;
			return $title_grant;
		}
		return $prior;
	};
	$notice     = static function ( $body, $post, $settings ) use ( $id, &$replacements, &$received ) {
		if ( $post->ID === $id && '' === $body && 'full' === $settings['content'] ) {
			++$replacements;
			$received[] = $post->post_content . $post->post_excerpt . $post->post_content_filtered;
			return '<p>Membership required</p>';
		}
		return $body;
	};
	$thumbnail  = static function ( $html, $post_id ) use ( $id, &$images ) {
		if ( $post_id === $id ) {
			++$images;
			return '<img alt="Shoreline photograph" src="/shore.png">';
		}
		return $html;
	};
	$select     = array( 'post__in' => array( $id ) );
	$frames     = array( 'posts' => $select );
	$recent     = array(
		'recent_query'    => $select,
		'recent_settings' => array(
			'featured_image' => true,
			'post_title'     => true,
			'post_content'   => 'excerpt',
			'excerpt_length' => 25,
		),
	);
	$blog       = array(
		'template' => 'standard',
		'posts'    => $select,
		'settings' => array(
			'content'        => 'full',
			'featured_image' => true,
			'read_more'      => true,
		),
	);
	$render     = static function ( $portable = false ) use ( $cached, $frames, $recent, $blog ) {
		$blog_widget                    = Catalog::widget( 'blog' );
		$carousel                       = Catalog::widget( 'post-carousel' );
		$excerpt                        = $blog;
		$excerpt['settings']['content'] = 'excerpt';
		$views                          = array(
			'blog'     => $blog_widget->html( $blog, array(), $portable ),
			'excerpt'  => $blog_widget->html( $excerpt, array(), $portable ),
			'recent'   => Catalog::widget( 'recent-posts' )->html( $recent, array(), $portable ),
			'carousel' => $carousel->html( $frames, array(), $portable ),
		);
		if ( ! $portable ) {
			$views['ajax'] = CarouselTheme::postItems( $cached, $carousel->add_defaults( $carousel->form_options(), $frames ), true );
		}
		return $views;
	};
	$withheld   = static function ( $views, $titles = false ) use ( $expect, $target ) {
		foreach ( $views as $kind => $body ) {
			$expect( ( false !== strpos( $body, 'West bank trails' ) ) === $titles, 'Only authorized titles in ' . $kind );
			$expect( ( false !== strpos( $body, esc_url( $target ) ) ) === $titles, 'Only authorized links in ' . $kind );
			$expect( ( false !== strpos( $body, 'Membership required' ) ) === ( $titles && 'blog' === $kind ), 'Only a title-authorized full article can carry the notice in ' . $kind );
			$expect( ! preg_match( '/new shoreline|manual summary|shoreline photograph|earlier rendering|shore\\.png/i', $body ), 'No hidden article fields in ' . $kind );
		}
	};
	$gate       = static function ( $type ) use ( $id ) {
		update_post_meta(
			$id,
			'siteorigin_premium_meta',
			array(
				'toggle_visibility' => array(
					'target'  => $type,
					'action'  => 'hide',
					// A live Premium provider at priority 99 replaces the
					// simulated provider's notice with the owner's message.
					'content' => array( 'message_tinymce' => '<p>Membership required</p>' ),
				),
			)
		);
	};
	add_shortcode(
		$tag,
		static function () use ( &$calls ) {
			++$calls;
			return 'Activity';
		}
	);
	add_filter( 'post_thumbnail_html', $thumbnail, PHP_INT_MAX, 2 );
	add_filter( 'siteorigin_premium_document_visible', $allow, PHP_INT_MAX, 2 );
	add_filter( 'siteorigin_premium_document_listing', $title_only, PHP_INT_MAX, 2 );
	add_filter( 'siteorigin_premium_block_visible', '__return_true', PHP_INT_MAX );
	add_filter( 'siteorigin_widgets_blog_post_content', $notice, -10, 3 );
	try {
		$open = $render();
		$expect( 1 === $calls && false !== strpos( $open['blog'], 'The new shoreline' ), 'An open Blog entry renders a shortcode once.' );
		$expect( false !== strpos( $open['recent'], 'A manual summary' ) && false !== strpos( $open['excerpt'], 'A manual summary' ), 'The same open excerpt appears in both widgets.' );
		$expect( $images > 0 && false !== strpos( $open['carousel'], 'Shoreline photograph' ), 'Open posts resolve the real thumbnail API.' );
		// A permanent copy must also be safe after this public post changes
		// status, even if no plugins remain to inspect the article or its ID.
		$withheld( $render( true ) );
		$calls  = 0;
		$images = 0;
		$gate( 'content' );
		$withheld( $render() );
		$title_grant = true;
		$withheld( $render(), true );
		$withheld( $render( true ) );
		$expect( 1 === $replacements && count( $received ) > 5 && ! array_filter( $received ), 'Listing and replacement providers receive only a redacted post.' );
		$gate( 'page' );
		$withheld( $render() );
		$expect( 0 === $images && 0 === $calls && 1 === $replacements, 'No thumbnail, original shortcode or second notice for unavailable entries.' );
		$expect( $old->post_excerpt === 'A manual summary', 'Creating a public title never mutates the cached post.' );
		$permitted = true;
		$expect( Queries::visible( $old ) && ! Queries::visible( $old, true ), 'A visitor grant does not become public fallback HTML.' );
		delete_post_meta( $id, 'siteorigin_premium_meta' );
		foreach ( array( '0', 'local-test' ) as $password ) {
			wp_update_post(
				array(
					'ID'            => $id,
					'post_password' => $password,
				)
			);
			$expect( ! Queries::visible( $old ), 'A cached query notices new passwords, including zero.' );
			$withheld( $render() );
		}
		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => '',
				'post_status'   => 'draft',
			)
		);
		$expect( ! Queries::visible( $old ), 'A previously public result cannot override a new draft status.' );
		$expect( 0 === $images && 0 === $calls, 'No protected fields were processed on the cached path.' );
	} finally {
		remove_filter( 'post_thumbnail_html', $thumbnail, PHP_INT_MAX );
		remove_filter( 'siteorigin_premium_document_visible', $allow, PHP_INT_MAX );
		remove_filter( 'siteorigin_premium_document_listing', $title_only, PHP_INT_MAX );
		remove_filter( 'siteorigin_premium_block_visible', '__return_true', PHP_INT_MAX );
		remove_filter( 'siteorigin_widgets_blog_post_content', $notice, -10 );
		remove_shortcode( $tag );
		wp_delete_post( $id, true );
	}
} )();
