<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Apply caller-verified WXR selections to declared controls only. */
final class ImportedMedia {
	private static $depth = 0;

	/**
	 * Report declared media IDs as integers, including unchanged selections.
	 * Link observations require explicit 'post: ID' keys from ImportedLinks.
	 */
	public static function instance( string $class, array $settings, array $ids, $observe = null ): array {
		if ( ( ! $ids && ! $observe ) || ! $settings || self::$depth >= Values::MAX_DEPTH ) {
			return $settings;
		}
		++self::$depth;
		try {
			return self::fields( self::schema( $class ), $settings, $ids, 0, $observe, $ids ? self::selectors( $class ) : array() );
		} finally {
			--self::$depth;
		}
	}

	/** The optional Cards add-on can identify its own inactive post selector for WXR only. */
	public static function cards(): bool {
		$class = 'SiteOrigin_Premium_Post_Carousel_Cards';
		return ! isset( $GLOBALS['wp_widget_factory']->widgets[ $class ] ) && ! class_exists( $class, false ) &&
			true === apply_filters( 'siteorigin_widgets_import_dormant_cards_posts', false );
	}

	/** Never instantiate a class named by an import or run its update or template. */
	private static function schema( string $class ): array {
		$slug   = Catalog::slug( $class );
		$widget = $GLOBALS['wp_widget_factory']->widgets[ $class ] ?? null;
		if ( $widget instanceof \SiteOrigin_Widget && get_class( $widget ) === $class ) {
			$fields = (array) $widget->form_options();
		} elseif ( $slug && Catalog::all()[ $slug ][0] === $class ) {
			$fields = Catalog::schema( $slug );
		} elseif ( 'SiteOrigin_Premium_Post_Carousel_Cards' === $class && self::cards() ) {
			$fields = array( 'posts' => array( 'type' => 'posts' ) );
		} else {
			return array();
		}
		if ( 'SiteOrigin_Widget_Author_Box_Widget' === $class ) {
			return ImportedAuthor::schema( $fields );
		}
		if ( 'video' === $slug && isset( $fields['video']['fields']['self_sources']['fields']['self_video'] ) ) {
			// The former single selection can coexist with the newer source list.
			$fields['video']['fields']['self_video'] = $fields['video']['fields']['self_sources']['fields']['self_video'];
		}
		return $fields;
	}

	/** Require both a declaration from code and a matching widget control. */
	private static function selectors( string $class ): array {
		$slug   = Catalog::slug( $class );
		$fields = $slug && Catalog::all()[ $slug ][0] === $class ? Catalog::schema( $slug ) : array();
		return (array) apply_filters( 'siteorigin_widgets_imported_post_fields', $fields, $class );
	}

	private static function fields( array $fields, array $data, array $ids, int $depth, $observe, array $base ): array {
		if ( $depth >= Values::MAX_DEPTH ) {
			return $data;
		}
		foreach ( $fields as $name => $field ) {
			if ( ! is_array( $field ) || ! isset( $data[ $name ] ) ) {
				continue;
			}
			$type     = $field['type'] ?? '';
			$value    = $data[ $name ];
			$original = ( $base[ $name ]['type'] ?? null ) === $type ? $base[ $name ] : array();
			if ( 'link' === $type && $original && is_string( $value ) && isset( $ids[ $value ] ) &&
				preg_match( '/^post: [1-9][0-9]*$/D', $value ) && Values::id( substr( $value, 6 ) ) ) {
				if ( $observe ) {
					$observe( $value );
				}
				$target = Values::id( $ids[ $value ] );
				if ( $target ) {
					$data[ $name ] = 'post: ' . $target;
				}
			} elseif ( 'posts' === $type && $original ) {
				$data[ $name ] = ImportedQuery::rewrite( $value, $ids, $observe );
			} elseif ( 'media' === $type ) {
				$data[ $name ] = self::id( $value, $ids, $observe );
			} elseif ( in_array( $type, Values::MULTIPLE_MEDIA, true ) && empty( $field['repeater'] ) ) {
				$data[ $name ] = self::multiple( $value, $ids, $observe );
			} elseif ( 'builder' === $type && is_callable( array( \SiteOrigin\Panels\ImportedMedia::class, 'layout' ) ) ) {
				$data[ $name ] = self::layout( $value, $ids, $observe );
			} elseif ( $value && is_array( $value ) ) {
				$children = (array) ( $field['fields'] ?? array() );
				$declared = (array) ( $original['fields'] ?? array() );
				if ( 'widget' === $type && is_string( $field['class'] ?? null ) ) {
					$children += self::schema( $field['class'] );
					$declared  = ( $original['class'] ?? null ) === $field['class'] ? self::selectors( $field['class'] ) : array();
				}
				if ( 'repeater' === $type && $children ) {
					foreach ( $value as $key => $row ) {
						if ( is_array( $row ) ) {
							$data[ $name ][ $key ] = self::fields( $children, $row, $ids, $depth + 1, $observe, $declared );
						}
					}
				} elseif ( $children && in_array( $type, array( 'section', 'toggle', 'widget' ), true ) ) {
					$data[ $name ] = self::fields( $children, $value, $ids, $depth + 1, $observe, $declared );
				}
			}
		}
		return $data;
	}

