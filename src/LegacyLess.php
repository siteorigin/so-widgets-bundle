<?php
use SiteOrigin\Widgets\ExtensionStyles;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Accept the historical compiler interface. Input is the same bounded style
 * language used by extension widgets. There are no imports, expression
 * evaluators, PHP callback execution or writes to third-party directories.
 */
class SiteOrigin_LessC {
	private $variables = array();
	private $files     = array();
	private $options   = array();
	private $functions = array();

	public function __construct( $lessc = null, $sourceName = null ) {
		if ( $lessc instanceof self ) {
			$this->variables = $lessc->variables;
			$this->options   = $lessc->options;
		}
	}

	public function setImportDir( $dirs ) {
		$this->options['importDirs'] = (array) $dirs;
	}

	public function addImportDir( $dir ) {
		$this->options['importDirs'][] = $dir;
	}

	public function setFormatter( $name ) {
		$this->setOption( 'formatter', $name );
	}

	public function setPreserveComments( $preserve ) {
		$this->setOption( 'preserveComments', (bool) $preserve );
	}

	public function registerFunction( $name, $func ) {
		$this->functions[ $name ] = $func;
	}

	public function unregisterFunction( $name ) {
		unset( $this->functions[ $name ] );
	}

	public function setVariables( $variables ) {
		foreach ( (array) $variables as $key => $value ) {
			$this->setVariable( $key, $value );
		}
	}

	public function setVariable( $name, $value ) {
		$key = ltrim( Values::text( $name ), '@' );
		if ( preg_match( '/^[a-z0-9_-]+$/iD', $key ) && is_scalar( $value ) ) {
			$this->variables[ $key ] = $value;
		}
	}

	public function unsetVariable( $name ) {
		unset( $this->variables[ ltrim( Values::text( $name ), '@' ) ] );
	}

	public function setOptions( $options ) {
		foreach ( (array) $options as $name => $value ) {
			$this->setOption( $name, $value );
		}
	}

	public function setOption( $name, $value ) {
		$this->options[ $name ] = $value;
	}

	public function parse( $buffer, $presets = array() ) {
		return ExtensionStyles::sheet( $buffer, (array) $presets + $this->variables );
	}

	public function compile( $string, $name = null ) {
		return $this->parse( $string );
	}

	/** Only a local theme or plugin style may be the root of a compilation. */
	private function source( $file ) {
		if ( ! is_string( $file ) || wp_is_stream( $file ) || strpos( $file, "\0" ) !== false ) {
			return false;
		}
		$path = realpath( $file );
		if ( ! $path || ! preg_match( '/\.(?:less|css)$/iD', $path ) || ! is_file( $path ) || ! is_readable( $path ) ) {
			return false;
		}
		foreach ( array( WP_PLUGIN_DIR, SOW_BUNDLE_DIR, get_template_directory(), get_stylesheet_directory() ) as $directory ) {
			$root = realpath( $directory );
			if ( $root && strpos( $path, $root . DIRECTORY_SEPARATOR ) === 0 ) {
				return $path;
			}
		}
		return false;
	}

	public function compileFile( $fname, $outFname = null ) {
		$path = $this->source( $fname );
		if ( ! $path || $outFname ) {
			return false;
		}
		$buffer = file_get_contents( $path, false, null, 0, ExtensionStyles::MAX_BYTES + 1 );
		if ( $buffer === false || strlen( $buffer ) > ExtensionStyles::MAX_BYTES ) {
			return false;
		}
		$this->files[ $path ] = filemtime( $path );
		return $this->compile( $buffer );
	}

	public function checkedCompile( $in, $out ) {
		return $this->compileFile( $in, $out );
	}

	public function cachedCompile( $in, $force = false ) {
		$file   = is_array( $in ) ? ( $in['root'] ?? '' ) : $in;
		$result = $this->compileFile( $file );
		if ( $result === false ) {
			return false;
		}
		return array(
			'root'     => $file,
			'compiled' => $result,
			'files'    => $this->files,
			'updated'  => time(),
		);
	}

	public function ccompile( $in, $out, $less = null ) {
		return ( $less instanceof self ? $less : $this )->checkedCompile( $in, $out );
	}

	public static function cexecute( $in, $force = false, $less = null ) {
		return ( $less instanceof self ? $less : new self() )->cachedCompile( $in, $force );
	}

	public function allParsedFiles() {
		return $this->files;
	}
}

class SiteOrigin_Widgets_Less_Functions {
	public function __construct( $widget, $widget_instance ) {}

	public function registerFunctions( &$c ) {
		if ( is_callable( array( $c, 'registerFunction' ) ) ) {
			$c->registerFunction( 'length', array( $this, 'length' ) );
		}
	}

	public function length( $arg ) {
		return is_array( $arg ) && ( $arg[0] ?? '' ) === 'list' && is_array( $arg[2] ?? null ) ? count( $arg[2] ) : 1;
	}
}
