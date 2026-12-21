<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Keep rendering context local to a widget, including nested widgets and previews. */
final class Context {
	private static $legacy   = array();
	private static $stack    = array();
	private static $portable = array();
	private static $previews = 0;

	public static function enter( \SiteOrigin_Widget $widget, bool $portable = false ) {
		self::$legacy[]   = ! $portable && 'legacy' === CssMode::current();
		self::$stack[]    = $widget;
		self::$portable[] = $portable;
	}

	public static function leave() {
		array_pop( self::$legacy );
		array_pop( self::$stack );
		array_pop( self::$portable );
	}

	/** A preview's filtered mode belongs to its own render, even inside another widget. */
	public static function legacy(): bool {
		return self::$legacy ? end( self::$legacy ) : 'legacy' === CssMode::current();
	}

	public static function portable(): bool {
		return in_array( true, self::$portable, true );
	}

	public static function inSlider(): bool {
		foreach ( self::$stack as $widget ) {
			if ( $widget instanceof \SiteOrigin_Widget_Base_Slider ) {
				return true;
			}
		}
		return false;
	}

	public static function active() {
		return self::$stack ? end( self::$stack ) : null;
	}

	public static function amp(): bool {
		return did_action( 'wp' ) && function_exists( 'amp_is_request' ) && amp_is_request();
	}

	public static function isPreview(): bool {
		$widget = self::active();
		return self::$previews > 0 || ( function_exists( 'siteorigin_panels_is_css_preview' ) && siteorigin_panels_is_css_preview() ) || ( $widget && $widget->is_preview() );
	}

	/** Every invocation owns a distinct filter so an outer preview stays intact. */
	public static function preview( callable $action, int $post_id = 0 ) {
		$had_post = array_key_exists( 'post', $GLOBALS );
		$previous = $GLOBALS['post'] ?? null;
		if ( $post_id ) {
			$GLOBALS['post'] = get_post( $post_id );
		}
		$set = static function () {
			return true;
		};
		++self::$previews;
		add_filter( 'siteorigin_widgets_is_preview', $set, PHP_INT_MAX );
		try {
			return Languages::render( $post_id, $action );
		} finally {
			remove_filter( 'siteorigin_widgets_is_preview', $set, PHP_INT_MAX );
			--self::$previews;
			if ( $had_post ) {
				$GLOBALS['post'] = $previous;
			} else {
				unset( $GLOBALS['post'] );
			}
		}
	}
}
