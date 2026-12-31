<?php
/** Omitted display languages in blocks moved from WP_Widget or a sidebar. */
use SiteOrigin\Widgets\BlockContent;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;

defined( 'WP_CLI' ) && WP_CLI || exit;

return static function ( callable $expect ) {
	$class    = Catalog::all()['image'][0];
	$named    = Catalog::block( $class );
	$block    = static function ( array $data, string $kind ) use ( $class ) {
		$attrs = array(
			'widgetClass' => $class,
			'widgetData'  => $data,
		);
		return get_comment_delimited_block_content( $kind, $attrs, '' );
	};
	$save     = static function ( string $previous, string $content ) {
		$after = BlockContent::save( $content, $previous, get_current_user_id() );
		$langs = array();
		foreach ( BlockContent::tokens( $after ) as $token ) {
			$langs[] = $token['attrs']['widgetData']['pll_lang'] ?? null;
		}
		return $langs;
	};
	$old      = array(
		'image' => 0,
		'size'  => 'medium',
		'title' => 'Trail',
		'alt'   => 'Ridge',
	);
	$new      = array(
		'title' => 'Updated',
		'alt'   => 'At dusk',
	) + $old;
	$fr       = array( 'pll_lang' => 'fr' );
	$ar       = array( 'pll_lang' => 'ar' );
	$provider = function_exists( 'pll_languages_list' ) && in_array( 'ar', pll_languages_list(), true );
	foreach ( array( Blocks::LEGACY, $named ) as $kind ) {
		$before = $block( $old + $fr, $kind );
		$after  = $block( $new, $kind );
		$expect( array( 'fr' ) === $save( $before, $after ), 'A title and alt edit keeps a unique existing Polylang choice even without the provider.' );
		$expect( array( null ) === $save( $before, $block( array( 'size' => 'large' ) + $new, $kind ) ), 'Another record at the old position cannot acquire its display language.' );
		$expect( array( null, null ) === $save( $before . $block( $old + $ar, $kind ), $after . $after ), 'Moving indistinguishable images does not exchange their languages.' );
		$expect( array( null ) === $save( $before . $block( $old, $kind ), $after ), 'An existing image without a language still makes a match ambiguous.' );
		$expect( array( null, null ) === $save( $before, $after . $after ), 'A duplicate input cannot borrow a stored language.' );
		foreach ( array( '', '0', null, 'not-a-configured-language', array( 'ar' ) ) as $clear ) {
			$expect( array( null ) === $save( $before, $block( $new + array( 'pll_lang' => $clear ), $kind ) ), 'An explicit clear or invalid submission never restores the previous language.' );
		}
		$expect( array( $provider ? 'ar' : null ) === $save( $before, $block( $new + $ar, $kind ) ), 'A deliberate language switch requires the installed language.' );
		$expect( array( $provider ? 'ar' : null ) === $save( '', $block( $new + $ar, $kind ) ), 'A new block can carry an explicitly verified language.' );
	}
	foreach ( array( '_sow_form_id', 'so_sidebar_emulator_id' ) as $field ) {
		$one    = array( $field => 'first' );
		$two    = array( $field => 'second' );
		$before = $block( $one + $old + $fr, $named ) . $block( $two + $old + $ar, Blocks::LEGACY );
		$after  = $block( $two + $new, Blocks::LEGACY ) . $block( $one + $new, $named );
		$expect( array( 'ar', 'fr' ) === $save( $before, $after ), 'Moving two matching images keeps their independent display languages.' );
		$expect( array( null ) === $save( $before . $block( $one + $old + $ar, $named ), $block( $one + $new, $named ) ), 'A repeated ID cannot identify the owner.' );
	}
};
