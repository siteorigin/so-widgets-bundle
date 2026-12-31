<?php

use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Resolve a field type from the widget definition supplied by an extension. */
class SiteOrigin_Widget_Field_Class_Loader {
	private $prefixes = array();
	private $paths    = array();

	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function __construct() {
		spl_autoload_register( array( $this, 'load_field_class' ) );
		add_action( 'init', array( $this, 'extend' ), 5 );
	}

	public function add_class_prefixes( $class_prefixes, $group = 'base' ) {
		foreach ( (array) $class_prefixes as $prefix ) {
			if ( is_string( $prefix ) && preg_match( '/^[a-zA-Z_\\\\][a-zA-Z0-9_\\\\]*$/D', $prefix ) ) {
				if ( ! in_array( $prefix, (array) ( $this->prefixes[ $group ] ?? array() ), true ) ) {
					$this->prefixes[ $group ][] = $prefix;
				}
			}
		}
	}

	public function add_class_paths( $class_paths, $group = 'base' ) {
		foreach ( (array) $class_paths as $path ) {
			if ( is_string( $path ) && is_dir( $path ) ) {
				if ( ! in_array( $path, (array) ( $this->paths[ $group ] ?? array() ), true ) ) {
					$this->paths[ $group ][] = $path;
				}
			}
		}
	}

	public function extend() {
		$this->add_class_prefixes( apply_filters( 'siteorigin_widgets_field_class_prefixes', array() ), 'extensions' );
		$this->add_class_paths( apply_filters( 'siteorigin_widgets_field_class_paths', array() ), 'extensions' );
		$this->prefixes = (array) apply_filters( 'siteorigin_widgets_field_registered_class_prefixes', $this->prefixes );
		$this->paths    = (array) apply_filters( 'siteorigin_widgets_field_registered_class_paths', $this->paths );
	}

	public function load_field_class( $field_classname ) {
		if ( ! is_string( $field_classname ) || ! $this->paths ) {
			return;
		}
		foreach ( $this->prefixes as $group => $prefixes ) {
			foreach ( (array) $prefixes as $prefix ) {
				if ( ! is_string( $prefix ) || $prefix === '' || strpos( $field_classname, $prefix ) !== 0 ) {
					continue;
				}
				$local = substr( $field_classname, strlen( $prefix ) );
				if ( ! preg_match( '/^[a-zA-Z0-9_]+$/D', $local ) ) {
					continue;
				}
				$key = strtolower( str_replace( '_', '-', $local ) );
				foreach ( (array) ( $this->paths[ $group ] ?? array() ) as $folder ) {
					$root = is_string( $folder ) ? realpath( $folder ) : false;
					if ( ! $root ) {
						continue;
					}
					foreach ( array( $key . '.class.php', $key . '.php' ) as $filename ) {
						$file = realpath( $root . DIRECTORY_SEPARATOR . $filename );
						if ( $file && dirname( $file ) === $root && is_file( $file ) ) {
							require_once $file;
							if ( class_exists( $field_classname, false ) ) {
								return;
							}
						}
					}
				}
			}
		}
	}
}

class SiteOrigin_Widget_Field_Factory {
	public static function single() {
		static $instance;
		if ( ! $instance ) {
			$instance = new self();
		}
		return $instance;
	}

	public function class_name( $type ) {
		$type = Values::text( $type );
		if ( ! preg_match( '/^[a-zA-Z0-9_-]+$/D', $type ) ) {
			return '';
		}
		$suffix   = str_replace( ' ', '_', ucwords( strtr( $type, '_-', '  ' ) ) );
		$prefixes = apply_filters( 'siteorigin_widgets_field_class_prefixes', array( 'SiteOrigin_Widget_Field_' ) );
		foreach ( array_unique( array_merge( (array) $prefixes, array( 'SiteOrigin_Widget_Field_' ) ) ) as $prefix ) {
			if ( ! is_string( $prefix ) || ! $prefix ) {
				continue;
			}
			$name = $prefix . $suffix;
			if ( is_subclass_of( $name, SiteOrigin_Widget_Field_Base::class ) && ! ( new ReflectionClass( $name ) )->isAbstract() ) {
				return $name;
			}
		}
		return '';
	}

	public function create_field( $field_name, $field_options, SiteOrigin_Widget $for_widget, $for_repeater = array(), $is_template = false ) {
		$options = (array) $field_options + array( 'type' => 'text' );
		$class   = $this->class_name( $options['type'] ) ?: SiteOrigin_Widget_Field_Error::class;
		$id      = $for_widget->so_get_field_id( $field_name, $for_repeater, $is_template );
		$name    = $for_widget->so_get_field_name( $field_name, $for_repeater );
		return new $class( $field_name, $id, $name, $options, $for_widget, $for_repeater );
	}

	/** Give custom PHP callbacks their stored counterpart, including false and zero. */
	public static function filter_value( $value, $callback, $old_value ) {
		if ( ! $callback ) {
			return $value;
		}
		if ( is_string( $callback ) ) {
			switch ( $callback ) {
				case 'url':
					return sow_esc_url_raw( $value );
				case 'email':
					return sanitize_email( Values::text( $value ) );
				case 'number':
					return is_numeric( $value ) ? $value + 0 : '';
				case 'text':
					return sanitize_text_field( Values::text( $value ) );
			}
		}
		if ( is_callable( $callback ) ) {
			try {
				if ( is_array( $callback ) ) {
					$signature = new ReflectionMethod( $callback[0], $callback[1] );
				} elseif ( is_string( $callback ) && strpos( $callback, '::' ) !== false ) {
					list( $class, $method ) = explode( '::', $callback, 2 );
					$signature              = new ReflectionMethod( $class, $method );
				} elseif ( is_object( $callback ) && ! $callback instanceof Closure ) {
					$signature = new ReflectionMethod( $callback, '__invoke' );
				} else {
					$signature = new ReflectionFunction( $callback );
				}
			} catch ( ReflectionException $exception ) {
				// A dynamic method handled by __call() or __callStatic() has no
				// reflectable signature. It still uses the two-argument contract.
				return $callback( $value, $old_value );
			}
			if ( $signature->isInternal() && $signature->getNumberOfRequiredParameters() < 2 ) {
				return $callback( $value );
			}
			return $callback( $value, $old_value );
		}
		if ( is_string( $callback ) ) {
			return apply_filters( 'siteorigin_widgets_sanitize_field_' . $callback, $value, $old_value );
		}
		return $value;
	}
}
