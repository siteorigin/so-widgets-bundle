<?php
/**
 * Run on a disposable WordPress site served by the IPv4 loopback interface.
 * WP-CLI eval-file tests/seo-descriptions.php [page|post] [observe|verify]
 */

use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

$type    = $args[0] ?? 'page';
$observe = 'observe' === ( $args[1] ?? 'verify' );
if ( 'local' !== wp_get_environment_type() || ! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL ||
	! preg_match( '~^http://127\.0\.0\.1:[1-9]\d{3,4}$~D', home_url() ) ||
	! current_user_can( 'manage_options' ) || ! in_array( $type, array( 'page', 'post' ), true ) ) {
	throw new RuntimeException( 'Use an isolated local WordPress installation with an HTTP loopback origin.' );
}
$plugins = array(
	'yoast'    => defined( 'WPSEO_VERSION' ),
	'rankmath' => defined( 'RANK_MATH_VERSION' ),
	'aioseo'   => defined( 'AIOSEO_VERSION' ),
	'seopress' => defined( 'SEOPRESS_VERSION' ),
);
if ( count( array_filter( $plugins ) ) !== 1 ) {
	throw new RuntimeException( 'Enable one supported search provider.' );
}
$provider = array_search( true, $plugins, true );
// AIOSEO's own SQL upsert is specific to MySQL. The separate MariaDB profile checks these rows.
$model            = 'aioseo' !== $provider || ! defined( 'DB_ENGINE' ) || 'sqlite' !== DB_ENGINE;
$nonce            = substr( wp_generate_password( 20, false ), 0, 10 );
$records          = array();
$save             = static function ( $kind, $body, $summary = '' ) use ( &$records, $nonce ) {
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => $kind,
				'post_status'  => 'publish',
				'post_title'   => 'Riverside study ' . $nonce . ' ' . count( $records ),
				'post_content' => $body,
				'post_excerpt' => $summary,
			)
		),
		true
	);
	if ( is_wp_error( $id ) || ! $id ) {
		throw new RuntimeException( 'Could not create a local sample.' );
	}
	$records[] = $id;
	return $id;
};
$markers          = array(
	'member'  => 'Bluff' . $nonce,
	'chosen'  => 'Cove' . $nonce,
	'photo'   => 'Pine' . $nonce,
	'outside' => 'Fence' . $nonce,
	'manual'  => 'Spring' . $nonce,
	'custom'  => 'Hill' . $nonce,
	'widget'  => 'Marsh' . $nonce,
);
$labels           = static function ( $body ) use ( $markers ) {
	return array_keys(
		array_filter(
			$markers,
			static function ( $word ) use ( $body ) {
				return false !== strpos( $body, $word );
			}
		)
	);
};
$attachment       = static function ( $marker ) {
	$source = get_theme_root() . '/twentytwentyfive/screenshot.png';
	if ( ! is_file( $source ) ) {
		throw new RuntimeException( 'Install Twenty Twenty-Five for a local sample image.' );
	}
	$upload = wp_upload_bits( $marker . '.png', null, file_get_contents( $source ) );
	if ( ! empty( $upload['error'] ) ) {
		throw new RuntimeException( 'Cannot write the local media sample.' );
	}
	$file  = $upload['file'];
	$media = wp_insert_attachment(
		array(
			'post_mime_type' => 'image/png',
			'post_title'     => 'Sunrise',
		),
		$file,
		0,
		true
	);
	if ( is_wp_error( $media ) || ! $media ) {
		wp_delete_file( $file );
		throw new RuntimeException( 'Cannot insert the local media sample.' );
	}
	$size = wp_getimagesize( $file );
	wp_update_attachment_metadata(
		$media,
		array(
			'file'   => _wp_relative_upload_path( $file ),
			'width'  => $size[0],
			'height' => $size[1],
			'sizes'  => array(),
		)
	);
	return $media;
};
$custom           = static function ( $id, $description, $image = '', $media = 0 ) use ( $provider, $model ) {
	$keys     = array(
		'yoast'    => array( '_yoast_wpseo_metadesc', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description' ),
		'rankmath' => array( 'rank_math_description', 'rank_math_facebook_description', 'rank_math_twitter_description' ),
		'seopress' => array( '_seopress_titles_desc', '_seopress_social_fb_desc', '_seopress_social_twitter_desc' ),
	);
	$pictures = array(
		'yoast'    => array( '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image' ),
		'rankmath' => array( 'rank_math_facebook_image', 'rank_math_twitter_image' ),
		'seopress' => array( '_seopress_social_fb_img', '_seopress_social_twitter_img' ),
	);
	if ( isset( $keys[ $provider ] ) ) {
		foreach ( $pictures[ $provider ] as $key ) {
			if ( '' !== $image ) {
				update_post_meta( $id, $key, wp_slash( $image ) );
				if ( $media ) {
					$suffixes = array(
						'yoast'    => '-id',
						'rankmath' => '_id',
						'seopress' => '_attachment_id',
					);
					update_post_meta( $id, $key . $suffixes[ $provider ], $media );
				}
			}
		}
		foreach ( $keys[ $provider ] as $key ) {
			update_post_meta( $id, $key, wp_slash( $description ) );
		}
	} elseif ( is_callable( array( 'AIOSEO\Plugin\Common\Models\Post', 'getPost' ) ) ) {
		$record = AIOSEO\Plugin\Common\Models\Post::getPost( $id );
		if ( (int) $record->post_id !== $id ) {
			throw new RuntimeException( 'No AIOSEO record for this fixture.' );
		}
		$record->description         = $description;
		$record->og_description      = $description;
		$record->twitter_description = $description;
		if ( '' !== $image ) {
			$record->og_image_type            = 'custom_image';
			$record->og_image_custom_url      = $image;
			$record->twitter_image_type       = 'custom_image';
			$record->twitter_image_custom_url = $image;
		}
		if ( $model ) {
			$record->save();
			if ( ! AIOSEO\Plugin\Common\Models\Post::getPost( $id )->exists() ) {
				throw new RuntimeException( 'No saved AIOSEO record after inserting the shared metadata fixture.' );
			}
		}
		if ( is_callable( array( 'AIOSEO\Plugin\Common\Models\Post', 'updatePostMeta' ) ) ) {
			AIOSEO\Plugin\Common\Models\Post::updatePostMeta(
				$id,
				array(
					'description'         => $description,
					'og_description'      => $description,
					'twitter_description' => $description,
				)
			);
		}
	}
	clean_post_cache( $id );
};
$para             = static function ( $word, $attrs = array() ) {
	return get_comment_delimited_block_content( 'core/paragraph', $attrs, '<p>' . $word . '</p>' );
};
$group            = static function ( $body, $attrs ) {
	return get_comment_delimited_block_content( 'core/group', $attrs, '<div class="wp-block-group">' . $body . '</div>' );
};
$button           = static function ( $text, $attrs = array(), $extra = array() ) {
	$class                = Catalog::all()['button'][0];
	$attrs['widgetClass'] = $class;
	$attrs['widgetData']  = $extra + array(
		'text' => $text,
		'url'  => '/trails/',
	);
	return get_comment_delimited_block_content( Catalog::block( $class ), $attrs, '' );
};
$deny             = array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) );
$restricted       = $para( $markers['member'] . ' lake hours for club visitors' );
$photo            = get_comment_delimited_block_content(
	'core/image',
	array(),
	'<figure class="wp-block-image"><img src="' . esc_url( includes_url( 'images/w-logo-blue-white-bg.png' ) . '?section=' . $markers['photo'] ) . '" alt="Lake"/></figure>'
);
$outside          = $para( $markers['outside'] . ' public river trail' ) . $button( $markers['widget'] );
$errors           = array();
$inspect_response = require __DIR__ . '/fixtures/search-response.php';
try {
	$media   = $attachment( $markers['chosen'] );
	$pattern = $save( 'wp_block', $restricted );
	update_post_meta(
		$pattern,
		'siteorigin_premium_meta',
		array(
			'toggle_visibility' => array(
				'target' => 'content',
				'action' => 'disable_logged_out',
			),
		)
	);
	$link = get_comment_delimited_block_content( 'core/block', array( 'ref' => $pattern ), '' );
	$rows = array(
		'public'       => $restricted . $photo,
		'group'        => $group( $restricted, $deny ),
		'groupPhoto'   => $group( $restricted . $photo, $deny ),
		'alternate'    => $group( $restricted, array( 'siteoriginPremium' => array( 'disable_logged_in' => true ) ) ),
		'paragraph'    => $para( $markers['member'], $deny ),
		'button'       => $button( $markers['member'], $deny ),
		'shortcode'    => $para( '[toggle_visibility logged="in"]' . $markers['member'] . '[/toggle_visibility]' ),
		'pattern'      => $link,
		'manual'       => $group( $restricted, $deny ),
		'custom'       => $group( $restricted, $deny ),
		'customMedia'  => $group( $restricted . $photo, $deny ),
		'responsive'   => $group( $restricted, array( 'metadata' => array( 'blockVisibility' => array( 'mobile' => false ) ) ) ),
		'coreHidden'   => $group( $restricted, array( 'metadata' => array( 'blockVisibility' => false ) ) ),
		'device'       => $group( $restricted, array( 'siteoriginPremium' => array( 'disable_mobile' => true ) ) ),
		'library'      => $group( $restricted . $photo, $deny ),
		'wholeCustom'  => $restricted . $photo,
		'privateMedia' => $group( $restricted . $photo, $deny ),
		'whole'        => $restricted . $photo,
		'protected'    => $restricted . $photo,
	);
	foreach ( $rows as $case => $fragment ) {
		$id = $save( $type, $fragment . "\n" . $outside, in_array( $case, array( 'manual', 'wholeCustom' ), true ) ? $markers['manual'] : '' );
		if ( 'custom' === $case ) {
			$custom( $id, $markers['custom'] );
		}
		if ( 'customMedia' === $case ) {
			$custom( $id, $markers['custom'], includes_url( 'images/w-logo-blue-white-bg.png' ) . '?section=' . $markers['chosen'] );
		}
		if ( 'privateMedia' === $case ) {
			update_post_meta(
				$media,
				'siteorigin_premium_meta',
				array(
					'toggle_visibility' => array(
						'target' => 'page',
						'action' => 'disable_logged_out',
					),
				)
			);
		}
		if ( in_array( $case, array( 'privateMedia', 'library', 'wholeCustom' ), true ) ) {
			$custom( $id, $markers['custom'], wp_get_attachment_url( $media ), $media );
		}
		if ( in_array( $case, array( 'whole', 'wholeCustom' ), true ) ) {
			update_post_meta(
				$id,
				'siteorigin_premium_meta',
				array(
					'toggle_visibility' => array(
						'target' => 'page',
						'action' => 'disable_logged_out',
					),
				)
			);
		}
		if ( 'protected' === $case ) {
			wp_update_post(
				array(
					'ID'            => $id,
					'post_password' => 'closed',
				)
			);
		}
		$url = get_permalink( $id );
		if ( 0 !== strpos( $url, home_url( '/' ) ) ) {
			throw new RuntimeException( 'Disallowed fixture URL.' );
		}
		$context = stream_context_create(
			array(
				'http' => array(
					'follow_location' => 0,
					'timeout'         => 45,
				),
			)
		);
		$body    = file_get_contents( $url, false, $context, 0, 2097152 );
		$parts   = explode( '</head>', (string) $body, 2 );
		if ( 2 !== count( $parts ) || false === strpos( $parts[1], '</body>' ) ) {
			throw new RuntimeException( 'Missing the complete loopback response for ' . $case );
		}
		$html    = new WP_HTML_Tag_Processor( $parts[0] );
		$entries = array();
		while ( $html->next_tag( 'META' ) ) {
			$tags = $labels( (string) $html->get_attribute( 'content' ) );
			if ( $tags ) {
				$key             = $html->get_attribute( 'name' ) ?: $html->get_attribute( 'property' );
				$entries[ $key ] = implode( ',', $tags );
			}
		}
		preg_match_all( '~<script\b[^>]*application/ld\+json[^>]*>(.*?)</script>~is', $parts[0], $json );
		$schema = $labels( implode( "\n", $json[1] ) );
		$flags  = $labels( $parts[0] );
		$result = array(
			'plugin'   => $provider,
			'type'     => $type,
			'case'     => $case,
			'metadata' => $entries,
			'schema'   => $schema,
			'allHead'  => $flags,
			'body'     => $labels( $parts[1] ),
			'rest'     => $inspect_response( $id, $case, $context ),
		);
		WP_CLI::log( wp_json_encode( $result ) );
		if ( in_array( $case, array( 'public', 'device', 'responsive' ), true ) &&
			( ! in_array( 'member', $flags, true ) || ! in_array( 'member', $result['body'], true ) ) ) {
			$errors[] = 'public control ' . $case;
		}
		if ( 'manual' === $case && ! in_array( 'manual', $flags, true ) ) {
			$errors[] = 'manual excerpt';
		}
		if ( $model && in_array( $case, array( 'custom', 'customMedia', 'library', 'privateMedia' ), true ) && ! in_array( 'custom', $flags, true ) ) {
			$errors[] = 'authored description ' . $case;
		}
		if ( $model && 'library' === $case && ! in_array( 'chosen', $flags, true ) ) {
			$errors[] = 'authored image';
		}
		if ( 'privateMedia' === $case && in_array( 'chosen', $flags, true ) ) {
			$errors[] = $case;
		}
		if ( ! in_array( $case, array( 'public', 'device', 'responsive' ), true ) &&
			array_intersect( $flags, in_array( $case, array( 'whole', 'protected', 'wholeCustom' ), true ) ? array_keys( $markers ) : array( 'member', 'photo' ) ) ) {
			$errors[] = $case;
		}
	}
} finally {
	if ( ! empty( $media ) ) {
		wp_delete_attachment( $media, true );
	}
	foreach ( array_reverse( $records ) as $id ) {
		wp_delete_post( $id, true );
	}
}
if ( ! $observe && $errors ) {
	throw new RuntimeException( 'Unexpected sharing metadata for ' . implode( ', ', $errors ) );
}
