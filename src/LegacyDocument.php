<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Premium 1.x hosts an unnumbered widget but only reads individual fields
 * from widget-siteorigin-premium[1]. Give its JSON editor a separate input
 * that Premium 2 also understands. The original owner checks its nonce and
 * announces the save even when there are no numbered controls to process.
 */
final class LegacyDocument {
	const INPUT = 'soprem-document';
	const META  = 'siteorigin_premium_meta';
	private $box;

	public static function owns( $box ): bool {
		return $box instanceof \SiteOrigin_Widget && 'SiteOrigin_Premium_Metabox' === get_class( $box )
			&& defined( 'SITEORIGIN_PREMIUM_VERSION' ) && version_compare( SITEORIGIN_PREMIUM_VERSION, '2.0.0-dev', '<' );
	}

	public static function attach( $box ) {
		if ( self::owns( $box ) ) {
			$document      = new self();
			$document->box = $box;
			add_action( 'siteorigin_premium_metabox_save', array( $document, 'save' ), 0 );
		}
	}

	/** The host adds a tab index without values. Sections have their own headings. */
	public static function fields( array $fields ): array {
		if ( 'tabs' === ( $fields['tabs']['type'] ?? '' ) && empty( $fields['tabs']['fields'] ) ) {
			unset( $fields['tabs'] );
		}
		return $fields;
	}

	/**
	 * The original Add Custom Layout screen hides the editor and binds two
	 * buttons at document ready. Make both immediately available to that
	 * script. Its one-time selection is never a document setting.
	 */
	public static function importer( $box, array $fields ): bool {
		$field = $fields['custom_layouts_importer'] ?? array();
		if ( ! self::owns( $box ) || ! is_admin() || 'autocomplete' !== ( $field['type'] ?? null ) ||
			'html' !== ( $fields['custom_layouts_importer_html']['type'] ?? null ) || 'html' !== ( $fields['custom_layouts_importer_htn']['type'] ?? null ) ||
			! function_exists( 'get_current_screen' ) ) {
			return false;
		}
		$screen = get_current_screen();
		if ( ! $screen || 'post' !== $screen->base || 'add' !== $screen->action || 'so_custom_layouts' !== $screen->post_type ||
			'so_custom_layouts' !== get_post_type() || ! current_user_can( 'edit_post', get_the_ID() ) ||
			! wp_script_is( 'so-premium-custom-layouts', 'enqueued' ) ) {
			return false;
		}

		$intro  = self::controls( $fields['custom_layouts_importer_html']['markup'] ?? '', 'skip' );
		$submit = self::controls( $fields['custom_layouts_importer_htn']['markup'] ?? '', 'submit' );
		if ( ! $intro || ! $submit ) {
			return false;
		}
		$control = new \SiteOrigin_Widget_Field_Autocomplete( 'custom_layouts_importer', wp_unique_id( 'sowb-source-' ), '', $field, $box );
		echo '<div class="sowb-layout-importer">';
		echo $intro;
		$control->render( '' );
		echo $submit;
		echo '</div>';
		return true;
	}

	/** Retain the extension's translated instructions and turn its clickable spans into keyboard buttons. */
	private static function controls( $html, string $action ): string {
		$tags           = array_fill_keys( array( 'h3', 'p', 'ol', 'ul', 'li' ), array() );
		$tags['div']    = array( 'class' => true );
		$tags['span']   = array( 'class' => true );
		$tags['button'] = array( 'class' => true );
		$markup         = wp_kses( Values::text( $html ), $tags );
		$result         = preg_replace(
			'~<(button|span) class="(so-premium-custom-layouts-' . $action . ' [a-z -]+)">([^<]+)</\1>~',
			'<button type="button" class="$2">$3</button>',
			$markup,
			1,
			$changed
		);
		return $changed ? $result : '';
	}

	public static function display( array $fields, $values ): array {
		$id = get_the_ID();
		if ( $id ) {
			wp_nonce_field( self::action( $id ), '_sowb_premium_post', false );
		}
		$input = Values::data( $values );
		return self::merge( $fields, array(), $input, $input );
	}

	private static function action( $id ): string {
		return self::INPUT . '-' . get_current_blog_id() . '-' . $id;
	}

