<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

final class Admin {
	const PAGE = 'so-widgets-plugins';

	public static function permission(): string {
		return apply_filters( 'siteorigin_widgets_admin_menu_capability', 'manage_options' );
	}

	public static function menu() {
		add_plugins_page( __( 'SiteOrigin Widgets Bundle', 'so-widgets-bundle' ), __( 'SiteOrigin Widgets', 'so-widgets-bundle' ), self::permission(), self::PAGE, array( self::class, 'page' ) );
	}

	public static function assets( $page ) {
		$catalogue = 'plugins_page_' . self::PAGE === $page;
		if ( $catalogue ) {
			$base = plugins_url( 'assets/', SOW_BUNDLE_BASE_FILE );
			wp_enqueue_style( 'sowb-admin', $base . 'admin.css', array( 'dashicons' ), SOW_BUNDLE_VERSION );
			wp_enqueue_script( 'sowb-admin', $base . 'admin.js', array( 'wp-i18n', 'wp-dom-ready' ), SOW_BUNDLE_VERSION, true );
			wp_set_script_translations( 'sowb-admin', 'so-widgets-bundle', SOW_BUNDLE_DIR . 'languages' );
		}
		// The catalogue itself has no media or block editor fields. Keep loading
		// those dependencies when a companion requests them or a form is open.
		if ( wp_script_is( 'sowb-editor', 'enqueued' ) || ( $catalogue && isset( $_GET['widget'] ) ) || in_array( $page, array( 'widgets.php', 'customize.php' ), true ) ) {
			Assets::editor();
		}
	}

	public static function settings( $widget ) {
		$fields = SettingsPasswords::describe( Assets::publicFields( $widget->get_form( 'settings' ), $widget ) );
		$values = $widget->sowb_editor_settings( PasswordFields::paths( $fields ), $widget->get_global_settings() );
		echo '<div class="sowb-mount sowb-settings" data-sow-type="settings" data-sow-schema="' . esc_attr( wp_json_encode( $fields, JSON_HEX_AMP ) ) . '" data-sow-class="' . esc_attr( get_class( $widget ) ) . '">';
		echo '<input class="sowb-value" type="hidden" name="settings" value="' . esc_attr( wp_json_encode( $values, JSON_HEX_AMP ) ) . '">';
		echo '<div class="sowb-fields-root"></div></div>';
	}

	/** The shared installer remains a site setting even if widget access was delegated. */
	private static function showInstaller(): bool {
		return current_user_can( 'manage_options' ) && ( ! class_exists( 'SiteOrigin_Panels' ) || ! class_exists( 'SiteOrigin_Premium' ) );
	}

	/** The named views share one local SVG download. */
	private static function artwork( string $id ): string {
		return add_query_arg( 'ver', SOW_BUNDLE_VERSION, plugins_url( 'assets/widget-art.svg', SOW_BUNDLE_BASE_FILE ) ) . '#' . $id;
	}

	/** An extension may supply a banner even while its widget is inactive. */
	private static function badge( array $item ): string {
		$file = $item['File'];
		$url  = isset( Catalog::all()[ $item['ID'] ] ) ? self::artwork( $item['ID'] ) : '';
		if ( '.php' === substr( $file, -4 ) && is_file( dirname( $file ) . '/assets/banner.svg' ) ) {
			// plugin_basename resolves symlinked plugins too. Do not expose
			// a theme or arbitrary library's absolute path in the dashboard.
			$relative = plugin_basename( $file );
			if ( is_file( WP_PLUGIN_DIR . '/' . $relative ) || is_file( WPMU_PLUGIN_DIR . '/' . $relative ) ) {
				$url = plugins_url( 'assets/banner.svg', $file );
			}
		}
		$url   = apply_filters( 'siteorigin_widgets_widget_banner', $url, $item );
		$src   = is_string( $url ) ? esc_url( $url, array( 'http', 'https' ) ) : '';
		$icon  = Catalog::all()[ $item['ID'] ][3] ?? 'screenoptions';
		$image = '' === $src ? '' : '<img class="so-widget-banner" width="84" height="84" loading="lazy" alt="" src="' . $src . '">';
		return '<span class="sowb-art" aria-hidden="true">' . $image . '<span class="dashicons dashicons-' . esc_attr( $icon ) . '"></span></span>';
	}