	private static function id( $value, array $ids, $observe ) {
		$from = Values::id( $value );
		if ( $from && $observe ) {
			$observe( $from );
		}
		$to = $from ? Values::id( $ids[ $from ] ?? 0 ) : 0;
		if ( ! $to || $to === $from ) {
			return $value;
		}
		return is_string( $value ) ? (string) $to : $to;
	}

	private static function multiple( $value, array $ids, $observe ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $item ) {
				$value[ $key ] = self::id( $item, $ids, $observe );
			}
			return $value;
		}
		if ( is_string( $value ) && preg_match( '/^\s*(?:\d+(?:\s*,\s*\d+)*|\[\s*(?:"\d+"|\d+)(?:\s*,\s*(?:"\d+"|\d+))*\s*\])\s*$/D', $value ) ) {
			return preg_replace_callback(
				'/\d+/',
				static function ( $match ) use ( $ids, $observe ) {
					return self::id( $match[0], $ids, $observe );
				},
				$value
			);
		}
		return self::id( $value, $ids, $observe );
	}

	/** Some older forms encoded the builder or its panels_data member twice. */
	private static function layout( $value, array $ids, $observe, int $level = 0 ) {
		if ( $level > 5 ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			$decoded = json_decode( $value, true, 64, JSON_BIGINT_AS_STRING );
			if ( ! is_array( $decoded ) && ! is_string( $decoded ) ) {
				return $value;
			}
			$changed = self::layout( $decoded, $ids, $observe, $level + 1 );
			if ( $decoded === $changed ) {
				return $value;
			}
			if ( is_array( $changed ) && is_callable( array( \SiteOrigin\Panels\BlockSpans::class, 'restoreContainers' ) ) ) {
				$changed = \SiteOrigin\Panels\BlockSpans::restoreContainers( $changed, json_decode( $value, false, 64, JSON_BIGINT_AS_STRING ) );
			}
			return wp_json_encode( $changed ) ?: $value;
		}
		if ( is_array( $value ) && isset( $value['panels_data'] ) ) {
			$value['panels_data'] = self::layout( $value['panels_data'], $ids, $observe, $level + 1 );
		} elseif ( is_array( $value ) && isset( $value['widgets'] ) ) {
			$value = \SiteOrigin\Panels\ImportedMedia::layout( $value, $ids, $observe );
		}
		return $value;
	}

	/** Keep all neighboring bytes intact. The normal post save creates the new public copy. */
	public static function blocks( string $source, array $ids, $isLate = null, &$refresh = false ): string {
		if ( ( ! $ids && ! $isLate ) || false === strpos( $source, 'wp:sowb/' ) ) {
			return $source;
		}
		$out    = '';
		$offset = 0;
		foreach ( BlockContent::tokens( $source, true, true ) as $block ) {
			$attrs = $block['attrs'];
			if ( ( $attrs['widgetClass'] ?? $block['class'] ) !== $block['class'] ||
				( ! empty( $block['inactive'] ) && ! self::cards() ) ) {
				continue;
			}
			// Bundle 1.67 marked inactive widgets as missing during migration
			// (f65ce693). Keep that flag, including on the generic Cards block.
			$class = $block['class'];
			$cards = false;
			if ( ! empty( $attrs['widgetNotFound'] ) ) {
				$cards = Blocks::LEGACY === $block['name'] && 'SiteOrigin_Premium_Post_Carousel_Cards' === $class;
				if ( true !== $attrs['widgetNotFound'] || ( ! $cards && $class !== ( Catalog::all()[ Catalog::slug( $class ) ][0] ?? '' ) ) ) {
					continue;
				}
			}
			// Hidden controls still need remapping. Their unchanged IDs cannot add
			// anything to the public copy if an attachment arrives later.
			$visible  = $isLate && ! $block['conditional'] && ! Audience::guarded( $attrs );
			$observe  = $isLate ? static function ( $id, $displayed = true ) use ( $isLate, $visible, &$refresh ) {
				$displayed = $visible && $displayed;
				if ( $isLate( $id, $displayed ) && $displayed ) {
					$refresh = true;
				}
			} : null;
			$settings = $attrs['widgetData'];
			if ( $cards ) {
				// A historical missing-widget marker can enable only the selector
				// declared by Premium and confirmed by the active or dormant schema.
				if ( ! isset( $settings['posts'] ) || 'posts' !== ( self::schema( $class )['posts']['type'] ?? '' ) ||
					'posts' !== ( self::selectors( $class )['posts']['type'] ?? '' ) ) {
					continue;
				}
				$settings['posts'] = ImportedQuery::rewrite( $settings['posts'], $ids, $observe );
			} else {
				$settings = self::instance( $class, $settings, $ids, $observe );
			}
			if ( $settings === $attrs['widgetData'] ) {
				continue;
			}
			$attrs['widgetData'] = $settings;
			$body                = isset( $block['opening'] ) ?
				substr( $source, $block['start'] + $block['opening'], $block['length'] - $block['opening'] - $block['closing'] ) : '';
			$out                .= substr( $source, $offset, $block['start'] - $offset );
			$out                .= BlockContent::serialize( $source, $block, $attrs, $body );
			$offset              = $block['start'] + $block['length'];
		}
		return $out . substr( $source, $offset );
	}
}