	/**
	 * Project active controls for display or apply validated controls to storage.
	 * Only sections and toggles have individually editable children. A shorter
	 * list replaces the old list, and an omitted field never means deletion.
	 */
	private static function merge( array $fields, array $record, array $input, array $clean, $depth = 0 ): array {
		if ( $depth >= Values::MAX_DEPTH ) {
			return $record;
		}
		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) || ! array_key_exists( $key, $clean ) || ! array_key_exists( $key, $input ) ) {
				continue;
			}
			$type = $field['type'] ?? 'text';
			if ( in_array( $type, array( 'toggle', 'section' ), true ) && is_array( $field['fields'] ?? null ) ) {
				if ( ! is_array( $input[ $key ] ) || ! is_array( $clean[ $key ] ) ) {
					continue;
				}
				$old  = Values::data( $record[ $key ] ?? array() );
				$next = self::merge( $field['fields'], $old, $input[ $key ], $clean[ $key ], $depth + 1 );
				if ( 'toggle' === $type && isset( $clean[ $key ]['so_field_container_state'] ) ) {
					$next['so_field_container_state'] = $clean[ $key ]['so_field_container_state'];
					if ( isset( $old['enabled'] ) ) {
						$next['enabled'] = 'open' === $next['so_field_container_state'];
					}
					if ( isset( $old['state'] ) ) {
						$next['state'] = $next['so_field_container_state'];
					}
				}
				if ( $old !== $next ) {
					$record[ $key ] = $next;
				}
				continue;
			}
			if ( ! array_key_exists( $key, $record ) || $input[ $key ] !== $record[ $key ] ) {
				$record[ $key ] = $clean[ $key ];
			}
			if ( 'measurement' === $type && isset( $input[ $key . '_unit' ], $clean[ $key . '_unit' ] ) ) {
				$record[ $key . '_unit' ] = $clean[ $key . '_unit' ];
			}
		}
		return $record;
	}

	public function save( $id ) {
		// Never compete with a numbered form in an editor opened on Bundle 1.
		if ( ! isset( $_POST[ self::INPUT ] ) || isset( $_POST['widget-siteorigin-premium'][1] )
			|| ! is_string( $_POST[ self::INPUT ] ) || ! $id || (string) $id !== Values::text( $_POST['post_ID'] ?? null )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $id ) || wp_is_post_autosave( $id )
			|| false === has_action( 'save_post', array( $this->box, 'metabox_save' ) ) ) {
			return;
		}
		$scope = new DocumentScope();
		try {
			if ( ! wp_verify_nonce( Values::text( $_POST['_siteorigin_premium_metabox_save_nonce'] ?? '' ), 'siteorigin_premium_metabox_save' )
				|| ! wp_verify_nonce( Values::text( $_POST['_sowb_premium_post'] ?? '' ), self::action( $id ) )
				|| ! current_user_can( 'edit_post', $id ) || ! $scope->current() ) {
				return;
			}
			$input = json_decode( wp_unslash( $_POST[ self::INPUT ] ), true, 64 );
			$rows  = get_post_meta( $id, self::META );
			if ( ! is_array( $input ) || ! is_array( $rows ) || count( $rows ) > 1 || ( $rows && ! is_array( $rows[0] ) ) ) {
				return;
			}
			$stored = $rows[0] ?? array();
			$fields = $this->box->get_form( 'metabox' );
			$clean  = $this->box->update( $input, $stored, 'metabox' );
			$next   = self::merge( $fields, $stored, $input, $clean );
			if ( $next === $stored || ! $scope->current() || ! current_user_can( 'edit_post', $id ) || ! $scope->current() ) {
				return;
			}
			$scope->store(
				$rows ? 'update_post_meta' : 'add_post_meta',
				static function ( ...$args ) use ( $rows, $id ) {
					$offset = $rows ? 1 : 0;
					return (int) $args[ $offset ] === (int) $id && self::META === $args[ $offset + 1 ];
				},
				static function () use ( $rows, $id, $stored, $next ) {
					return $rows ? update_post_meta( $id, self::META, wp_slash( $next ), $stored )
						: add_post_meta( $id, self::META, wp_slash( $next ), true );
				}
			);
		} catch ( DocumentDrift $interrupted ) {
			// This request no longer belongs to the authorized site or account.
			return;
		} finally {
			$scope->restore();
		}
	}
}
