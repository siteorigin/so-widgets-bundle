<?php
/** A direct render callback is outside WordPress's pre_render_block and render_block filters. */
use SiteOrigin\Widgets\Audience;

defined( 'WP_CLI' ) && WP_CLI || exit;

( static function () use ( $image, $path, $check ) {
	$parsed    = parse_blocks( $image( $path ) )[0];
	$active    = get_current_user_id();
	$visible   = static function ( $html ) {
		return false !== strpos( $html, 'Eastern shore' );
	};
	$direct    = static function ( $block, $attrs = null ) {
		$native = new WP_Block( $block, array( 'postId' => 0 ) );
		return call_user_func( $native->block_type->render_callback, $attrs ?? $block['attrs'], '', $native );
	};
	$visits    = 0;
	$render    = static function ( $html ) use ( &$visits ) {
		++$visits;
		return $html;
	};
	$decisions = 0;
	$policy    = static function ( $permitted, $settings, $context ) use ( $check, &$decisions ) {
		++$decisions;
		$check( ! isset( $context['attrs']['widgetData'] ), 'Visibility checks do not forward widget settings to the provider.' );
		return $permitted && empty( $settings['disable_widget'] ) &&
			empty( $settings[ is_user_logged_in() ? 'disable_logged_in' : 'disable_logged_out' ] );
	};
	add_filter( 'siteorigin_widgets_template_html_sow-image', $render );
	add_filter( 'siteorigin_premium_block_visible', $policy, PHP_INT_MAX, 3 );
	try {
		foreach ( array( $parsed['blockName'], 'sowb/widget-block' ) as $name ) {
			$block                               = $parsed;
			$block['blockName']                  = $name;
			$block['attrs']['siteoriginPremium'] = array( 'disable_logged_out' => true );
			$check( $visible( $direct( $block ) ), 'The live per-block decision can permit this reader.' );
			$visits    = 0;
			$decisions = 0;
			wp_set_current_user( 0 );
			$check( '' === $direct( $block ) && 0 === $visits && 1 === $decisions, 'A direct callback consults its provider before running a denied widget.' );
			$check( '' === $direct( $block, $parsed['attrs'] ) && 0 === $visits, 'A projection of the current attributes does not remove the saved audience.' );
			wp_set_current_user( $active );
			$check( $visible( $direct( $block ) ), 'The next legitimate request is evaluated separately.' );
			$visits                              = 0;
			$block['attrs']['siteoriginPremium'] = array( 'disable_widget' => true );
			$check( '' === $direct( $block ) && 0 === $visits, 'An always-hidden native widget bypasses its renderer.' );
			$parent = new WP_Block(
				array(
					'blockName' => 'core/group',
					'attrs'     => array(
						'siteoriginPremium' => array(
							'disable_row'    => true,
							'disable_widget' => true,
						),
					),
				)
			);
			$child  = Audience::inherit( $parsed, $parsed, $parent );
			$inner  = Audience::inherit( $parsed, $parsed, new WP_Block( $child ) );
			$check( '' === $direct( $inner ) && ! $visits, 'A denied grandparent also protects direct callbacks.' );
			$device                               = $parsed;
			$device['attrs']['siteoriginPremium'] = array( 'disable_mobile' => true );
			$check( $visible( $direct( $device ) ), 'Device styling alone does not restrict a native widget.' );
		}
	} finally {
		wp_set_current_user( $active );
		remove_filter( 'siteorigin_widgets_template_html_sow-image', $render );
		remove_filter( 'siteorigin_premium_block_visible', $policy, PHP_INT_MAX );
	}
} )();
