<?php
/** Sales are disabled in this local site. Exercise only the public catalog description. */
defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( $shop, $stored, $prefix, $key, $token, $compat, $expect ) {
	$ref       = static function ( $id ) {
		return get_comment_delimited_block_content( 'core/block', array( 'ref' => $id ), '' );
	};
	$insert    = static function ( $label, $body ) use ( $expect, $prefix, $key, $token ) {
		$post = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_name'    => $prefix . '-' . $label,
					'post_title'   => 'Shop ' . $label,
					'post_content' => $body,
					'meta_input'   => array( $key => $token ),
				)
			),
			true
		);
		$expect( ! is_wp_error( $post ) && $post, 'Create a local shop pattern.' );
		return $post;
	};
	$change    = static function ( $id, $args ) use ( $expect, $shop ) {
		if ( $id === $shop ) {
			// On block themes WooCommerce reports archive-product as a virtual
			// page template. These updates leave the real template unchanged.
			$args['page_template'] = '';
		}
		$updated = wp_update_post( wp_slash( array( 'ID' => $id ) + $args ), true );
		$expect( $updated === $id, 'The test can update its own page or pattern at ' . implode( ', ', array_keys( $args ) ) . ( is_wp_error( $updated ) ? ' (' . $updated->get_error_code() . ')' : ' (' . gettype( $updated ) . ')' ) );
	};
	$pattern   = $insert( 'directions', $stored );
	$inner     = $insert( 'location', '<!-- wp:group --><div class="wp-block-group">' . $ref( $pattern ) . '</div><!-- /wp:group -->' );
	$archive   = '<!-- wp:paragraph --><p>Orchard opening hours</p><!-- /wp:paragraph -->' . $ref( $inner );
	$context   = $GLOBALS['post'] ?? null;
	$visits    = 0;
	$count     = static function ( $markup ) use ( &$visits ) {
		++$visits;
		return $markup;
	};
	$formatted = static function () {
		ob_start();
		try {
			do_action( 'woocommerce_archive_description' );
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	};
	$visible   = static function ( $content ) use ( $expect ) {
		static $visit = 0;
		++$visit;
		$expect( 1 === substr_count( $content, 'Plan a visit' ) && 1 === substr_count( $content, 'Orchard opening hours' ), sprintf( 'A synced pattern renders once alongside its native neighbor at step %d (Button %d, paragraph %d).', $visit, substr_count( $content, 'Plan a visit' ), substr_count( $content, 'Orchard opening hours' ) ) );
	};
	$hide      = array(
		'toggle_visibility' => array(
			'target' => 'content',
			'action' => 'hide',
		),
	);
	$graph     = static function ( $public ) use ( $expect, $shop ) {
		$post = get_post( $shop );
		$tags = array( array( 'og:description' => 'Orchard opening hours' ) );
		$expect( $public === apply_filters( 'woocommerce_enable_open_graph', true ), 'Check visibility before WooCommerce prepares sharing tags.' );
		$expect( false === apply_filters( 'woocommerce_enable_open_graph', false ), 'Another extension can disable sharing.' );
		$expect( ( $public ? $tags : array() ) === apply_filters( 'woocommerce_open_graph_tags', $tags, $post ), 'Check the source again when a provider has forced tag preparation.' );
		$other = new WC_Product_Simple();
		$expect( $tags === apply_filters( 'woocommerce_open_graph_tags', $tags, $other ), 'Individual products retain their tags.' );
		$expect( $tags === apply_filters( 'woocommerce_open_graph_tags', $tags, null ), 'Unrelated metadata retains its tags.' );
	};
	$blocked   = static function () use ( $expect, $compat, $formatted, $archive, $context, $graph, &$visits ) {
		$graph( false );
		$visits = 0;
		$expect( '' === $compat->woocommerce_shop_page_content( '' ), 'Stock block templates omit an inaccessible description.' );
		$expect( '' === $compat->woocommerce_shop_page_content( '<div class="so-widget-sow-button">Previously rendered</div>', $archive ), 'An earlier renderer cannot make a hidden description public.' );
		$expect( '' === trim( wc_format_content( $archive ) ), 'Formatting the selected description honors the shop source.' );
		$expect( '' === trim( $formatted() ), 'The standard WooCommerce archive action remains empty.' );
		$expect( 0 === $visits, 'A hidden shop description does not execute its dynamic widgets.' );
		$expect( false !== strpos( wc_format_content( 'Unrelated item description' ), 'Unrelated item description' ), 'The product description filter is scoped to the actual catalog.' );
		$expect( ( $GLOBALS['post'] ?? null ) === $context, 'Early returns do not change the product context.' );
	};
	add_filter( 'siteorigin_widgets_template_html_sow-button', $count );
	try {
		$change( $shop, array( 'post_content' => $archive ) );
		$visible( $compat->woocommerce_shop_page_content( '' ) );
		$expect( $visits === 1, 'A stock block template renders the visible Button once.' );
		$visits = 0;
		$visible( $formatted() );
		$expect( $visits === 1, 'WooCommerce renders visible blocks once through its classic action.' );
		$expect( ( $GLOBALS['post'] ?? null ) === $context, 'The product context survives the classic action.' );

		$graph( true );
		update_post_meta( $shop, 'siteorigin_premium_meta', $hide );
		$blocked();

		$query            = $GLOBALS['wp_query'];
		$had_product_page = array_key_exists( 'product-page', $_GET );
		$product_page     = $_GET['product-page'] ?? null;
		try {
			$query->is_search = true;
			$graph( true );
			$query->is_search = false;
			$query->is_paged  = true;
			$graph( true );
			$query->is_paged = false;
			$query->set( 'paged', 2 );
			$graph( true );
			$query->set( 'paged', 1 );
			$_GET['product-page'] = '2';
			$graph( true );
			$_GET['product-page'] = '1';
			$graph( false );
		} finally {
			if ( $had_product_page ) {
				$_GET['product-page'] = $product_page;
			} else {
				unset( $_GET['product-page'] );
			}
			$query->set( 'paged', 1 );
			$query->is_search = false;
			$query->is_paged  = false;
		}
		$card    = '';
		$product = static function () use ( $stored, &$card ) {
			$card = wc_format_content( $stored );
		};
		add_action( 'woocommerce_archive_description', $product, 25 );
		try {
			$expect( '' === trim( $formatted() ), 'A hidden shop remains hidden while rendering product cards.' );
			$expect( 1 === substr_count( $card, 'Plan a visit' ), 'A separate card in the archive action can render its own widget.' );
		} finally {
			remove_action( 'woocommerce_archive_description', $product, 25 );
		}
		if ( ! has_filter( 'siteorigin_premium_document_visible' ) ) {
			$grant = static function ( $prior, $page ) use ( $shop ) {
				return $prior && $page instanceof WP_Post && $shop === $page->ID;
			};
			add_filter( 'siteorigin_premium_document_visible', $grant, 10, 2 );
			try {
				$visible( $compat->woocommerce_shop_page_content( '' ) );
				$visible( $formatted() );
				$graph( false );
			} finally {
				remove_filter( 'siteorigin_premium_document_visible', $grant );
			}
		}
		delete_post_meta( $shop, 'siteorigin_premium_meta' );
		foreach ( array( '0', 'shop-test' ) as $password ) {
			$change( $shop, array( 'post_password' => $password ) );
			$blocked();
		}
		$change(
			$shop,
			array(
				'post_password' => '',
				'post_status'   => 'draft',
			)
		);
		$blocked();
		$change( $shop, array( 'post_status' => 'publish' ) );

		update_post_meta( $pattern, 'siteorigin_premium_meta', $hide );
		$visits = 0;
		$expect( '' === $compat->woocommerce_shop_page_content( '' ), 'A restricted pattern does not claim the shop template.' );
		$expect( false === strpos( $formatted(), 'Plan a visit' ) && $visits === 0, 'The normal archive also withholds widgets inside a restricted pattern.' );
		delete_post_meta( $pattern, 'siteorigin_premium_meta' );

		$cycle = $insert( 'loop', '<p>Ordinary text</p>' );
		$change( $cycle, array( 'post_content' => $ref( $cycle ) ) );
		$change( $shop, array( 'post_content' => $ref( $cycle ) ) );
		$expect( 'Earlier description' === $compat->woocommerce_shop_page_content( 'Earlier description' ), 'Circular references cannot claim the template.' );
		$change( $shop, array( 'post_content' => $ref( $insert( 'paragraph', '<p>Ordinary text</p>' ) ) ) );
		$expect( 'Earlier description' === $compat->woocommerce_shop_page_content( 'Earlier description' ), 'Patterns without a SiteOrigin widget remain owned by WooCommerce.' );
	} finally {
		remove_filter( 'siteorigin_widgets_template_html_sow-button', $count );
		$change(
			$shop,
			array(
				'post_status'   => 'publish',
				'post_password' => '',
				'post_content'  => $stored,
			)
		);
	}
	update_post_meta( $shop, '_sowb_shop_pattern', $inner );
};
