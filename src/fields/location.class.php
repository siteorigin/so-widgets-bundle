<?php
defined( 'ABSPATH' ) || exit;

/** Compatibility field for themes that instantiate location controls directly. */
class SiteOrigin_Widget_Field_Location extends SiteOrigin_Widget_Field_Text_Input_Base {
	protected $type = 'location';

	protected function render_field( $value, $instance ) {
		parent::render_field( SiteOrigin\Widgets\Map::location( $value ), $instance );
	}
}
