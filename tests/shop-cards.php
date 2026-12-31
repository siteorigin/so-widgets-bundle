<?php
/** WooCommerce catalog cards on a disposable local site. No checkout or orders. */
use Automattic\WooCommerce\Internal\StructuredData\OpenGraph;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\ShopDescription;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'manage_woocommerce' ) ||
	! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ||
	! class_exists( OpenGraph::class ) ) {
	WP_CLI::error( 'Use a local test administrator account on a disposable WooCommerce installation with Open Graph support.' );
}

$count         = 0;
$expect        = static function ( $result, string $message ) use ( &$count ) {
	if ( ! $result ) {
		throw new RuntimeException( $message );
	}
	++$count;
};
$token         = 'sowb-shop-' . wp_generate_uuid4();
$owner         = get_current_user_id();
$previous_shop = wc_get_page_id( 'shop' );
$query         = $GLOBALS['wp_query'];
$main          = $GLOBALS['wp_the_query'];
$shop          = 0;
$photos        = array();
$terms         = array();
$homepage      = static function () use ( &$shop ) {
	return $shop;
};
$fields        = array();
$capture       = static function ( $groups ) use ( &$fields ) {
	foreach ( $groups as $group ) {
		$fields += $group;
	}
	return $groups;
};
$offline       = static function () {
	return new WP_Error( 'local_shop_fixture' );
};
$body          = get_comment_delimited_block_content(
	Blocks::LEGACY,
	array(
		'widgetClass' => 'SiteOrigin_Widget_Button_Widget',
		'widgetData'  => array(
			'text' => 'Trail map',
			'url'  => '/walk/',
		),
	),
	''
);
$summary       = 'Shop hours ' . str_repeat( 'on the coast ', 22 );
$rules         = array(
	'toggle_visibility' => array(
		'target' => 'content',
		'action' => 'disable_logged_out',
	),
);

