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
		$expect( $response['widget_data']['url'] === $sample['url'] && $response['widget_data']['text'] === 'Revised button', 'Partial edits preserve untouched properties.' );
	}
	if ( function_exists( 'wp_get_ability' ) ) {
		foreach ( array( 'list', 'describe', 'get', 'update' ) as $task ) {
			$expect( wp_has_ability( 'sowb/widget-' . $task ), 'Registered ability ' . $task );
		}
		$result = wp_get_ability( 'sowb/widget-get' )->execute( array( 'post_id' => $draft ) );
		$expect( ! is_wp_error( $result ) && $result['widget_count'] === 28, 'The native WordPress ability passes output validation.' );
	}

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
