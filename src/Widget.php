<?php

use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Legacy;
use SiteOrigin\Widgets\LegacyDocument;
use SiteOrigin\Widgets\MediaBatch;
use SiteOrigin\Widgets\PasswordFields;
use SiteOrigin\Widgets\PortableMedia;
use SiteOrigin\Widgets\SettingsPasswords;
use SiteOrigin\Widgets\Posts;
use SiteOrigin\Widgets\Render;
use SiteOrigin\Widgets\SummarySource;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Public compatibility class for bundles, plugins and themes. The core render
 * path returns a string so previews and nested layouts can share it safely.
 */
abstract class SiteOrigin_Widget extends WP_Widget {
	public static $css_expire = 604800;
	protected $slug           = '';
	protected $widget_class;
	protected $base_folder;
	protected $form_options;
	protected $fields           = array();
	protected $field_ids        = array();
	protected $frontend_styles  = array();
	protected $frontend_scripts = array();
	protected $generated_css    = array();
	protected $instance_storage;
	protected $current_instance;
	private $settings_passwords = array();

	public function __construct( $id, $name, $widget_options = array(), $control_options = array(), $form_options = array(), $base_folder = false ) {
		$this->widget_class = $this->widget_class ?: get_class( $this );
		$this->form_options = $form_options;
		$this->base_folder  = $base_folder;
		parent::__construct( $id, $name, (array) $widget_options + array( 'has_preview' => true ), (array) $control_options + array( 'width' => 580 ) );
		$this->initialize();
		do_action( 'siteorigin_widgets_initialize_widget_' . $this->id_base, $this );
	}

	public function initialize() {}
	public function get_widget_form() {
		return $this->form_options; }
	public function modify_form( $form ) {
		return $form; }
	public function modify_child_widget_form( $child_widget_form, $child_widget ) {
		return $child_widget_form; }
	public function modify_instance( $instance ) {
		return $instance; }
	public function modify_stored_instance( $instance ) {
		return $instance; }
	public function get_template_name( $instance ) {
		return 'default'; }
	public function get_template_dir( $instance ) {
		return 'tpl'; }
	public function get_template_variables( $instance, $args ) {
		return array(); }
	public function get_style_name( $instance ) {
		return 'default'; }
	public function get_less_variables( $instance ) {
		return array(); }
	public function get_javascript_variables() {
		return array(); }
	public function enqueue_admin_scripts() {}
	public function show_preview_button() {
		return apply_filters( 'siteorigin_widgets_form_show_preview_button', ! empty( $this->widget_options['has_preview'] ), $this ); }

	/**
	 * Build optional preset dependencies for third-party forms. Top-level
	 * controls remain available, including the selector that changes presets.
	 * A blank, false or zero setting still counts as an intentional choice.
	 */
	public function dynamic_preset_state_handler( $state_name, $preset_data, $fields ) {
		$options = array();
		foreach ( (array) $preset_data as $choice => $definition ) {
			if ( isset( $definition['values'] ) && is_array( $definition['values'] ) ) {
				$options[ $choice ] = $definition['values'];
			}
		}
		return self::annotate_preset_fields( (string) $state_name, array_reverse( $options, true ), (array) $fields, 0 );
	}