add_filter( 'pre_http_request', $offline, PHP_INT_MAX );
add_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
try {
	$shop = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'publish',
				'post_title'   => $token,
				'post_excerpt' => '<strong>Shop hours</strong>' . "\n\n" . substr( $summary, 11 ),
				'post_content' => $body,
			)
		)
	);
	$expect( $shop > 0, 'Create a temporary page.' );
	add_filter( 'pre_option_woocommerce_shop_page_id', $homepage );
	$expect( $shop === wc_get_page_id( 'shop' ), 'Select the test shop for this request only.' );
	foreach ( array( 'shop', 'term' ) as $slug ) {
		$id = wp_insert_attachment(
			array(
				'post_title'     => $token . '-' . $slug,
				'post_status'    => 'inherit',
				'post_mime_type' => 'image/png',
			),
			false,
			'shop' === $slug ? $shop : 0
		);
		$expect( $id, 'Create a local attachment record.' );
		$photos[ $slug ] = $id;
		$file            = $token . '/' . $slug . '.png';
		update_post_meta( $id, '_wp_attached_file', $file );
		update_post_meta(
			$id,
			'_wp_attachment_metadata',
			array(
				'file'   => $file,
				'width'  => 240,
				'height' => 160,
				'sizes'  => array(),
			)
		);
	}
	update_post_meta( $shop, '_thumbnail_id', $photos['shop'] );
	$photo       = wp_get_attachment_url( $photos['shop'] );
	$own         = wp_get_attachment_url( $photos['term'] );
	$excerpt     = wc_trim_string( trim( $summary ) );
	$members     = '[toggle_visibility logged="in"]Member map[/toggle_visibility]';
	$hidden_note = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), '<p>Private notes</p>' );
	$cases       = array(
		'fallback'         => array( '', '' ),
		'custom'           => array( 'Category description', 'term' ),
		'equal'            => array( $summary, 'shop' ),
		'text'             => array( 'Category description', '' ),
		'photo'            => array( '', 'term' ),
		'conditional'      => array( 'Walks ' . $members, 'term' ),
		'conditional-only' => array( $members, '' ),
		'hidden'           => array( $hidden_note, 'term' ),
	);
	foreach ( $cases as $name => list( $text, $image ) ) {
		$term = wp_insert_term( $token . '-' . $name, 'product_cat', array( 'description' => $text ) );
		$expect( ! is_wp_error( $term ), 'Create a local category.' );
		$terms[] = $term['term_id'];
		if ( $image ) {
			update_term_meta( $term['term_id'], 'thumbnail_id', $photos[ $image ] );
		}
	}
	$cases['search'] = array( '', '' );
	$cases['page2']  = array( '', '' );
	$graph           = wc_get_container()->get( OpenGraph::class );
	add_filter( 'woocommerce_open_graph_tags', $capture, PHP_INT_MAX );
	foreach ( array( 'public', 'members', 'owner', 'restricted-term', 'restricted-image' ) as $profile ) {
		if ( 'members' === $profile ) {
			update_post_meta( $shop, 'siteorigin_premium_meta', $rules );
		} elseif ( 'restricted-term' === $profile ) {
			delete_post_meta( $shop, 'siteorigin_premium_meta' );
			update_post_meta( $photos['term'], 'siteorigin_premium_meta', $rules );
		} elseif ( 'restricted-image' === $profile ) {
			delete_post_meta( $photos['term'], 'siteorigin_premium_meta' );
			update_post_meta( $photos['shop'], 'siteorigin_premium_meta', $rules );
		}
		wp_set_current_user( 'owner' === $profile ? $owner : 0 );
		foreach ( $cases as $name => list( $text, $image ) ) {
			$search                  = in_array( $name, array( 'search', 'page2' ), true );
			$args                    = $search ? array(
				'post_type' => 'product',
				's'         => 'Hiking shoes',
				'paged'     => 'page2' === $name ? 2 : 1,
			) : array( 'product_cat' => $token . '-' . $name );
			$GLOBALS['wp_query']     = new WP_Query( $args );
			$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
			$fields                  = array();
			$graph->handle_template_redirect();
			$prefix = $profile . ' ' . $name . ' ';
			$expect( ! empty( $fields['og:title'] ) && ! empty( $fields['og:url'] ), $prefix . 'keeps the catalog page title and URL.' );
			$description = $text ? wc_trim_string( trim( $text ) ) : ( in_array( $profile, array( 'public', 'restricted-term', 'restricted-image' ), true ) ? $excerpt : '' );
			if ( 'conditional' === $name || 'hidden' === $name ) {
				$description = '';
			} elseif ( 'conditional-only' === $name ) {
				// WooCommerce uses the Shop summary if no category text remains after stripping registered shortcodes.
				$description = shortcode_exists( 'toggle_visibility' ) && ! in_array( $profile, array( 'members', 'owner' ), true ) ? $excerpt : '';
			}
			$expected_photo = in_array( $profile, array( 'public', 'restricted-term' ), true ) || ( 'shop' === $image && 'restricted-image' !== $profile ) ? $photo : '';
			if ( 'term' === $image ) {
				$expected_photo = 'restricted-term' === $profile ? '' : $own;
			}
			$expect( $description === ( $fields['og:description'] ?? '' ), $prefix . 'shares a public description or an explicit category description.' );
			$expect( $expected_photo === ( $fields['og:image'] ?? '' ), $prefix . 'shares a public photograph or an explicit category photograph.' );
			$expect( (bool) $expected_photo === isset( $fields['og:image:width'], $fields['og:image:alt'] ), $prefix . 'retains only complete photo groups.' );
			$expect( ( $expected_photo ? 'summary_large_image' : 'summary' ) === $fields['twitter:card'], $prefix . 'uses the actual image count.' );
			if ( $search && 'members' === $profile ) {
				$other = array(
					array( 'og:description' => 'Chosen search summary' ),
					array( 'og:image' => $own ),
					array( 'twitter:card' => 'summary_large_image' ),
				);
				$expect( $other === apply_filters( 'woocommerce_open_graph_tags', $other, get_queried_object() ), 'A search keeps a third-party override.' );
				$extra    = $other;
				$extra[]  = array(
					'og:image:url' => $photo,
					'og:image:alt' => 'Shop picture',
				);
				$selected = get_queried_object();
				$expect( $other === ShopDescription::graphTags( $extra, $selected ), 'A search retains an extra image and its card size.' );
				try {
					$GLOBALS['wp_query']->queried_object = get_post( $shop );
					$expect( $extra === ShopDescription::graphTags( $extra, $selected ), 'Another catalog request on the same screen keeps its own photo.' );
					$expect( $other === ShopDescription::graphTags( $extra, get_queried_object() ), 'The selected shop as a search context still omits its protected fallback.' );
					$GLOBALS['wp_query']->queried_object = false;
					$expect( $other === ShopDescription::graphTags( $extra, null ), 'A search with no supported queried object keeps its other image.' );
				} finally {
					$GLOBALS['wp_query']->queried_object = $selected;
				}
				$expect( $extra === ShopDescription::graphTags( $extra, new WC_Product_Simple() ), 'A separate product in the same request owns its own metadata.' );
			}
		}
		wp_set_current_user( $owner );
	}

	$GLOBALS['wp_query']     = new WP_Query( array( 'post_type' => 'product' ) );
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$expect( is_shop(), 'The main test query is the product archive.' );
	$card = static function ( $enabled ) use ( $expect, $shop ) {
		$custom = array( array( 'og:description' => 'Provider output' ) );
		$expect( $enabled === apply_filters( 'woocommerce_enable_open_graph', true ), 'The main Shop checks the intended source before formatting.' );
		$expect( ( $enabled ? $custom : array() ) === apply_filters( 'woocommerce_open_graph_tags', $custom, get_post( $shop ) ), 'A forced main Shop preview still checks the selected source.' );
	};
	$card( false );
	delete_post_meta( $photos['shop'], 'siteorigin_premium_meta' );
	$card( true );
	$hidden = get_comment_delimited_block_content( 'core/group', array( 'metadata' => array( 'blockVisibility' => false ) ), $body );
	foreach ( array(
		''                => false,
		'Visible summary' => true,
		$hidden_note      => false,
		'[toggle_visibility logged="in"]Member summary[/toggle_visibility]' => false,
	) as $summary => $open ) {
		$expect(
			$shop === wp_update_post(
				wp_slash(
					array(
						'ID'            => $shop,
						'post_excerpt'  => $summary,
						'post_content'  => $hidden,
						'page_template' => '',
					)
				)
			),
			'Update only the temporary Shop.'
		);
		$card( $open );
	}

	// A plain Shop has no native widget source for this adapter.
	$expect(
		$shop === wp_update_post(
			array(
				'ID'            => $shop,
				'post_content'  => '<p>Plain page</p>',
				'post_excerpt'  => 'Independent preview',
				'page_template' => '',
			)
		),
		'Remove the last widget from the temporary Shop.'
	);
	update_post_meta( $shop, 'siteorigin_premium_meta', $rules );
	$GLOBALS['wp_query']     = new WP_Query(
		array(
			'post_type' => 'product',
			's'         => 'Climbing',
		)
	);
	$GLOBALS['wp_the_query'] = $GLOBALS['wp_query'];
	$ordinary                = array(
		array( 'og:description' => 'Independent preview' ),
		array( 'og:image' => $photo ),
	);
	$expect( $ordinary === ShopDescription::graphTags( $ordinary, get_queried_object() ), 'A shop with no native widgets keeps its existing provider decisions.' );
} finally {
	wp_set_current_user( $owner );
	$GLOBALS['wp_query']     = $query;
	$GLOBALS['wp_the_query'] = $main;
	remove_filter( 'woocommerce_open_graph_tags', $capture, PHP_INT_MAX );
	remove_filter( 'pre_option_woocommerce_shop_page_id', $homepage );
	foreach ( $terms as $term_id ) {
		wp_delete_term( $term_id, 'product_cat' );
	}
	foreach ( $photos as $id ) {
		wp_delete_attachment( $id, true );
	}
	if ( $shop ) {
		wp_delete_post( $shop, true );
	}
	remove_filter( 'pre_http_request', $offline, PHP_INT_MAX );
	remove_filter( 'pre_wp_mail', '__return_false', PHP_INT_MAX );
}
$expect( wc_get_page_id( 'shop' ) === $previous_shop, 'The actual Shop page has not changed.' );
WP_CLI::success( $count . ' catalog card checks with WooCommerce ' . WC_VERSION . '.' );