	private static function toolbar() {
		$states = array(
			'all'      => __( 'All', 'so-widgets-bundle' ),
			'enabled'  => __( 'Enabled', 'so-widgets-bundle' ),
			'disabled' => __( 'Disabled', 'so-widgets-bundle' ),
		);
		$views  = array(
			'grid' => __( 'Illustrated view', 'so-widgets-bundle' ),
			'list' => __( 'Compact view', 'so-widgets-bundle' ),
		);
		echo '<div class="sowb-admin-actions">';
		echo '<div class="sowb-filters" hidden role="group" aria-label="' . esc_attr__( 'Widget status', 'so-widgets-bundle' ) . '">';
		foreach ( $states as $key => $label ) {
			echo '<button type="button" data-filter="' . esc_attr( $key ) . '">' . esc_html( $label ) . ' <span></span></button>';
		}
		echo '</div><div class="sowb-views" hidden role="group" aria-label="' . esc_attr__( 'Widget display', 'so-widgets-bundle' ) . '">';
		foreach ( $views as $key => $label ) {
			echo '<button type="button" data-view="' . esc_attr( $key ) . '" aria-label="' . esc_attr( $label ) . '" title="' . esc_attr( $label ) . '">';
			echo '<span class="dashicons dashicons-' . esc_attr( $key ) . '-view" aria-hidden="true"></span></button>';
		}
		echo '</div><div class="sowb-bulk" hidden>';
		echo '<input type="search" aria-label="' . esc_attr__( 'Filter widgets', 'so-widgets-bundle' ) . '" placeholder="' . esc_attr__( 'Find a widget', 'so-widgets-bundle' ) . '">';
		echo '<button type="button" class="button" data-enable="1">' . esc_html__( 'Enable all', 'so-widgets-bundle' ) . '</button>';
		echo '<button type="button" class="button" data-enable="0">' . esc_html__( 'Disable all', 'so-widgets-bundle' ) . '</button>';
		echo '</div>';
		submit_button( __( 'Save changes', 'so-widgets-bundle' ), 'primary', 'submit', false );
		echo '</div><p class="sowb-results" role="status"></p>';
	}

