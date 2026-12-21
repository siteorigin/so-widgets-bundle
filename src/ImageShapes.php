<?php

defined( 'ABSPATH' ) || exit;

/** Registered mask names are data. Only the registration can select a file. */
class SiteOrigin_Widget_Image_Shapes {
	private $shapes = null;

	public static function single() {
		static $registry;
		if ( ! $registry ) {
			$registry = new self();
		}
		return $registry;
	}

	public function __construct() {
		add_action( 'init', array( $this, 'setup_shapes' ), 10 );
	}

	public function setup_shapes() {
		$this->shapes = (array) apply_filters(
			'siteorigin_widgets_image_shapes',
			array(
				'circle'        => __( 'Circle', 'so-widgets-bundle' ),
				'oval'          => __( 'Oval', 'so-widgets-bundle' ),
				'triangle'      => __( 'Triangle', 'so-widgets-bundle' ),
				'square'        => __( 'Square', 'so-widgets-bundle' ),
				'diamond'       => __( 'Diamond', 'so-widgets-bundle' ),
				'rhombus'       => __( 'Rhombus', 'so-widgets-bundle' ),
				'parallelogram' => __( 'Parallelogram', 'so-widgets-bundle' ),
				'pentagon'      => __( 'Pentagon', 'so-widgets-bundle' ),
				'hexagon'       => __( 'Hexagon', 'so-widgets-bundle' ),
			)
		);
	}

	public function get_shapes() {
		if ( $this->shapes === null ) {
			$this->setup_shapes();
		}
		return $this->shapes;
	}

	public function is_valid_shape( $shape ) {
		return is_string( $shape ) && preg_match( '/^[a-zA-Z0-9_-]+$/D', $shape ) && isset( $this->get_shapes()[ $shape ] );
	}

	public function get_image_shape( $shape ) {
		if ( $shape === 'custom' || ! $this->is_valid_shape( $shape ) ) {
			return false;
		}
		$path = apply_filters( 'siteorigin_widgets_image_shape_file_path', SOW_BUNDLE_DIR . 'assets/shapes/', $shape );
		if ( ! is_string( $path ) || ! is_file( trailingslashit( $path ) . $shape . '.svg' ) ) {
			return false;
		}
		$url = apply_filters( 'siteorigin_widgets_image_shape_file_url', siteorigin_widgets_url( 'assets/shapes/' ), $shape );
		if ( ! is_string( $url ) || ! $url ) {
			return false;
		}
		return esc_url_raw( trailingslashit( $url ) . $shape . '.svg', array( 'http', 'https' ) );
	}

	public function prepare( $shape ) {
		$url = $this->get_image_shape( $shape );
		if ( ! $url ) {
			return false;
		}
		if ( $url !== siteorigin_widgets_url( 'assets/shapes/' . $shape . '.svg' ) && ! preg_match( '/[(){}<>\\\\\'";]/', $url ) ) {
			$css = '.sow-image-container[data-shape="' . $shape . '"] img{--sow-image-mask:url("' . $url . '")}';
			if ( wp_style_is( 'sowb-front', 'done' ) ) {
				siteorigin_widget_add_inline_css( $css );
			} else {
				wp_add_inline_style( 'sowb-front', $css );
			}
		}
		return true;
	}
}
