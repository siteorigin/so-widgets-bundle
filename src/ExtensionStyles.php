<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Compatibility for third-party widgets with local styles/default.less files.
 *
 * This reads a limited declaration language. It never resolves imports, runs
 * expressions, writes files or substitutes saved values into selectors. The
 * widget owns the selectors, and a unique wrapper confines rules to its body.
 */
final class ExtensionStyles {
	const MAX_BYTES     = 131072;
	const MAX_LEVELS    = 16;
	const MAX_SELECTORS = 128;

	private $properties = array();
	private $variables  = array();
	private $index      = 0;
	private $tokens     = array();

	public static function filtered( string $base ): bool {
		foreach ( array( 'less_file_' . $base, 'less_vars_' . $base, 'less_' . $base, 'styles', 'styles_vars' ) as $hook ) {
			if ( has_filter( 'siteorigin_widgets_' . $hook ) ) {
				return true;
			}
		}
		return false;
	}

	private static function read( $widget, $folder, string $name, array $instance ): string {
		if ( ! is_string( $folder ) || ! $folder || wp_is_stream( $folder ) || strpos( $folder, "\0" ) !== false ) {
			return '';
		}
		$styles  = trailingslashit( $folder ) . 'styles/';
		$default = $styles . $name . '.less';
		$choice  = apply_filters( 'siteorigin_widgets_less_file_' . $widget->id_base, $default, $instance, $widget );
		$file    = ExtensionFiles::resolve( $choice, array( 'less', 'css' ), array( $folder ) );
		if ( ! $file ) {
			return '';
		}
		if ( $choice === $default ) {
			$directory = realpath( $styles );
			$root      = realpath( $folder );
			if ( ! $directory || ! $root || strpos( $directory, $root . DIRECTORY_SEPARATOR ) !== 0 || strpos( $file, $directory . DIRECTORY_SEPARATOR ) !== 0 ) {
				return '';
			}
		}
		$text = file_get_contents( $file, false, null, 0, self::MAX_BYTES + 1 );
		return is_string( $text ) && strlen( $text ) <= self::MAX_BYTES ? $text : '';
	}

