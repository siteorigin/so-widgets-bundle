<?php
use SiteOrigin\Widgets\Assets;
use SiteOrigin\Widgets\CarouselPages;
use SiteOrigin\Widgets\CarouselStyle;
use SiteOrigin\Widgets\CarouselTheme;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Css;
use SiteOrigin\Widgets\Html;
use SiteOrigin\Widgets\Posts;
use SiteOrigin\Widgets\Queries;
use SiteOrigin\Widgets\Slides;
use SiteOrigin\Widgets\StyleVariables;
use SiteOrigin\Widgets\TemplateData;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/**
 * Carousel extension API. Editors keep nested responsive settings. Add-ons
 * that consume the previous flat JSON format receive a projection of them.
 */
abstract class SiteOrigin_Widget_Base_Carousel extends SiteOrigin_Bundled_Widget {
	public $global_settings;

	private $published_settings;

	/**
	 * Publish the defaults in the screen-by-screen structure used by 1.x
	 * extensions. A supplied override remains authoritative. Otherwise use
	 * the current filters and translated field labels, even after a switch.
	 */
	private function controls() {
		if ( $this->global_settings && is_array( $this->global_settings ) && $this->global_settings !== $this->published_settings ) {
			return $this->global_settings;
		}
		$responsive = Catalog::schema( 'anything-carousel', 'settings' )['responsive']['fields'];
		$groups     = array(
			'desktop'          => $responsive['desktop']['fields'],
			'tablet_landscape' => $responsive['tablet']['fields']['landscape']['fields'],
			'tablet_portrait'  => $responsive['tablet']['fields']['portrait']['fields'],
			'mobile'           => $responsive['mobile']['fields'],
		);
		$options    = array( 'breakpoints' => array() );
		foreach ( $groups as $device => $fields ) {
			foreach ( $fields as $name => $field ) {
				if ( array_key_exists( 'default', $field ) ) {
					$key                        = 'breakpoint' === $name ? 'breakpoints' : $name;
					$options[ $key ][ $device ] = $field['default'];
				}
				if ( $name === 'navigation' || $name === 'navigation_dots' ) {
					$options[ $name . '_label' ] = $field['label'];
				}
			}
		}
		$this->global_settings    = array_replace( $options, (array) $this->override_carousel_settings() );
		$this->published_settings = $this->global_settings;
		return $this->global_settings;
	}

	public function initialize() {
		add_action( 'wp_enqueue_scripts', array( $this, 'register_assets' ) );
	}

	public function register_assets() {
		do_action( 'siteorigin_widgets_carousel_register_assets', $this );
	}

	public function override_carousel_settings() {
		return array();
	}

	/** Some extensions call the base widget constructor with their own identity. */
	private function carousel_type() {
		return $this->slug ?: ( $this instanceof SiteOrigin_Widget_PostCarousel_Widget ? 'post-carousel' : 'anything-carousel' );
	}

	private function definition( $settings = false ) {
		return Catalog::schema( $this->carousel_type(), $settings ? 'settings' : 'fields' );
	}

	/**
	 * The shared form contains controls that the base Post Carousel hides.
	 * An add-on can remove a restriction or provide its own per-screen values.
	 * Keep widget fields inheriting global numbers until a user sets a value.
	 */
	private function screen_fields( $screen, $fields, $overrides, $settings ) {
		if ( isset( $overrides['navigation_label'] ) && is_string( $overrides['navigation_label'] ) ) {
			$fields['navigation']['label'] = $overrides['navigation_label'];
		}
		$dots = $overrides['navigation_dots_label'] ?? null;
		if ( isset( $overrides['slides_to_show'] ) && ! $overrides['slides_to_show'] ) {
			unset( $fields['slides_to_show'] );
		}
		if ( isset( $dots ) && ! $dots ) {
			unset( $fields['navigation_dots'] );
		} elseif ( is_string( $dots ) ) {
			$fields['navigation_dots']['label'] = $dots;
		}
		foreach ( $fields as $name => $field ) {
			$key = $name;
			if ( 'breakpoint' === $name ) {
				$key = 'breakpoints';
			} elseif ( 'navigation_dots' === $name ) {
				// The 1.x form used the arrows' switch for both checkboxes on each screen.
				$key = 'navigation';
			}
			$default = isset( $overrides[ $key ] ) ? ( $overrides[ $key ][ $screen ] ?? null ) : $field['default'];
			if ( 'number' === $field['type'] ) {
				if ( 'breakpoint' !== $name ) {
					$fields[ $name ]['abs'] = true;
				}
				if ( ! $settings ) {
					unset( $fields[ $name ]['default'] );
					$fields[ $name ]['placeholder'] = $default;
					continue;
				}
			} elseif ( 'checkbox' === $field['type'] ) {
				$gate                             = 'navigation' === $name ? 'nav_arrows' : 'nav_dots';
				$fields[ $name ]['state_handler'] = array(
					$gate . '[show]' => array( 'show' ),
					$gate . '[hide]' => array( 'hide' ),
				);
			}
			$fields[ $name ]['default'] = $default;
		}
		return $fields;
	}

