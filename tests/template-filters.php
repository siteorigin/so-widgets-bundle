<?php
/**
 * Template data read and changed by themes and add-ons. Run as a local
 * WordPress test user to exercise both author and visitor presentations.
 */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Icons;
use SiteOrigin\Widgets\Responsive;

defined( 'WP_CLI' ) && WP_CLI || exit;

$total     = 0;
$expect    = static function ( $ok, $description ) use ( &$total ) {
	if ( ! $ok ) {
		throw new RuntimeException( $description );
	}
	++$total;
};
$examples  = require __DIR__ . '/examples.php';
$variables = static function ( $widget, $input ) {
	return $widget->get_template_variables( $widget->add_defaults( $widget->form_options(), $input ), array() );
};
$render    = static function ( $widget, $input, array $patch, string $mode = 'legacy', bool $portable = false ) use ( $expect ) {
	$filter    = 'siteorigin_widgets_template_variables_' . $widget->id_base;
	$called    = 0;
	$intercept = static function ( $current, $instance, $args, $source ) use ( $patch, $widget, $expect, &$called ) {
		$expect( $source === $widget && is_array( $instance ) && is_array( $args ), 'Filters receive their widget and input.' );
		++$called;
		return array_replace( $current, $patch );
	};
	$style     = static function () use ( $mode ) {
		return $mode;
	};
	add_filter( 'siteorigin_css_mode', $style, 99 );
	add_filter( $filter, $intercept, 999, 4 );
	try {
		$output = $widget->html( $input, array( 'sow_author' => get_current_user_id() ), $portable );
		$expect( 1 === $called, $widget->id_base . ' calls the public variable hook once.' );
		return $output;
	} finally {
		remove_filter( $filter, $intercept, 999 );
		remove_filter( 'siteorigin_css_mode', $style, 99 );
	}
};

$disclosure = Catalog::widget( 'accordion' );
$input      = $examples['sow-accordion'];
$plain      = $variables( $disclosure, $input );
$expect( 'div' === $plain['title_tag'] && 2 === $plain['title_level'] && ! $plain['title_has_native_heading'], 'Plain panel labels retain level two semantics.' );
$explicit                      = $input;
$explicit['design']['heading'] = array(
	'title_tag'  => 'h5',
	'icon_open'  => 'ionicons-star',
	'icon_close' => 'ionicons-close',
);
$headings                      = $variables( $disclosure, $explicit );
$expect( 5 === $headings['title_level'] && $headings['title_has_native_heading'], 'The selected level is distinct from a plain label.' );
$expect( 'ionicons-star' === $headings['icon_open'] && 'ionicons-close' === $headings['icon_close'], 'Panel add-ons can read selected icon names.' );

$author              = Catalog::widget( 'author-box' );
$profile             = $examples['sow-author-box'];
$profile['settings'] = array(
	'avatar'         => true,
	'link_avatar'    => true,
	'link_name'      => true,
	'author_bio'     => true,
	'link_all_posts' => true,
);
$profile['design']   = array(
	'avatar' => array( 'size' => 64 ),
	'name'   => array( 'tag' => 'h3' ),
);
$view                = $variables( $author, $profile );
$expect( $view['show_avatar'] && $view['link_avatar'] && $view['link_name'] && $view['author_bio'] && $view['link_all_posts'], 'All author switches reach the template.' );
$expect( '64px' === $view['avatar_image_size'] && 'h3' === $view['title_tag'], 'Author templates include the avatar unit and heading.' );
$expect( $view['responsive_breakpoint'] === Responsive::size( $author->get_global_settings( 'responsive_breakpoint' ) ), 'An author template sees the site breakpoint.' );
$avatar                     = static function ( $unused, $user, $settings ) {
	return '<img class="demo-avatar" width="' . absint( $settings['width'] ) . '" alt="">';
};
$features                   = Catalog::widget( 'features' );
$columns                    = $examples['sow-features'];
$columns['per_row']         = 3;
$columns['feature_spacing'] = '12px 35px';
$view                       = $variables( $features, $columns );
$expect( 'calc(33.333% - 35px)' === $view['feature_width'], 'Feature width includes the horizontal part of a two-axis gap.' );
add_filter( 'pre_get_avatar', $avatar, PHP_INT_MAX, 3 );
try {
	foreach ( array( 'legacy', 'modern' ) as $mode ) {
		$patch = array(
			'title_level' => 4,
			'icon_open'   => 'ionicons-star',
			'icon_close'  => 'ionicons-close',
		);
		$panel = $render( $disclosure, $input, $patch, $mode );
		$expect( false !== strpos( $panel, 'role="heading" aria-level="4"' ), 'A non-native title gets the filtered level.' );
		$expect( false !== strpos( $panel, Icons::render( 'ionicons-star' ) ) && false !== strpos( $panel, Icons::render( 'ionicons-close' ) ), 'Both filtered glyphs reach the live disclosure.' );
		$native = $render( $disclosure, $input, array( 'title_tag' => 'h3' ), $mode );
		$expect( false !== strpos( $native, '<h3 class="sow-accordion-title"' ) && false === strpos( $native, 'aria-level=' ), 'Do not add a second heading role to a native heading.' );
		$static = $render( $disclosure, $input, $patch, $mode, true );
		$expect( false === strpos( $static, 'data-sow-icon' ) && false === strpos( $static, 'sow-accordion-open-close-button' ), 'A portable copy omits decorative controls.' );
		$strip = array(
			'title_tag'             => 'h2',
			'responsive_breakpoint' => '640px',
			'avatar_image_size'     => '47px',
			'link_avatar'           => false,
			'link_name'             => false,
			'link_all_posts'        => false,
			'author_bio'            => false,
		);
		$card  = $render( $author, $profile, $strip, $mode );
		$expect( false !== strpos( $card, 'sow-author-box-breakpoint-640px' ) && false !== strpos( $card, '<h2 class="sow-author-box-title"' ), 'Author display uses the filtered breakpoint and heading.' );
		$expect( false !== strpos( $card, 'width="47"' ) && false === strpos( $card, 'sow-author-box-bio' ) && false === strpos( $card, 'sow-author-box-author' ), 'Size, biography and links can be changed independently.' );
		$without = $render( $author, $profile, array( 'show_avatar' => false ), $mode );
		$expect( false === strpos( $without, 'sow-author-box-avatar' ), 'An extension can suppress the avatar.' );
		$type = $render(
			$features,
			$columns,
			array(
				'tag'           => 'h6',
				'feature_width' => '42%',
			),
			$mode
		);
		$expect( false !== strpos( $type, '<h6 class="sow-features-feature-title"' ) && false !== strpos( $type, '--sow-feature-override:42%' ), 'A theme can choose a feature heading and width.' );
		$default = $render( $features, $columns, array(), $mode );
		$expect( false === strpos( $default, '--sow-feature-override' ), 'Unfiltered feature rows retain their normal responsive layout.' );
	}
} finally {
	remove_filter( 'pre_get_avatar', $avatar, PHP_INT_MAX );
}

WP_CLI::success( $total . ' template filter checks passed.' );
