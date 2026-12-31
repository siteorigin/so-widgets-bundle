<?php
namespace SiteOrigin\Widgets;

use SiteOrigin\Shared\SidebarRecovery;

defined( 'ABSPATH' ) || exit;

/** Both the public activation API and the settings screen save this site option. */
final class SidebarProviders {
	public static function register() {
		SidebarRecovery::register( SOW_BUNDLE_BASE_FILE, array( self::class, 'bases' ) );
		// Inspect the outgoing site callbacks before NetworkWidgets refreshes them at 20.
		add_action( 'add_option_siteorigin_widgets_active', array( self::class, 'selection' ), 10, 2 );
		add_action( 'update_option_siteorigin_widgets_active', array( self::class, 'selection' ), 10, 2 );
	}

	public static function bases( $returning ) {
		$bases = SidebarRecovery::premium( $returning );
		if ( ! $returning && ! class_exists( Catalog::class, false ) ) {
			// A forced downgrade may have removed the outgoing classes already.
			return $bases;
		}
		$active = $returning ? \SiteOrigin_Widgets_Bundle::single()->get_active_widgets() : array();
		foreach ( Catalog::all() as $slug => $item ) {
			if ( ! $returning || ! empty( $active[ $slug ] ) ) {
				$bases[] = $item[1];
			}
		}
		return $bases;
	}

	public static function selection( $old, $new ) {
		if ( ! did_action( 'widgets_init' ) || ! is_array( $new ) ) {
			return;
		}
		$old       = is_array( $old ) ? $old : array();
		$leaving   = array();
		$returning = array();
		$active    = \SiteOrigin_Widgets_Bundle::single()->get_active_widgets();
		foreach ( Catalog::all() as $slug => $definition ) {
			$legacy = 'so-' . $slug . '-widget';
			$before = $old[ $slug ] ?? $old[ $legacy ] ?? null;
			$after  = $new[ $slug ] ?? $new[ $legacy ] ?? null;
			if ( $before === $after ) {
				continue;
			}
			if ( empty( $active[ $slug ] ) ) {
				$leaving[] = $definition[1];
			} else {
				$returning[] = $definition[1];
			}
		}
		SidebarRecovery::change( $leaving, $returning );
	}
}
