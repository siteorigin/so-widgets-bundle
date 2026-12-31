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

	/** WordPress 6.9+ uses the boolean false to hide a block. Viewport rules only affect layout. */
	public static function hidden( $attrs ): bool {
		if ( ! is_array( $attrs ) || ! isset( $attrs['metadata'] ) ) {
			return false;
		}
		$metadata = (array) $attrs['metadata'];
		return false === ( $metadata['blockVisibility'] ?? null );
	}

	public static function guarded( $attrs ): bool {
		return self::hidden( $attrs ) || self::conditional( $attrs['siteoriginPremium'] ?? null );
	}

	public static function conditional( $settings ): bool {
		if ( ! is_array( $settings ) && ! is_object( $settings ) ) {
			return false;
		}
		$style = (array) $settings;
		if ( ! $style ) {
			return false;
		}
		// A site's companion plugin can be older and unaware of one of the
		// historical container shapes. Neither plugin may clear the other's rule.
		if ( is_callable( array( 'SiteOrigin\Panels\Audience', 'conditional' ) ) && \SiteOrigin\Panels\Audience::conditional( $style ) ) {
			return true;
		}
		foreach ( array( 'disable_widget', 'disable_row', 'disable_logged_in', 'disable_logged_out' ) as $key ) {
			if ( ! empty( $style[ $key ] ) && self::enabled( $style[ $key ] ) ) {
				return true;
			}
		}
		$rules = $style['toggle_user_role'] ?? false;
		$group = Values::data( $rules );
		$roles = $group['roles'] ?? $style['toggle_user_role_roles'] ?? array();
		if ( $roles && self::enabled( $rules ) ) {
			return true;
		}

		// A saved empty schedule inherits the enabled state. An empty
		// role toggle above instead means that roles have been turned off.
		$rules  = $style['toggle_scheduling'] ?? true;
		$group  = Values::data( $rules );
		$switch = is_array( $rules ) || is_object( $rules ) ? ( $group['enabled'] ?? $group['state'] ?? true ) : $rules;
		if ( self::enabled( $switch ) ) {
			foreach ( array( 'toggle_date_from', 'toggle_date_to' ) as $date ) {
				if ( $style[ 'toggle_scheduling_' . $date ] ?? $group[ $date ] ?? $style[ $date ] ?? false ) {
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
			if ( \SiteOrigin\Panels\Audience::document( $id ) ) {
				return true;
			}
		} elseif ( function_exists( 'siteorigin_premium_document_restricted' ) && siteorigin_premium_document_restricted( $id ) ) {
			return true;
		}
		$meta = Values::data( get_post_meta( $id, 'siteorigin_premium_meta', true ) );
		return self::documentRule( Values::data( $meta['toggle_visibility'] ?? null ) );
	}

	/** Use the same rule before the importer has inserted its metadata. */
	public static function documentRule( array $rule ): bool {
		if ( ! in_array( $rule['target'] ?? '', array( 'page', 'content' ), true ) ) {
			return false;
		}
		if ( ( $rule['status'] ?? $rule['action'] ?? 'disabled' ) !== 'show' ) {
			return true;
		}
		$options = $rule['advanced'] ?? array();
		$legacy  = ! isset( $rule['action'] ) || isset( $rule['status'] );
		$roles   = $legacy ? ( $rule['toggle_user_roles_data'] ?? array() ) : array();
		$dates   = $legacy ? ( $rule['toggle_scheduling_data'] ?? array() ) : array();

		// These groups were stored as arrays. Keep a malformed rule editable,
		// but don't publish its content as if the owner had cleared it.
		if ( self::malformed( $options ) || self::malformed( $roles ) || self::malformed( $dates ) ||
			self::malformed( $options['scheduling'] ?? null ) ) {
			return true;
		}
		if ( ! empty( $options['user_roles'] ) || ! empty( $roles['roles'] ) ) {
			return true;
		}
		foreach ( array( 'toggle_date_from', 'toggle_date_to' ) as $key ) {
			if ( ! empty( $options['scheduling'][ $key ] ) || ! empty( $dates[ $key ] ) ) {
				return true;
			}
		}
		return false;
	}

	/** Only a live visibility provider can make a restricted document available. */
	public static function available( $document ): bool {
		$id = $document instanceof \WP_Post ? $document->ID : Values::id( $document );
		if ( ! self::document( $id ) ) {
			return true;
		}
		if ( Indexing::shared() ) {
			return false;
		}
		$post = get_post( $id );
		if ( ! $post ) {
			return false;
		}
		if ( has_filter( 'siteorigin_premium_document_visible' ) ) {
			return (bool) apply_filters( 'siteorigin_premium_document_visible', true, $post );
		}
		if ( is_callable( array( 'SiteOrigin\Panels\DocumentAccess', 'visible' ) ) ) {
			return \SiteOrigin\Panels\DocumentAccess::visible( $post );
		}
		return LegacyAccess::canRead( $post );
	}

	/**
	 * A direct callback runs outside both WordPress block filters. Give the
	 * provider only the relevant settings, never the widget's form values.
	 */
	public static function permitted( string $name, $settings ): bool {
		if ( ! self::conditional( $settings ) ) {
			return true;
		}
		if ( Indexing::shared() || ! has_filter( 'siteorigin_premium_block_visible' ) ) {
			return false;
		}
		$rule   = (array) $settings;
		$source = array(
			'blockName' => $name,
			'attrs'     => array( 'siteoriginPremium' => $rule ),
		);
		return (bool) apply_filters( 'siteorigin_premium_block_visible', true, $rule, $source );
	}

	/** Check a Group before its children run and after a direct WP_Block render. */
	public static function beforeBlock( $html, $block, $parent = null ) {
		if ( '' === $html ) {
			return $html;
		}
		$outer = $parent instanceof \WP_Block ? $parent->parsed_block : array();
		// Core visibility metadata survives imports into pre-6.9 sites.
		// Never run the descendants of an explicitly hidden Group.
		if ( ! empty( $block['_sow_hidden'] ) || ! empty( $outer['_sow_hidden'] ) ||
			self::hidden( $block['attrs'] ?? null ) || self::hidden( $outer['attrs'] ?? null ) ) {
			return '';
		}
		if ( empty( $block['_sow_audience'] ) && empty( $block['attrs']['siteoriginPremium'] ) &&
			empty( $outer['_sow_audience'] ) && empty( $outer['attrs']['siteoriginPremium'] ) ) {
			return $html;
		}
		if ( is_callable( array( 'SiteOrigin\Panels\Audience', 'beforeBlock' ) ) &&
			false !== has_filter( 'pre_render_block', array( 'SiteOrigin\Panels\Audience', 'preRenderPattern' ) ) ) {
			return $html;
		}
		foreach ( array( $outer, $block ) as $item ) {
			if ( ! empty( $item['_sow_audience'] ) ||
				! self::permitted( $item['blockName'] ?? '', $item['attrs']['siteoriginPremium'] ?? null ) ) {
				return '';
			}
		}
		return $html;
	}

	/** Either the saved rule or a stricter live rendering context may withhold the widget. */
	public static function block( array $attrs, $block ): bool {
		if ( ! empty( $block->parsed_block['_sow_audience'] ) || ! empty( $block->parsed_block['_sow_hidden'] ) ||
			self::hidden( $attrs ) || self::hidden( $block->parsed_block['attrs'] ?? null ) ) {
			return false;
		}
		$saved = $block->parsed_block['attrs']['siteoriginPremium'] ?? null;
		$live  = $attrs['siteoriginPremium'] ?? null;
		if ( Indexing::shared() || ! has_filter( 'siteorigin_premium_block_visible' ) ) {
			if ( $live !== $saved && self::conditional( $saved ) ) {
				return false;
			}
			if ( ! self::restricted( $attrs ) ) {
				return true;
			}
			// The Editor handles complete shortcode pairs in its body before
			// rich text runs. No other setting, saved copy or shared index
			// receives an exception for a nested visibility rule.
			$text = is_array( $attrs['widgetData'] ?? null ) ? ( $attrs['widgetData']['text'] ?? null ) : null;
			if ( Indexing::shared() || ! is_string( $text ) ||
				Blocks::resolve( $block->name ?? '', $attrs ) !== Catalog::all()['editor'][0] ) {
				return false;
			}
			$attrs['widgetData']['text'] = SummarySource::outside( $text );
			return ! self::restricted( $attrs );
		}
		return self::permitted( $block->name, $live ) && ( $live === $saved || self::permitted( $block->name, $saved ) );
	}

	/**
	 * A pattern is a separate post, even when rendered inside a page or template.
	 * Check the source before its children execute. Check again on output because
	 * calling WP_Block::render() directly bypasses the outer pre-render filter.
	 */
	public static function pattern( $html, $block, $parent = null ) {
		if ( '' === $html || 'core/block' !== ( $block['blockName'] ?? '' ) ||
			false !== has_filter( 'pre_render_block', array( 'SiteOrigin\Panels\Audience', 'preRenderPattern' ) ) ) {
			return $html;
		}
		$guarded = self::inherit( $block, $block, $parent );
		if ( ! empty( $guarded['_sow_hidden'] ) || self::hidden( $guarded['attrs'] ?? null ) ||
			! empty( $guarded['_sow_audience'] ) || ! self::permitted( 'core/block', $guarded['attrs']['siteoriginPremium'] ?? null ) ) {
			return '';
		}
		$id     = Values::id( $block['attrs']['ref'] ?? null );
		$source = $id ? get_post( $id ) : null;
		if ( ! $source || 'wp_block' !== $source->post_type || 'publish' !== $source->post_status || '' !== $source->post_password ) {
			return '';
		}
		return self::available( $source ) ? $html : '';
	}

	private static function malformed( $value ): bool {
		return ! empty( $value ) && ! is_array( $value );
	}

	/**
	 * Propagate a conditional ancestor only on the rendered parse tree. Parent
	 * blocks keep their own HTML and unrelated children are never suppressed.
	 */
	public static function inherit( $block, $source, $parent = null ) {
		if ( ! $parent instanceof \WP_Block ) {
			return $block;
		}
		if ( ! empty( $parent->parsed_block['_sow_hidden'] ) || self::hidden( $parent->parsed_block['attrs'] ?? null ) ) {
			$block['_sow_hidden'] = true;
		}
		if ( ! empty( $parent->parsed_block['_sow_audience'] ) ||
			! self::permitted( $parent->name ?? '', $parent->parsed_block['attrs']['siteoriginPremium'] ?? null ) ) {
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
