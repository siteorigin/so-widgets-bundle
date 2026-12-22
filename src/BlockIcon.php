<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Look up icons for the inserter without putting extension SVG into the page DOM. */
final class BlockIcon {
	const MAX_BYTES = 65536;
	const GEOMETRY  = array(
		'svg'      => array( 'viewBox', 'width', 'height' ),
		'g'        => array(),
		'path'     => array( 'd' ),
		'circle'   => array( 'cx', 'cy', 'r' ),
		'ellipse'  => array( 'cx', 'cy', 'rx', 'ry' ),
		'line'     => array( 'x1', 'x2', 'y1', 'y2' ),
		'rect'     => array( 'x', 'y', 'width', 'height', 'rx', 'ry' ),
		'polyline' => array( 'points' ),
		'polygon'  => array( 'points' ),
	);
	const COMMON    = array( 'fill', 'fill-rule', 'fill-opacity', 'opacity', 'stroke', 'stroke-width', 'stroke-opacity', 'stroke-linejoin', 'stroke-linecap', 'stroke-dasharray', 'transform' );

	/** Only a path previously declared by a PHP widget provider may supply files. */
	private static function asset( string $file ): string {
		if ( wp_is_stream( $file ) || ! path_is_absolute( $file ) || ! is_file( $file ) ) {
			return '';
		}
		$base = realpath( dirname( $file ) );
		if ( ! $base ) {
			return '';
		}
		$folder = $base . DIRECTORY_SEPARATOR . 'assets';
		$asset  = realpath( $folder . DIRECTORY_SEPARATOR . 'icon.svg' );
		if ( ! $asset || dirname( $asset ) !== $folder || ! is_file( $asset ) || ! is_readable( $asset ) ) {
			return '';
		}
		$icon = file_get_contents( $asset, false, null, 0, self::MAX_BYTES + 1 );
		return is_string( $icon ) && strlen( $icon ) <= self::MAX_BYTES ? $icon : '';
	}

	/** Produce an independent static drawing. Skip text, styles, links and external references. */
	private static function drawing( string $source ): string {
		$reader = new \WP_HTML_Tag_Processor( $source );
		$svg    = '';
		$groups = 0;
		$shapes = 0;
		$tags   = 0;
		while ( $reader->next_tag( array( 'tag_closers' => 'visit' ) ) ) {
			$tag = strtolower( $reader->get_tag() );
			if ( ++$tags > 1024 ) {
				return '';
			}
			if ( 'title' === $tag || 'desc' === $tag ) {
				continue;
			}
			if ( ! isset( self::GEOMETRY[ $tag ] ) || ( '' === $svg && 'svg' !== $tag ) ) {
				return '';
			}
			if ( $reader->is_tag_closer() ) {
				if ( 'svg' === $tag ) {
					return $shapes && ! $groups ? $svg . '</svg>' : '';
				}
				if ( 'g' === $tag ) {
					if ( ! $groups ) {
						return '';
					}
					--$groups;
					$svg .= '</g>';
				}
				continue;
			}
			if ( 'svg' === $tag ) {
				if ( '' !== $svg ) {
					return '';
				}
				$svg = '<svg xmlns="http://www.w3.org/2000/svg"';
			} else {
				$svg .= '<' . $tag;
			}
			foreach ( array_merge( self::GEOMETRY[ $tag ], self::COMMON ) as $name ) {
				$value = $reader->get_attribute( $name );
				if ( ! is_string( $value ) || '' === $value ) {
					continue;
				}
				if ( 'transform' === $name ) {
					if ( ! preg_match( '/^(?:(?:translate|matrix|rotate|scale|skewX|skewY)\s*\([0-9.eE+\s,-]+\)[\s,]*)+$/D', trim( $value ) ) ) {
						continue;
					}
				} elseif ( ! preg_match( '/^[a-zA-Z0-9#%+.\s,-]+$/D', $value ) ) {
					continue;
				}
				$svg .= ' ' . $name . '="' . esc_attr( $value ) . '"';
			}
			if ( 'g' === $tag && ! $reader->has_self_closing_flag() ) {
				++$groups;
				$svg .= '>';
			} elseif ( 'svg' === $tag ) {
				$svg .= '>';
			} else {
				$svg .= '/>';
				++$shapes;
			}
		}
		return '';
	}

	public static function read( $file ): string {
		if ( ! is_string( $file ) || '' === $file ) {
			return '';
		}
		$manager = \SiteOrigin_Widgets_Widget_Manager::single();
		$class   = $manager->get_class_from_path( $file );
		if ( ! $class ) {
			return '';
		}
		$slug  = Catalog::slug( $class );
		$icon  = Catalog::all()[ $slug ][3] ?? self::asset( $file );
		$value = apply_filters( 'siteorigin_widgets_block_icon', $icon, $file );
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_BYTES ) {
			return '';
		}
		if ( preg_match( '/^(?:dashicons-)?([a-z0-9][a-z0-9-]*)$/D', $value, $match ) ) {
			return $match[1];
		}
		return self::drawing( $value );
	}

	public static function definition( string $id, string $slug ): array {
		$path    = \SiteOrigin_Widgets_Widget_Manager::single()->get_plugin_path( $id );
		$icon    = self::read( $path );
		$default = Catalog::all()[ $slug ][3] ?? 'screenoptions';
		if ( 0 === strpos( $icon, '<svg ' ) ) {
			return array(
				'icon'      => $default,
				'iconImage' => 'data:image/svg+xml;base64,' . base64_encode( $icon ),
			);
		}
		return array( 'icon' => $icon ?: $default );
	}
}
