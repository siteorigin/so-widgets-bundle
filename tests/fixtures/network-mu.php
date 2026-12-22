<?php
/**
 * Read-only, loopback-only MU plugin used in a fresh CLI process by the
 * multisite registration suite. Nothing here belongs in a release archive.
 */
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\CssMode;

defined( 'ABSPATH' ) || exit;
if ( ! defined( 'WP_CLI' ) || ! WP_CLI || ! is_multisite() || ! preg_match( '/^(127\.0\.0\.1|localhost|\[::1\])(?::\d+)?$/D', DOMAIN_CURRENT_SITE ) ) {
	return;
}
add_action(
	'plugins_loaded',
	static function () {
		$setup = get_site_option( 'sowb_registration_probe' );
		if ( ! is_array( $setup ) || get_current_blog_id() !== $setup['main'] || ! class_exists( 'SiteOrigin_Widgets_Bundle' ) ) {
			return;
		}
		$site                                = $setup['site'];
		$hold                                = $setup['hold'];
		$GLOBALS['sowb_registration_checks'] = array();
		// Emulate style invalidations before init, without modifying any option.
		// The active site when providers finish loading may differ from either origin.
		$GLOBALS['sowb_registration_purges'] = array();
		add_action(
			'siteorigin_widgets_stylesheet_cleared',
			static function () {
				$GLOBALS['sowb_registration_purges'][] = get_current_blog_id();
			}
		);
		if ( true === $hold ) {
			CssMode::invalidate();
		}
		switch_to_blog( $site );
		try {
			CssMode::invalidate();
			CssMode::invalidate();
		} finally {
			restore_current_blog();
		}
		if ( 'late' === $hold ) {
			CssMode::invalidate();
		}

		// Simulate a provider's per-site activation filter. No stored widget
		// selection should be overwritten by this display-time change.
		add_filter(
			'siteorigin_widgets_active_widgets',
			static function ( $widgets ) use ( $site ) {
				if ( $site === get_current_blog_id() ) {
					$widgets['image']   = false;
					$widgets['contact'] = true;
				}
				return $widgets;
			}
		);
		$inspect = static function ( $phase, $stage ) use ( $site ) {
			global $wp_widget_factory, $wp_registered_widget_controls;
			$state   = array_filter( SiteOrigin_Widgets_Bundle::single()->get_active_widgets() );
			$desired = array( 'editor', 'accordion', 'contact' );
			$checks  = array(
				'site'        => $site === get_current_blog_id(),
				'preferences' => 3 === count( $state ) && ! array_diff( $desired, array_keys( $state ) ),
			);
			if ( $stage >= 1 ) {
				$editor             = $wp_widget_factory->widgets['SiteOrigin_Widget_Editor_Widget'] ?? null;
				$checks['editor']   = $editor && false === $editor->form_options()['autop']['default'];
				$checks['control']  = $editor && ( $wp_registered_widget_controls['sow-editor-23']['callback'][0] ?? null ) === $editor;
				$checks['factory']  = true;
				$checks['inserter'] = true;
				$records            = SiteOrigin_Widgets_Widget_Manager::single()->get_registered_widgets();
				foreach ( Catalog::all() as $slug => $details ) {
					list( $class, $base ) = $details;
					$enabled              = in_array( $slug, $desired, true );
					if ( $enabled !== isset( $wp_widget_factory->widgets[ $class ] ) || $enabled !== isset( $records[ $base ] ) ) {
						$checks['factory'] = false;
					}
					if ( $stage >= 2 ) {
						$block = WP_Block_Type_Registry::get_instance()->get_registered( Catalog::block( $class ) );
						if ( ! $block || $enabled !== ( $block->supports['inserter'] ?? null ) ) {
							$checks['inserter'] = false;
						}
					}
				}
			}
			if ( $stage >= 3 ) {
				$checks['image sizes'] = ! array_intersect( array( 'sow-carousel-default', 'sow-recent-post', 'sow-blog-grid' ), get_intermediate_image_sizes() );
				$checks['saved block'] = false !== strpos(
					do_blocks(
						get_comment_delimited_block_content(
							'sowb/widget-block',
							array(
								'widgetClass' => 'SiteOrigin_Widget_Button_Widget',
								'widgetData'  => array( 'text' => 'Old signpost' ),
							),
							''
						)
					),
					'Old signpost'
				);
			}
			$GLOBALS['sowb_registration_checks'][ $phase ] = $checks;
		};
		if ( $hold ) {
			add_action(
				'late' === $hold ? 'init' : 'after_setup_theme',
				static function () use ( $site ) {
					switch_to_blog( $site );
				},
				'late' === $hold ? 3 : 40
			);
		}
		foreach ( array(
			array( 'after_setup_theme', 60, 0 ),
			array( 'widgets_init', 150, 1 ),
			array( 'init', 5, 1 ),
			array( 'init', 35, 2 ),
			array( 'wp_loaded', 20, 3 ),
			array( 'wp_loaded', 110, 3 ),
		) as $part ) {
			list( $hook, $priority, $stage ) = $part;
			add_action(
				$hook,
				static function () use ( $hook, $priority, $stage, $site, $hold, $inspect ) {
					$phase     = $hook . '-' . $priority;
					$temporary = ! $hold || ( 'late' === $hold && in_array( $hook, array( 'after_setup_theme', 'widgets_init' ), true ) );
					if ( $temporary ) {
						switch_to_blog( $site );
					}
					try {
						$inspect( $phase, $stage );
					} finally {
						if ( $temporary || 'wp_loaded-110' === $phase ) {
							restore_current_blog();
						}
					}
				},
				$priority
			);
		}
	},
	100
);
