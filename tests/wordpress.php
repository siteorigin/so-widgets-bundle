<?php
/**
 * Integration checks for a disposable WordPress site. Run with wp eval-file
 * as a user able to create and delete draft pages. No outgoing mail.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\ContactSubmission;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Values;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'edit_pages' ) || ! current_user_can( 'delete_pages' ) ) {
	throw new RuntimeException( 'Run as a test user who can create and delete pages.' );
}

$checks   = 0;
$expect   = static function ( $condition, $description ) use ( &$checks ) {
	if ( ! $condition ) {
		throw new RuntimeException( $description );
	}
	++$checks;
};
$drafts   = array();
$user     = get_current_user_id();
$before   = $GLOBALS['post'] ?? null;
$examples = require __DIR__ . '/examples.php';
$create   = static function ( $name, $body = '' ) use ( &$drafts ) {
	$id = wp_insert_post(
		wp_slash(
			array(
				'post_type'    => 'page',
				'post_status'  => 'draft',
				'post_title'   => $name,
				'post_content' => $body,
			)
		),
		true
	);
	if ( is_wp_error( $id ) ) {
		throw new RuntimeException( $id->get_error_message() );
	}
	$drafts[] = $id;
	return $id;
};
$notices  = array();
set_error_handler(
	static function ( $level, $message, $file, $line ) use ( &$notices ) {
		if ( strpos( $file, SOW_BUNDLE_DIR ) === 0 && ( error_reporting() & $level ) ) {
			$notices[] = basename( $file ) . ':' . $line . ' ' . $message;
			return true;
		}
		return false;
	}
);
$mail      = array();
$intercept = static function ( $result, $args ) use ( &$mail ) {
	$mail[] = $args;
	return true;
};
add_filter( 'pre_wp_mail', $intercept, PHP_INT_MAX, 2 );
try {
	$id              = $create( 'SiteOrigin widget sample' );
	$GLOBALS['post'] = get_post( $id );
	$catalog         = Catalog::all();
	$expect( count( $catalog ) === 28 && count( $examples ) === 28, 'The public widget registry and fixtures agree.' );
	$editor_class = $catalog['editor'][0];
	$editor_name  = Catalog::block( $editor_class );
	$short_html   = '<table class="times"><tr><td>Noon</td></tr></table><ul><li>East<li>West</ul>';
	$settings     = array(
		'text'  => $short_html,
		'autop' => false,
	);
	$editor_block = get_comment_delimited_block_content(
		$editor_name,
		array(
			'widgetClass' => $editor_class,
			'widgetData'  => $settings,
		),
		''
	);
	$stored       = Blocks::rewrite( $editor_block, '', $user );
	$read         = parse_blocks( $stored )[0];
	$expect( $read['attrs']['widgetData']['text'] === $short_html, 'Preserve authored Editor HTML with optional end tags.' );
	$expect( false !== strpos( $read['innerHTML'], '<tbody><tr><td>Noon</td></tr></tbody>' ), 'Save an explicit table section for Gutenberg validation.' );
	$expect( false !== strpos( $read['innerHTML'], '<li>East</li><li>West</li>' ), 'Close both list items in the static copy.' );
	$expect( $stored === Blocks::rewrite( $stored, $stored, $user ), 'Saving the block again does not add another table section.' );
	foreach ( array(
		'<div class="example" data-theme="flat" aria-hidden="true" hidden style="color:red"><span>Two  words</span></div>' => '<div class="example" style="color:red"><span>Two  words</span></div>',
		'<p>Early<p>Late'                             => '<p>Early</p><p>Late</p>',
		'<ol><li>North<ul><li>A</ul><li>South</ol>'   => '<ol><li>North<ul><li>A</li></ul></li><li>South</li></ol>',
		'<dl><dt>Where<dd>The harbour</dl>'           => '<dl><dt>Where</dt><dd>The harbour</dd></dl>',
		'<table><tr><td>A<td>B<tr><td>C<td>D</table>' => '<table><tbody><tr><td>A</td><td>B</td></tr><tr><td>C</td><td>D</td></tr></tbody></table>',
		'<table><thead><tr><th>Hour</thead><tr><td>Late</table>' => '<table><thead><tr><th>Hour</th></tr></thead><tbody><tr><td>Late</td></tr></tbody></table>',
		'<ul><li>[time]<li>&lt;br&gt;</ul>'           => '<ul><li>&#x5B;time&#x5D;</li><li>&lt;br&gt;</li></ul>',
	) as $source => $result ) {
		$projected = SiteOrigin\Widgets\Render::portable( $source );
		$expect( $projected === $result, 'Readable markup keeps explicit boundaries for ' . $source );
		$expect( $projected === SiteOrigin\Widgets\Render::portable( $projected ), 'A second pass is stable for ' . $source );
	}
	$combined = '';
	foreach ( $catalog as $slug => $definition ) {
		list( $class, $base ) = $definition;
		$widget               = Catalog::widget( $class );
		$expect( $widget instanceof SiteOrigin_Widget && $widget->id_base === $base, $slug . ' widget identity' );
		$expect( Catalog::slug( $class ) === $slug, $slug . ' resolves to its slug' );
		$block = Catalog::block( $class );
		$expect( WP_Block_Type_Registry::get_instance()->is_registered( $block ), $slug . ' block is registered' );
		$form = $widget->get_form( 'widget' );
		$expect( is_array( $form ) && $form, $slug . ' has editable fields' );
		$example = $examples[ $base ];
		$clean   = $widget->update_without_saving( $example );
		$expect( is_array( $clean ), $slug . ' accepted its sample' );
		$rendered = $widget->html( $clean );
		$expect( strpos( $rendered, 'so-widget-' . $base ) !== false, $slug . ' kept its theme hook' );
		$expect( $widget->html( $example, array(), true ) !== '', $slug . ' has portable content' );
		$expect( is_string( $widget->html( array() ) ), $slug . ' renders without saved data' );
		$expect( $example === $examples[ $base ], $slug . ' render did not mutate the supplied data' );
		$raw     = get_comment_delimited_block_content(
			$block,
			array(
				'widgetClass' => $class,
				'widgetData'  => $example,
			),
			''
		);
		$updated = Blocks::rewrite( $raw, '', $user );
		$expect( has_block( $block, $updated ), $slug . ' identity survived save' );
		$parsed = parse_blocks( $updated );
		$expect( count( $parsed ) === 1 && $parsed[0]['innerHTML'] !== '', $slug . ' stored readable fallback' );
		$expect( $parsed[0]['innerHTML'] === wp_kses_post( $parsed[0]['innerHTML'] ), $slug . ' saves portable HTML that survives another KSES pass' );
		$expect( strpos( do_blocks( $updated ), 'so-widget-' . $base ) !== false, $slug . ' dynamic rendering' );
		$expect( Blocks::rewrite( $updated, $updated, $user ) === $updated, $slug . ' stable repeat save' );
		$combined .= $raw . "\n\n";
	}
	$expect( count( $notices ) === 0, implode( "\n", array_unique( $notices ) ) );
	$draft  = $create( 'All available widgets', $combined );
	$saved  = get_post( $draft );
	$reader = SiteOrigin_Widgets_Bundle_AI_Exposure::single();
	$expect( count( $reader->get_qualifying_widget_blocks( $saved ) ) === 28, 'All blocks persisted in order.' );
	$button = Catalog::widget( 'button' );
	$sample = $examples['sow-button'];
	$legacy = get_comment_delimited_block_content(
		'sowb/widget-block',
		array(
			'widgetClass' => get_class( $button ),
			'widgetData'  => $sample,
		),
		''
	);
	$expect( strpos( do_blocks( $legacy ), 'Explore the coast' ) !== false, 'The shared legacy block still renders.' );
	$prefix = "<!-- wp:group   {\"className\":\"old\"} -->\n<div class=\"wp-block-group old\">\n";
	$suffix = "\n</div><!-- /wp:group -->\n";
	$nested = Blocks::rewrite( $prefix . $legacy . $suffix );
	$expect( strpos( $nested, $prefix ) === 0 && substr( $nested, -strlen( $suffix ) ) === $suffix, 'Non-widget block bytes stay intact.' );
	// A visitor's audience can differ from the editor saving the post.
	$audiences = array(
		array( 'disable_widget' => '1' ),
		array( 'disable_logged_in' => 'yes' ),
		array( 'disable_logged_out' => true ),
		array(
			'toggle_user_role'       => true,
			'toggle_user_role_roles' => array( 'subscriber' ),
		),
		array(
			'toggle_user_role' => array(
				'enabled' => true,
				'roles'   => array( 'editor' ),
			),
		),
		array(
			'toggle_scheduling'                  => true,
			'toggle_scheduling_toggle_date_from' => '2021-02-04',
		),
		array(
			'toggle_scheduling' => array(
				'state'          => 'on',
				'toggle_date_to' => '2026-02-04',
			),
		),
		array( 'toggle_date_to' => '2024-07-10' ),
		array(
			'toggle_scheduling'                  => array(),
			'toggle_scheduling_toggle_date_from' => '2099-01-01',
		),
		array(
			'toggle_scheduling' => (object) array(),
			'toggle_date_to'    => '2023-10-17',
		),
	);
	$everybody = array(
		array( 'disable_mobile' => true ),
		array(
			'disable_logged_out' => 'false',
			'disable_row'        => 'off',
			'disable_logged_in'  => 'no',
		),
		array(
			'toggle_scheduling' => array(
				'enabled'        => false,
				'toggle_date_to' => '2026-02-04',
			),
		),
		array(
			'toggle_scheduling'                => false,
			'toggle_scheduling_toggle_date_to' => '2026-02-04',
		),
		array(
			'toggle_user_role' => array(
				'state' => false,
				'roles' => array( 'editor' ),
			),
		),
		array(
			'toggle_user_role' => true,
			'toggle_display'   => 'show',
		),
		array(
			'toggle_scheduling'                => array( 'toggle_date_to' => '2023-10-17' ),
			'toggle_scheduling_toggle_date_to' => '',
		),
		array(
			'toggle_user_role'       => array(),
			'toggle_user_role_roles' => array( 'subscriber' ),
		),
		array(
			'toggle_user_role'       => array(
				'enabled' => true,
				'roles'   => array(),
			),
			'toggle_user_role_roles' => array( 'subscriber' ),
		),
		array( 'toggle_time_from' => '08:30' ),
	);
	foreach ( array( $audiences, $everybody ) as $group => $settings_list ) {
		foreach ( $settings_list as $settings ) {
			$attributes = array(
				'widgetClass'       => get_class( $button ),
				'widgetData'        => $sample,
				'siteoriginPremium' => $settings,
				'widgetMarkup'      => 'Cached content',
			);
			$raw        = get_comment_delimited_block_content( Catalog::block( get_class( $button ) ), $attributes, '<p>Previous fallback</p>' );
			$changed    = Blocks::rewrite( $raw );
			$parsed     = parse_blocks( $changed )[0];
			$expect( false !== strpos( $changed, '"siteoriginPremium":' . serialize_block_attributes( $settings ) ) && $parsed['attrs']['widgetMarkup'] === '', 'Keep Premium settings and clear cached output on save.' );
			$expect( ( $parsed['innerHTML'] !== '' ) === ( $group === 1 ), 'Only unrestricted widgets can have a static copy. ' . wp_json_encode( $settings ) );
			$analysis = SiteOrigin\Widgets\Indexing::content( $raw );
			$expect( ( strpos( $analysis, 'Explore the coast' ) !== false ) === ( $group === 1 ) && strpos( $analysis, 'Previous fallback' ) === false, 'Analysis excludes audience-specific widget text, including stale cached markup.' );
			if ( ! has_filter( 'siteorigin_premium_block_visible' ) ) {
				$expect( ( strpos( do_blocks( $changed ), 'Explore the coast' ) !== false ) === ( $group === 1 ), 'Standalone widget rendering respects the audience.' );
			}
		}
	}
	$group_open = '<!-- wp:group {"siteoriginPremium":{"disable_logged_out":true}} --><div class="wp-block-group">';
	$paragraph  = '<!-- wp:paragraph --><p>Public sibling</p><!-- /wp:paragraph -->';
	$member     = '<!-- wp:paragraph --><p>Members inside</p><!-- /wp:paragraph -->';
	$grouped    = Blocks::rewrite( $group_open . $prefix . $legacy . $suffix . $member . $suffix . $paragraph . $legacy );
	$analysis   = SiteOrigin\Widgets\Indexing::content( $grouped );
	$expect( substr_count( $analysis, 'Explore the coast' ) === 1 && strpos( $analysis, 'Public sibling' ) !== false && false === strpos( $analysis, 'Members inside' ), 'Search indexing respects the enclosing Group without affecting siblings.' );
	$tree = parse_blocks( $grouped );
	$expect( $tree[0]['innerBlocks'][0]['innerBlocks'][0]['innerHTML'] === '', 'A grandparent Group controls the portable copy.' );
	$expect( end( $tree )['innerHTML'] !== '', 'Restrictions end with the closing delimiter.' );
	if ( ! has_filter( 'siteorigin_premium_block_visible' ) ) {
		$live = do_blocks( $grouped );
		$expect( substr_count( $live, 'Explore the coast' ) === 1 && strpos( $live, 'Public sibling' ) !== false && false === strpos( $live, 'Members inside' ), 'The hidden Group includes its native children and leaves an outside paragraph intact.' );
	}
	$layout = array( 'widgets' => array( array( 'panels_info' => array( 'style' => array( 'disable_widget' => true ) ) ) ) );
	foreach ( array( $layout, wp_json_encode( $layout ) ) as $nested_layout ) {
		$expect( $button->html( $sample + array( 'items' => array( array( 'content_layout' => $nested_layout ) ) ), array(), true ) === '', 'A nested restricted layout cannot be flattened into the post.' );
	}
	$conditional_text = array( 'text' => '[toggle_visibility]A visitor-specific route[/toggle_visibility]' );
	$expect( Catalog::widget( 'editor' )->html( $conditional_text, array(), true ) === '', 'Conditional shortcodes cannot become public portable text.' );
	$target   = $create( 'Document visibility' );
	$changes  = array(
		array(
			array(
				'target' => 'page',
				'status' => 'scheduled',
			),
			true,
		),
		array(
			array(
				'target'                 => 'content',
				'status'                 => 'show',
				'toggle_user_roles_data' => array( 'roles' => array( 'subscriber' ) ),
			),
			true,
		),
		array(
			array(
				'target'   => 'page',
				'action'   => 'show',
				'advanced' => array( 'scheduling' => array( 'toggle_date_from' => '2030-04-08' ) ),
			),
			true,
		),
		array(
			array(
				'target' => 'content',
				'action' => 'disable_logged_out',
			),
			true,
		),
		array(
			array(
				'target' => 'none',
				'action' => 'disabled',
			),
			false,
		),
		array(
			array(
				'target' => 'content',
				'action' => 'show',
			),
			false,
		),
	);
	$show     = array(
		'target' => 'page',
		'action' => 'show',
	);
	$old_show = array(
		'target' => 'content',
		'status' => 'show',
	);
	foreach ( array(
		'unknown',
		(object) array( 'unknown' => true ),
		array( 'scheduling' => 'unknown' ),
		array( 'scheduling' => (object) array( 'unknown' => true ) ),
		array( 'user_roles' => 'author' ),
		array( 'user_roles' => array( 'roles' => array() ) ),
	) as $advanced ) {
		$changes[] = array( $show + array( 'advanced' => $advanced ), true );
	}
	foreach ( array( '', array() ) as $roles ) {
		$changes[] = array( $show + array( 'advanced' => array( 'user_roles' => $roles ) ), false );
	}
	$changes[] = array( $old_show + array( 'toggle_user_roles_data' => array( 'roles' => 'author' ) ), true );
	$changes[] = array( $old_show + array( 'toggle_user_roles_data' => 'unknown' ), true );
	$changes[] = array( $old_show + array( 'toggle_scheduling_data' => 'unknown' ), true );
	// An explicit action without a legacy status was already migrated.
	// Old, inactive fields can still exist in the original source.
	$changes[] = array( $show + array( 'toggle_scheduling_data' => 'unused' ), false );
	$changes[] = array( $show + array( 'toggle_user_roles_data' => 'unused' ), false );
	$changes[] = array( $show + array( 'toggle_scheduling_data' => array( 'toggle_date_to' => '2050-05-01' ) ), false );
	$changes[] = array( $show + array( 'toggle_user_roles_data' => array( 'roles' => 'subscriber' ) ), false );
	$changes[] = array(
		$show + array(
			'status'                 => 'show',
			'toggle_scheduling_data' => 'unknown',
		),
		true,
	);
	$changes[] = array(
		$show + array(
			'status'                 => 'show',
			'toggle_user_roles_data' => 'unknown',
		),
		true,
	);
	$changes[] = array(
		$show + array(
			'advanced'               => array( 'scheduling' => 'unknown' ),
			'toggle_scheduling_data' => 'unused',
		),
		true,
	);
	$changes[] = array(
		array(
			'target'   => 'none',
			'advanced' => 'unknown',
		),
		false,
	);
	foreach ( $changes as $change ) {
		list( $rules, $restricted ) = $change;
		update_post_meta( $target, 'siteorigin_premium_meta', array( 'toggle_visibility' => $rules ) );
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $target,
					'post_content' => $legacy,
				)
			)
		);
		$body = get_post_field( 'post_content', $target, 'raw' );
		$expect( SiteOrigin\Widgets\Audience::document( $target ) === $restricted, 'The stored document audience is independent of who is editing.' );
		$expect( ( parse_blocks( $body )[0]['innerHTML'] === '' ) === $restricted, 'A new save respects existing document metadata.' );
		$other = Blocks::rewrite( $body, $body, $user, ! $restricted );
		$expect( ( parse_blocks( $other )[0]['innerHTML'] !== '' ) === $restricted, 'A metadata-only change can refresh the portable copy.' );
	}
	require __DIR__ . '/fixtures/document-visibility.php';
	$request = new WP_REST_Request( 'POST', '/sowb/v2/preview' );
	$request->set_body_params(
		array(
			'postId'      => $target,
			'widgetData'  => $sample,
			'widgetClass' => get_class( $button ),
			'audiences'   => array( array( 'disable_logged_in' => true ) ),
		)
	);
	$limited = rest_do_request( $request )->get_data();
	$expect( ! empty( $limited['html'] ) && $limited['fallback'] === '', 'The inspector can edit restricted content without offering conversion into static blocks.' );
	$shape        = array(
		'emptyRecord' => (object) array(),
		'emptyList'   => array(),
		'map'         => (object) array( 'one', 'two' ),
		'list'        => array( 'one', 'two' ),
		'group'       => array(
			array(
				'choice' => (object) array( 'three' ),
				'nested' => (object) array(),
			),
		),
	);
	$shaped_attrs = array(
		'widgetClass'         => get_class( $button ),
		'widgetData'          => $sample + array( 'optional_extension' => $shape ),
		'siteoriginPremium'   => array( 'group' => $shape ),
		'extensionAttributes' => $shape,
	);
	$shaped       = get_comment_delimited_block_content( Blocks::LEGACY, $shaped_attrs, '' );
	$shape_json   = serialize_block_attributes( $shape );
	$copy         = Blocks::rewrite( $shaped, $shaped, $user );
	$expect( substr_count( $copy, $shape_json ) === 3, 'Unknown attributes and widget settings preserve nested list and object identity.' );
	$without_body = Blocks::rewrite( $copy, $copy, $user, true );
	$expect( substr_count( $without_body, $shape_json ) === 3 && strpos( $without_body, '<!-- /wp:sowb/' ) === false, 'Metadata refresh suppresses HTML while preserving numeric object keys.' );
	$reverted = SiteOrigin\Widgets\Rollback::inspect( $copy );
	$expect( substr_count( $reverted['content'], $shape_json ) === 3, 'Rollback preserves the original object and list delimiters.' );
	$shaped_attrs['widgetData']['text']              = 'A shorter trail';
	$shaped_attrs['widgetData']['unknown_new_value'] = (object) array( 'discard' );
	$edited  = get_comment_delimited_block_content( Blocks::LEGACY, $shaped_attrs, '' );
	$changed = Blocks::rewrite( $edited, $shaped );
	$expect( substr_count( $changed, $shape_json ) === 3 && strpos( $changed, 'unknown_new_value' ) === false, 'Preserving types never adds back fields removed during validation.' );
	$old    = $sample + array( 'optional_extension' => array( 'heading' => 'A saved add-on' ) );
	$change = array( 'text' => 'Book this route' ) + $old;
	$expect( isset( $button->update( $change, $old )['optional_extension'] ), 'A disabled extension retains unchanged settings.' );
	$expect( $button->update( array( '_sow_data' => '{' ), $old ) === $old, 'Incomplete classic JSON preserves the old instance.' );
	$expect( $button->update( array( '_sow_data' => wp_json_encode( $change ) ), $old )['text'] === $change['text'], 'Classic widget values are accepted.' );
	$expect(
		Values::field(
			0,
			array(
				'type' => 'number',
				'min'  => 0,
				'max'  => 0,
			)
		) === 0,
		'Zero can be the only valid number.'
	);
	$group = array(
		'access' => array(
			'type'   => 'toggle',
			'fields' => array( 'label' => array( 'type' => 'text' ) ),
		),
	);
	$expect(
		Values::clean(
			$group,
			array(
				'access' => array(
					'enabled' => true,
					'label'   => 'Guests',
				),
			)
		)['access']['enabled'] === true,
		'Nested settings toggles use object values.'
	);
	$expect(
		Values::field(
			array( 'a', 'c' ),
			array(
				'type'    => 'multi-select',
				'options' => array(
					'a' => 'A',
					'b' => 'B',
				),
			)
		) === array( 'a' ),
		'Multiple choice uses defined options.'
	);
	$query = Queries::args( 'post_type=post&posts_per_page=5&tax_query=category:travel,weekends&order=ASC', false );
	$expect( $query['posts_per_page'] === 5 && $query['order'] === 'ASC' && $query['post_status'] === 'publish', 'Published query options survive.' );
	$expect( $query['tax_query'][1]['terms'] === 'weekends', 'Consecutive term names use the same taxonomy.' );
	$expect( siteorigin_widget_get_icon( 'fontawesome-sow-fas-compass' ) !== false, 'Local icon data resolves.' );
	$expect( ! siteorigin_widget_get_icon( 'unregistered-shape' ), 'Unknown fonts retain the documented empty result.' );

	$contact  = Catalog::widget( 'contact' );
	$instance = $contact->add_defaults( $contact->form_options(), $examples['sow-contact-form'] );
	$fallback = $contact->html( $instance, array(), true );
	$expect( strpos( $fallback, 'guide@example.test' ) === false && strpos( $fallback, '<form' ) === false, 'Contact fallback contains neither private destinations nor an inactive form.' );
	$sent = ContactSubmission::send(
		array(
			'name'    => 'Test User',
			'email'   => 'customer@example.test',
			'subject' => 'Cape trip',
			'message' => array(
				array(
					'label' => 'Question',
					'value' => 'When can we visit?',
				),
			),
		),
		$instance
	);
	$expect( $sent && count( $mail ) === 1 && $mail[0]['to'] === array( 'guide@example.test' ), 'Local-only contact mail reached the correct recipient.' );

	$rest = new WP_REST_Request( 'POST', '/sowb/v2/preview' );
	$rest->set_param( 'postId', $id );
	$rest->set_param( 'widgetClass', get_class( $button ) );
	$rest->set_param( 'widgetData', $sample );
	$preview = rest_do_request( $rest );
	$expect( $preview->get_status() === 200 && strpos( $preview->get_data()['fallback'], 'Explore the coast' ) !== false, 'Authenticated previews include portable markup.' );

	$api       = SiteOrigin_Widgets_Abilities::single();
	$available = $api->widget_list();
	$expect( ! is_wp_error( $available ) && isset( $available['widgets'] ), 'Active widget discovery.' );
	$actions = SiteOrigin_Widgets_Block_Abilities::single();
	$partial = require __DIR__ . '/fixtures/partial-update.php';
	$partial( $expect, $create, $actions );
	$passwords = require __DIR__ . '/fixtures/password-fields.php';
	$passwords( $expect, $create, $actions );
	$settings = require __DIR__ . '/fixtures/password-settings.php';
	$settings( $expect, $create );
	$titles = require __DIR__ . '/fixtures/sidebar-titles.php';
	$titles( $expect );
	$expect( $actions->widget_get( array( 'post_id' => $draft ) )['widget_count'] === 28, 'Reader returns the expected count.' );
	$patch = array(
		'post_id'     => $draft,
		'widget_data' => array( 'text' => 'Revised button' ),
	);
	$expect( $actions->widget_update( $patch )['status'] === 'widget-ambiguous', 'Multi-widget edits require an index.' );
	if ( in_array( get_class( $button ), array_column( $available['widgets'], 'class' ), true ) ) {
		$description = $api->widget_describe( array( 'widget' => 'button' ) );
		$expect( $description['schema']['properties']['text']['type'] === 'string', 'An active widget has a stable public schema.' );
		$patch['widget_index'] = array_search( 'button', array_keys( $catalog ), true );
		$patch['widget_class'] = get_class( $button );
		$response              = $actions->widget_update( $patch );
		$expect( $response['status'] === 'ok' && $response['updated'], 'Draft patch succeeded.' );
		// Simulate a record saved when a third-party widget field was present.
		$inject = static function ( $instance ) use ( $shape ) {
			$instance['optional_extension'] = json_decode( wp_json_encode( $shape ), true );
			return $instance;
		};
		add_filter( 'siteorigin_widgets_sanitize_instance_sow-button', $inject );
		try {
			$shaped_page = $create( 'Extension record types', $shaped );
		} finally {
			remove_filter( 'siteorigin_widgets_sanitize_instance_sow-button', $inject );
		}
		$typed            = $actions->widget_update(
			array(
				'post_id'      => $shaped_page,
				'widget_class' => get_class( $button ),
				'widget_index' => 0,
				'widget_data'  => array( 'text' => 'A new path' ),
			)
		);
		$updated_document = get_post_field( 'post_content', $shaped_page, 'raw' );
		$expect( $typed['status'] === 'ok' && substr_count( $updated_document, $shape_json ) === 3, 'The partial update API preserves numeric objects and empty lists at every level.' );
		$editor_read = new WP_REST_Request( 'GET', '/wp/v2/pages/' . $shaped_page );
		$editor_read->set_param( 'context', 'edit' );
		$editor_source = rest_do_request( $editor_read )->get_data()['content']['raw'];
		$expect( substr_count( $editor_source, $shape_json ) === 3, 'Gutenberg receives all object and array types after WordPress inserts hooked blocks.' );
		$editor_update = new WP_REST_Request( 'POST', '/wp/v2/pages/' . $shaped_page );
		$editor_update->set_body_params( array( 'content' => str_replace( 'A new path', 'Another route', $editor_source ) ) );
		$written = rest_do_request( $editor_update );
		$after   = get_post_field( 'post_content', $shaped_page, 'raw' );
		$expect( $written->get_status() === 200 && strpos( $after, 'Another route' ) !== false && substr_count( $after, $shape_json ) === 3, 'The editor REST update leaves extension types unchanged.' );
		$injected      = '<!-- wp:paragraph -->' . "\n" . '<p>New paragraph</p><!-- /wp:paragraph -->';
		$transformed   = $injected . serialize_blocks( parse_blocks( $editor_source ) ) . $injected;
		$typed_content = SiteOrigin\Widgets\BlockContent::restore( $transformed, $editor_source );
		$expect( substr_count( $typed_content, $shape_json ) === 3 && substr_count( $typed_content, $injected ) === 2, 'Hooked blocks around widgets are preserved verbatim.' );
		$removed  = str_replace( '"extensionAttributes":' . serialize_block_attributes( json_decode( $shape_json, true ) ), '"trimmed":42', $transformed );
		$repaired = SiteOrigin\Widgets\BlockContent::restore( $removed, $editor_source );
		$expect( strpos( $repaired, '"trimmed":42' ) !== false && strpos( $repaired, 'extensionAttributes' ) === false, 'Fields removed by an earlier REST filter stay removed.' );
		$expect( $response['widget_data']['url'] === $sample['url'] && $response['widget_data']['text'] === 'Revised button', 'Partial edits preserve untouched properties.' );
	}
	if ( function_exists( 'wp_get_ability' ) ) {
		foreach ( array( 'list', 'describe', 'get', 'update' ) as $task ) {
			$expect( wp_has_ability( 'sowb/widget-' . $task ), 'Registered ability ' . $task );
		}
		$result = wp_get_ability( 'sowb/widget-get' )->execute( array( 'post_id' => $draft ) );
		$expect( ! is_wp_error( $result ) && $result['widget_count'] === 28, 'The native WordPress ability passes output validation.' );
	}

	$site_documents = require __DIR__ . '/fixtures/site-entities.php';
	$site_documents( $expect );
	$embed_checks = require __DIR__ . '/fixtures/editor-embeds.php';
	$embed_checks( $expect );
	$editor_content = require __DIR__ . '/fixtures/editor-content.php';
	$editor_content( $expect );
	wp_set_current_user( 0 );
	$expect( is_wp_error( $api->widget_list() ), 'Widget discovery requires an editor.' );
	$expect( is_wp_error( $actions->widget_get( array( 'post_id' => $draft ) ) ), 'Draft reads require the corresponding editor permissions.' );
	$expect( is_wp_error( $actions->widget_update( $patch ) ), 'Draft writes require the corresponding editor permissions.' );
	$expect( in_array( rest_do_request( $rest )->get_status(), array( 401, 403 ), true ), 'Previews require authentication.' );
	$expect( count( $notices ) === 0, implode( "\n", array_unique( $notices ) ) );
} finally {
	restore_error_handler();
	wp_set_current_user( $user );
	remove_filter( 'pre_wp_mail', $intercept, PHP_INT_MAX );
	foreach ( $drafts as $draft_id ) {
		wp_delete_post( $draft_id, true );
	}
	$GLOBALS['post'] = $before;
}
WP_CLI::success( sprintf( '%d widget checks passed.', $checks ) );
