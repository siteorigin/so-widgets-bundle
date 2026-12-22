<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** The PHP form API supplies an array, while a block can store layout JSON. */
final class BuilderField {
	private static $saving = 0;

	/** Keep a document's input format and avoid storing display metadata in it. */
	public static function updateBlock( \SiteOrigin_Widget $widget, array $input, array $stored ) {
		// A widget-area display choice travels with the block, but should
		// never affect validators, change detection or the widget timestamp.
		$marked = array_key_exists( '_sow_plain_title', $input );
		$plain  = Values::yes( $input['_sow_plain_title'] ?? false );
		unset( $input['_sow_plain_title'], $stored['_sow_plain_title'] );
		++self::$saving;
		try {
			$result = $widget->update( $input, $stored );
			if ( $marked && is_array( $result ) ) {
				$result['_sow_plain_title'] = $plain;
			}
			return $result;
		} finally {
			--self::$saving;
		}
	}

	private static function decode( $value, &$levels ) {
		$levels = 0;
		// Some widget-area forms encoded an already encoded builder once more.
		// Do not decode strings inside the document or strip editor slashes.
		while ( is_string( $value ) && $levels < 2 ) {
			$value = json_decode( $value, true, 64 );
			++$levels;
		}
		if ( $value instanceof \stdClass ) {
			return get_object_vars( $value );
		}
		return is_array( $value ) ? $value : null;
	}

	/** Page Builder expects associative arrays for the grids, cells and individual children. */
	private static function rows( $value, int $depth = 0 ) {
		if ( $depth >= Values::MAX_DEPTH ) {
			return null;
		}
		if ( $value instanceof \stdClass ) {
			$value = get_object_vars( $value );
		}
		if ( ! is_array( $value ) ) {
			return is_scalar( $value ) ? $value : null;
		}
		foreach ( $value as $name => $part ) {
			if ( ! is_scalar( $part ) ) {
				$value[ $name ] = self::rows( $part, $depth + 1 );
			}
		}
		return $value;
	}

	private static function mark( array $layout ): array {
		if ( ! isset( $layout['widgets'] ) || ! is_array( $layout['widgets'] ) ) {
			return $layout;
		}
		foreach ( $layout['widgets'] as $key => $row ) {
			if ( ! is_array( $row ) ) {
				continue;
			}
			// A nested instance may be reused in a sidebar on every page.
			// Preserve its previous placement, including the older info alias.
			$info                      = Values::data( $row['panels_info'] ?? $row['info'] ?? array() );
			$info['builder']           = true;
			$row['panels_info']        = $info;
			$layout['widgets'][ $key ] = $row;
		}
		return $layout;
	}

	/** Build a view for a template or Page Builder without changing editor data. */
	public static function display( $value ) {
		$layout = self::decode( $value, $layers );
		if ( ! $layout ) {
			return $value;
		}
		if ( isset( $layout['panels_data'] ) ) {
			$layout['panels_data'] = self::mark( self::rows( self::decode( $layout['panels_data'], $inner ) ?? array() ) );
			return $layout;
		}
		return self::mark( self::rows( $layout ) );
	}

	public static function sanitize( $value, $old, bool $retain_format = false ) {
		$retain_format = $retain_format || self::$saving;
		if ( $value === '' ) {
			return '';
		}
		$document = self::decode( $value, $levels );
		if ( $document === null ) {
			return $old ?? array();
		}
		$wrapped = isset( $document['panels_data'] );
		$layout  = $wrapped ? self::decode( $document['panels_data'], $inner ) : $document;
		if ( $layout === null ) {
			return $old ?? array();
		}
		$layout = Values::safeTree( $layout, 0, true );
		if ( $layout && is_callable( array( 'SiteOrigin_Panels_Admin', 'validate_layout_structure' ) ) ) {
			$layout = \SiteOrigin_Panels_Admin::validate_layout_structure( $layout );
			if ( ! is_array( $layout ) ) {
				return $old ?? array();
			}
		}

		if ( $wrapped ) {
			// Only a direct collection of children belonged to the old field.
			unset( $document['panels_data'] );
			$result                = Values::safeTree( $document, 0, true );
			$result['panels_data'] = self::encode( $layout, $inner );
		} elseif ( ! $retain_format && $levels <= 1 ) {
			$result = self::mark( $layout );
		} else {
			$result = $layout;
		}
		return self::encode( $result, $retain_format ? $levels : max( 0, $levels - 1 ) );
	}

	private static function encode( $value, int $levels ) {
		while ( $levels-- > 0 ) {
			$value = wp_json_encode( $value );
		}
		return $value;
	}
}
