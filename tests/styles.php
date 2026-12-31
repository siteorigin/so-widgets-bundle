<?php
/** Verify frontend asset selection from a fresh CLI request. No content is written. */
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;
$checks   = 0;
$expect   = static function ( $valid, $message ) use ( &$checks ) {
	if ( ! $valid ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
$selected = static function () {
	return array_values(
		array_filter(
			wp_styles()->queue,
			static function ( $handle ) {
				return strpos( $handle, 'sowb-' ) === 0;
			}
		)
	);
};
require __DIR__ . '/fixtures/visitor-scripts.php';
$styles = wp_styles();
$saved  = clone $styles;
$button = Catalog::widget( 'button' );
$editor = Catalog::widget( 'editor' );
$plain  = array(
	'url'  => '/walk/',
	'text' => 'Trail guide',
);
$icon   = $plain + array( 'button_icon' => array( 'icon_selected' => 'fontawesome-sow-fas-image' ) );
try {
	$expect( $selected() === array(), 'An ordinary page has no bundle CSS.' );
	$button->html( $icon, array(), true );
	$expect( $selected() === array(), 'Saving a static copy cannot load visual styles.' );
	$editor->html( array( 'text' => 'Welcome' ) );
	$expect( $selected() === array( 'sowb-front' ), 'Only responsive base styles are necessary for text.' );
	for ( $i = 0; $i < 10; ++$i ) {
		$button->html( $plain );
		$editor->html( array( 'text' => 'Welcome' ) );
	}
	$expect( $selected() === array( 'sowb-front', 'sowb-front-button' ), 'Repeated button and text widgets use just two style handles.' );
	$expect( ! wp_script_is( 'sowb-front' ), 'Static buttons and text need no script.' );
	$bytes = 0;
	foreach ( $selected() as $handle ) {
		$bytes += wp_filesize( $styles->get_data( $handle, 'path' ) );
	}
	$expect( $bytes > 0 && $bytes <= 3000, 'Small pages must stay within the historical 3 KB stylesheet budget.' );
	ob_start();
	wp_print_styles( $selected() );
	$head = ob_get_clean();
	$expect( strpos( $head, 'front-button.css' ) !== false && strpos( $head, '/front.css' ) === false, 'Sites that keep separate files get only the two published sheets.' );
	$button->html( $icon );
	$expect( wp_style_is( 'sowb-front-button-icon' ) && wp_style_is( 'sowb-front-fonts' ), 'A late icon schedules placement and glyph styles.' );
	Catalog::widget( 'tabs' )->html( array( 'tabs' => array( array( 'title' => 'More information' ) ) ) );
	$expect( wp_style_is( 'sowb-front-panels' ) && wp_script_is( 'sowb-front' ), 'A late interactive widget schedules its assets.' );
	$limit = static function () {
		return 1000000;
	};
	add_filter( 'styles_inline_size_limit', $limit, PHP_INT_MAX );
	try {
		ob_start();
		wp_maybe_inline_styles();
		print_late_styles();
		$footer = ob_get_clean();
	} finally {
		remove_filter( 'styles_inline_size_limit', $limit, PHP_INT_MAX );
	}
	$expect( substr_count( $footer, 'id="sowb-front-panels-inline-css"' ) + substr_count( $footer, "id='sowb-front-panels-inline-css'" ) === 1, 'WordPress can inline the late panel sheet in the footer.' );
	$expect( strpos( $footer, 'front-button.css' ) === false && strpos( $footer, 'id="sowb-front-button-inline-css"' ) === false, 'Styles already sent in the header are not repeated.' );
} finally {
	$GLOBALS['wp_styles'] = $saved;
}
foreach ( array(
	'modern' => 'price-table',
	'legacy' => 'classic-prices',
) as $view => $sheet ) {
	$GLOBALS['wp_styles'] = clone $saved;
	$mode                 = static function () use ( $view ) {
		return $view;
	};
	add_filter( 'siteorigin_css_mode', $mode, 99 );
	try {
		Assets::styles( 'price-table' );
		$expect( array( 'sowb-front', 'sowb-front-' . $sheet ) === $selected(), 'A Price Table only loads the stylesheet for ' . $view . '.' );
	} finally {
		remove_filter( 'siteorigin_css_mode', $mode, 99 );
	}
}
foreach ( Catalog::all() as $slug => $entry ) {
	$GLOBALS['wp_styles'] = clone $saved;
	Assets::styles( $slug );
	$expect( count( $selected() ) > ( $slug === 'editor' ? 0 : 1 ), 'Every built-in widget has registered styles for ' . $slug );
	foreach ( $selected() as $handle ) {
		$expect( is_file( wp_styles()->get_data( $handle, 'path' ) ), 'The packaged stylesheet is present for ' . $handle );
	}
}
$GLOBALS['wp_styles'] = $saved;
wp_enqueue_style( 'sowb-editor' );
Assets::styles( 'button' );
$expect( wp_style_is( 'sowb-canvas' ) && ! wp_style_is( 'sowb-front-button' ), 'Editor previews have the full canvas once and do not request separate widget files.' );
// The historical compiler callback ran after field variables were supplied.
$events    = array();
$variables = static function ( $vars ) {
	$vars['probeTint'] = '#124578';
	return $vars;
};
$rules     = static function () {
	return '.coastal { border-color: @probeTint; padding: @probeGap; }';
};
$adapt     = static function ( $compiler, $instance, $widget ) use ( &$events ) {
	$events[] = array( get_class( $compiler ), $instance['text'], get_class( $widget ) );
	$compiler->setVariable( 'probeTint', '#654321' );
	$compiler->setVariable( 'probeGap', '11px' );
	return $compiler;
};
add_filter( 'siteorigin_widgets_less_sow-button', $rules );
add_filter( 'siteorigin_widgets_less_variables_sow-button', $variables );
add_filter( 'siteorigin_widgets_less_compiler', $adapt, 10, 3 );
try {
	$css = $button->get_instance_css( $plain );
	$expect( array( array( 'SiteOrigin_LessC', $plain['text'], get_class( $button ) ) ) === $events, 'The compiler hook receives the current instance and widget.' );
	$expect( false !== strpos( $css, '.coastal{border-color:#654321;padding:11px}' ), 'A provider can override and add scoped style variables.' );
	$expect( false === strpos( $css, '#124578' ), 'A replaced value must not reappear after the compiler hook.' );
	$expect( 0 === strpos( $css, '.so-widget-sow-button-' ), 'The output retains the widget scope.' );
	remove_filter( 'siteorigin_widgets_less_compiler', $adapt );
	$expect( false !== strpos( $button->get_instance_css( $plain ), '#124578' ), 'A second render uses just the active callbacks.' );
} finally {
	remove_filter( 'siteorigin_widgets_less_compiler', $adapt );
	remove_filter( 'siteorigin_widgets_less_sow-button', $rules );
	remove_filter( 'siteorigin_widgets_less_variables_sow-button', $variables );
}
WP_CLI::success( $checks . ' stylesheet checks passed. Button and Editor CSS total ' . $bytes . ' bytes.' );