	public function responsive_form_fields( $context = 'widget' ) {
		$settings  = 'widget' !== $context;
		$group     = $this->definition( $settings )['responsive'];
		$all       = Catalog::schema( 'anything-carousel', 'settings' )['responsive']['fields'];
		$overrides = $this->controls();
		foreach ( array( 'desktop', 'mobile' ) as $device ) {
			$group['fields'][ $device ]['fields'] = $this->screen_fields( $device, $all[ $device ]['fields'], $overrides, $settings );
		}
		foreach ( array( 'landscape', 'portrait' ) as $orientation ) {
			$group['fields']['tablet']['fields'][ $orientation ]['fields'] = $this->screen_fields(
				'tablet_' . $orientation,
				$all['tablet']['fields'][ $orientation ]['fields'],
				$overrides,
				$settings
			);
		}
		return $group;
	}

	public function carousel_settings_form_fields() {
		$group   = $this->definition()['carousel_settings'];
		$options = $this->controls();
		if ( isset( $options['navigation_dots_label'] ) && ! $options['navigation_dots_label'] ) {
			unset( $group['fields']['dots'] );
		} elseif ( ! isset( $group['fields']['dots'] ) ) {
			$group['fields'] = array(
				'loop' => $group['fields']['loop'],
				'dots' => Catalog::schema( 'anything-carousel' )['carousel_settings']['fields']['dots'],
			) + $group['fields'];
		}
		return $group;
	}

	public function design_settings_form_fields( $settings = array() ) {
		$group           = $this->definition()['design'];
		$group['fields'] = array_replace( $group['fields'], (array) $settings );
		return $group;
	}

	public function get_settings_form() {
		return array( 'responsive' => $this->responsive_form_fields( 'settings' ) );
	}

	public function get_widget_form() {
		$form                      = $this->definition();
		$form['responsive']        = $this->responsive_form_fields();
		$form['carousel_settings'] = $this->carousel_settings_form_fields();
		return $form;
	}

	private function devices( $responsive, $defaults = null ) {
		$resolved = Slides::responsive( (array) $responsive, $defaults ?? $this->get_global_settings( 'responsive' ) );
		return array(
			'desktop'          => $resolved['desktop'] ?? array(),
			'tablet_landscape' => $resolved['tablet']['landscape'] ?? array(),
			'tablet_portrait'  => $resolved['tablet']['portrait'] ?? array(),
			'mobile'           => $resolved['mobile'] ?? array(),
		);
	}

	public function responsive_template_variables( $responsive, $encode = true ) {
		$flat    = array();
		$visible = array();
		foreach ( $this->devices( $responsive ) as $device => $values ) {
			if ( isset( $values['breakpoint'] ) ) {
				$flat[ $device . '_breakpoint' ] = (int) Values::number( preg_replace( '/px$/iD', '', Values::text( $values['breakpoint'] ) ), 1, 10000, 780 );
			}
			$flat[ $device . '_slides_to_scroll' ] = (int) Values::number( $values['slides_to_scroll'] ?? '', 1, 24, 1 );
			if ( isset( $values['slides_to_show'] ) && $values['slides_to_show'] !== '' ) {
				$visible[ $device . '_slides_to_show' ] = (int) Values::number( $values['slides_to_show'], 1, 24, 1 );
			}
		}
		$flat += $visible;
		return $encode ? wp_json_encode( $flat ) : $flat;
	}

	public function responsive_less_variables( $less_vars, $instance ) {
		$classic                        = Context::legacy() && ( 'anything-carousel' === $this->carousel_type() || 'base' === SiteOrigin_Widget_PostCarousel_Widget::get_theme( $instance ) );
		$defaults                       = $this->get_global_settings( 'responsive' );
		$limits                         = $classic ? CarouselStyle::limits( $defaults ) : array();
		$less_vars['navigation_arrows'] = ! empty( $instance['carousel_settings']['arrows'] );
		foreach ( $this->devices( $instance['responsive'] ?? array(), $defaults ) as $device => $values ) {
			if ( isset( $values['breakpoint'] ) ) {
				$less_vars[ 'breakpoint_' . $device ] = Css::length( $limits[ $device ] ?? $values['breakpoint'] );
			}
			$less_vars[ 'navigation_' . $device ]      = $values['navigation'] ?? true;
			$less_vars[ 'navigation_dots_' . $device ] = $values['navigation_dots'] ?? true;
		}
		return $less_vars;
	}

