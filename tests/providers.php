<?php
/**
 * Exercise the installed SEO or language plugin in a local WordPress lab.
 * Use a fresh token on each run. Only the test's marked pages are removed.
 */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

$mode     = $args[0] ?? '';
$provider = $args[1] ?? '';
$token    = $args[2] ?? '';
if ( ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! current_user_can( 'manage_options' ) || ! preg_match( '/^[a-f0-9]{16}$/D', $token ) ) {
	WP_CLI::error( 'Use a disposable local site and a unique test token.' );
}
$plugins = array(
	'livemesh'  => 'livemesh-siteorigin-widgets',
	'woo'       => 'woocommerce',
	'amp'       => 'amp',
	'beaver'    => 'beaver-builder-lite-version',
	'elementor' => 'elementor',
	'yoast'     => 'wordpress-seo',
	'rankmath'  => 'seo-by-rank-math',
	'aioseo'    => 'all-in-one-seo-pack',
	'seopress'  => 'wp-seopress',
	'polylang'  => 'polylang',
);
if ( ! isset( $plugins[ $provider ] ) ) {
	WP_CLI::error( 'Choose a supported provider.' );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
$active = null;
foreach ( get_plugins() as $file => $metadata ) {
	if ( dirname( $file ) === $plugins[ $provider ] && is_plugin_active( $file ) ) {
		$active = $metadata['Version'];
		break;
	}
}
if ( ! $active ) {
	WP_CLI::error( 'Activate ' . $plugins[ $provider ] . ' first.' );
}

$assertions = 0;
$expect     = static function ( $condition, $message ) use ( &$assertions ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
	++$assertions;
};
$prefix     = 'sowb-provider-' . $token;
$key        = '_sowb_provider_fixture';
if ( $mode === 'without' && $provider === 'livemesh' ) {
	$matches = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'publish',
			'posts_per_page' => 1,
			'meta_key'       => $key,
			'meta_value'     => $token,
		)
	);
	$expect( count( $matches ) === 1 && ! class_exists( 'LSOW_Button_Widget' ), 'Simulate a disabled vendor using a fresh WordPress CLI request.' );
	$raw = $matches[0]->post_content;
	$expect( BlockContent::save( $raw, $raw, get_current_user_id() ) === $raw, 'Missing widgets retain their complete block content when saved.' );
	$readable = wp_strip_all_tags( do_blocks( $raw ) );
	foreach ( array( 'Garden visits in bloom', 'Meet the gardeners', 'Estuary walk' ) as $label ) {
		$expect( substr_count( $readable, $label ) === 1, 'The inactive vendor still has a readable fallback for ' . $label );
	}
	echo wp_json_encode( array( 'assertions' => $assertions ) );
	return;
}
if ( $mode === 'refresh' && $provider === 'woo' ) {
	// Product archives register their new slug on the next WordPress request.
	flush_rewrite_rules( false );
	return;
}
if ( $mode === 'cleanup' ) {
	$matches = get_posts(
		array(
			'post_type'      => 'page',
			'post_status'    => 'any',
			'posts_per_page' => 20,
			'lang'           => '',
			'meta_key'       => $key,
			'meta_value'     => $token,
		)
	);
	foreach ( $matches as $post ) {
		if ( strpos( $post->post_name, $prefix ) === 0 && get_post_meta( $post->ID, $key, true ) === $token ) {
			if ( $provider === 'woo' && (int) get_option( 'woocommerce_shop_page_id' ) === $post->ID ) {
				$previous = get_post_meta( $post->ID, '_sowb_previous_shop', true );
				if ( $previous === '' ) {
					delete_option( 'woocommerce_shop_page_id' );
				} else {
					update_option( 'woocommerce_shop_page_id', absint( $previous ) );
				}
			}
			wp_delete_post( $post->ID, true );
		}
	}
	return;
}
if ( $mode !== 'seed' ) {
	WP_CLI::error( 'Choose seed or cleanup.' );
}
if ( $provider === 'livemesh' ) {
	$vendor = array_filter(
		Catalog::enrolled(),
		static function ( $id ) {
			return strpos( $id, 'lsow-' ) === 0;
		}
	);
	$expect( count( $vendor ) >= 18, 'Enable auto-activate in Livemesh settings before running this test.' );
	foreach ( $vendor as $class => $base ) {
		$widget = Catalog::widget( $class );
		$expect( $widget && $widget->id_base === $base, 'Each third-party class retains its own id base.' );
		$expect( WP_Block_Type_Registry::get_instance()->is_registered( Catalog::block( $class ) ), 'Every active Livemesh widget registers a block.' );
		$form = SiteOrigin\Widgets\Assets::publicFields( $widget->form_options(), $widget );
		$expect( $form && isset( $form['title'] ) || isset( $form['widget_title'] ), 'The vendor editor has editable fields.' );
		$expect( strpos( $widget->html( array() ), 'so-widget-' . $base ) !== false, 'Empty vendor instances render in their own wrapper.' );
	}
	$expect( Catalog::widget( 'LSOW_Tabs_Widget' ) !== Catalog::widget( 'tabs' ), 'The two tabs widgets resolve independently.' );
	$button                               = 'LSOW_Button_Widget';
	$carousel                             = 'LSOW_Carousel_Widget';
	$target                               = home_url( '/?p=1' );
	$settings                             = array(
		'text'     => 'Visit the herb garden',
		'href'     => $target,
		'settings' => array(
			'target'       => false,
			'type'         => 'medium',
			'color'        => 'custom',
			'custom_color' => '#09585a',
			'hover_color'  => '#296334',
		),
	);
	$list                                 = array(
		'elements'          => array(
			array(
				'name' => 'Garden',
				'text' => '<p>From the garden</p>',
			),
			array(
				'name' => 'Estuary',
				'text' => '<p>Estuary walk</p>',
			),
		),
		'carousel_settings' => array(
			'gutter'     => 18,
			'responsive' => array(
				'tablet' => array(
					'width'  => 860,
					'gutter' => 11,
				),
				'mobile' => array(
					'width'  => 490,
					'gutter' => 6,
				),
			),
		),
	);
	$button_2                             = $settings;
	$button_2['text']                     = 'Meet the gardeners';
	$button_2['settings']['custom_color'] = '#704815';
	$content                              = '';
	foreach ( array( array( $button, $settings ), array( $button, $button_2 ), array( $carousel, $list ) ) as $entry ) {
		list($class, $data) = $entry;
		$content           .= get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $data,
			),
			''
		) . "\n";
	}
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => 'Community garden walks',
				'post_content' => $content,
				'post_name'    => $prefix . '-livemesh',
				'meta_input'   => array( $key => $token ),
			)
		),
		true
	);
	$expect( ! is_wp_error( $id ), 'The Livemesh test document saved successfully.' );
	$stored = get_post_field( 'post_content', $id, 'raw' );
	$expect( count( iterator_to_array( BlockContent::tokens( $stored ) ) ) === 3, 'Vendor blocks remain addressable by the SiteOrigin editor.' );
	$expect( strpos( $stored, 'Visit the herb garden' ) !== false, 'The saved page retains the vendor link.' );
	echo wp_json_encode(
		array(
			'version'    => $active,
			'assertions' => $assertions,
			'id'         => $id,
			'url'        => get_permalink( $id ),
			'target'     => $target,
			'count'      => count( $vendor ),
		)
	);
	return;
}
if ( in_array( $provider, array( 'elementor', 'beaver' ), true ) ) {
	$id = wp_insert_post(
		array(
			'post_type'   => 'page',
			'post_status' => 'publish',
			'post_title'  => 'Community garden studio',
			'post_name'   => $prefix . '-builder',
			'meta_input'  => array( $key => $token ),
		),
		true
	);
	$expect( ! is_wp_error( $id ), 'The temporary builder document can be created.' );
	$text     = 'Meet the gardeners';
	$settings = array(
		'text'   => $text,
		'url'    => home_url( '/?p=1' ),
		'design' => array(
			'align'        => 'left',
			'button_color' => '#0b6241',
		),
	);
	$compat   = SiteOrigin_Widgets_Bundle_Compatibility::single();
	$expect( $compat->is_builder_active( $provider === 'elementor' ? 'Elementor' : 'Beaver Builder' ), 'The active builder is recognized.' );
	if ( $provider === 'beaver' ) {
		$expect( in_array( 'widget', FLBuilderModel::get_enabled_modules(), true ), 'Enable WordPress Widgets in Beaver Builder module settings.' );
		FLBuilderModel::set_post_id( $id );
		FLBuilderModel::enable();
		FLBuilderModel::add_row();
		$columns = FLBuilderModel::get_nodes( 'column' );
		$column  = reset( $columns );
		$expect( is_object( $column ), 'A new row contains its own column.' );
		$module = FLBuilderModel::add_module(
			'widget',
			(object) array(
				'widget_class'      => get_class( Catalog::widget( 'button' ) ),
				'widget-sow-button' => (object) $settings,
			),
			$column->node
		);
		$expect( is_object( $module ), 'Beaver Builder created its WordPress Widget module.' );
		$editor = add_query_arg( 'fl_builder', '', get_permalink( $id ) );
	} else {
		$instance  = Elementor\Plugin::instance();
		$component = $instance->widgets_manager->get_widget_types( 'wp-widget-sow-button' );
		$expect( is_object( $component ), 'Elementor registered the existing WordPress Widget type.' );
		$document = $instance->documents->get( $id );
		update_post_meta( $id, '_elementor_edit_mode', 'builder' );
		$button    = array(
			'id'         => 'ab812cf',
			'elType'     => 'widget',
			'widgetType' => $component->get_name(),
			'settings'   => array( 'wp' => $settings ),
			'elements'   => array(),
		);
		$container = array(
			'id'       => '37f35c1',
			'elType'   => 'container',
			'settings' => array(),
			'elements' => array( $button ),
		);
		$saved     = $document->save( array( 'elements' => array( $container ) ) );
		$expect( $saved && ! is_wp_error( $saved ), 'The Elementor document saved.' );
		$editor = $document->get_edit_url();
	}
	echo wp_json_encode(
		array(
			'assertions' => $assertions,
			'version'    => $active,
			'url'        => get_permalink( $id ),
			'edit'       => $editor,
			'text'       => $text,
			'link'       => $settings['url'],
		)
	);
	return;
}
$languages = array(
	'en' => array( 'Quiet dune paths', 'Explore the coastal meadow', 'Plan the walk', 'Shore birds in the reeds' ),
);
if ( $provider === 'polylang' ) {
	$languages['fr'] = array( 'Les dunes paisibles', 'Découvrir la prairie côtière', 'Préparer la balade', 'Les oiseaux dans les roseaux' );
	$languages['ar'] = array( 'ممرات الكثبان الهادئة', 'اكتشف المروج الساحلية', 'خطط للمشي', 'الطيور بين القصب' );
	$expect( ! array_diff( array_keys( $languages ), pll_languages_list() ), 'Configure English, French and Arabic before the test.' );
}
$sites   = array();
$targets = array();
foreach ( $languages as $language => $copy ) {
	foreach ( array( 'route', 'trailhead' ) as $kind ) {
		$id = wp_insert_post(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $prefix . '-' . $kind . '-' . $language,
				'post_title'   => ( $kind === 'route' ? $copy[0] : 'Trailhead ' . $token ) . ' ' . $language,
				'post_content' => '',
				'meta_input'   => array( $key => $token ),
			),
			true
		);
		$expect( ! is_wp_error( $id ), 'Creating a fixture page should succeed.' );
		if ( $provider === 'polylang' ) {
			pll_set_post_language( $id, $language );
		}
		if ( $kind === 'route' ) {
			$sites[ $language ] = $id;
		} else {
			$targets[ $language ] = $id;
		}
	}
}
if ( $provider === 'polylang' ) {
	pll_save_post_translations( $sites );
	pll_save_post_translations( $targets );
}
$widget_block = static function ( $slug, $data, $legacy = false ) {
	$class = Catalog::all()[ $slug ][0];
	return get_comment_delimited_block_content(
		$legacy ? Blocks::LEGACY : Catalog::block( $class ),
		array(
			'widgetClass'  => $class,
			'widgetData'   => $data,
			'widgetMarkup' => '<p>Earlier language copy</p>',
		),
		''
	);
};
if ( $provider === 'amp' || $provider === 'woo' ) {
	$hero    = array(
		'frames' => array(
			array(
				'background' => array(
					'image_fallback' => includes_url( 'images/media/default.png' ),
					'image_alt'      => 'The hall at dusk',
					'color'          => '#405c49',
				),
				'content'    => '<h2>Open house at the garden</h2>',
			),
			array(
				'background' => array( 'color' => '#243647' ),
				'content'    => '<h2>The stone footpath</h2>',
			),
		),
	);
	$items   = array(
		array(
			'title'        => 'When to visit',
			'content_text' => 'Morning light',
		),
		array(
			'title'        => 'When to leave',
			'content_text' => 'Closing at dusk',
		),
	);
	$content = array(
		$widget_block( 'hero', $hero ),
		$widget_block(
			'button',
			array(
				'url'  => home_url( '/?p=1' ),
				'text' => 'Plan a visit',
			),
			true
		),
		$widget_block( 'accordion', array( 'panels' => $items ) ),
		$widget_block( 'tabs', array( 'tabs' => $items ) ),
	);
	if ( $provider === 'amp' ) {
		$content[] = $widget_block(
			'contact',
			array(
				'title'  => 'Garden office',
				'fields' => array(
					array(
						'type'  => 'text',
						'label' => 'Your name',
					),
				),
			)
		);
	}
	$raw = get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . implode( "\n", $content ) . '</div>' );
	$id  = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_name'    => $prefix . '-orchard',
				'post_title'   => 'Orchard visitor guide',
				'post_content' => $raw,
				'meta_input'   => array( $key => $token ),
			)
		),
		true
	);
	$expect( ! is_wp_error( $id ), 'The nested widget page can be created.' );
	$stored = get_post_field( 'post_content', $id, 'raw' );
	$expect( count( iterator_to_array( BlockContent::tokens( $stored ) ) ) === count( $content ), 'The nested widget count is retained.' );
	$output = array(
		'version' => $active,
		'theme'   => get_stylesheet(),
	);
	if ( $provider === 'woo' ) {
		$expect( get_option( 'woocommerce_coming_soon' ) !== 'yes', 'Use an isolated local storefront with Coming soon disabled.' );
		update_post_meta( $id, '_sowb_previous_shop', get_option( 'woocommerce_shop_page_id', '' ) );
		update_option( 'woocommerce_shop_page_id', $id );
		$expect( wc_get_page_id( 'shop' ) === $id, 'WooCommerce selected the fixture shop.' );
		$compat                      = SiteOrigin_Widgets_Bundle_Compatibility::single();
		$original_query              = $GLOBALS['wp_query'];
		$query                       = new WP_Query();
		$query->is_post_type_archive = true;
		$query->set( 'post_type', 'product' );
		$GLOBALS['wp_query'] = $query;
		try {
			$prior_post = $GLOBALS['post'] ?? null;
			$shop       = $compat->woocommerce_shop_page_content( '' );
			$expect( substr_count( $shop, 'Plan a visit' ) === 1, 'The archive description renders nested blocks once.' );
			$expect( ( $GLOBALS['post'] ?? null ) === $prior_post, 'The archive description restored the post.' );
			$expect( wc_format_content( 'Product card' ) !== '', 'Other formatting still runs.' );
			$expect( strpos( wc_format_content( 'Product card' ), 'Plan a visit' ) === false, 'A product card is not replaced with the shop page.' );
			$query->set( 'paged', 2 );
			$expect( $compat->woocommerce_shop_page_content( '' ) === '', 'Later archive pages skip the description.' );
			$query->set( 'paged', 1 );
			$query->is_search = true;
			$expect( $compat->woocommerce_shop_page_content( '' ) === '', 'Search results skip the description.' );
		} finally {
			$GLOBALS['wp_query'] = $original_query;
		}
		$output['url'] = wc_get_page_permalink( 'shop' );
	} else {
		$output['url'] = get_permalink( $id );
		$output['amp'] = amp_get_permalink( $id );
		$expect( ! empty( $output['amp'] ) && $output['url'] !== $output['amp'], 'Enable AMP Reader or Transitional mode on pages.' );
	}
	$output['assertions'] = $assertions;
	echo wp_json_encode( $output );
	return;
}
$request = static function ( $method, $id, $body = array() ) use ( $expect ) {
	$query = new WP_REST_Request( $method, '/wp/v2/pages/' . $id );
	$query->set_param( 'context', 'edit' );
	foreach ( $body as $key => $item ) {
		$query->set_param( $key, $item );
	}
	$response = rest_do_request( $query );
	$expect( $response->get_status() === 200, 'The page route must accept a normal editor request.' );
	return $response->get_data();
};
if ( $provider === 'polylang' ) {
	require __DIR__ . '/fixtures/language-query.php';
}
$urls = array();
foreach ( $languages as $language => $copy ) {
	$id       = $sites[ $language ];
	$content  = array(
		$widget_block( 'editor', array( 'text' => '<p>' . esc_html( $copy[1] ) . '</p>' ) ),
		$widget_block(
			'hero',
			array(
				'frames' => array(
					array(
						'content'    => '<h2>' . esc_html( $copy[0] ) . '</h2>',
						'background' => array( 'color' => '#354556' ),
					),
				),
			)
		),
		$widget_block(
			'button',
			array(
				'text' => $copy[2],
				'url'  => 'post: ' . $targets[ $language ],
			),
			true
		),
		$widget_block(
			'image',
			array(
				'image_fallback' => includes_url( 'images/media/default.png' ),
				'alt'            => $copy[3],
			)
		),
	);
	$content  = get_comment_delimited_block_content( 'core/group', array(), '<div class="wp-block-group">' . implode( "\n\n", $content ) . '</div>' );
	$first    = $request( 'POST', $id, array( 'content' => $content ) );
	$after    = $request( 'GET', $id );
	$raw      = $after['content']['raw'];
	$rendered = $after['content']['rendered'];
	$expect( $raw === $first['content']['raw'], 'The REST response should match the subsequently read content.' );
	$expect( count( iterator_to_array( BlockContent::tokens( $raw ) ) ) === 4, 'The saved page should retain its four widget blocks.' );
	$expect( strpos( $raw, 'Earlier language copy' ) === false, 'Stale rendered copy must not be reused.' );
	$portable = preg_replace( '/<!--[\s\S]*?-->/', '', $raw );
	foreach ( $copy as $sample ) {
		$expect( strpos( $portable, $sample ) !== false, 'The portable fragment should include the translated content.' );
		$expect( strpos( $rendered, $sample ) !== false, 'The rendered page should include the translated content.' );
	}
	$repeat = $request( 'POST', $id, array( 'content' => $raw ) );
	$expect( $raw === $repeat['content']['raw'], 'Re-saving the same document must be idempotent.' );
	if ( $provider === 'polylang' ) {
		$expect( pll_get_post_language( $id ) === $language, 'Saving a widget page should retain its selected language.' );
		$expect( pll_get_post( $sites['en'], $language ) === $id, 'Post translations should remain linked.' );
		$results = SiteOrigin_Widgets_Bundle_Actions::postResults( 'Trailhead ' . $token, 'page', $language );
		$expect( wp_list_pluck( $results, 'value' ) === array( $targets[ $language ] ), 'Autocomplete should return the selected language.' );
	}
	$link_request = new WP_REST_Request( 'GET', '/sowb/v2/links' );
	$link_request->set_param( 'postId', $id );
	$link_request->set_param( 'query', 'Trailhead ' . $token );
	$results = rest_do_request( $link_request );
	$expect( $results->get_status() === 200 && wp_list_pluck( $results->get_data(), 'id' ) === array( $targets[ $language ] ), 'The editor route should offer the target in this document language.' );
	if ( $provider !== 'polylang' ) {
		$current                    = get_post( $id );
		$legacy                     = clone $current;
		$image                      = includes_url( 'images/media/default.png' );
		$legacy->post_content       = $widget_block(
			'image',
			array(
				'image_fallback' => $image,
				'alt'            => $copy[3],
			),
			true
		);
		$conditional                = clone $current;
		$other_image                = includes_url( 'images/media/audio.png' );
		$limited                    = $widget_block(
			'image',
			array(
				'image_fallback' => $other_image,
				'alt'            => 'Limited route',
			),
			true
		);
		$conditional->post_content .= get_comment_delimited_block_content(
			'core/group',
			array( 'siteoriginPremium' => array( 'disable_logged_out' => true ) ),
			'<div class="wp-block-group">' . $limited . '</div>'
		);
		foreach ( array( $legacy, $current, $conditional ) as $test_post ) {
			$images = array();
			if ( $provider === 'yoast' || $provider === 'rankmath' ) {
				$parser = $provider === 'yoast' ? new WPSEO_Sitemap_Image_Parser() : new RankMath\Sitemap\Image_Parser();
				$images = wp_list_pluck( $parser->get_images( $test_post ), 'src' );
			} elseif ( $provider === 'aioseo' ) {
				$record = static function ( $urls ) use ( &$images ) {
					$images = $urls;
					return $urls;
				};
				add_filter( 'aioseo_sitemap_images', $record, 999 );
				try {
					aioseo()->sitemap->image->scanPost( $test_post );
				} finally {
					remove_filter( 'aioseo_sitemap_images', $record, 999 );
				}
			} elseif ( $provider === 'seopress' ) {
				$xml = apply_filters( 'seopress_sitemaps_single_img', '<url>', $test_post );
				$xml = apply_filters( 'seopress_sitemaps_single_img', $xml, $test_post );
				preg_match_all( '~<image:loc>(.*?)</image:loc>~', $xml, $paths );
				$images = $paths[1];
			}
			$expect( count( array_keys( $images, $image, true ) ) === 1, 'Sitemaps include the image exactly once in both current and legacy documents.' );
			if ( $test_post === $conditional ) {
				$expect( ! in_array( $other_image, $images, true ), 'Restricted images in nested Groups are omitted from public sitemaps.' );
			}
		}
	}
	$urls[ $language ] = array(
		'id'     => $id,
		'url'    => get_permalink( $id ),
		'target' => get_permalink( $targets[ $language ] ),
		'text'   => $copy,
	);
}
echo wp_json_encode(
	array(
		'version'    => $active,
		'assertions' => $assertions,
		'pages'      => $urls,
	)
);
