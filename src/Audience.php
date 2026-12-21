<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A portable copy is readable without the original visibility provider.
 * Decide whether it may exist, without evaluating rules as the saving user.
 */
final class Audience {
	private static function enabled( $value ): bool {
		if ( is_array( $value ) || is_object( $value ) ) {
			$map = (array) $value;
			return self::enabled( $map['enabled'] ?? $map['state'] ?? (bool) $map );
		}
		return ! in_array( strtolower( trim( (string) $value ) ), array( '', '0', 'false', 'no', 'off' ), true );
	}

	public static function conditional( $settings ): bool {
		if ( ! is_array( $settings ) && ! is_object( $settings ) ) {
			return false;
		}
		$style = (array) $settings;
		if ( ! $style ) {
			return false;
		}
		if ( is_callable( array( 'SiteOrigin\Panels\Audience', 'conditional' ) ) ) {
			return \SiteOrigin\Panels\Audience::conditional( $style );
		}
		foreach ( array( 'disable_widget', 'disable_row', 'disable_logged_in', 'disable_logged_out' ) as $key ) {
			if ( ! empty( $style[ $key ] ) && self::enabled( $style[ $key ] ) ) {
				return true;
			}
		}
		$rules = $style['toggle_user_role'] ?? null;
		$group = (array) $rules;
		if ( self::enabled( $rules ) && ( ! empty( $group['roles'] ) || ! empty( $style['toggle_user_role_roles'] ) ) ) {
			return true;
		}
		$rules = $style['toggle_scheduling'] ?? true;
		$group = (array) $rules;
		if ( self::enabled( $rules ) ) {
			foreach ( array( 'toggle_date_from', 'toggle_date_to' ) as $date ) {
				if ( ! empty( $group[ $date ] ) || ! empty( $style[ 'toggle_scheduling_' . $date ] ) || ! empty( $style[ $date ] ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/** Document visibility can change independently of the block document. */
	public static function document( int $id ): bool {
		if ( $id < 1 ) {
			return false;
		}
		if ( is_callable( array( 'SiteOrigin\Panels\Audience', 'document' ) ) ) {
			return \SiteOrigin\Panels\Audience::document( $id );
		}
		if ( function_exists( 'siteorigin_premium_document_restricted' ) ) {
			return (bool) siteorigin_premium_document_restricted( $id );
		}
		$meta = Values::data( get_post_meta( $id, 'siteorigin_premium_meta', true ) );
		$rule = Values::data( $meta['toggle_visibility'] ?? null );
		if ( ! in_array( $rule['target'] ?? '', array( 'page', 'content' ), true ) ) {
			return false;
		}
		if ( ( $rule['status'] ?? $rule['action'] ?? 'disabled' ) !== 'show' ) {
			return true;
		}
		$options = Values::data( $rule['advanced'] ?? null );
		$legacy  = ! isset( $rule['action'] ) || isset( $rule['status'] );
		if ( ! empty( $options['user_roles'] ) || ( $legacy && ! empty( $rule['toggle_user_roles_data']['roles'] ) ) ) {
			return true;
		}
		foreach ( array( 'toggle_date_from', 'toggle_date_to' ) as $key ) {
			if ( ! empty( $options['scheduling'][ $key ] ) || ( $legacy && ! empty( $rule['toggle_scheduling_data'][ $key ] ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Propagate a conditional ancestor only on the rendered parse tree. Parent
	 * blocks keep their own HTML and unrelated children are never suppressed.
	 */
	public static function inherit( $block, $source, $parent = null ) {
		if ( ! $parent instanceof \WP_Block || has_filter( 'siteorigin_premium_block_visible' ) ) {
			return $block;
		}
		if ( ! empty( $parent->parsed_block['_sow_audience'] ) || self::conditional( $parent->parsed_block['attrs']['siteoriginPremium'] ?? null ) ) {
			$block['_sow_audience'] = true;
		}
		return $block;
	}

	/** Handle both serialized builder fields and nested repeater values. */
	public static function restricted( $value, int $depth = 0 ): bool {
		if ( $depth > 64 ) {
			// Keep an unfamiliar deep structure editable without publishing a copy.
			return true;
		}
		if ( is_string( $value ) ) {
			if ( stripos( $value, 'toggle_visibility' ) !== false && preg_match( '/\[\s*toggle_visibility(?=[\s\]\/])/i', $value ) ) {
				return true;
			}
			if ( preg_match( '/^\s*[\[{]/', $value ) && ( strpos( $value, 'disable_' ) !== false || strpos( $value, 'toggle_' ) !== false ) ) {
				$decoded = json_decode( $value, true, 64 );
				if ( is_array( $decoded ) ) {
					return self::restricted( $decoded, $depth + 1 );
				}
			}
			return false;
		}
		if ( ! is_array( $value ) && ! is_object( $value ) ) {
			return false;
		}
		$data = (array) $value;
		if ( isset( $data['siteoriginPremium'] ) && self::conditional( $data['siteoriginPremium'] ) ||
			isset( $data['style'] ) && self::conditional( $data['style'] ) ) {
			return true;
		}
		foreach ( $data as $item ) {
			if ( ( is_string( $item ) || is_object( $item ) || is_array( $item ) ) && self::restricted( $item, $depth + 1 ) ) {
				return true;
			}
		}
		return false;
	}
}