	private static function annotate_preset_fields( $alias, array $options, array $fields, $level ) {
		if ( $level >= Values::MAX_DEPTH || ! $options ) {
			return $fields;
		}
		foreach ( $fields as $key => $field ) {
			if ( ! is_array( $field ) ) {
				continue;
			}
			$selected = array();
			foreach ( $options as $choice => $settings ) {
				if ( is_array( $settings ) && array_key_exists( $key, $settings ) ) {
					$selected[ $choice ] = $settings[ $key ];
				}
			}
			if ( ! $selected ) {
				continue;
			}
			if ( $level && empty( $field['state_handler'] ) ) {
				$match                           = $alias . '[' . implode( ',', array_keys( $selected ) ) . ']';
				$fields[ $key ]['state_handler'] = array(
					$match                  => array( 'show' ),
					'_else[' . $alias . ']' => array( 'hide' ),
				);
			}
			if ( ! empty( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$fields[ $key ]['fields'] = self::annotate_preset_fields( $alias, $selected, $field['fields'], $level + 1 );
			}
		}
		return $fields;
	}

	public function form_options( $parent = false ) {
		$schema = $this->modify_form( $this->form_options ?: $this->get_widget_form() );
		if ( $parent instanceof self ) {
			$schema = $parent->modify_child_widget_form( $schema, $this );
		}
		return $this->filters( 'form_options', $schema );
	}

	public function get_form( $form_type ) {
		if ( $form_type === 'widget' ) {
			return $this->form_options();
		}
		if ( 'metabox' === $form_type && LegacyDocument::owns( $this ) ) {
			return LegacyDocument::fields( $this->form_options() );
		}
		$fields = is_callable( array( $this, 'get_settings_form' ) ) ? $this->get_settings_form() : array();
		return $this->filters( 'settings_form', $fields );
	}

	public function has_form( $form_type = 'widget' ) {
		return count( $this->get_form( $form_type ) ) > 0;
	}

	private function filters( $hook, $value ) {
		$base  = 'siteorigin_widgets_' . $hook;
		$value = apply_filters( $base, $value, $this );
		return (array) apply_filters( $base . '_' . $this->id_base, $value, $this );
	}

	public function get_global_settings( $key = null ) {
		$saved    = get_option( 'so_widget_settings[' . $this->widget_class . ']', array() );
		$settings = $this->add_defaults( $this->get_form( 'settings' ), $saved );
		return $key === null ? $settings : ( $settings[ $key ] ?? null );
	}

	/** Exclude service passwords even when a subclass shares another class's settings. */
	public function sowb_editor_settings( array $paths, array $values ): array {
		if ( ! $paths ) {
			return $values;
		}
		$key = 'so_widget_settings[' . $this->widget_class . ']';
		return SettingsPasswords::display( $paths, $values, Values::data( get_option( $key ) ), $key );
	}

	public function save_global_settings( $values ) {
		$option = 'so_widget_settings[' . $this->widget_class . ']';
		$paths  = PasswordFields::paths( $this->get_form( 'settings' ), $this );
		$prior  = $this->settings_passwords;
		try {
			$this->settings_passwords = $paths;
			$items                    = $this->update( $values, $this->get_global_settings(), 'settings' );
		} finally {
			$this->settings_passwords = $prior;
		}
		if ( $paths && is_array( $values ) ) {
			// Use actual stored values. An extension's default may be managed
			// on the server and should never become a saved replacement.
			$source = Values::data( get_option( $option ) );
			$posted = Values::data( $values['_sow_data'] ?? $values );
			$items  = SettingsPasswords::keep( $paths, $source, $posted, $items, $option );
		}
		unset( $items['_sow_form_id'], $items['_sow_form_timestamp'] );
		update_option( $option, $items );
		return $items;
	}

	public function add_defaults( $form, $instance = array(), $level = 0 ) {
		$values = Values::defaults( (array) $form, $instance, $level, $this );
		if ( 0 === $level && 'SiteOrigin_Premium_Form' === get_class( $this ) && 'the_content' === current_filter() ) {
			return Legacy::publishing( $this, (array) $form, $values );
		}
		return $values;
	}

	protected function normalize_container_values( $form, $instance, $level = 0 ) {
		return Values::containers( (array) $form, $instance, $level, $this );
	}

	private function prepare( $input, $schema ) {
		$instance = $this->normalize_container_values( $schema, $input );
		$instance = Legacy::upgrade( $this->slug, $instance );
		return (array) $this->modify_instance( $instance );
	}

	public function update_without_saving( $instance ) {
		return $this->update( $instance, array() );
	}

	public function update( $new_instance, $old_instance, $form_type = 'widget' ) {
		$old = Values::data( $old_instance );
		if ( ! is_array( $new_instance ) ) {
			return $old;
		}
		if ( array_key_exists( '_sow_data', $new_instance ) ) {
			// Some editors decode JSON before passing the form to WP_Widget.
			$payload = $new_instance['_sow_data'];
			if ( is_string( $payload ) ) {
				$payload = json_decode( $payload, true, 64 );
			}
			if ( ! is_array( $payload ) && ! $payload instanceof stdClass ) {
				return $old;
			}
			$new_instance = Values::data( $payload );
		}
		unset( $new_instance['_sow_plain_title'], $old['_sow_plain_title'] );
		$fields = $this->get_form( $form_type );
		$data   = $form_type === 'widget' ? $this->prepare( $new_instance, $fields ) : $new_instance;
		$clean  = Values::clean( $fields, $data, $old, 0, $this, 'settings' === $form_type ? $this->settings_passwords : array() );
		if ( 'widget' === $form_type && ! $old && ( isset( $data['overlay'] ) || isset( $data['tooltip'] ) ) ) {
			$clean += Legacy::effectOptOuts( Catalog::slug( get_class( $this ) ), $data, $fields );
		}
		if ( 'widget' === $form_type && ( 'blog' === $this->slug || 'recent-posts' === $this->slug ) ) {
			$clean = Legacy::savedDate( $this->slug, $new_instance, $old, $clean, $fields );
		}
		$clean = apply_filters( 'siteorigin_widgets_sanitize_instance', $clean, $fields, $this );
		$clean = apply_filters( 'siteorigin_widgets_sanitize_instance_' . $this->id_base, $clean, $fields, $this );
		if ( ! is_array( $clean ) ) {
			return $old;
		}
		if ( $form_type === 'widget' ) {
			if ( isset( $old['_sow_form_timestamp'] ) ) {
				$clean['_sow_form_timestamp'] = $old['_sow_form_timestamp'];
			}
			if ( $clean !== $old ) {
				$clean['_sow_form_timestamp'] = (int) round( microtime( true ) * 1000 );
			}
		}
		return $clean;
	}

	public function form( $instance, $form_type = 'widget' ) {
		$this->enqueue_scripts( $form_type );
		$fields = $this->get_form( $form_type );
		$input  = $form_type === 'widget' ? $this->prepare( $instance, $fields ) : $instance;
		if ( 'settings' === $form_type ) {
			$controls = SettingsPasswords::describe( Assets::publicFields( $fields, $this ) );
			$paths    = PasswordFields::paths( $controls );
			$input    = $this->sowb_editor_settings( $paths, Values::data( $input ) );
		}
		$input = apply_filters( 'siteorigin_widgets_form_instance_' . $this->id_base, $input, $this );
		if ( ! empty( $paths ) ) {
			// The presentation filter can supply new defaults or move entire rows.
			$input = PasswordFields::omit( Values::data( $input ), $paths );
		}
		$name = $this->get_field_name( '_sow_data' );
		if ( 'siteorigin-premium' === $this->id_base && 'widget' === $form_type && LegacyDocument::owns( $this ) ) {
			if ( LegacyDocument::importer( $this, $fields ) ) {
				return '';
			}
			$fields = LegacyDocument::fields( $fields );
			$input  = LegacyDocument::display( $fields, $input );
			$name   = LegacyDocument::INPUT;
		}
		$schema = '';
		// A settings dialog can instantiate the same unregistered class with a
		// different set of fields on every request. A switched site can
		// supply different defaults from those loaded by the outer editor.
		if ( $form_type !== 'widget' || ( is_multisite() && ms_is_switched() ) || ! isset( Catalog::enrolled()[ $this->widget_class ] ) ) {
			$controls = $controls ?? Assets::publicFields( $fields, $this );
			$schema   = ' data-sow-schema="' . esc_attr( wp_json_encode( $controls, JSON_HEX_AMP ) ) . '"';
		}
		$baseline = SiteOrigin\Widgets\ClassicDrafts::baseline( $this, $input, $form_type );
		if ( $baseline ) {
			$schema .= ' data-sow-draft="' . esc_attr( $baseline ) . '"';
		}
		echo '<div class="siteorigin-widget-form sowb-mount" data-sow-class="' . esc_attr( $this->widget_class ) . '" data-sow-type="' . esc_attr( $form_type ) . '"' . $schema . '>';
		echo '<input type="hidden" class="sowb-value" name="' . esc_attr( $name ) . '" value="' . esc_attr( wp_json_encode( $input, JSON_HEX_AMP ) ) . '">';
		echo '<div class="sowb-fields-root"></div></div>';
		return '';
	}

	public function so_get_field_name( $field_name, $container = array() ) {
		$parts = array();
		foreach ( $container as $item ) {
			$parts[] = $item['name'];
			if ( ( $item['type'] ?? '' ) === 'repeater' ) {
				$parts[] = '#' . $item['name'] . '#';
			}
		}
		$parts[] = $field_name;
		$first   = array_shift( $parts );
		$key     = $parts ? $first . '[' . implode( '][', $parts ) . ']' : $first;
		$name    = $this->get_field_name( $key );
		$name    = apply_filters( 'siteorigin_widgets_get_field_name', $name );
		return apply_filters( 'siteorigin_widgets_get_field_name_' . $this->id_base, $name );
	}

	public function so_get_field_id( $field_name, $container = array(), $is_template = false ) {
		$keys   = wp_list_pluck( $container, 'name' );
		$keys[] = $field_name;
		return $this->get_field_id( implode( '-', $keys ) ) . ( $is_template ? '-_id_' : '' );
	}

	public function widget( $args, $instance ) {
		echo $this->html( $instance, $args );
	}

	protected function wrapper_defaults( $instance ) {
		return array(
			'classes' => array(),
			'data'    => array(),
		);
	}

	/** Render without mutating the source widget, its saved data or the current query. */
	public function html( $instance, $args = array(), $portable = false ) {
		static $depth = 0;
		if ( $depth >= 16 || $portable && SiteOrigin\Widgets\Audience::restricted( $instance ) ) {
			return '';
		}
		++$depth;
		Context::enter( $this, (bool) $portable );
		try {
			$fields = $this->form_options();
			$data   = $this->prepare( $instance, $fields );
			if ( $this->slug === 'blog' ) {
				$data = SiteOrigin\Widgets\BlogPaging::identify( $data, (array) $args, $this, $fields, (bool) $portable );
			}
			if ( 'blog' === $this->slug || 'recent-posts' === $this->slug ) {
				$data = Legacy::displayDate( $this->slug, $data, $fields );
			}
			$data = $this->filters( 'instance', $data );
			if ( $this->slug && Context::legacy() ) {
				$data = SiteOrigin\Widgets\Classic::design( $this->slug, $data, (array) $instance, ! empty( $args['sow_block'] ) );
			}
			$data = $this->add_defaults( $fields, $data );
			MediaBatch::repeated( $this->slug, $data, (bool) $portable );
			if ( $portable ) {
				$data = PortableMedia::project( $fields, $data );
			}
			$args                 = (array) $args + array(
				'before_widget' => '',
				'after_widget'  => '',
				'before_title'  => '<h3 class="widget-title">',
				'after_title'   => '</h3>',
			);
			$args['instance']     = $data;
			$args['sow_portable'] = (bool) $portable;
			$args['id_base']      = $this->id_base;
			// Extensions register handles here and enqueue them from template filters.
			if ( ! $portable ) {
				$this->enqueue_frontend_scripts( $data );
				$font_hook = 'siteorigin_widgets_google_font_fields_' . $this->id_base;
				if ( has_filter( $font_hook ) ) {
					foreach ( (array) apply_filters( $font_hook, array(), $data, $this ) as $font ) {
						if ( is_string( $font ) && $font !== '' ) {
							siteorigin_widget_get_font( $font );
						}
					}
				}
			}
			// Listing templates construct a live WP_Query. Never run it during
			// serialization, even if a theme normally replaces the results.
			if ( $portable && in_array( $this->slug, array( 'blog', 'recent-posts', 'post-carousel' ), true ) ) {
				$body = Posts::archive( $this->slug, $data, $args );
			} else {
				$context     = $this->get_template_variables( $data, $args );
				$editor_text = 'editor' === $this->slug ? ( $context['text'] ?? null ) : null;
				$context     = (array) apply_filters( 'siteorigin_widgets_template_variables_' . $this->id_base, $context, $data, $args, $this );
				if ( null !== $editor_text ) {
					$args['sow_rendered_editor_text'] = $editor_text;
				}
				$context['storage_hash'] = $portable || $this->slug ? '' : SiteOrigin\Widgets\InstanceStore::extension( $this, $data );
				$style                   = $portable ? '' : $this->generate_and_enqueue_instance_styles( $data );
				$body                    = $this->body( $data, $args, $context, $style, $portable );
			}
			$body = apply_filters( 'siteorigin_widgets_template', $body, $this->widget_class, $data, $this );
			$body = apply_filters( 'siteorigin_widgets_template_html_' . $this->id_base, $body, $data, $this );
			if ( $portable ) {
				$wrapper = Blocks::wrapper( $args );
				if ( $wrapper ) {
					$align = isset( $wrapper['align'] ) ? ' align' . $wrapper['align'] : '';
					$body  = Html::tag(
						'div',
						array(
							'id'    => $wrapper['anchor'] ?? '',
							'class' => trim( ( $wrapper['className'] ?? '' ) . $align ),
						),
						$body
					);
				}
				return Render::portable( $body );
			}
			$wrapper = $this->wrapper_defaults( $data );
			$classes = array_merge( array( 'so-widget-' . $this->id_base, 'so-widget-' . $style ), $wrapper['classes'] );
			if ( Context::legacy() ) {
				$classes[] = $this->slug ? 'sowb-legacy' : 'sowb-extension-legacy';
			}
			if ( ! empty( $args['className'] ) ) {
				$classes = array_merge( $classes, preg_split( '/\s+/', Values::text( $args['className'] ) ) );
			}
			$attrs = array(
				'id'    => apply_filters( 'siteorigin_widgets_wrapper_id_' . $this->id_base, $args['anchor'] ?? '', $data, $this ),
				'class' => (array) apply_filters( 'siteorigin_widgets_wrapper_classes_' . $this->id_base, $classes, $data, $this ),
			);
			foreach ( (array) apply_filters( 'siteorigin_widgets_wrapper_data_' . $this->id_base, $wrapper['data'], $data, $this ) as $name => $value ) {
				// A data attribute is a value, unlike an HTML boolean attribute.
				// Legacy extension scripts read these flags with jQuery.data().
				if ( is_bool( $value ) ) {
					$value = $value ? '1' : '0';
				}
				$attrs[ 'data-' . sanitize_key( $name ) ] = is_array( $value ) ? wp_json_encode( $value, JSON_HEX_AMP ) : $value;
			}
			do_action( 'siteorigin_widgets_before_widget_' . $this->id_base, $data, $this );
			$html = $args['before_widget'] . Html::tag( 'div', $attrs, $body ) . $args['after_widget'];
			$html = apply_filters( 'siteorigin_widgets_rendered_html_' . $this->id_base, $html, $data, $this, $args );
			Assets::rendered( $this->slug, $html );
			do_action( 'siteorigin_widgets_after_widget_' . $this->id_base, $data, $this );
			if ( is_string( $html ) && false !== strpos( $html, SummarySource::OPEN ) ) {
				$html = SummarySource::prose( $html );
			}
			return Html::live() ? $html : SiteOrigin_Widgets_Bundle_Visual_Composer::without_settings( $html );
		} finally {
			Context::leave();
			--$depth;
		}
	}

	private function body( $instance, $args, $template_vars, $css_name, $portable ) {
		if ( method_exists( $this, 'get_html_content' ) ) {
			return $this->get_html_content( $instance, $args, $template_vars, $css_name );
		}
		if ( ! $this->slug && $this instanceof SiteOrigin_Widget_Base_Carousel && isset( $template_vars['settings']['posts'] ) ) {
			return $this->carousel_markup( $template_vars['settings'], $args, $instance, $portable );
		}
		if ( ! $this->slug || ( ! $portable && has_filter( 'siteorigin_widgets_template_file_' . $this->id_base ) ) ) {
			$file = $this->template_file( $instance );
			if ( $file ) {
				if ( $this instanceof SiteOrigin_Widgets_ContactForm_Widget && ! $portable ) {
					$fields                        = SiteOrigin\Widgets\Contact::named( (array) ( $instance['fields'] ?? array() ) );
					$this->instance_hash           = SiteOrigin\Widgets\Contact::signature( $instance, $fields );
					$template_vars['storage_hash'] = $this->instance_hash;
				}
				if ( $this->slug === 'blog' && ( $template_vars['posts'] ?? null ) instanceof WP_Query ) {
					$client                        = SiteOrigin\Widgets\BlogClient::attributes( $instance, $template_vars['posts'] );
					$template_vars['storage_hash'] = $client['data-hash'];
				}
				return $this->template( $file, $instance, $args, $template_vars, $css_name );
			}
		}
		if ( ! $this->slug ) {
			return '';
		}
		$view = SiteOrigin\Widgets\TemplateData::apply( $this->slug, $instance, $template_vars );
		if ( ! $portable && has_filter( 'siteorigin_widgets_less_variables_' . $this->id_base ) ) {
			$view = SiteOrigin\Widgets\StyleVariables::apply( $this, $this->slug, $instance, $view );
		}
		return Render::body( $this->slug, $view, $args, $portable, $this );
	}

	private function template_file( $instance ): string {
		$root = $this->slug ? SOW_BUNDLE_DIR . 'widgets/' . $this->slug : ( $this->base_folder ?: siteorigin_widget_get_plugin_dir_path( $this->id_base ) );
		$dir  = $this->get_template_dir( $instance );
		$base = $this->get_template_name( $instance );
		if ( ! is_string( $root ) || ! $root || wp_is_stream( $root ) || ! is_string( $dir ) || ! is_string( $base ) || ! preg_match( '~^[\w/-]+$~D', $dir . '/' . $base ) ) {
			return '';
		}
		$folder = trailingslashit( $root ) . $dir;
		$path   = trailingslashit( $folder ) . $base . '.php';
		$file   = apply_filters( 'siteorigin_widgets_template_file_' . $this->id_base, $path, $instance, $this );
		if ( $file !== $path ) {
			return SiteOrigin\Widgets\ExtensionFiles::resolve( $file, array( 'php' ), array( $root ) );
		}
		// Built-in templates are renderer methods. Only a deliberate override uses PHP here.
		if ( $this->slug ) {
			return '';
		}
		$directory = realpath( $folder );
		$local     = realpath( $path );
		if ( ! $directory || ! $local || strpos( $local, $directory . DIRECTORY_SEPARATOR ) !== 0 ||
			pathinfo( $local, PATHINFO_EXTENSION ) !== 'php' || ! is_file( $local ) || ! is_readable( $local ) ) {
			return '';
		}
		return $local;
	}

	private function template( $file, $instance, $args, $template_vars, $css_name ): string {
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Third-party templates expect named local variables. EXTR_SKIP protects the resolved file and context.
		extract( $template_vars, EXTR_SKIP );
		ob_start();
		try {
			include $file;
			return ob_get_contents();
		} finally {
			ob_end_clean();
		}
	}

	public function sub_widget( $class, $args, $instance, $return = false ) {
		$widget = Catalog::widget( $class );
		$html   = $widget ? $widget->html( $instance, $args ) : '';
		if ( $return ) {
			return $html;
		}
		echo $html;
	}

	public function get_style_hash( $instance ) {
		$custom = apply_filters( 'siteorigin_widgets_widget_style_hash', '', $this );
		$vars   = method_exists( $this, 'get_style_hash_variables' ) ? $this->get_style_hash_variables( $instance ) : $this->get_less_variables( $instance );
		$vars   = apply_filters( 'siteorigin_widgets_less_variables_' . $this->id_base, $vars, $instance, $this );
		return $custom ?: substr( md5( wp_json_encode( $vars ) . ( $this->version ?? '' ) ), 0, 12 );
	}

	public function generate_and_enqueue_instance_styles( $instance ) {
		$css  = $this->get_instance_css( $instance );
		$name = $this->id_base . '-' . $this->get_style_name( $instance );
		if ( $css ) {
			$name  .= '-' . $this->get_style_hash( $instance );
			$before = ! $this->slug && Context::legacy() ? array_keys( $this->frontend_styles ) : array();
			Css::queue( $css, $before );
		}
		return $name;
	}

	public function get_instance_css( $instance ) {
		$css    = '';
		$custom = method_exists( $this, 'get_less_content' );
		if ( ! $this->slug || $custom || SiteOrigin\Widgets\ExtensionStyles::filtered( $this->id_base ) ) {
			$folder = $this->slug ? SOW_BUNDLE_DIR . 'widgets/' . $this->slug : ( $this->base_folder ?: siteorigin_widget_get_plugin_dir_path( $this->id_base ) );
			$source = $custom ? $this->get_less_content( $instance ) : null;
			$css    = SiteOrigin\Widgets\ExtensionStyles::render( $this, $folder, (array) $instance, $source );
		}
		return apply_filters( 'siteorigin_widgets_instance_css', $css, $instance, $this );
	}

	public function register_frontend_scripts( $scripts ) {
		foreach ( $scripts as $entry ) {
			$this->frontend_scripts[ $entry[0] ] = $entry;
		}
	}

	public function register_frontend_styles( $styles ) {
		foreach ( $styles as $entry ) {
			$this->frontend_styles[ $entry[0] ] = $entry;
		}
	}

	public function enqueue_registered_scripts( $instance ) {
		$entries = apply_filters( 'siteorigin_widgets_frontend_scripts_' . $this->id_base, $this->frontend_scripts, $instance, $this );
		foreach ( $entries as $entry ) {
			wp_enqueue_script( ...array_values( $entry ) );
		}
	}

	public function enqueue_registered_styles( $instance ) {
		$entries = apply_filters( 'siteorigin_widgets_frontend_styles_' . $this->id_base, $this->frontend_styles, $instance, $this );
		foreach ( $entries as $entry ) {
			wp_enqueue_style( ...array_values( $entry ) );
		}
	}

	public function enqueue_frontend_scripts( $instance ) {
		$style = $this->slug;
		if ( ! $style && $this instanceof SiteOrigin_Widget_Base_Carousel ) {
			$style = 'post-carousel';
		} elseif ( ! $style && $this instanceof SiteOrigin_Widget_Base_Slider ) {
			$style = 'slider';
		}
		Assets::widget( $style, $this );
		$this->enqueue_registered_scripts( $instance );
		$this->enqueue_registered_styles( $instance );
		do_action( 'siteorigin_widgets_enqueue_frontend_scripts_' . $this->id_base, $instance, $this );
	}

	public function enqueue_scripts( $form_type = false ) {
		Assets::editor();
		$this->enqueue_admin_scripts();
	}

	public function is_preview( $instance = array() ) {
		$scoped = function_exists( 'siteorigin_panels_is_css_preview' ) && siteorigin_panels_is_css_preview();
		return apply_filters( 'siteorigin_widgets_is_preview', $scoped || is_preview() || is_customize_preview() || ! empty( $GLOBALS['SITEORIGIN_PANELS_PREVIEW_RENDER'] ), $this );
	}

	public static function clear_file_cache( $force_delete = false ) {
		SiteOrigin_Widgets_Bundle::clear_file_cache( $force_delete );
	}

	public function get_stored_instance( $hash ) {
		return get_transient( 'sow_inst[' . $this->id_base . '][' . $hash . ']' );
	}

	public static function premium_url( $featured_addon = '' ) {
		$url   = 'https://siteorigin.com/downloads/premium/?featured_plugin=so-widgets-bundle';
		$addon = Values::text( $featured_addon );
		if ( $addon !== '' ) {
			$url .= '&featured_addon=' . rawurlencode( $addon );
		}
		return $url;
	}

	public function premium_teaser( $message, $featured_addon = '' ) {
		$link  = '<a href="' . esc_url( self::premium_url( $featured_addon ) ) . '" target="_blank" rel="noopener noreferrer">';
		$index = 0;
		return preg_replace_callback(
			'/%(?:([12])\$)?s/',
			static function ( $match ) use ( $link, &$index ) {
				$slot = isset( $match[1] ) ? (int) $match[1] : ++$index;
				return $slot === 1 ? $link : '</a>';
			},
			Values::text( $message )
		);
	}

	public function display_teaser_message() {
		if ( ! $this->display_siteorigin_premium_teaser() || ! is_callable( array( $this, 'get_form_teaser' ) ) ) {
			return;
		}
		$dismissed = get_user_meta( get_current_user_id(), 'teasers_dismissed', true );
		if ( is_array( $dismissed ) && ( ! empty( $dismissed[ $this->id_base ] ) || in_array( $this->id_base, $dismissed, true ) ) ) {
			return;
		}
		$items = array_filter( (array) $this->get_form_teaser(), 'is_string' );
		if ( $items ) {
			echo '<section class="siteorigin-widget-teaser">';
			foreach ( array_slice( $items, 0, 3 ) as $content ) {
				echo '<p class="siteorigin-widget-teaser-message">' . wp_kses_post( $content ) . '</p>';
			}
			echo '</section>';
		}
	}

	public function scripts_loading_message() {
		echo '<p><strong>' . esc_html__( 'Save this page and reload it to finish loading the widget controls.', 'so-widgets-bundle' ) . '</strong></p>';
	}

	public function enqueue_field_scripts( $fields ) {
		$factory = SiteOrigin_Widget_Field_Factory::single();
		foreach ( (array) $fields as $name => $field ) {
			if ( is_array( $field ) && ! empty( $field['type'] ) ) {
				$field = $factory->create_field( (string) $name, $field, $this );
			}
			if ( is_object( $field ) && is_callable( array( $field, 'enqueue_scripts' ) ) ) {
				$field->enqueue_scripts();
			}
		}
	}

	public function footer_admin_templates() {
		// A single schema powers every instance. Publish the shared definitions
		// once even when a host calls this method separately for each sidebar.
		Assets::data();
		Assets::templates( true );
	}

	public function parse_markdown( $markdown ) {
		$source = Values::text( $markdown );
		$path   = SOW_BUNDLE_DIR . 'runtime/parsedown/Parsedown.php';
		if ( PHP_VERSION_ID < 70100 || ! function_exists( 'mb_strlen' ) || ! is_file( $path ) ) {
			return wpautop( esc_html( $source ) );
		}
		require_once $path;
		$parser = new SiteOrigin\Widgets\Vendor\Parsedown();
		return wp_kses_post( $parser->setSafeMode( true )->text( $source ) );
	}

	public function display_siteorigin_premium_teaser() {
		return ! defined( 'SITEORIGIN_PREMIUM_VERSION' ) && apply_filters( 'siteorigin_premium_upgrade_teaser', true );
	}
}
