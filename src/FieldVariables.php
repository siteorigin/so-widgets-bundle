<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Editor-only variables declared by a PHP field, independent of stored data. */
final class FieldVariables {
	private $types = array();

	/**
	 * Resolve extensions once per type while collecting one editor catalogue.
	 * Most forms need no extra objects or data at all.
	 */
	public function collect( \SiteOrigin_Widget $widget, array $schema, array $parents = array() ): array {
		if ( count( $parents ) >= Values::MAX_DEPTH ) {
			return array();
		}
		$factory = \SiteOrigin_Widget_Field_Factory::single();
		$map     = array();
		foreach ( $schema as $key => $field ) {
			if ( ! is_array( $field ) || empty( $field['type'] ) || ! is_string( $field['type'] ) ) {
				continue;
			}
			$kind = $field['type'];
			if ( ! isset( $this->types[ $kind ] ) ) {
				$class                = $factory->class_name( $kind );
				$this->types[ $kind ] = $class && ( new \ReflectionClass( $class ) )->getFileName() !== SOW_BUNDLE_DIR . 'src/Fields.php';
			}
			if ( $this->types[ $kind ] ) {
				$control = $factory->create_field( $key, $field, $widget, $parents );
				$vars    = $control->get_javascript_variables();
			} else {
				$vars = $field['javascript_variables'] ?? array();
			}
			$vars = is_array( $vars ) ? $vars : array();
			if ( isset( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$path   = $parents;
				$path[] = array(
					'name' => $key,
					'type' => $kind,
				);
				$vars  += $this->collect( $widget, $field['fields'], $path );
			}
			if ( $vars ) {
				$map[ $key ] = $vars;
			}
		}
		// Keep primitive data only. Widget options, callbacks and field objects
		// must not become part of the global configuration.
		return $parents ? $map : Values::safeTree( $map, 0, true );
	}
}
