<?php
/**
 * Saved-copy preparation and recovery on an isolated WordPress site.
 * A few direct fixture writes represent historical bytes before save filters.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Rollback;
use SiteOrigin\Widgets\SavedCopies;
use SiteOrigin\Widgets\SavedCopiesTools;
use SiteOrigin\Widgets\ShortcodeReview;

defined( 'WP_CLI' ) && WP_CLI || exit;

if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Run as an administrator on a disposable local site.' );
}
$existing = get_option( 'widget_block', null );
if ( get_option( SavedCopies::AREA ) || get_option( Rollback::AREA ) || ( null !== $existing && ( ! is_array( $existing ) || false !== strpos( wp_json_encode( $existing, JSON_UNESCAPED_SLASHES ), 'wp:sowb/' ) ) ) ) {
	WP_CLI::error( 'Use a clean site without existing SiteOrigin block widgets or snapshots.' );
}

$count   = 0;
$check   = static function ( $value, string $label ) use ( &$count ) {
	if ( ! $value ) {
		throw new RuntimeException( $label );
	}
	++$count;
};
$error   = static function ( $value, string $suffix ) use ( $check ) {
	$check( is_wp_error( $value ) && SavedCopies::ERROR . $suffix === $value->get_error_code(), 'Expected ' . $suffix );
};
$author  = get_current_user_id();
$class   = Catalog::all()['button'][0];
$name    = Catalog::block( $class );
$attrs   = array(
	'widgetClass'  => $class,
	'widgetData'   => array(
		'text'   => 'Trail & lakeside 小径',
		'url'    => '/coast?view=sand&day=1',
		'custom' => array(
			'empty' => (object) array(),
			'list'  => array(),
			'key'   => (object) array( '0' => false ),
			'data'  => 'C:\route\folder',
		),
	),
	'anchor'       => 'lake',
	'widgetMarkup' => '<span>Stale copy</span>',
	'widgetIcons'  => array( 'old' ),
	'custom'       => (object) array(),
);
$json    = serialize_block_attributes( $attrs );
$one     = "<!--\n\twp:$name\r\n$json\n /-->";
$two     = '<!--  wp:' . Blocks::LEGACY . "  $json  -->\r\n<!--\t/wp:" . Blocks::LEGACY . ' -->';
$native  = "<!-- wp:paragraph -->\r\n<p>Over the bridge.</p>\n<!-- /wp:paragraph -->";
$layout  = '<!-- wp:siteorigin-panels/layout-block {"panelsData":{}, "custom":{"0":true}} /-->';
$body    = get_comment_delimited_block_content( $name, $attrs, '<p>Hand made</p>' );
$unknown = get_comment_delimited_block_content( Blocks::LEGACY, array( 'widgetClass' => 'Other_Addon_Widget' ) + $attrs, '' );
$group   = "<!--\twp:group\n{\"siteoriginPremium\":{\"disable_logged_out\":true}} -->\n" . $one . $native . '<!-- /wp:group -->';
$prefix  = "<!-- wp:group -->\n<div class=\"wp-block-group\">" . $native . "\r\n";
$middle  = "\r\n" . $layout . "\n\n" . $group . "\r\n";
$end     = "\n" . $body . "\n" . $unknown . "\n</div>\n<!-- /wp:group -->\r\n";
$source  = $prefix . $one . $middle . $two . $end;
$pages   = array();
$user    = 0;
$areas   = false;
$get     = $_GET;
$set     = static function ( $id, $values ) {
	global $wpdb;
	$wpdb->update( $wpdb->posts, $values, array( 'ID' => $id ) );
	clean_post_cache( $id );
};
$read    = static function ( $id ) {
	return get_post_field( 'post_content', $id, 'raw' );
};
$seed    = static function ( $id, $source ) use ( $set ) {
	$set( $id, array( 'post_content' => $source ) );
};
$create  = static function ( $source ) use ( &$pages, $seed, $check ) {
	$id = wp_insert_post(
		array(
			'post_title'  => 'Saved copies review',
			'post_type'   => 'page',
			'post_status' => 'publish',
		)
	);
	$check( $id > 0, 'Create a disposable document.' );
	$pages[] = $id;
	$seed( $id, $source );
	return $id;
};
try {
	$id       = $create( $source );
	$other    = $create( $one );
	$known    = get_post_meta( $id, 'panels_data', true );
	$versions = count( wp_get_post_revisions( $id ) );
	$calls    = 0;
	$writes   = array();
	$render   = static function ( $value ) use ( &$calls ) {
		++$calls;
		return $value;
	};
	$record   = static function ( $key ) use ( &$writes ) {
		$writes[] = $key;
	};
	$hooks    = array( 'siteorigin_widgets_instance_sow-button', 'siteorigin_widgets_template_html_sow-button' );
	$options  = array( 'added_option', 'updated_option', 'deleted_option' );
	foreach ( $hooks as $hook ) {
		add_filter( $hook, $render );
	}
	foreach ( $options as $hook ) {
		add_action( $hook, $record );
	}
	try {
		$batch = SavedCopies::batch( $id - 1, 1 );
		$check( array( $id ) === $batch['items'] && $id === $batch['next_after'], 'The cursor includes each document once.' );
		$check( array( $other ) === SavedCopies::batch( $batch['next_after'], 1 )['items'], 'Continue a read-only review.' );
		$plan = SavedCopies::result( $id );
		$check( 2 === $plan['changed'] && 2 === $plan['skipped'] && ! $plan['applied'], 'Only missing built-in copies are eligible.' );
		$check( 1 === $plan['stats']['present'] && 1 === $plan['stats']['protected'] && 1 === $plan['stats']['unsupported'], 'Existing, protected and unknown entries are separate.' );
		$_GET = array( 'post_id' => $id );
		ob_start();
		SavedCopiesTools::page();
		$ui   = ob_get_clean();
		$_GET = $get;
		$check( false !== strpos( $ui, $plan['check'] ) && false !== strpos( $ui, 'name="_sowb_' . $id . '"' ), 'Only a reviewed target receives its form and nonce.' );
		$check( false === strpos( $ui, 'lakeside' ) && false === strpos( $ui, 'Stale copy' ), 'Review shows counts without exposing stored widget values.' );
		$check( ! $calls && ! $writes, 'A review cannot invoke render hooks or update options.' );
		$check( ! metadata_exists( 'post', $id, SavedCopies::META ) && $versions === count( wp_get_post_revisions( $id ) ) && $read( $id ) === $source, 'Review makes no snapshot, write or revision.' );
	} finally {
		foreach ( $hooks as $hook ) {
			remove_filter( $hook, $render );
		}
		foreach ( $options as $hook ) {
			remove_action( $hook, $record );
		}
	}
	foreach ( array(
		array( 'siteoriginPremium' => array( 'toggle_scheduling_toggle_date_to' => '2050-01-15' ) ),
		array(
			'siteoriginPremium' => array(
				'toggle_user_role' => array(
					'enabled' => 1,
					'roles'   => array( 'editor' ),
				),
			),
		),
		array( 'widgetData' => array( 'text' => '[toggle_visibility]Private[/toggle_visibility]' ) ),
		array( 'widgetData' => array( 'content_layout' => '{"widgets":[{"panels_info":{"style":{"disable_logged_in":true}}}]}' ) ),
	) as $restriction ) {
		$leaf   = get_comment_delimited_block_content( $name, $restriction + $attrs, '' );
		$review = SavedCopies::inspect( $leaf, $id, $author, true );
		$check( $leaf === $review['content'] && 1 === $review['stats']['protected'], 'Omit a restricted entry.' );
	}
	$paired = '[toggle_visibility role="reader"]' . $native . $one . '[/toggle_visibility]';
	$review = SavedCopies::inspect( $paired . $two, $id, $author, true );
	$check( 0 === strpos( $review['content'], $paired ) && 1 === $review['stats']['protected'] && 1 === $review['changed'], 'Preserve a shortcode range and copy only the public sibling.' );
	$check( 1 === substr_count( Blocks::rewrite( $paired . $two, $paired . $two ), 'sowFallbackHash' ), 'Ordinary saves also honor shortcode ranges.' );
	foreach ( array(
		$prefix . $one,
		$prefix . $one . '<!-- /wp:columns -->',
		str_replace( $class, 'SiteOrigin_Widget_Image_Widget', $one ),
		get_comment_delimited_block_content( 'core/code', array(), $one ),
		get_comment_delimited_block_content( 'siteorigin-panels/layout-block', array(), $one ),
		$body,
	) as $document ) {
		$check( $document === SavedCopies::inspect( $document, $id, $author, true )['content'], 'Preserve incomplete, foreign or existing content.' );
	}

	wp_set_current_user( 0 );
	$error( SavedCopies::result( $id, false, true ), 'permission' );
	$error( SavedCopies::result( 'widgets', false, true ), 'permission' );
	$check( array() === SavedCopies::batch( 0, 5 )['items'], 'Review requires admin access.' );
	wp_set_current_user( $author );
	$check( $id === SavedCopies::targetId( (string) $id ) && PHP_INT_MAX === SavedCopies::targetId( (string) PHP_INT_MAX ), 'Accept canonical decimal document IDs up to the platform limit.' );
	foreach ( array( array( $id ), true, (float) $id, -$id, 0, '0' . $id, $id . 'x', (string) PHP_INT_MAX . '0' ) as $invalid ) {
		$error( SavedCopies::result( $invalid, false, true ), 'permission' );
	}
	$error( SavedCopies::result( $id, true, true ), 'missing' );
	$set( $other, array( 'post_password' => 'fixture' ) );
	$check( 1 === SavedCopies::result( $other )['stats']['protected'], 'Password-protected pages are withheld.' );
	$set( $other, array( 'post_password' => '' ) );
	$before = SavedCopies::result( $other );
	update_post_meta(
		$other,
		'siteorigin_premium_meta',
		array(
			'toggle_visibility' => array(
				'target' => 'content',
				'action' => 'hide',
			),
		)
	);
	$error( SavedCopies::result( $other, false, true, $before['check'] ), 'stale' );
	$check( ! SavedCopies::result( $other, false, true )['applied'], 'A document policy can make a copy ineligible independently of the content.' );
	delete_post_meta( $other, 'siteorigin_premium_meta' );
	$seed( $other, $one . $native );
	$error( SavedCopies::result( $other, false, true, $before['check'] ), 'stale' );
	$user = wp_insert_user(
		array(
			'user_login' => 'copy-test-' . wp_generate_uuid4(),
			'user_pass'  => wp_generate_password(),
			'role'       => 'editor',
		)
	);
	$check( is_int( $user ), 'Create a temporary editor for the lock checks.' );
	update_post_meta( $id, '_edit_lock', time() . ':' . $user );
	$error( SavedCopies::result( $id, false, true ), 'locked' );
	delete_post_meta( $id, '_edit_lock' );
	$race = static function ( $meta_id, $target, $key ) use ( $id, $source, $seed ) {
		if ( SavedCopies::META === $key && $id === (int) $target ) {
			$seed( $id, $source . 'newer' );
		}
	};
	add_action( 'added_post_meta', $race, 10, 3 );
	try {
		$error( SavedCopies::result( $id, false, true, $plan['check'] ), 'changed' );
	} finally {
		remove_action( 'added_post_meta', $race );
	}
	$check( ! metadata_exists( 'post', $id, SavedCopies::META ) && $read( $id ) === $source . 'newer', 'A racing edit survives, without a misleading snapshot.' );
	$seed( $id, $source );
	$done = SavedCopies::result( $id, false, true, $plan['check'] );
	$check( ! is_wp_error( $done ) && $done['applied'] && 2 === $done['changed'], 'Only the two reviewed widgets change.' );
	$now = $read( $id );
	$check( 0 === strpos( $now, $prefix ) && false !== strpos( $now, $middle ) && $end === substr( $now, -strlen( $end ) ), 'Adjacent core and Page Builder bytes, existing content, whitespace and restricted blocks survive.' );
	$check( 2 === substr_count( $now, 'sowFallbackHash' ) && 2 === substr_count( $now, 'lakeside 小径</' ), 'Both block names get a readable copy.' );
	$check( substr_count( $now, '"empty":{},"list":[],"key":{"0":false}' ) === substr_count( $source, '"empty":{},"list":[],"key":{"0":false}' ), 'Nested object and list types stay intact.' );
	$check( get_post_meta( $id, SavedCopies::META, true )['original'] === $source && get_post_meta( $id, 'panels_data', true ) === $known, 'The private snapshot is exact, secondary sources unchanged.' );
	$check( ! current_user_can( 'edit_post_meta', $id, SavedCopies::META ), 'The custom-fields panel cannot edit recovery records.' );
	$check( ! SavedCopies::result( $id, false, true )['applied'] && $read( $id ) === $now, 'Repeating the tool cannot overwrite an existing copy.' );
	$check( Rollback::result( $id, false, true )['applied'], 'Prepare a separate downgrade snapshot.' );
	$error( SavedCopies::result( $id, true, true ), 'edited' );
	$check( Rollback::result( $id, true, true )['applied'] && $read( $id ) === $now, 'Restore the later transaction first.' );
	$seed( $id, $now . $two );
	$error( SavedCopies::result( $id, true, true ), 'edited' );
	$error( SavedCopies::result( $id, false, true ), 'exists' );
	$seed( $id, $now );
	$restore = SavedCopies::result( $id, true );
	$check( ! $restore['applied'] && $read( $id ) === $now && in_array( $id, SavedCopies::batch( $id - 1, 1, true )['items'], true ), 'Restore discovery is read-only.' );
	$check( SavedCopies::result( $id, true, true, $restore['check'] )['applied'] && $read( $id ) === $source && ! metadata_exists( 'post', $id, SavedCopies::META ), 'Restore the exact original source and consume the snapshot.' );

	// The deactivation review must not pass old shortcode parameters into
	// any renderer, output, title, saved snapshot, or UI action field.
	$marker    = 'sowb-synthetic-example';
	$code      = '[siteorigin_widget_vc so_widget_data="' . $marker . '" /]';
	$first     = $create( $code );
	$blocked   = $create( $code );
	$example   = $create( '[siteorigin_widget_vc]' );
	$excerpt   = $create( 'Plain text' );
	$discarded = $create( $code );
	$set( $first, array( 'post_title' => $marker ) );
	$set( $discarded, array( 'post_status' => 'trash' ) );
	$set( $excerpt, array( 'post_excerpt' => $code ) );
	$deny  = static function ( $required, $requested, $acting, $args ) use ( $blocked ) {
		return 'edit_post' === $requested && $blocked === ( $args[0] ?? 0 ) ? array( 'do_not_allow' ) : $required;
	};
	$seen  = 0;
	$watch = static function ( $value, $tag ) use ( &$seen ) {
		if ( 'siteorigin_widget_vc' === $tag ) {
			++$seen;
		}
		return $value;
	};
	add_filter( 'map_meta_cap', $deny, 90, 4 );
	add_filter( 'pre_do_shortcode_tag', $watch, 10, 2 );
	try {
		$_GET  = array(
			'shortcodes' => '1',
			'after'      => (string) ( $first - 1 ),
		);
		$batch = ShortcodeReview::batch( $first - 1, 1 );
		$check( array( $first ) === $batch['items'] && $first === $batch['next_after'], 'Limit the shortcode review and retain its cursor.' );
		$batch = ShortcodeReview::batch( $first );
		$check( array( $excerpt ) === $batch['items'] && null === $batch['next_after'], 'Include excerpts and exclude denied documents, empty examples and trash.' );
		ob_start();
		SavedCopiesTools::page();
		$output = ob_get_clean();
		$check( false !== strpos( $output, '#' . $first ) && false !== strpos( $output, '#' . $excerpt ), 'Review both kinds of eligible shortcode documents.' );
		$check( false === strpos( $output, '#' . $blocked ) && false === strpos( $output, $marker ) && false === strpos( $output, '<form' ), 'Omit denied IDs, settings, titles and actions.' );
		$check( ! $seen && $code === $read( $first ) && ! metadata_exists( 'post', $first, SavedCopies::META ), 'The shortcode review never executes or edits a document.' );
		wp_set_current_user( 0 );
		$check( is_wp_error( ShortcodeReview::batch( $first - 1 ) ), 'The shortcode index requires an administrator.' );
		ob_start();
		SavedCopiesTools::page();
		ShortcodeReview::page( $first - 1 );
		$check( '' === ob_get_clean(), 'No public output from either shortcode review entry point.' );
	} finally {
		wp_set_current_user( $author );
		remove_filter( 'map_meta_cap', $deny, 90 );
		remove_filter( 'pre_do_shortcode_tag', $watch );
		$_GET = $get;
	}

	$areas                 = true;
	$items                 = (array) $existing;
	$items[]               = array(
		'content' => $two,
		'other'   => true,
	);
	$items[]               = array( 'content' => $native . $group );
	$items['_multiwidget'] = 1;
	remove_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18 );
	update_option( 'widget_block', $items );
	add_filter( 'pre_update_option_widget_block', array( Blocks::class, 'saveArea' ), 18, 2 );
	$areas_before = get_option( 'widget_block' );
	$plan         = SavedCopies::result( 'widgets' );
	$check( 1 === $plan['changed'] && 1 === $plan['stats']['protected'] && ! get_option( SavedCopies::AREA ), 'Widget-area review skips protected content.' );
	$check( SavedCopies::result( 'widgets', false, true, $plan['check'] )['applied'] && ! isset( wp_load_alloptions()[ SavedCopies::AREA ] ), 'Widget-area snapshots are non-autoloading.' );
	$check( in_array( array( 'content' => $native . $group ), get_option( 'widget_block' ), true ), 'Unrelated sidebar data remains untouched.' );
	$check( SavedCopies::result( 'widgets', true, true )['applied'] && $areas_before === get_option( 'widget_block' ) && ! get_option( SavedCopies::AREA ), 'Restore widget areas exactly.' );
} finally {
	$_GET = $get;
	wp_set_current_user( $author );
	if ( $areas ) {
		delete_option( SavedCopies::AREA );
		if ( null === $existing ) {
			delete_option( 'widget_block' );
		} else {
			update_option( 'widget_block', $existing );
		}
	}
	foreach ( $pages as $id ) {
		wp_delete_post( $id, true );
	}
	if ( $user && is_int( $user ) ) {
		if ( ! function_exists( 'wp_delete_user' ) ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
		}
		wp_delete_user( $user );
	}
}
WP_CLI::success( $count . ' saved-copy checks passed.' );
