<?php

use SiteOrigin\Widgets\Catalog;

defined( 'ABSPATH' ) || exit;

/**
 * Keep concrete class names for the WordPress registry, integrations that
 * subclass widgets and old pages with PHP class names in their content.
 */
abstract class SiteOrigin_Bundled_Widget extends SiteOrigin_Widget {
	public function __construct( $id = null, $name = '', $widget_options = array(), $control_options = array(), $form_options = array(), $base_folder = false ) {
		// Third-party slider and carousel subclasses supply their own identity.
		if ( $id !== null ) {
			parent::__construct( $id, $name, $widget_options, $control_options, $form_options, $base_folder );
			return;
		}
		$slug = Catalog::slug( get_class( $this ) );
		if ( ! $slug ) {
			$slug = Catalog::slug( get_parent_class( $this ) );
		}
		$this->slug = $slug;
		$definition = Catalog::all()[ $slug ];
		$options    = array(
			'description'           => SiteOrigin\Widgets\Description::get( $slug ),
			'show_instance_in_rest' => false,
		);
		if ( in_array( $slug, array( 'author-box', 'taxonomy' ), true ) ) {
			// These previews depend on the current post's author or terms.
			$options['has_preview'] = false;
		}
		// Do not present a repeater item or a nested author title as the title
		// of the entire widget in a Page Builder row.
		if ( in_array( $slug, array( 'author-box', 'blog', 'button-grid', 'features', 'hero', 'layout-slider', 'recent-posts', 'slider' ), true ) ) {
			$options['panels_title'] = false;
		}
		parent::__construct(
			$definition[1],
			$definition[2],
			$options,
			array(),
			array(),
			SOW_BUNDLE_DIR
		);
	}

	public function get_form_teaser() {
		return \SiteOrigin\Widgets\Recommendations::messages( $this, $this->slug );
	}

	public function get_template_variables( $instance, $args ) {
		return SiteOrigin\Widgets\TemplateData::export( $this->slug, (array) $instance, (array) $args );
	}

	public function get_widget_form() {
		return Catalog::schema( $this->slug );
	}

	public function get_settings_form() {
		return Catalog::schema( $this->slug, 'settings' );
	}

	public function get_less_variables( $instance ) {
		return SiteOrigin\Widgets\StyleVariables::values( $this, (string) $this->slug, (array) $instance );
	}

	public function get_style_name( $instance ) {
		if ( 'button' === $this->slug ) {
			return sanitize_key( $instance['design']['theme'] ?? 'flat' );
		}
		return 'base';
	}
}

require_once __DIR__ . '/SliderWidget.php';
require_once __DIR__ . '/CarouselWidget.php';
require_once __DIR__ . '/DisplayWidgets.php';
require_once __DIR__ . '/fields/location.class.php';

class SiteOrigin_Widget_Author_Box_Widget extends SiteOrigin_Bundled_Widget {}
require_once __DIR__ . '/PublishingWidgets.php';
require_once __DIR__ . '/ButtonWidgets.php';
require_once __DIR__ . '/ContactFields.php';
require_once __DIR__ . '/ContactWidget.php';
class SiteOrigin_Widget_Editor_Widget extends SiteOrigin_Bundled_Widget {
	public function get_template_variables( $instance, $args ) {
		return SiteOrigin\Widgets\EditorContent::template( $this, (array) $instance, (array) $args );
	}

	public function get_widget_form() {
		$fields                     = parent::get_widget_form();
		$fields['autop']['default'] = SiteOrigin\Widgets\Values::yes( $this->get_global_settings( 'autop_default' ) );
		return $fields;
	}
}
class SiteOrigin_Widget_Icon_Widget extends SiteOrigin_Bundled_Widget {}
class SiteOrigin_Widget_Image_Widget extends SiteOrigin_Bundled_Widget {
	public function get_template_variables( $instance, $args ) {
		return SiteOrigin\Widgets\Media::imageArgs( $this->add_defaults( $this->form_options(), $instance ), $this, (array) $args );
	}

	public function generate_anchor_open( $url, $link_attributes ) {
		echo '<a' . SiteOrigin\Widgets\Html::attrs( array( 'href' => SiteOrigin\Widgets\Html::url( $url ) ) + (array) $link_attributes ) . '>';
	}
}
class SiteOrigin_Widgets_ImageGrid_Widget extends SiteOrigin_Bundled_Widget {
	public function get_template_variables( $instance, $args ) {
		return SiteOrigin\Widgets\Media::gridArgs( $this->add_defaults( $this->form_options(), $instance ), $this );
	}
}
class SiteOrigin_Widget_Lottie_Player_Widget extends SiteOrigin_Bundled_Widget {
	/** Premium 1 retained a named default after moving playback direction to numeric keys. */
	public function form_options( $parent = false ) {
		$fields    = parent::form_options( $parent );
		$direction = $fields['direction'] ?? array();
		if ( 'select' === ( $direction['type'] ?? '' ) && isset( $direction['options']['1'], $direction['options']['-1'] ) && ! isset( $direction['value_aliases'] ) ) {
			$fields['direction']['value_aliases'] = array(
				'forward'  => '1',
				'backward' => '-1',
			);
		}
		return $fields;
	}

	/** Keep the callable legacy map for hosts reading old attachment metadata. */
	public function add_json_mime( $types ) {
		return (array) $types + array( 'json' => 'text/plain' );
	}

	public function get_template_variables( $instance, $args ) {
		$data = $this->add_defaults( $this->form_options(), $instance );
		return array(
			'file'       => SiteOrigin\Widgets\Media::source( $data['file'], $data['file_fallback'] ?? '' ),
			'attributes' => array_intersect_key( $data, array_flip( array( 'autoplay', 'controls', 'loop' ) ) ),
			'url'        => $data['url'],
			'new_window' => $data['new_window'],
		);
	}
}
class SiteOrigin_Widget_Simple_Masonry_Widget extends SiteOrigin_Bundled_Widget {}
class SiteOrigin_Widget_Taxonomy_Widget extends SiteOrigin_Bundled_Widget {}
class SiteOrigin_Widget_Video_Widget extends SiteOrigin_Bundled_Widget {}
