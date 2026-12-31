<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** An explicit per-site choice takes precedence over evidence of an upgrade. */
final class CssMode {
	const OPTION = 'siteorigin_css_mode';
	const MARKER = 'siteorigin_css_legacy';

	private static $pending = array();

	public static function register() {
		// Some sites replace the plugin files without reactivating the plugin.
		add_action( 'plugins_loaded', array( self::class, 'discover' ), -100 );
		register_activation_hook( SOW_BUNDLE_BASE_FILE, array( self::class, 'discover' ) );
		add_action( 'switch_blog', array( self::class, 'discover' ) );
		foreach ( array( self::OPTION, self::MARKER ) as $option ) {
			foreach ( array( 'add', 'update', 'delete' ) as $event ) {
				add_action( $event . '_option_' . $option, array( self::class, 'invalidate' ), 10, 0 );
			}
		}
	}

	/** Inspect the current subsite only. A network activation need not enumerate sites. */
	public static function discover() {
		if ( is_multisite() && 'switch_blog' === current_action() && ! \SiteOrigin\Shared\NetworkSites::ready() ) {
			return;
		}
		if ( get_option( self::MARKER ) ) {
			return;
		}
		$version = get_option( 'siteorigin_widget_bundle_version' );
		if ( is_string( $version ) && preg_match( '/^[01]\.\d+/', $version ) ) {
			add_option( self::MARKER, 1 );
		}
	}

	public static function invalidate() {
		$site = (int) get_current_blog_id();
		if ( ! did_action( 'init' ) ) {
			// Cache providers load during init. A must-use plugin can visit
			// several sites before then and may keep one switch open.
			self::$pending[ $site ] = true;
			add_action( 'init', array( self::class, 'flushPending' ), 99 );
			return;
		}
		unset( self::$pending[ $site ] );
		StyleCache::modeChanged();
	}

	public static function flushPending() {
		remove_action( 'init', array( self::class, 'flushPending' ), 99 );
		$origin = new DocumentScope();
		foreach ( array_keys( self::$pending ) as $site ) {
			if ( ! $origin->current() ) {
				break;
			}
			try {
				if ( $origin->site() !== $site ) {
					if ( ! is_multisite() || ! get_site( $site ) ) {
						continue;
					}
					switch_to_blog( $site );
				}
				// A switch callback may already have invalidated this site's styles.
				if ( isset( self::$pending[ $site ] ) && $site === (int) get_current_blog_id() && $origin->account() === get_current_user_id() ) {
					self::invalidate();
				}
			} finally {
				$origin->restore();
			}
		}
		self::$pending = array();
	}

	public static function automatic(): string {
		return get_option( self::MARKER ) ? 'legacy' : 'modern';
	}

	public static function preference(): string {
		$mode = get_option( self::OPTION );
		return in_array( $mode, array( 'legacy', 'modern' ), true ) ? $mode : '';
	}

	public static function current(): string {
		if ( function_exists( 'siteorigin_panels_css_mode' ) ) {
			return siteorigin_panels_css_mode();
		}
		$mode     = self::preference() ?: self::automatic();
		$filtered = apply_filters( 'siteorigin_css_mode', $mode );
		return in_array( $filtered, array( 'legacy', 'modern' ), true ) ? $filtered : $mode;
	}

	public static function editable(): bool {
		return current_user_can( 'manage_options' ) && ! function_exists( 'siteorigin_panels_css_mode' );
	}

	public static function save( $value ) {
		if ( ! self::editable() ) {
			return;
		}
		if ( in_array( $value, array( 'legacy', 'modern' ), true ) ) {
			update_option( self::OPTION, $value );
		} elseif ( 'auto' === $value ) {
			delete_option( self::OPTION );
		}
	}

	public static function control() {
		$labels   = array(
			'legacy' => __( 'Classic', 'so-widgets-bundle' ),
			'modern' => __( 'Modern', 'so-widgets-bundle' ),
		);
		$selected = self::preference() ?: 'auto';
		$choices  = array(
			/* translators: %s is the default appearance, Classic or Modern. */
			'auto' => sprintf( __( 'Automatic (%s)', 'so-widgets-bundle' ), $labels[ self::automatic() ] ),
		) + $labels;
		echo '<p><label for="sowb-css-mode"><strong>' . esc_html__( 'SiteOrigin styles', 'so-widgets-bundle' ) . '</strong></label> ';
		echo '<select id="sowb-css-mode" name="siteorigin_css_mode" aria-describedby="sowb-mode-help">';
		foreach ( $choices as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '" ' . selected( $key, $selected, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p id="sowb-mode-help" class="description">';
		echo esc_html__( 'Classic keeps the appearance of earlier SiteOrigin releases. Switch styles at any time without changing your saved content.', 'so-widgets-bundle' );
		echo '</p>';
	}
}