	private static function card( array $item ) {
		$slug   = $item['ID'];
		$title  = 'sowb-name-' . $slug;
		$object = Catalog::widget( $slug ) ?: Catalog::widget( \SiteOrigin_Widgets_Widget_Manager::single()->get_class_from_path( $item['File'] ) );
		$docs   = esc_url( $item['Documentation'], array( 'http', 'https' ) );
		echo '<article aria-labelledby="' . esc_attr( $title ) . '" data-active="' . ( $item['Active'] ? '1' : '0' ) . '">';
		echo self::badge( $item );
		echo '<div class="sowb-summary"><h2 id="' . esc_attr( $title ) . '">' . esc_html( $item['Name'] ) . '</h2>';
		if ( ! empty( $item['Description'] ) ) {
			echo '<p>' . esc_html( $item['Description'] ) . '</p>';
		}
		if ( ! empty( $item['Author'] ) && 'SiteOrigin' !== $item['Author'] ) {
			/* translators: %s: widget author. */
			echo '<p>' . esc_html( sprintf( __( 'By %s', 'so-widgets-bundle' ), $item['Author'] ) ) . '</p>';
		}
		echo '</div><div class="sowb-card-tools">';
		if ( empty( $item['HideActivate'] ) ) {
			echo '<label><input type="checkbox" name="active[]" aria-labelledby="' . esc_attr( $title ) . '" value="' . esc_attr( $slug ) . '" ' . checked( $item['Active'], true, false ) . '>';
			echo '<span>' . esc_html__( 'Enabled', 'so-widgets-bundle' ) . '</span><span>' . esc_html__( 'Disabled', 'so-widgets-bundle' ) . '</span></label>';
		}
		if ( $object && $object->has_form( 'settings' ) ) {
			$url = add_query_arg(
				array(
					'page'   => self::PAGE,
					'widget' => $slug,
				),
				admin_url( 'plugins.php' )
			);
			/* translators: %s: widget name. */
			$label = sprintf( __( 'Settings for %s', 'so-widgets-bundle' ), $item['Name'] );
			echo '<a href="' . esc_url( $url ) . '" aria-label="' . esc_attr( $label ) . '">' . esc_html__( 'Settings', 'so-widgets-bundle' ) . '</a>';
		}
		if ( '' !== $docs ) {
			/* translators: %s: widget name. */
			$label = sprintf( __( 'Documentation for %s (opens in a new tab)', 'so-widgets-bundle' ), $item['Name'] );
			echo '<a href="' . $docs . '" aria-label="' . esc_attr( $label ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Documentation', 'so-widgets-bundle' ) . '</a>';
		}
		echo '</div></article>';
	}

	public static function page() {
		if ( ! current_user_can( self::permission() ) ) {
			return;
		}
		$bundle   = \SiteOrigin_Widgets_Bundle::single();
		$selected = sanitize_key( wp_unslash( Values::text( $_GET['widget'] ?? '' ) ) );
		$widget   = $selected ? $bundle->widget_for_settings( $selected ) : null;
		$settings = $widget && $widget->has_form( 'settings' );
		echo '<div class="wrap sowb-admin"><header class="sowb-brand">';
		echo '<img src="' . esc_url( self::artwork( 'bundle' ) ) . '" width="56" height="56" alt="">';
		echo '<h1>' . esc_html__( 'SiteOrigin Widgets Bundle', 'so-widgets-bundle' ) . '</h1>';
		if ( ! $settings ) {
			echo '<p>' . esc_html__( 'Disabling a widget hides it from the inserter. Existing pages still display it.', 'so-widgets-bundle' ) . '</p>';
		}
		echo '</header><hr class="wp-header-end">';
		if ( ! empty( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Changes saved.', 'so-widgets-bundle' ) . '</p></div>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'sowb_save' );
		echo '<input type="hidden" name="action" value="sowb_save">';
		if ( $settings ) {
			echo '<a href="' . esc_url( admin_url( 'plugins.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'All widgets', 'so-widgets-bundle' ) . '</a>';
			echo '<h2>' . esc_html( $widget->name ) . '</h2>';
			echo '<input type="hidden" name="widget" value="' . esc_attr( $selected ) . '">';
			self::settings( $widget );
		} else {
			self::toolbar();
			echo '<div class="sowb-admin-grid">';
			$items = $bundle->get_widgets_list();
			uasort( $items, array( $bundle, 'widget_uasort' ) );
			foreach ( $items as $item ) {
				self::card( $item );
			}
			echo '</div>';
			if ( current_user_can( 'manage_options' ) ) {
				$locked = Fonts::networkDisabled();
				echo '<p>';
				if ( ! $locked ) {
					echo '<input type="hidden" name="load_google_fonts" value="0">';
				}
				echo '<label><input type="checkbox" name="load_google_fonts" value="1" ' . checked( Fonts::enabled(), true, false ) . disabled( $locked, true, false ) . '> ';
				echo esc_html__( 'Load Google Fonts from external providers', 'so-widgets-bundle' ) . '</label></p>';
				$explanation = $locked
					? __( 'Your network administrator has disabled external font requests. Locally hosted fonts remain available.', 'so-widgets-bundle' )
					: __( 'Visitors and editors may contact Google when a widget uses a Google font. Turn this off to use only locally available fonts and keep the saved selections.', 'so-widgets-bundle' );
				echo '<p class="description">' . esc_html( $explanation ) . '</p>';
			}
			if ( CssMode::editable() ) {
				CssMode::control();
			}
			if ( self::showInstaller() ) {
				echo '<p><input type="hidden" name="installer_status" value="0">';
				echo '<label><input class="installer_status" type="checkbox" name="installer_status" value="1" ' .
					checked( get_option( 'siteorigin_installer', true ), true, false ) .
					' data-nonce="' . esc_attr( wp_create_nonce( 'siteorigin_installer_status' ) ) . '"> ';
				echo esc_html__( 'Enable SiteOrigin Installer', 'so-widgets-bundle' ) . '</label></p>';
			}
		}
		submit_button( null, 'primary', $settings ? 'submit' : 'sowb-save-bottom' );
		echo '</form></div>';
	}

	public static function save() {
		if ( ! current_user_can( self::permission() ) ) {
			wp_die( esc_html__( 'You cannot manage these settings.', 'so-widgets-bundle' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'sowb_save' );
		$target = array(
			'page'  => self::PAGE,
			'saved' => 1,
		);
		if ( isset( $_POST['widget'] ) ) {
			$selected = sanitize_key( wp_unslash( Values::text( $_POST['widget'] ) ) );
			$widget   = \SiteOrigin_Widgets_Bundle::single()->widget_for_settings( $selected );
			$settings = json_decode( wp_unslash( Values::text( $_POST['settings'] ?? '' ) ), true, 64 );
			if ( ! $widget || ! $widget->has_form( 'settings' ) || ! is_array( $settings ) ) {
				wp_die( esc_html__( 'Invalid widget settings.', 'so-widgets-bundle' ), '', array( 'response' => 400 ) );
			}
			$target['widget'] = $selected;
			$widget->save_global_settings( $settings );
		} else {
			$bundle = \SiteOrigin_Widgets_Bundle::single();
			// Keep the stored choices for unavailable or extension-managed widgets. A filtered default may change on the next request.
			$active  = (array) get_option( 'siteorigin_widgets_active', array() );
			$checked = array_map( 'sanitize_key', (array) wp_unslash( $_POST['active'] ?? array() ) );
			foreach ( $bundle->get_widgets_list() as $widget ) {
				if ( ! empty( $widget['HideActivate'] ) ) {
					continue;
				}
				$slug            = $widget['ID'];
				$active[ $slug ] = in_array( $slug, $checked, true );
				unset( $active[ 'so-' . $slug . '-widget' ] );
			}
			update_option( 'siteorigin_widgets_active', $active );
			wp_cache_delete( 'active_widgets', 'siteorigin_widgets' );
			if ( current_user_can( 'manage_options' ) && ! Fonts::networkDisabled() && in_array( $_POST['load_google_fonts'] ?? null, array( '0', '1' ), true ) ) {
				update_option( Fonts::OPTION, $_POST['load_google_fonts'] );
			}
			CssMode::save( $_POST['siteorigin_css_mode'] ?? null );
			// Older forms did not submit the shared preference with the widget list.
			if ( self::showInstaller() && in_array( $_POST['installer_status'] ?? null, array( '0', '1' ), true ) ) {
				update_option( 'siteorigin_installer', $_POST['installer_status'] === '1' ? '1' : '' );
			}
		}
		wp_safe_redirect( add_query_arg( $target, admin_url( 'plugins.php' ) ) );
		exit;
	}
}
