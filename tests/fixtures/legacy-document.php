<?php
/** Real Premium 1 document controls on a disposable site with Bundle 2. */
use SiteOrigin\Widgets\LegacyDocument;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! is_admin() || ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( 'localhost', '127.0.0.1', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use --context=admin and a local test administrator.' );
}
if ( ! class_exists( 'SiteOrigin_Premium_Metabox', false ) || ! LegacyDocument::owns( SiteOrigin_Premium_Metabox::single() ) ) {
	WP_CLI::error( 'Activate the original Premium with its document add-ons.' );
}

$checks = 0;
$check  = static function ( $ok, $message ) use ( &$checks ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$fields = static function ( $form ) {
	$form['trail'] = array(
		'type'   => 'section',
		'label'  => 'Trail',
		'fields' => array(
			'route'  => array(
				'type'  => 'text',
				'label' => 'Route',
			),
			'guides' => array(
				'type'     => 'select',
				'label'    => 'Guides',
				'multiple' => true,
				'options'  => array(
					'a' => 'A',
					'b' => 'B',
				),
			),
			'open'   => array(
				'type'   => 'toggle',
				'label'  => 'Open',
				'fields' => array(
					'caption' => array(
						'type'  => 'text',
						'label' => 'Caption',
					),
				),
			),
		),
	);
	return $form;
};
add_filter( 'siteorigin_premium_metabox_form_options', $fields, 88 );
$previous = $_POST;
$original = $GLOBALS['post'] ?? null;
$account  = get_current_user_id();
$_POST    = array();
$id       = wp_insert_post(
	array(
		'post_type'   => 'page',
		'post_title'  => 'Temporary trail',
		'post_status' => 'draft',
	)
);
$check( $id > 0, 'Created a disposable page.' );
$box     = SiteOrigin_Premium_Metabox::single();
$meta    = 'siteorigin_premium_meta';
$read    = static function () use ( $id, $meta ) {
	return get_post_meta( $id, $meta, true );
};
$changes = 0;
$observe = static function ( $mid, $host, $key ) use ( $meta, $id, &$changes ) {
	if ( (int) $host === $id && $key === $meta ) {
		++$changes;
	}
};
try {
	$GLOBALS['post'] = get_post( $id );
	$start           = array(
		'custom_body_class' => array( 'body_class' => 'trail-guide' ),
		'test_extension'    => array(
			'notes'  => 'Translated on the coast',
			'opaque' => false,
			'id'     => '0',
		),
		'trail'             => array(
			'route'   => 'Path \ North',
			'sibling' => array( 'note' => "Keep\r\nthis" ),
			'guides'  => array( 'a', 'b' ),
			'open'    => array(
				'so_field_container_state' => 'open',
				'caption'                  => 'Sunday',
				'unavailable'              => 0,
			),
		),
	);
	update_post_meta( $id, $meta, wp_slash( $start ) );
	add_action( 'updated_post_meta', $observe, 10, 3 );
	ob_start();
	try {
		$box->render_metabox( $GLOBALS['post'] );
		$html = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	$check( false === strpos( $html, 'sowb-layout-importer' ), 'Premium document settings outside Add Custom Layout cannot load importer controls.' );
	preg_match_all( '/<input\b[^>]+>/', $html, $tags );
	$form = array();
	foreach ( $tags[0] as $tag ) {
		if ( preg_match( '/\bname="([^"]+)"/', $tag, $key ) && preg_match( '/\bvalue="([^"]*)"/', $tag, $match ) ) {
			$form[ $key[1] ] = html_entity_decode( $match[1], ENT_QUOTES, 'UTF-8' );
		}
	}
	$check( isset( $form['soprem-document'], $form['_sowb_premium_post'], $form['_siteorigin_premium_metabox_save_nonce'] ), 'The rendered document carries both authorizations and JSON.' );
	$check( strpos( $html, 'widget-siteorigin-premium[]' ) === false, 'The owner cannot mistake JSON for numbered controls.' );
	$shown = json_decode( $form['soprem-document'], true );
	$check( $shown['trail']['route'] === $start['trail']['route'], 'The editor receives the exact stored backslash.' );
	$check( ! isset( $shown['test_extension'] ) && ! isset( $shown['trail']['sibling'] ) && ! isset( $shown['trail']['open']['unavailable'] ), 'Inactive data stays in storage.' );
	$form['post_ID'] = (string) $id;
	$submit          = static function ( $input, $overrides = array() ) use ( $box, $form, $id ) {
		$_POST = wp_slash( $overrides + array( 'soprem-document' => wp_json_encode( $input ) ) + $form );
		$box->metabox_save( $id );
		$_POST = array();
	};
	$submit( $shown );
	$check( $changes === 0 && $read() === $start, 'An untouched save does not materialize defaults.' );
	$next = array(
		'trail'          => array(
			'route'   => "Hiker's <strong>path</strong> \ South",
			'guides'  => array( 'b', 'removed' ),
			'open'    => array(
				'so_field_container_state' => 'closed',
				'unavailable'              => 4,
			),
			'sibling' => false,
		),
		'test_extension' => true,
	);
	foreach ( array(
		array( '_siteorigin_premium_metabox_save_nonce' => 'invalid' ),
		array( '_sowb_premium_post' => 'invalid' ),
		array( 'post_ID' => (string) ( $id + 1 ) ),
		array( 'soprem-document' => '{' ),
		array( 'soprem-document' => array( 'not JSON' ) ),
		array( 'soprem-document' => 'false' ),
	) as $override ) {
		$submit( $next, $override );
		$check( $changes === 0 && $read() === $start, 'A different post, invalid authorization or unreadable JSON leaves storage alone.' );
	}
	$deny = static function ( $caps, $cap, $user, $args ) use ( $id ) {
		return $cap === 'edit_post' && (int) ( $args[0] ?? 0 ) === $id ? array( 'do_not_allow' ) : $caps;
	};
	add_filter( 'map_meta_cap', $deny, 99, 4 );
	$submit( $next );
	remove_filter( 'map_meta_cap', $deny, 99 );
	$check( $changes === 0 && $read() === $start, 'Authorization is required for the target page.' );
	$submit( $next );
	$expected                    = $start;
	$expected['trail']['route']  = "Hiker's path \ South";
	$expected['trail']['guides'] = array( 'b' );
	$expected['trail']['open']['so_field_container_state'] = 'closed';
	$check( $changes === 1 && $read() === $expected, 'Saved only the sanitized controls and kept hidden children and inactive data.' );
	$submit(
		array(
			'trail' => array(
				'route'  => '',
				'guides' => array(),
				'open'   => array( 'enabled' => true ),
			),
		)
	);
	$expected['trail']['route']                            = '';
	$expected['trail']['guides']                           = array();
	$expected['trail']['open']['so_field_container_state'] = 'open';
	$check( $changes === 2 && $read() === $expected, 'Empty text, the empty selection and reopening are deliberate edits.' );
	$change = static function ( $value ) {
		wp_set_current_user( 0 );
		return $value;
	};
	add_filter( 'siteorigin_widgets_sanitize_instance_siteorigin-premium', $change );
	$submit( $next );
	remove_filter( 'siteorigin_widgets_sanitize_instance_siteorigin-premium', $change );
	$check( ! get_current_user_id(), 'The adapter never takes the earlier privileges back.' );
	wp_set_current_user( $account );
	$check( $read() === $expected && $changes === 2, 'Changing account during validation interrupted the save.' );
	add_action( 'update_post_meta', $change );
	$submit( $next );
	remove_action( 'update_post_meta', $change );
	$check( ! get_current_user_id(), 'An extension ran after the record was selected.' );
	wp_set_current_user( $account );
	$check( $read() === $expected && $changes === 2, 'A late account change stops the pending metadata update.' );
	delete_post_meta( $id, $meta );
	add_action( 'add_post_meta', $change );
	$submit( $next );
	remove_action( 'add_post_meta', $change );
	$check( ! get_current_user_id(), 'An extension ran immediately before the first write.' );
	wp_set_current_user( $account );
	$check( ! metadata_exists( 'post', $id, $meta ), 'A late account change also stops a first insert.' );
	$submit( array( 'trail' => array( 'route' => '0' ) ) );
	$check( $read() === array( 'trail' => array( 'route' => '0' ) ), 'A first save creates only the edited value, including a zero label.' );
} finally {
	$_POST = array();
	wp_set_current_user( $account );
	remove_filter( 'siteorigin_premium_metabox_form_options', $fields, 88 );
	remove_action( 'updated_post_meta', $observe, 10 );
	wp_delete_post( $id, true );
	$GLOBALS['post'] = $original;
	$_POST           = $previous;
}
WP_CLI::success( sprintf( '%d legacy document checks passed.', $checks ) );
