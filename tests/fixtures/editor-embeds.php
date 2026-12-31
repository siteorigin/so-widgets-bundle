<?php
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;

/** Exercise real block saves, authorization changes, and public rendering without provider I/O. */
return static function ( $check ) {
	if ( ! current_user_can( 'unfiltered_html' ) || ! current_user_can( 'publish_posts' ) || ! current_user_can( 'create_users' ) ||
		is_multisite() || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
		return;
	}
	$user   = get_current_user_id();
	$post   = $GLOBALS['post'] ?? null;
	$ids    = array();
	$calls  = 0;
	$guard  = static function () use ( &$calls ) {
		++$calls;
		return new WP_Error( 'sowb_fixture', 'No outgoing HTTP during a player render.' );
	};
	$author = wp_insert_user(
		array(
			'user_login' => 'sowb-author-' . wp_generate_uuid4(),
			'user_pass'  => wp_generate_password(),
			'role'       => 'author',
		)
	);
	$check( is_int( $author ), 'Create an Author with normal WordPress filtering.' );
	$widget = Catalog::widget( 'editor' );
	$class  = get_class( $widget );
	$values = array(
		'text'  => '<p>Before</p>' .
			'<iframe src="https://www.youtube-nocookie.com/embed/01234AbCdEf?start=30&amp;rel=0" title="On the coast" width="640" height="360" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen></iframe>' .
			'<iframe src="https://example.test/other" width="500"></iframe>' .
			'<iframe src="https://player.vimeo.com/video/123456?dnt=1" sandbox="allow-scripts" referrerpolicy="no-referrer"></iframe>' .
			'<p>After</p>',
		'autop' => false,
	);
	$attrs  = array(
		'widgetClass' => $class,
		'widgetData'  => $values,
	);
	$make   = static function ( $name, $attributes ) {
		return '<!-- wp:' . $name . ' ' . serialize_block_attributes( $attributes ) . ' /-->';
	};
	$save   = static function ( $content ) use ( &$ids, $check ) {
		$result = new WP_REST_Request( 'POST', '/wp/v2/posts' );
		$result->set_body_params(
			array(
				'status'  => 'publish',
				'title'   => 'Temporary widget render fixture',
				'content' => $content,
			)
		);
		$response = rest_do_request( $result );
		$check( 201 === $response->get_status(), 'WordPress accepts the synthetic article.' );
		$id              = $response->get_data()['id'];
		$ids[]           = $id;
		$GLOBALS['post'] = get_post( $id );
		return $GLOBALS['post']->post_content;
	};
	try {
		// Reuse this real administrator/Author pair for both filtered block workflows.
		$queries = require __DIR__ . '/filtered-queries.php';
		$queries( $check, $user, $author );
		$updated = SiteOrigin_Widgets_Bundle_Untrusted_Widget_Data::patch( $attrs, array( 'text' => $values['text'] . ' updated' ) );
		$check( ! is_wp_error( $updated ) && false === strpos( $updated['widgetData']['text'], '<iframe' ), 'A programmatic field patch stays KSES-filtered even as administrator.' );
		$check( false === strpos( $widget->html( $values ), '<iframe' ), 'Raw widget data outside Gutenberg cannot assert an authorized source.' );
		$check( false === strpos( $widget->html( $values, array(), true ), '<iframe' ), 'A static copy contains no live player.' );
		if ( function_exists( 'siteorigin_panels_render' ) ) {
			$layout  = array(
				'grids'      => array( array( 'cells' => 1 ) ),
				'grid_cells' => array(
					array(
						'grid'   => 0,
						'weight' => 1,
					),
				),
				'widgets'    => array(
					$values + array(
						'panels_info' => array(
							'class' => $class,
							'grid'  => 0,
							'cell'  => 0,
							'id'    => 0,
						),
					),
				),
			);
			$builder = siteorigin_panels_render( false, false, $layout );
			$check( false !== strpos( $builder, 'Before' ) && false === stripos( $builder, '<iframe' ), 'Importing raw layout fields does not confer direct post context.' );
		}
		$pattern = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => 'wp_block',
					'post_status'  => 'publish',
					'post_title'   => 'Temporary embedded player pattern',
					'post_content' => $make( Catalog::block( $class ), $attrs ),
				)
			),
			true
		);
		$check( is_int( $pattern ) && $pattern > 0, 'Create a synthetic synced pattern.' );
		$ids[]     = $pattern;
		$reference = $save( '<!-- wp:block {"ref":' . $pattern . '} /-->' );
		$render    = apply_filters( 'the_content', $reference );
		$check( false !== strpos( $render, 'Before' ) && false === stripos( $render, '<iframe' ), 'A referenced pattern cannot borrow the containing post’s author permission.' );
		foreach ( array( Blocks::LEGACY, Catalog::block( $class ) ) as $name ) {
			$document = $make( $name, $attrs );
			wp_set_current_user( $author );
			$check( ! current_user_can( 'unfiltered_html' ), 'Authors do not have unfiltered HTML permission.' );
			add_filter( 'siteorigin_widgets_field_allow_unfiltered_html', '__return_true' );
			try {
				$limited = $save( $document );
			} finally {
				remove_filter( 'siteorigin_widgets_field_allow_unfiltered_html', '__return_true' );
			}
			$input = parse_blocks( $limited )[0]['attrs']['widgetData'];
			$check( false === stripos( $input['text'], 'iframe' ) && false !== strpos( $input['text'], 'After' ), 'An Author save keeps the text, removing inline players.' );
			wp_set_current_user( $user );
			$saved = $save( $document );
			$block = parse_blocks( $saved )[0];
			$check( 3 === substr_count( $block['attrs']['widgetData']['text'], '<iframe' ) && false === stripos( $block['innerHTML'], 'iframe' ), 'An administrator retains the original source. Portable content uses normal KSES.' );
			$request = new WP_REST_Request( 'POST', '/wp/v2/block-renderer/' . $name );
			$request->set_body_params(
				array(
					'post_id'    => get_the_ID(),
					'attributes' => $attrs,
					'context'    => 'edit',
				)
			);
			$preview = rest_do_request( $request );
			$check( 200 === $preview->get_status() && false === stripos( $preview->get_data()['rendered'], '<iframe' ), 'The WordPress block renderer cannot use unsaved player data.' );
			$check( false === stripos( do_blocks( $saved ), 'iframe' ), 'Arbitrary render calls default to the restricted path.' );
			$check(
				false === stripos(
					Context::preview(
						static function () use ( $saved ) {
							return apply_filters( 'the_content', $saved );
						}
					),
					'<iframe'
				),
				'Authenticated previews do not instantiate players.'
			);

			wp_set_current_user( 0 );
			add_filter( 'pre_http_request', $guard );
			try {
				$live = apply_filters( 'the_content', $saved );
				$tags = new WP_HTML_Tag_Processor( $live );
				$check( $tags->next_tag( 'iframe' ) && 'https://www.youtube-nocookie.com/embed/01234AbCdEf?start=30&rel=0' === $tags->get_attribute( 'src' ), 'The public player keeps its privacy host and starting time.' );
				$check( 'On the coast' === $tags->get_attribute( 'title' ) && '640' === $tags->get_attribute( 'width' ) && '360' === $tags->get_attribute( 'height' ) && true === $tags->get_attribute( 'allowfullscreen' ), 'The stored media name, dimensions and full screen control survive.' );
				$check( 'allow-scripts allow-same-origin allow-presentation' === $tags->get_attribute( 'sandbox' ) && 'lazy' === $tags->get_attribute( 'loading' ), 'Only player-specific capabilities are enabled.' );
				$check( 'autoplay; picture-in-picture; fullscreen' === $tags->get_attribute( 'allow' ), 'The displayed player retains requested media controls.' );
				$check( $tags->next_tag( 'iframe' ) && 'https://player.vimeo.com/video/123456?dnt=1' === $tags->get_attribute( 'src' ), 'Vimeo keeps its parameters.' );
				$check( 'allow-scripts' === $tags->get_attribute( 'sandbox' ) && 'no-referrer' === $tags->get_attribute( 'referrerpolicy' ) && ! $tags->next_tag( 'iframe' ), 'Honor narrower restrictions. Do not show a third frame.' );
				$check( false !== strpos( $live, 'Before' ) && false !== strpos( $live, 'After' ), 'Preserve adjacent prose.' );
				$changed = str_replace( '123456?', '654321?', $saved );
				$check( false === stripos( apply_filters( 'the_content', $changed ), '<iframe' ), 'An alternate instance does not inherit permissions from the current post.' );
				$providers  = _wp_oembed_get_object();
				$registered = $providers->providers;
				try {
					$providers->providers = array();
					$check( false === stripos( apply_filters( 'the_content', $saved ), '<iframe' ), 'Removing WordPress embed providers disables both players.' );
				} finally {
					$providers->providers = $registered;
				}
				$check( ! $calls, 'Matching WordPress embed providers needs no HTTP requests.' );
			} finally {
				remove_filter( 'pre_http_request', $guard );
				wp_set_current_user( $user );
			}
			$id       = get_the_ID();
			$grant    = static function ( $caps, $requested, $args, $who ) use ( $author ) {
				if ( $author === $who->ID ) {
					$caps['edit_others_posts'] = true;
				}
				return $caps;
			};
			$revision = wp_revisions_enabled( get_post( $id ) ) ? _wp_put_post_revision( $id ) : 0;
			add_filter( 'user_has_cap', $grant, 10, 4 );
			try {
				wp_set_current_user( $author );
				$check( current_user_can( 'edit_post', $id ) && ! current_user_can( 'unfiltered_html' ), 'A collaborator can edit this article but cannot save unfiltered media.' );
				$request = new WP_REST_Request( 'POST', '/wp/v2/posts/' . $id );
				$request->set_body_params(
					array(
						'content' => str_replace( 'Before', 'Updated by a collaborator', $document ),
					)
				);
				$check( 200 === rest_do_request( $request )->get_status(), 'The collaborator can submit an update through the normal REST route.' );
				$changed = get_post( $id );
				$check( $user === (int) $changed->post_author && false !== strpos( $changed->post_content, 'Updated by a collaborator' ) && false === stripos( $changed->post_content, 'iframe' ), 'Permission comes from the saver even when the listed author remains an administrator.' );
				if ( $revision ) {
					$check( is_int( $revision ) && false !== stripos( get_post_field( 'post_content', $revision, 'raw' ), 'iframe' ), 'The historical revision contains the administrator source.' );
					$check( $id === wp_restore_post_revision( $revision ), 'WordPress can restore the selected revision.' );
					$restored = get_post( $id );
					$check( $user === (int) $restored->post_author && false !== strpos( $restored->post_content, 'Before' ) && false === stripos( $restored->post_content, 'iframe' ), 'A restricted restore keeps the original text but cannot reinstate a privileged player.' );
				}
				$import = wp_insert_post(
					wp_slash(
						array(
							'post_type'    => 'post',
							'post_author'  => $user,
							'post_title'   => 'Temporary imported content',
							'post_content' => $document,
							'post_status'  => 'publish',
						)
					),
					true
				);
				$check( is_int( $import ) && $import > 0, 'Create the imported fixture through WordPress.' );
				$ids[] = $import;
				$check( $user === (int) get_post_field( 'post_author', $import, 'raw' ) && false === stripos( get_post_field( 'post_content', $import, 'raw' ), 'iframe' ), 'Assigning imported content to an admin does not give the importer extra privileges.' );
				wp_set_current_user( $user );
				wp_update_post(
					wp_slash(
						array(
							'ID'           => $id,
							'post_content' => $saved,
						)
					)
				);
				wp_set_current_user( $author );
				$request->set_body_params(
					array(
						'content' => $saved,
						'title'   => 'A collaborator edited the title',
					)
				);
				$check( 200 === rest_do_request( $request )->get_status() && false === stripos( get_post_field( 'post_content', $id, 'raw' ), 'iframe' ), 'An unchanged legacy widget sent with a title edit still observes the current saver.' );
			} finally {
				remove_filter( 'user_has_cap', $grant, 10 );
				wp_set_current_user( $user );
			}
			wp_update_post(
				wp_slash(
					array(
						'ID'           => $id,
						'post_content' => $saved,
					)
				)
			);
			$check( false !== stripos( get_post_field( 'post_content', $id, 'raw' ), 'iframe' ), 'An authorized save can reinstate a stored player.' );
			wp_update_post(
				array(
					'ID'          => $id,
					'post_author' => $author,
				)
			);
			$GLOBALS['post'] = get_post( $id );
			$check( false === stripos( apply_filters( 'the_content', $saved ), '<iframe' ), 'Changing to an author without permission removes the live player.' );
		}
	} finally {
		wp_set_current_user( $user );
		$GLOBALS['post'] = $post;
		foreach ( $ids as $id ) {
			wp_delete_post( $id, true );
		}
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		wp_delete_user( $author );
	}
};
