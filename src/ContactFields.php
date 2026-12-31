<?php
use SiteOrigin\Widgets\Contact;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Input controls in a public contact form have a separate extension registry from admin fields. */
abstract class SiteOrigin_Widget_ContactForm_Field_Base {
	protected $options;
	public $type;

	public function __construct( $options ) {
		$this->options = (array) $options;
		$this->initialize( $this->options );
	}

	protected function initialize( $options ) {}

	abstract protected function render_field( $options );

	public function render() {
		$this->render_field( $this->options );
	}

	public static function add_custom_attrs( $type, $options = array() ) {
		echo ltrim( Html::attrs( self::attributes( $type, (array) $options ) ) ) . ' ';
	}

	public static function attributes( $type, array $options ): array {
		$attrs       = array();
		$description = ! empty( $options['has_description'] );
		$invalid     = ! empty( $options['sow_invalid'] );
		$id          = Values::text( $options['field_id'] ?? '' );
		if ( $description || $invalid ) {
			$attrs['aria-describedby'] = trim( ( $description ? $id . '-description' : '' ) . ( $invalid ? ' ' . $id . '-error' : '' ) );
		}
		if ( $invalid ) {
			$attrs['aria-invalid'] = 'true';
		}
		return (array) apply_filters( 'siteorigin_widgets_contact_field_attr', $attrs, $type, $options );
	}

	public static function register(): array {
		$default  = 'SiteOrigin_Widget_ContactForm_Field_';
		$prefixes = (array) apply_filters( 'siteorigin_widgets_contact_form_field_class_prefixes', array( $default ) );
		$paths    = (array) apply_filters( 'siteorigin_widgets_contact_form_field_class_paths', array() );
		$loader   = SiteOrigin_Widget_Field_Class_Loader::single();
		if ( $paths ) {
			$loader->add_class_prefixes( $prefixes, 'contact' );
			$loader->add_class_paths( $paths, 'contact' );
		}
		return array_unique( array_merge( $prefixes, array( $default ) ) );
	}

	public static function display( $type, array $options ): string {
		$control = SiteOrigin_Widget_ContactForm_Field_Text::class;
		if ( is_string( $type ) && preg_match( '/^[a-zA-Z0-9_-]+$/D', $type ) ) {
			$suffix = str_replace( ' ', '_', ucwords( strtr( $type, '_-', '  ' ) ) );
			foreach ( self::register() as $prefix ) {
				if ( ! is_string( $prefix ) || ! $prefix ) {
					continue;
				}
				$class = $prefix . $suffix;
				if ( is_subclass_of( $class, self::class ) && ( new ReflectionClass( $class ) )->isInstantiable() ) {
					$control = $class;
					break;
				}
			}
		}
		// The 1.x location field numbers a key which Contact has already
		// numbered. Only adapt the renderer installed by that add-on.
		if ( 'location' === $type && 'SiteOrigin_Widget_ContactForm_Field_Location' === $control && class_exists( 'SiteOrigin_Premium_Plugin_Contact_Form_Fields', false ) ) {
			$owner = new ReflectionClass( 'SiteOrigin_Premium_Plugin_Contact_Form_Fields' );
			$file  = new ReflectionClass( $control );
			if ( wp_normalize_path( $file->getFileName() ) === dirname( wp_normalize_path( $owner->getFileName() ) ) . '/fields/location.class.php' ) {
				return SiteOrigin\Widgets\Map::contact( $options );
			}
		}
		ob_start();
		try {
			$instance = new $control( $options );
			$instance->render();
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}
}

trait SiteOrigin_Contact_Standard_Control {
	public function render_field( $options ) {
		echo Contact::input( static::CONTROL, (array) $options );
	}
}

class SiteOrigin_Widget_ContactForm_Field_Text extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'text';
	public $type  = 'text';
}

class SiteOrigin_Widget_ContactForm_Field_Email extends SiteOrigin_Widget_ContactForm_Field_Text {
	const CONTROL = 'email';
}

class SiteOrigin_Widget_ContactForm_Field_Tel extends SiteOrigin_Widget_ContactForm_Field_Text {
	const CONTROL = 'tel';
}

class SiteOrigin_Widget_ContactForm_Field_Number extends SiteOrigin_Widget_ContactForm_Field_Text {
	const CONTROL = 'number';
}

class SiteOrigin_Widget_ContactForm_Field_Name extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'name';
}

class SiteOrigin_Widget_ContactForm_Field_Subject extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'subject';
}

class SiteOrigin_Widget_ContactForm_Field_TextArea extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'textarea';
}

class SiteOrigin_Widget_ContactForm_Field_Select extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'select';
}

class SiteOrigin_Widget_ContactForm_Field_Checkboxes extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'checkboxes';
}

class SiteOrigin_Widget_ContactForm_Field_Radio extends SiteOrigin_Widget_ContactForm_Field_Base {
	use SiteOrigin_Contact_Standard_Control;

	const CONTROL = 'radio';
}
/** Retained for extensions registering their public control folders during init. */
function contactform_fields_class_paths( $class_paths = array() ) {
	SiteOrigin_Widget_ContactForm_Field_Base::register();
	return $class_paths;
}

add_action( 'init', 'contactform_fields_class_paths', 10, 0 );
