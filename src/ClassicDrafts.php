<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A tab may hand off unfinished edits on the classic Widgets screen only.
 * No session token, capability list or saved instance is exposed by these IDs.
 */
final class ClassicDrafts {
	private static function screen(): bool {
		// wp_ajax_save_widget() unsets the posted action before rendering the new form.
		$area = 'widgets.php' === ( $GLOBALS['pagenow'] ?? '' ) || doing_action( 'wp_ajax_save-widget' );
		return $area && current_user_can( 'edit_theme_options' ) && ! wp_use_widgets_block_editor();
	}

	public static function scope(): string {
		if ( ! self::screen() || ! apply_filters( 'siteorigin_widgets_backup', true ) ) {
			return '';
		}
		$permissions = wp_get_current_user()->allcaps;
		ksort( $permissions );
		return wp_hash(
			wp_json_encode(
				array(
					'widgets-v2',
					get_current_blog_id(),
					get_current_user_id(),
					wp_create_nonce( 'sowb_classic_draft_scope' ),
					$permissions,
				)
			)
		);
	}

	/** Mark only original fields. Extensions can remove or replace a field in a form filter. */
	public static function controls( array &$fields, array $declared ) {
		foreach ( $fields as $name => &$field ) {
			$original = $declared[ $name ] ?? null;
			if ( ! is_array( $original ) || ! isset( $original['type'] ) || ( $field['type'] ?? null ) !== $original['type'] ) {
				continue;
			}
			$field['draft'] = true;
			if ( ! empty( $field['fields'] ) && ! empty( $original['fields'] ) ) {
				self::controls( $field['fields'], $original['fields'] );
			}
		}
	}

	public static function baseline( \SiteOrigin_Widget $widget, $instance, $type ): string {
		$number = (string) $widget->number;
		if ( 'widget' !== $type || ! preg_match( '/^[1-9][0-9]*$/D', $number ) || ! is_array( $instance ) ) {
			return '';
		}
		$scope = self::scope();
		if ( ! $scope ) {
			return '';
		}
		$slug = Catalog::slug( get_class( $widget ) );
		if ( ! $slug || in_array( $slug, array( 'contact', 'google-map', 'lottie-player' ), true ) ) {
			return '';
		}
		$data = wp_json_encode( array( 'classic-widget', get_current_blog_id(), get_class( $widget ), $widget->id, $number, $instance ) );
		return $data ? $scope . '.' . wp_hash( $data ) : '';
	}
}