	public static function render( $widget, $folder, array $instance, $content = null ): string {
		$name = $widget->get_style_name( $instance );
		if ( ! is_string( $name ) || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $name ) ) {
			return '';
		}
		$base = $widget->id_base;
		$text = $content === null ? self::read( $widget, $folder, $name, $instance ) : $content;
		if ( ! is_string( $text ) || strlen( $text ) > self::MAX_BYTES || ( $text === '' && ! self::filtered( $base ) ) ) {
			return '';
		}
		$vars  = (array) apply_filters( 'siteorigin_widgets_less_variables_' . $base, $widget->get_less_variables( $instance ), $instance, $widget );
		$class = get_class( $widget );
		$text  = apply_filters( 'siteorigin_widgets_styles_vars', $text, $vars, $class, $instance );
		$text  = apply_filters( 'siteorigin_widgets_less_vars_' . $base, $text, $vars, $instance, $widget );
		$text  = apply_filters( 'siteorigin_widgets_styles', $text, $class, $instance );
		$text  = apply_filters( 'siteorigin_widgets_less_' . $base, $text, $instance, $widget );
		$scope = 'so-widget-' . $base . '-' . $name . '-' . $widget->get_style_hash( $instance );
		if ( $text && has_filter( 'siteorigin_widgets_less_compiler' ) ) {
			if ( ! class_exists( '\SiteOrigin_LessC', false ) ) {
				require_once SOW_BUNDLE_DIR . 'src/LegacyLess.php';
			}
			if ( method_exists( '\SiteOrigin_LessC', 'widgetVariables' ) ) {
				$compiler = new \SiteOrigin_LessC();
				$compiler->setVariables( $vars );
				$compiler = apply_filters( 'siteorigin_widgets_less_compiler', $compiler, $instance, $widget );
				// Import changed variables from the compatibility compiler only.
				// No third-party evaluator receives a visitor-supplied expression.
				if ( $compiler instanceof \SiteOrigin_LessC ) {
					$vars = $compiler->widgetVariables();
				}
			}
		}
		return self::scope( $text, $scope, $vars );
	}

	public static function scope( $source, $scope, array $variables ): string {
		if ( ! is_string( $source ) || strlen( $source ) > self::MAX_BYTES || ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $scope ) ) {
			return '';
		}
		return self::sheet( $source, $variables, '.' . $scope );
	}

	/** Compile local styles supplied by PHP extensions such as Premium. */
	public static function sheet( $source, array $variables = array(), string $parent = '' ): string {
		if ( ! is_string( $source ) || strlen( $source ) > self::MAX_BYTES || ( $parent && ! preg_match( '/^\.[a-zA-Z0-9_-]+$/D', $parent ) ) ) {
			return '';
		}
		$parser         = new self();
		$parser->tokens = self::split( $source );
		foreach ( $variables as $name => $value ) {
			if ( is_bool( $value ) ) {
				$value = $value ? 'true' : 'false';
			}
			if ( ! is_scalar( $value ) || (string) $value === '' || ! self::valid_value( (string) $value ) ) {
				continue;
			}
			$parser->properties[ ltrim( $name, '@' ) ] = (string) $value;
		}
		$css = $parser->group( array( $parent ), 0 );
		return strlen( $css ) <= self::MAX_BYTES * 4 ? $css : '';
	}

	private static function split( string $source ): array {
		$source = preg_replace( '~\/\*.*?\*\/|^[\t ]*//[^\r\n]*~ms', '', $source );
		return preg_split( '/([{};])/', $source, -1, PREG_SPLIT_DELIM_CAPTURE );
	}

	/** Restrict substituted input to a single, balanced CSS value. */
	public static function valid_value( $value ): bool {
		if ( ! is_string( $value ) || strlen( $value ) > 500 || ! preg_match( '/^[\pL\pN_ .,%#()+\/-]+$/uD', $value ) ||
			strpos( $value, '//' ) !== false || preg_match( '/(?:url|expression|image-set|paint|attr|src)\s*\(/i', $value ) ) {
			return false;
		}
		$level = 0;
		for ( $i = 0, $n = strlen( $value ); $i < $n; ++$i ) {
			if ( '(' === $value[ $i ] && ++$level > self::MAX_LEVELS ) {
				return false;
			}
			if ( ')' === $value[ $i ] && --$level < 0 ) {
				return false;
			}
		}
		return $level === 0;
	}

	/**
	 * Report whether a whole source fits this reader's declaration language.
	 * Keep this separate from compilation, which can emit the usable parts
	 * of a third-party stylesheet without executing unsupported constructs.
	 */
	public static function supported( $source ): bool {
		if ( ! is_string( $source ) || strlen( $source ) > self::MAX_BYTES ) {
			return false;
		}
		$level  = 0;
		$tokens = self::split( $source );
		for ( $i = 0, $n = count( $tokens ); $i < $n; $i += 2 ) {
			$entry     = trim( $tokens[ $i ] );
			$delimiter = $tokens[ $i + 1 ] ?? '';
			if ( '{' === $delimiter ) {
				if ( ++$level > self::MAX_LEVELS ) {
					return false;
				}
				if ( ! self::selectors( array( '' ), $entry ) &&
					! preg_match( '/^@media\s+[a-z0-9\s():._%@-]+$/iD', $entry ) &&
					! preg_match( '/^&\s+when\s+(?:not\s+)?\(\s*@[\w-]+\s*=\s*[\w-]+\s*\)$/D', $entry ) ) {
					return false;
				}
				continue;
			}
			if ( '}' === $delimiter && --$level < 0 ) {
				return false;
			}
			if ( '' === $entry || preg_match( '/^content\s*:\s*(?:"\s*"|\'\s*\')$/D', $entry ) ||
				preg_match( '/^\.font\(\s*@[\w-]+(?:\s*,\s*@[\w-]+)?\s*\)$/D', $entry ) ) {
				continue;
			}
			if ( ! preg_match( '/^@?[\w-]+\s*:\s*(.+)$/D', $entry, $parts ) ) {
				return false;
			}
			$value = preg_replace( array( '/@[\w-]+/', '/\s*!important$/' ), array( 'value', '' ), $parts[1] );
			if ( ! self::valid_value( $value ) ) {
				return false;
			}
		}
		return 0 === $level;
	}

	private function substitute( $statement ): string {
		$result = preg_replace_callback(
			'/@([\w-]+)/',
			function ( $matches ) {
				return $this->properties[ $matches[1] ] ?? $this->variables[ $matches[1] ] ?? '@missing';
			},
			$statement
		);
		return is_string( $result ) && strpos( $result, '@' ) === false ? trim( $result ) : '';
	}

	private function declaration( $entry ): string {
		if ( preg_match( '/^@([\w-]+)\s*:\s*(.+)$/sD', $entry, $parts ) ) {
			$value = $this->substitute( $parts[2] );
			if ( self::valid_value( $value ) ) {
				$this->variables[ $parts[1] ] = $value;
			}
			return '';
		}
		if ( preg_match( '/^\.font\(\s*(@[\w-]+)(?:\s*,\s*(@[\w-]+))?\s*\)$/D', $entry, $parts ) ) {
			$font = $this->substitute( $parts[1] );
			if ( $font === '' || $font === 'default' ) {
				return '';
			}
			$styles = Css::font( $font );
			if ( ! $styles && strpos( $font, ',' ) !== false && preg_match( '/^[\pL\pN ,.-]+$/uD', $font ) ) {
				$styles['font-family'] = $font;
			}
			$weight = isset( $parts[2] ) ? $this->substitute( $parts[2] ) : '';
			if ( preg_match( '/^(?:[1-9]00|bold|normal)$/D', $weight ) ) {
				$styles['font-weight'] = $weight;
			}
			return Css::style( $styles );
		}
		if ( ! preg_match( '/^([a-z][a-z0-9-]*)\s*:\s*(.+)$/siD', $entry, $parts ) ) {
			return '';
		}
		if ( $parts[1] === 'content' && preg_match( '/^(?:"\s*"|\'\s*\')$/D', $parts[2] ) ) {
			return 'content:""';
		}
		$value     = $this->substitute( $parts[2] );
		$value     = preg_replace( '/\bunit\(\s*(-?(?:\d*\.)?\d+)[a-z%]*\s*,\s*([a-z%]+)\s*\)/i', '$1$2', $value );
		$important = substr( $value, -10 ) === '!important';
		if ( $important ) {
			$value = rtrim( substr( $value, 0, -10 ) );
		}
		if ( ! self::valid_value( $value ) || in_array( $value, array( 'true', 'false', 'default' ), true ) ) {
			return '';
		}
		return Css::style( array( $parts[1] => $value . ( $important ? '!important' : '' ) ) );
	}
	/** Flatten nested LESS selectors and keep every emitted selector scoped. */
	private static function selectors( $parents, $label ) {
		if ( strlen( $label ) > 900 || ! preg_match( '/^[\w .\s#,&:>+~%()-]+$/D', $label ) ) {
			return array();
		}
		$result = array();
		foreach ( explode( ',', $label ) as $selector ) {
			$selector = trim( $selector );
			if ( $selector === '' || substr_count( $selector, '&' ) > 1 || strpos( $selector, '&' ) > 0 ) {
				return array();
			}
			foreach ( $parents as $parent ) {
				if ( count( $result ) >= self::MAX_SELECTORS || strlen( $parent ) > 1500 ) {
					return array();
				}
				$result[] = $selector[0] === '&' ? $parent . substr( $selector, 1 ) : ltrim( $parent . ' ' . $selector );
			}
		}
		return $result;
	}

	private function branch( $label, $parents, $depth ) {
		if ( preg_match( '/^@media\s*(.+)$/siD', $label, $parts ) ) {
			$query = $this->substitute( $parts[1] );
			$valid = strlen( $query ) <= 240 && preg_match( '/^[a-z0-9\s():._%-]+$/iD', $query );
			$inner = $this->group( $valid ? $parents : array(), $depth );
			return $inner ? '@media ' . $query . '{' . $inner . '}' : '';
		}
		if ( preg_match( '/^&\s+when\s+(?:(not)\s+)?\(\s*(@[\w-]+)\s*=\s*([\w-]+)\s*\)$/D', $label, $parts ) ) {
			$actual  = $this->substitute( $parts[2] );
			$include = $actual !== '' && ( ( $actual === $parts[3] ) === empty( $parts[1] ) );
			return $this->group( $include ? $parents : array(), $depth );
		}
		if ( strpos( $label, ' when ' ) !== false ) {
			return $this->group( array(), $depth );
		}
		return $this->group( self::selectors( $parents, $label ), $depth );
	}

	private function group( $parents, $depth ): string {
		if ( ! $parents || $depth > self::MAX_LEVELS ) {
			$open = 1;
			while ( $open && isset( $this->tokens[ $this->index ] ) ) {
				$token = $this->tokens[ $this->index++ ];
				if ( $token === '{' ) {
					++$open;
				}
				if ( $token === '}' ) {
					--$open;
				}
			}
			return '';
		}
		$local        = $this->variables;
		$nested       = '';
		$declarations = array();
		while ( isset( $this->tokens[ $this->index ] ) ) {
			$entry = trim( $this->tokens[ $this->index++ ] );
			$stop  = $this->tokens[ $this->index++ ] ?? '';
			if ( $stop === '{' ) {
				$nested .= $this->branch( $entry, $parents, $depth + 1 );
				if ( strlen( $nested ) > self::MAX_BYTES * 4 ) {
					$this->index = count( $this->tokens );
					return '';
				}
			} elseif ( $entry !== '' ) {
				$value = $this->declaration( $entry );
				if ( $value !== '' ) {
					$declarations[] = $value;
				}
			}
			if ( $stop === '}' ) {
				break;
			}
		}
		$this->variables = $local;
		$head            = $declarations && $parents !== array( '' ) ? implode( ',', $parents ) . '{' . implode( ';', $declarations ) . '}' : '';
		return $head . $nested;
	}
}
