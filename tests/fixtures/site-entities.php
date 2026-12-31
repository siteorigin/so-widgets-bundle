<?php
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

/** WordPress uses separate controllers for site templates, parts and synced patterns. */
return static function ( $expect ) {
	if ( ! current_user_can( 'edit_theme_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
		return;
	}
	$button                    = get_class( Catalog::widget( 'button' ) );
	$editor                    = get_class( Catalog::widget( 'editor' ) );
	$old                       = array(
		'widgetClass'  => $button,
		'widgetData'   => array(
			'text' => 'Walk the river',
			'url'  => '#route',
		),
		'widgetMarkup' => '<span>Prior cached title</span>',
		'otherData'    => (object) array( '0' => 'Preserve this key' ),
	);
	$modern                    = array(
		'widgetClass'  => $editor,
		'widgetData'   => array( 'text' => '<p>Current <strong>notes</strong>.</p>' ),
		'widgetMarkup' => '<span>Prior cached text</span>',
		'anchor'       => 'start-route',
	);
	$native                    = "<!-- wp:paragraph -->\n<p>Adjacent paragraph</p>\n<!-- /wp:paragraph -->";
	$visible                   = '<!-- wp:' . Blocks::LEGACY . ' ' . serialize_block_attributes( $old ) . ' /-->';
	$note                      = '<!-- wp:' . Catalog::block( $editor ) . ' ' . serialize_block_attributes( $modern ) . ' /-->';
	$old['widgetData']['text'] = 'Conditional copy';
	$restricted                = '<!-- wp:group {"siteoriginPremium":{"disable_logged_out":true}} --><div class="wp-block-group">' .
		'<!-- wp:' . Catalog::block( $button ) . ' ' . serialize_block_attributes( $old ) . ' /--></div><!-- /wp:group -->';
	$document                  = implode( "\n\n", array( $native, $visible, $note, $restricted, $native ) );
	$call                      = static function ( $route, $body ) {
		$request = new WP_REST_Request( 'POST', '/wp/v2/' . $route );
		$request->set_body_params( $body );
		return rest_do_request( $request );
	};

	foreach ( array(
		'wp_template_part' => 'template-parts',
		'wp_template'      => 'templates',
		'wp_block'         => 'blocks',
	) as $type => $route ) {
		$slug    = 'sowb-entity-' . strtolower( wp_generate_password( 16, false, false ) );
		$payload = array(
			'slug'    => $slug,
			'title'   => 'Temporary layout test',
			'status'  => 'publish',
			'content' => $document,
		);
		if ( 'wp_template_part' === $type ) {
			$payload['area'] = 'uncategorized';
		}
		$id = 0;
		try {
			$response = $call( $route, $payload );
			$result   = $response->get_data();
			$id       = (int) ( $result['wp_id'] ?? ( 'wp_block' === $type ? ( $result['id'] ?? 0 ) : 0 ) );
			$expect( 201 === $response->get_status() && $id > 0 && get_post_type( $id ) === $type, 'Create a synthetic ' . $type . ' through WordPress.' );
			$saved = get_post_field( 'post_content', $id, 'raw' );
			$expect( $saved === $result['content']['raw'], 'Expose the canonical saved document to the Site Editor.' );
			$expect( 2 === substr_count( $saved, $native ) && false === strpos( $saved, 'Prior cached' ), 'Preserve both native siblings verbatim, replacing stale caches.' );
			$expect( false !== strpos( $saved, '"otherData":{"0":"Preserve this key"}' ), 'A numeric extension object remains an object.' );
			$expect( 2 === substr_count( $saved, 'sowFallbackHash' ) && 1 === substr_count( $saved, 'Conditional copy' ), 'Render both ordinary copies. Preserve the conditional widget as source only.' );
			$expect( 2 === substr_count( $saved, 'Walk the river' ) && false !== strpos( $saved, '<strong>notes</strong>' ), 'Keep human-readable output for both block generations.' );
			if ( 'wp_block' !== $type ) {
				$single = new WP_REST_Request( 'GET', '/wp/v2/' . $route . '/' . $result['id'] );
				$single->set_query_params(
					array(
						'context' => 'edit',
						'_fields' => 'content.raw',
					)
				);
				$only = rest_do_request( $single )->get_data();
				$expect( $saved === ( $only['content']['raw'] ?? null ) && ! isset( $only['wp_id'] ), 'Keep object shapes even when WordPress omits template IDs.' );
				$collection = new WP_REST_Request( 'GET', '/wp/v2/' . $route );
				$collection->set_query_params(
					array(
						'context' => 'edit',
						'wp_id'   => $id,
						'_fields' => 'content.raw',
					)
				);
				$list = rest_do_request( $collection )->get_data();
				$expect( $saved === ( $list[0]['content']['raw'] ?? null ), 'The Site Editor collection sees the same validated widget values.' );
				$title = $call( $route . '/' . $result['id'], array( 'title' => 'Updated template title' ) );
				$expect( $saved === ( $title->get_data()['content']['raw'] ?? null ) && $saved === get_post_field( 'post_content', $id, 'raw' ), 'A title-only update does not reset extension data.' );
				// Hooked blocks and new fields added elsewhere must survive. Only
				// container types are filled in from the current database record.
				$template  = get_block_template( $result['id'], $type );
				$projected = '<!-- wp:separator /-->' . str_replace( 'Preserve this key', 'Modified label', $template->content );
				$expected  = '<!-- wp:separator /-->' . str_replace( 'Preserve this key', 'Modified label', $saved );
				$handler   = array( 'callback' => array( get_post_type_object( $type )->get_rest_controller(), 'get_item' ) );
				$entry     = array(
					'wp_id'   => $id,
					'content' => array( 'raw' => $projected ),
				);
				$fixed     = SiteOrigin\Widgets\TemplateTypes::response( new WP_REST_Response( $entry ), $handler, $single );
				$expect( $expected === $fixed->get_data()['content']['raw'], 'Respect hooked markup and changed values in a template projection.' );
				$entry['wp_id'] = 0;
				$file           = SiteOrigin\Widgets\TemplateTypes::response( new WP_REST_Response( $entry ), $handler, $single );
				$expect( $projected === $file->get_data()['content']['raw'], 'A theme file has no saved database source to repair.' );
			}
			// A later save has a new attribute and the previous visible HTML.
			$edit = str_replace( '"text":"Walk the river"', '"text":"Walk the hills"', $saved );
			$expect( 1 === substr_count( $edit, 'Walk the hills' ), 'Change the source text only.' );
			$updated = $call( $route . '/' . $result['id'], array( 'content' => $edit ) );
			$after   = get_post_field( 'post_content', $id, 'raw' );
			$expect( 200 === $updated->get_status() && $after === $updated->get_data()['content']['raw'], 'WordPress updates the same saved site document.' );
			$expect( 2 === substr_count( $after, 'Walk the hills' ) && false === strpos( $after, 'Walk the river' ), 'A stale inner block cannot override an edited setting.' );
			$expect( 2 === substr_count( $after, $native ) && 1 === substr_count( $after, 'Conditional copy' ), 'Keep sibling and ancestor rules intact through the second save.' );
			$call( $route . '/' . $result['id'], array( 'content' => $after ) );
			$expect( get_post_field( 'post_content', $id, 'raw' ) === $after, 'A repeated save leaves the validated document byte-identical.' );

			if ( 'wp_block' === $type ) {
				$read = static function ( $context ) use ( $id ) {
					$request = new WP_REST_Request( 'GET', '/wp/v2/blocks/' . $id );
					$request->set_param( 'context', $context );
					return rest_do_request( $request )->get_data();
				};
				$expect( true === ( $read( 'edit' )['siteoriginCanDetachWidgets'] ?? null ), 'An editable published pattern can be detached.' );
				$view = $read( 'view' );
				if ( isset( $view['content']['raw'] ) ) {
					$expect( true === ( $view['siteoriginCanDetachWidgets'] ?? null ), 'An editor loading a pattern in view context gets the same decision.' );
				}
				$rule = array(
					'target' => 'content',
					'action' => 'disable_logged_out',
				);
				update_post_meta( $id, 'siteorigin_premium_meta', array( 'toggle_visibility' => $rule ) );
				$expect( false === ( $read( 'edit' )['siteoriginCanDetachWidgets'] ?? null ), 'A pattern-level audience cannot be flattened into a detached widget.' );
				delete_post_meta( $id, 'siteorigin_premium_meta' );
				$editor_id = get_current_user_id();
				$project   = static function ( $record, $raw ) {
					$response = new WP_REST_Response( array( 'content' => array( 'raw' => $raw ) ) );
					return SiteOrigin\Widgets\Rest::readTypes( $response, $record )->get_data();
				};
				$pattern   = get_post( $id );
				$expect( ! isset( $project( $pattern, $native )['siteoriginCanDetachWidgets'] ), 'No extra field for an unrelated paragraph.' );
				$expect( true === ( $project( $pattern, '<!-- wp:block {"ref":' . $id . '} /-->' )['siteoriginCanDetachWidgets'] ?? null ), 'A reference can include a controlled widget pattern.' );
				$pattern->post_password = '0';
				$expect( false === ( $project( $pattern, $after )['siteoriginCanDetachWidgets'] ?? null ), 'A nonempty password is a restriction including the string zero.' );
				$pattern->post_password = '';
				$pattern->post_status   = 'draft';
				$expect( false === ( $project( $pattern, $after )['siteoriginCanDetachWidgets'] ?? null ), 'A draft pattern stays connected.' );
				try {
					wp_set_current_user( 0 );
					$expect( ! isset( $project( get_post( $id ), $after )['siteoriginCanDetachWidgets'] ), 'Do not add the decision to unauthenticated reads.' );
				} finally {
					wp_set_current_user( $editor_id );
				}
			}
		} finally {
			if ( $id && $type === get_post_type( $id ) && $slug === get_post_field( 'post_name', $id, 'raw' ) ) {
				wp_delete_post( $id, true );
			}
		}
		$expect( ! get_post( $id ), 'Delete the disposable ' . $type . ' and its revisions.' );
	}
};
