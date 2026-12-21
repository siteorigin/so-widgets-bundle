<?php
use SiteOrigin\Widgets\ExtensionStyles;

defined( 'ABSPATH' ) || exit;

/**
 * Public compatibility checks for the local style language. A successful
 * check describes this plugin's declaration reader. It does not authorize
 * passing a string to a separate evaluator or external stylesheet loader.
 */
class SiteOrigin_Widgets_Less_Value_Guard {
	public static function check_variable( $value ) {
		if ( ! is_scalar( $value ) ) {
			return 'not scalar';
		}
		if ( '' === (string) $value || ExtensionStyles::valid_value( (string) $value ) ) {
			return true;
		}
		return 'unsupported value';
	}

	public static function check_mixin_argument( $name, $value ) {
		if ( ! is_string( $name ) || ! preg_match( '/^[a-z_][a-z0-9_-]*$/iD', $name ) ) {
			return 'argument name';
		}
		return self::check_variable( $value );
	}

	/** Keep commas within rgb(), calc() and other grouped values together. */
	public static function check_mixin_call( $arguments, $names ) {
		if ( ! is_string( $arguments ) || ! is_array( $names ) || count( $names ) > 128 || strlen( $arguments ) > 65536 ||
			! preg_match( '/^\h*\((.*)\)\h*;?\h*$/D', $arguments, $call ) ) {
			return 'argument list';
		}
		$names = array_values( $names );
		$body  = $call[1];
		if ( ! $names && '' === trim( $body ) ) {
			return true;
		}
		$depth = 0;
		$start = 0;
		$index = 0;
		$size  = strlen( $body );
		for ( $i = 0; $i <= $size; ++$i ) {
			$c = $body[ $i ] ?? ',';
			if ( '(' === $c ) {
				++$depth;
			} elseif ( ')' === $c ) {
				--$depth;
			}
			if ( $depth < 0 || $depth > ExtensionStyles::MAX_LEVELS ) {
				return 'argument grouping';
			}
			if ( 0 !== $depth || ',' !== $c ) {
				continue;
			}
			$part = trim( substr( $body, $start, $i - $start ) );
			if ( ! preg_match( '/^@([\w-]+)\h*:\h*(.+)$/D', $part, $argument ) || ( $names[ $index ] ?? null ) !== $argument[1] ) {
				return 'argument order';
			}
			$checked = self::check_mixin_argument( $argument[1], $argument[2] );
			if ( true !== $checked ) {
				return $checked;
			}
			++$index;
			$start = $i + 1;
		}
		return 0 === $depth && count( $names ) === $index ? true : 'argument count';
	}

	public static function check_stylesheet( $less ) {
		return ExtensionStyles::supported( $less ) ? true : 'unsupported stylesheet';
	}

	/** Keep diagnostics off by default and avoid disclosing any saved value. */
	public static function refused( $widget, $name, $reason ) {
		if ( ! defined( 'SITEORIGIN_WIDGETS_DEBUG' ) || ! SITEORIGIN_WIDGETS_DEBUG ) {
			return;
		}
		$base    = sanitize_key( $widget->id_base ?? '' );
		$setting = is_string( $name ) ? sanitize_key( $name ) : '';
		trigger_error( sprintf( 'SiteOrigin Widgets skipped style setting %s for %s.', $setting, $base ), E_USER_NOTICE );
	}
}