	public function carousel_settings_template_variables( $settings, $encode = true ) {
		$values = array(
			'loop'            => Values::yes( $settings['loop'] ?? true ),
			'dots'            => Values::yes( $settings['dots'] ?? true ),
			'animation'       => $settings['animation'] ?? 'ease',
			'animation_speed' => (int) Values::number( $settings['animation_speed'] ?? '', 0, 60000, 400 ),
			'autoplay'        => $settings['autoplay'] ?? 'off',
			'pauseOnHover'    => $settings['autoplay_pause_hover'] ?? false,
			'autoplaySpeed'   => (int) Values::number( $settings['timeout'] ?? '', 0, 3600000, 8000 ),
			'item_overflow'   => false,
		);
		return $encode ? wp_json_encode( $values ) : $values;
	}

	public function get_less_variables( $instance ) {
		$vars = CarouselStyle::values( $this->carousel_type(), (array) $instance );
		return $this->responsive_less_variables( $vars, $instance );
	}

	public function render_template( $settings, $args, $instance ) {
		echo $this->carousel_markup( $settings, $args, $instance );
	}

	public function carousel_markup( $settings, $args, $instance, $portable = false ) {
		$slug     = $this->carousel_type();
		$portable = $portable || Context::portable();
		$source   = $this->add_defaults( Catalog::schema( $slug ), $instance );
		$data     = TemplateData::apply( $slug, $source, array( 'settings' => $settings ) );
		if ( ! $portable ) {
			Assets::frontend( $slug );
			$data = StyleVariables::apply( $this, $slug, $source, $data );
		}
		return $slug === 'post-carousel' ? Posts::listing( $slug, $data, (array) $args, $portable, $this ) : Slides::items( $data, (array) $args, $portable, $this );
	}

	public function render_navigation( $nav ) {
		$options = (array) $nav;
		echo Slides::nav( max( 2, min( 100, (int) ( $options['item_count'] ?? 2 ) ) ), $options['arrows'] ?? true, $options['dots'] ?? false, false, true );
	}
}

class SiteOrigin_Widget_Anything_Carousel_Widget extends SiteOrigin_Widget_Base_Carousel {
	public function render_item_content( $item, $instance ) {
		$content = Html::rich( $item['content_text'] ?? '' );
		echo apply_filters( 'siteorigin_widgets_anything_carousel_render_item_content', $content, $item, $instance );
	}

	public function get_template_variables( $instance, $args ) {
		$instance                    = $this->add_defaults( $this->form_options(), $instance );
		$options                     = $instance['carousel_settings'];
		$controls                    = $this->carousel_settings_template_variables( $options, false );
		$controls['adaptive_height'] = ! empty( $options['adaptive_height'] );
		$below                       = 'bottom_right' === $instance['design']['navigation']['arrows_location'];
		$controls['appendDots']      = $below;
		$settings                    = array(
			'title'             => $instance['title'],
			'items'             => $instance['items'],
			'item_template'     => CarouselTheme::path( 'anything-carousel' ),
			'item_title_tag'    => Html::heading( $instance['design']['item_title']['tag'], 'h4' ),
			'navigation'        => $below ? 'container' : 'side',
			'navigation_arrows' => $options['arrows'],
			'navigation_dots'   => $options['dots'],
			'container_classes' => $below ? array( 'sow-anything-carousel-nav-bottom-right' ) : array(),
			'attributes'        => array(
				'widget'            => 'anything',
				'item_count'        => count( $instance['items'] ),
				// Kept for themes that test this legacy flag. The controls JSON
				// carries the user’s actual looping preference.
				'loop'              => false,
				'carousel_settings' => wp_json_encode( $controls ),
				'responsive'        => $this->responsive_template_variables( $instance['responsive'] ),
			),
		);
		return array( 'settings' => $settings );
	}
}
class SiteOrigin_Widget_PostCarousel_Widget extends SiteOrigin_Widget_Base_Carousel {
	public function initialize() {
		parent::initialize();
		add_action( 'wp_enqueue_scripts', array( $this, 'register_theme_assets' ) );
	}

	public static function get_theme( $instance ) {
		return sanitize_key( Values::text( $instance['design']['theme'] ?? $instance['theme'] ?? '' ) ) ?: 'base';
	}

	public function get_style_name( $instance ) {
		return self::get_theme( $instance );
	}

