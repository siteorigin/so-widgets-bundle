<?php
/**
 * Check the WordPress registry, block inserter, form settings and rendering
 * on multiple sites within one request. Run only on a disposable network.
 */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! is_multisite() || ! is_super_admin() || ms_is_switched() || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ) {
	WP_CLI::error( 'Use an isolated loopback network with a super administrator.' );
}

$checks   = 0;
$expect   = static function ( $ok, $message ) use ( &$checks ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$visit    = static function ( $id, callable $operation ) {
	switch_to_blog( $id );
	try {
		return $operation();
	} finally {
		restore_current_blog();
	}
};
$creation = require __DIR__ . '/fixtures/site-creation.php';
$creation( $visit, $expect );
$all        = Catalog::all();
$editor     = $all['editor'][0];
$button     = $all['button'][0];
$global     = 'so_widget_settings[' . $editor . ']';
$instances  = 'widget_sow-editor';
$activation = 'siteorigin_widgets_active';
$original   = array();
foreach ( array( 'date_format', $global, $instances, $activation ) as $key ) {
	$original[ $key ] = get_option( $key, null );
}
$main           = get_current_blog_id();
$network        = get_network();
$part           = strtolower( wp_generate_password( 12, false ) );
$was_installing = wp_installing();
$second         = wpmu_create_blog( $network->domain, trailingslashit( $network->path ) . 'sowb-registry-' . $part . '/', 'Harbour', get_current_user_id(), array(), (int) $network->id );
// wpmu_create_blog() leaves the request marked as installing. Exercise
// the same normal option caching used on subsequent front-end requests.
wp_installing( $was_installing );
$expect( ! is_wp_error( $second ), 'Create the temporary second site.' );
$second        = (int) $second;
$bundle        = SiteOrigin_Widgets_Bundle::single();
$main_enabled  = array( 'button', 'editor', 'post-carousel' );
$other_enabled = array( 'blog', 'editor', 'recent-posts', 'image' );
$set           = static function ( array $enabled ) use ( $activation, $all ) {
	$state = array_fill_keys( array_keys( $all ), false );
	update_option( $activation, array_replace( $state, array_fill_keys( $enabled, true ) ) );
};
$configure     = static function ( $primary ) use ( $global, $instances, $main_enabled, $other_enabled, $set ) {
	update_option( 'date_format', $primary ? 'd.m.Y' : 'm/d/Y' );
	update_option( $global, array( 'autop_default' => $primary ) );
	$item = $primary ? 11 : 7;
	update_option(
		$instances,
		array(
			$item          => array( 'text' => $primary ? 'Clifftop path' : 'Harbour path' ),
			'_multiwidget' => 1,
		)
	);
	$set( $primary ? $main_enabled : $other_enabled );
};
$check         = static function ( $site, array $enabled ) use ( $main, $bundle, $editor, $all, $button, $activation, $expect ) {
	global $wp_widget_factory, $wp_registered_widgets, $wp_registered_widget_controls, $wp_registered_widget_updates;
	$expect( get_current_blog_id() === $site, 'Check the intended site.' );
	$manager  = SiteOrigin_Widgets_Widget_Manager::single();
	$active   = $bundle->get_active_widgets();
	$enrolled = $manager->get_registered_widgets();
	$registry = WP_Block_Type_Registry::get_instance();
	$raw      = get_option( $activation );
	$position = 0;
	foreach ( $all as $slug => $item ) {
		list( $class, $id ) = $item;
		$needed             = in_array( $slug, $enabled, true );
		$expect( $needed === ! empty( $active[ $slug ] ), 'Active option for ' . $slug );
		$expect( $needed === isset( $wp_widget_factory->widgets[ $class ] ), 'WordPress factory membership for ' . $slug );
		$expect( $needed === isset( $enrolled[ $id ] ), 'Public manager membership for ' . $slug );
		$expect( $needed === isset( $wp_registered_widget_updates[ $id ] ), 'Update callback for ' . $slug );
		$block = $registry->get_registered( Catalog::block( $class ) );
		$expect( $block && $needed === $block->supports['inserter'], 'Editor inserter for ' . $slug );
		if ( $needed ) {
			$widget = $wp_widget_factory->widgets[ $class ];
			$expect( $widget === $manager->get_widget_instance( $class ) && $widget === $wp_registered_widget_updates[ $id ]['callback'][0], 'Single installed instance for ' . $slug );
			$expect( true === $enrolled[ $id ]->registered && $class === $manager->get_class_from_path( $manager->get_plugin_path( $id ) ), 'Manager file and class for ' . $slug );
		}
		++$position;
	}
	$expect( 28 === $position, 'Check all built-in widget types.' );
	$available = SiteOrigin_Widgets_Abilities::single()->get_active_widgets();
	$expect( $enabled && count( array_intersect( array_keys( $all ), wp_list_pluck( $available, 'id' ) ) ) === count( $enabled ) && ! array_diff( $enabled, wp_list_pluck( $available, 'id' ) ), 'The public discovery API uses the current site.' );
	$primary = $main === $site;
	$current = $primary ? 11 : 7;
	$stale   = $primary ? 7 : 11;
	$label   = $primary ? 'Clifftop path' : 'Harbour path';
	$widget  = $manager->get_widget_instance( $editor );
	$expect( $widget === Catalog::widget( 'editor' ) && $widget === Catalog::widget( 'sow-editor' ), 'The slug, ID and class select the same active widget.' );
	$fields = Assets::publicFields( $widget->form_options(), $widget );
	$expect( $primary === $fields['autop']['default'], 'The site controls Editor automatic paragraphs.' );
	$dates = Catalog::widget( 'recent-posts' )->form_options()['recent_settings']['fields']['date_output_format'];
	$expect( ( $primary ? 'd.m.Y' : 'm/d/Y' ) === $dates['default'], 'The local date choice also works for a disabled widget.' );
	$name = 'sow-editor-' . $current;
	foreach ( array( $wp_registered_widgets, $wp_registered_widget_controls ) as $callbacks ) {
		$expect( $widget === ( $callbacks[ $name ]['callback'][0] ?? null ), 'Only the current instance appears in the sidebar and editor.' );
		$expect( ! isset( $callbacks[ 'sow-editor-' . $stale ] ) && ! isset( $callbacks['sow-editor-1'] ), 'No controls from a different site or a temporary placeholder.' );
	}
	$render = $wp_registered_widgets[ $name ];
	$form   = $wp_registered_widget_controls[ $name ];
	ob_start();
	try {
		call_user_func( $render['callback'], array( 'widget_id' => $name ), $render['params'][0] );
		$html = ob_get_contents();
		ob_clean();
		call_user_func( $form['callback'], $form['params'][0] );
		$input = ob_get_contents();
	} finally {
		ob_end_clean();
	}
	$expect( false !== strpos( $html, $label ), 'The front-end callback reads the correct settings.' );
	$expect( false !== strpos( $input, $label ) && false !== strpos( $input, 'widget-sow-editor[' . $current . '][_sow_data]' ), 'The form callback uses the correct item and values.' );
	if ( ms_is_switched() ) {
		$tag = new WP_HTML_Tag_Processor( $input );
		$expect( $tag->next_tag( 'DIV' ), 'A switched form has a widget mount.' );
		$schema = json_decode( $tag->get_attribute( 'data-sow-schema' ), true );
		$expect( $primary === $schema['autop']['default'], 'React receives the switched schema even if the outer editor already loaded its fields.' );
	}
	$images = wp_get_additional_image_sizes();
	foreach ( array(
		'sow-carousel-default'   => 'post-carousel',
		'sow-recent-post'        => 'recent-posts',
		'sow-blog-portfolio'     => 'blog',
		'sow-blog-grid'          => 'blog',
		'sow-blog-alternate'     => 'blog',
		'sow-blog-crops-network' => 'blog',
	) as $image => $slug ) {
		$expect( in_array( $slug, $enabled, true ) === isset( $images[ $image ] ), 'The current site controls the ' . $image . ' crop.' );
	}
	foreach ( array( Catalog::block( $button ), 'sowb/widget-block' ) as $tag ) {
		$body = get_comment_delimited_block_content(
			$tag,
			array(
				'widgetClass' => $button,
				'widgetData'  => array( 'text' => 'Saved signpost' ),
			),
			''
		);
		$expect( false !== strpos( do_blocks( $body ), 'Saved signpost' ), 'Existing content remains visible with a disabled widget.' );
	}
	$expect( $raw === get_option( $activation ), 'Rendering may not change widget preferences.' );
	$expect( in_array( 'button', $enabled, true ) === isset( $wp_widget_factory->widgets[ $button ] ), 'Loading a saved block keeps the current registry intact.' );
};
$writes        = array();
$observe       = static function ( $name ) use ( &$writes ) {
	if ( 0 === strpos( $name, 'widget_sow-' ) || 'siteorigin_widgets_active' === $name ) {
		$writes[] = $name;
	}
};
$hooks         = array( 'added_option', 'updated_option', 'deleted_option' );
$sizes         = static function ( $sizes ) use ( $main ) {
	$sizes['crops-network'] = array( get_current_blog_id() === $main ? 535 : 645, 200 );
	return $sizes;
};
$glyphs        = static function ( $icons ) use ( $main ) {
	$icons['local-pier'] = get_current_blog_id() === $main ? '&#x2605;' : '&#x25b2;';
	return $icons;
};
$check_icon    = static function () use ( $expect, $main ) {
	$primary = get_current_blog_id() === $main;
	$expect( false !== strpos( siteorigin_widget_get_icon( 'genericons-local-pier' ), $primary ? '★' : '▲' ), 'Use glyphs configured for the current site on the front end.' );
	$table = SiteOrigin\Widgets\Icons::editor()['iconLibraries'];
	$expect( ( $table['genericons']['local-pier'] ?? '' ) === ( $primary ? '&#x2605;' : '&#x25b2;' ), 'Use the same site-specific icon table in the picker.' );
};
add_filter( 'siteorigin_widgets_icons_genericons', $glyphs, 21 );
add_filter( 'siteorigin_widgets_blog_image_sizes', $sizes );
try {
	$check_icon();
	$visit( $second, $check_icon );
	$check_icon();
	$configure( true );
	$check( $main, $main_enabled );
	$outer = Catalog::widget( $editor );
	$outer->_set( 87 );
	$outer->updated = true;
	$visit(
		$second,
		static function () use ( $second, $other_enabled, $configure, $check, $set, $expect, $bundle, $editor, $outer, $instances, $global ) {
			global $wp_registered_widgets, $wp_registered_widget_controls;
			$configure( false );
			$widget = Catalog::widget( $editor );
			$expect( $widget !== $outer && ! $widget->updated && 87 !== $widget->number, 'Mutable request state belongs to the outer widget only.' );
			$expect( 645 === wp_get_additional_image_sizes()['sow-blog-crops-network']['width'], 'A filtered crop belongs to the secondary site.' );
			$prior = get_option( $instances );
			$widget->_set( 43 );
			update_option(
				$instances,
				array(
					13             => array( 'text' => 'Harbour rocks' ),
					'_multiwidget' => 1,
				)
			);
			$expect( 43 === $widget->number && 'sow-editor-43' === $widget->id, 'A settings update keeps the currently executing control intact.' );
			$expect( isset( $wp_registered_widgets['sow-editor-13'], $wp_registered_widget_controls['sow-editor-13'] ) && ! isset( $wp_registered_widgets['sow-editor-7'] ), 'A new instance replaces the earlier control.' );
			update_option( $instances, array( 'text' => 'First generation' ) );
			$expect( isset( $wp_registered_widgets['sow-editor-2'], $wp_registered_widget_controls['sow-editor-2'] ) && 'First generation' === get_option( $instances )['text'], 'A legacy single instance is accessible without eagerly converting its settings.' );
			delete_option( $instances );
			$expect( isset( $wp_registered_widget_controls['sow-editor-1'] ) && ! isset( $wp_registered_widgets['sow-editor-2'] ) && false === get_option( $instances ), 'Deleting the option restores an empty template without creating an option.' );
			update_option( $instances, $prior );
			update_option( $global, array( 'autop_default' => true ) );
			$expect( $widget->form_options()['autop']['default'], 'Local settings take effect between editor calls.' );
			update_option( $global, array( 'autop_default' => false ) );
			$check( $second, $other_enabled );
			$set( array( 'editor', 'post-carousel' ) );
			$check( $second, array( 'editor', 'post-carousel' ) );
			$set( $other_enabled );
			$check( $second, $other_enabled );
			$expect( $bundle->activate_widget( 'button' ), 'Activate a widget in the switched site.' );
			$check( $second, array_merge( $other_enabled, array( 'button' ) ) );
			$expect( $bundle->deactivate_widget( 'button' ), 'Deactivate it there again.' );
			$check( $second, $other_enabled );
		}
	);
	$expect( $outer === Catalog::widget( $editor ) && 87 === $outer->number && $outer->updated, 'Returning to the caller restores the same widget and update guard.' );
	$outer->updated = false;
	$check( $main, $main_enabled );
	$set( array( 'editor', 'blog' ) );
	$expect( 535 === wp_get_additional_image_sizes()['sow-blog-crops-network']['width'], 'The same crop has a local definition on the primary site.' );
	$check( $main, array( 'editor', 'blog' ) );
	$set( $main_enabled );
	$check( $main, $main_enabled );
	foreach ( $hooks as $event ) {
		add_action( $event, $observe );
	}
	$visit(
		$second,
		static function () use ( $visit, $main, $second, $main_enabled, $other_enabled, $check ) {
			$check( $second, $other_enabled );
			$visit(
				$main,
				static function () use ( $main, $main_enabled, $check ) {
					$check( $main, $main_enabled );
				}
			);
			$check( $second, $other_enabled );
		}
	);
	$check( $main, $main_enabled );
	$expect( ! $writes, 'Visiting sites and rendering widgets must not create widget options.' );
	// A network theme can own an otherwise familiar size name.
	add_image_size( 'sow-recent-post', 443, 217, false );
	try {
		$size = $visit(
			$second,
			static function () {
				return wp_get_additional_image_sizes()['sow-recent-post']['width'];
			}
		);
		$expect( 443 === $size && 443 === wp_get_additional_image_sizes()['sow-recent-post']['width'], 'Keep a custom image size owned by a theme.' );
	} finally {
		remove_image_size( 'sow-recent-post' );
	}
} finally {
	foreach ( $hooks as $event ) {
		remove_action( $event, $observe );
	}
	while ( ms_is_switched() ) {
		restore_current_blog();
	}
	remove_filter( 'siteorigin_widgets_blog_image_sizes', $sizes );
	remove_filter( 'siteorigin_widgets_icons_genericons', $glyphs, 21 );
	foreach ( $original as $key => $value ) {
		if ( null === $value ) {
			delete_option( $key );
		} else {
			update_option( $key, $value );
		}
	}
	wp_delete_site( $second );
}
WP_CLI::success( $checks . ' multisite registration, rendering and form checks.' );