	public function register_theme_assets() {
		wp_register_style( 'sow-post-carousel-base', false, array( 'sowb-front-slides', 'sowb-front-carousel' ), SOW_BUNDLE_VERSION );
		do_action( 'siteorigin_widgets_post_carousel_theme_assets' );
	}

	/** Ratio styles use the carousel sheet. Dimensions are scoped per instance. */
	public function prevent_potential_shifts() {
		Assets::styles( 'post-carousel' );
	}

	public function override_carousel_settings() {
		$breakpoints = array(
			'tablet_landscape' => 1366,
			'tablet_portrait'  => 1025,
			'mobile'           => 480,
		);
		$defaults    = array(
			'breakpoints'           => apply_filters( 'siteorigin_widgets_post_carousel_breakpoints', $breakpoints ),
			'slides_to_scroll'      => array(
				'desktop'          => 1,
				'tablet_landscape' => 2,
				'tablet_portrait'  => 2,
				'mobile'           => 1,
			),
			'navigation'            => array(
				'desktop'          => true,
				'tablet_landscape' => true,
				'tablet_portrait'  => true,
				'mobile'           => false,
			),
			'slides_to_show'        => array(),
			'navigation_dots_label' => '',
		);
		return (array) apply_filters( 'siteorigin_widgets_post_carousel_settings_form', $defaults );
	}

	public static function dimensions( $size ) {
		$dimensions = siteorigin_widgets_get_image_size( $size );
		if ( empty( $dimensions['width'] ) || empty( $dimensions['height'] ) ) {
			return array( 272, 182 );
		}
		return array( (int) $dimensions['width'], (int) $dimensions['height'] );
	}

	public function get_less_variables( $instance ) {
		list( $width, $height ) = self::dimensions( $instance['image_size'] ?? '' );
		$vars                   = array(
			'thumbnail_width'        => $width * 0.9 . 'px',
			'thumbnail_height'       => $height * 0.9 . 'px',
			'thumbnail_hover_width'  => $width . 'px',
			'thumbnail_hover_height' => $height . 'px',
		);
		return $vars + ( $instance['design']['thumbnail'] ?? array() ) + parent::get_less_variables( $instance );
	}

	public function get_template_variables( $instance, $args ) {
		$instance = $this->add_defaults( $this->form_options(), $instance );
		$options  = $instance['carousel_settings'];
		$controls = $this->carousel_settings_template_variables( $options, false );
		if ( ! isset( $options['dots'] ) || 'base' === self::get_theme( $instance ) ) {
			unset( $controls['dots'] );
		}
		$controls['item_overflow']              = true;
		$controls['autoplay_continuous_scroll'] = $controls['autoplay'] === 'continuous';
		if ( $controls['autoplay_continuous_scroll'] ) {
			$controls['animation'] = 'linear';
			if ( ! $controls['animation_speed'] || $controls['animation_speed'] === 400 ) {
				$controls['animation_speed'] = 8000;
			}
		}
		$controls         = (array) apply_filters( 'siteorigin_widgets_post_carousel_settings_frontend', $controls, $instance );
		$query            = CarouselPages::query( Queries::args( $instance['posts'] ) );
		list( , $height ) = self::dimensions( $instance['image_size'] );
		$settings         = array(
			'args'              => (array) $args,
			'title'             => $instance['title'],
			'theme'             => self::get_theme( $instance ),
			'posts'             => $query,
			'default_thumbnail' => $instance['default_thumbnail'] ?: false,
			'image_size'        => $instance['image_size'],
			'link_target'       => ( $instance['link_target'] ?? '' ) ?: 'same',
			'item_template'     => apply_filters( 'siteorigin_post_carousel_item_template', CarouselTheme::path( 'post-carousel' ) ),
			'navigation'        => 'title',
			'navigation_arrows' => $options['arrows'] && empty( $controls['autoplay_continuous_scroll'] ),
			'navigation_dots'   => Values::yes( $controls['dots'] ?? $options['dots'] ?? false ),
			'height'            => 'min-height: ' . $height . 'px',
			'item_title_tag'    => Html::heading( $instance['design']['item_title']['tag'] ),
			'attributes'        => array(
				'widget'            => 'post',
				'page'              => 1,
				'fetching'          => 'false',
				'ajax-url'          => add_query_arg( '_widgets_nonce', wp_create_nonce( 'widgets_action' ), admin_url( 'admin-ajax.php' ) ),
				'item_count'        => $query->found_posts,
				'carousel_settings' => wp_json_encode( $controls ),
				'responsive'        => $this->responsive_template_variables( $instance['responsive'] ),
				'variable_width'    => 'true',
			),
		);
		return array( 'settings' => $settings );
	}
}
