<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A settings form can omit a password because it has authoritative server
 * storage. Never use the new position of a repeated row to find its owner.
 */
final class SettingsPasswords {
	const ROW = '_sow_password_row';

	private static function owner( string $context, $key, array $row ): string {
		$data = wp_json_encode( array( 'sowb-setting', get_current_blog_id(), get_current_user_id(), $context, $key, $row ) );
		return $data ? wp_hash( $data ) : '';
	}

	/** Only settings and metabox forms can retain an existing value on a blank input. */
	public static function describe( array $fields ): array {
		foreach ( $fields as $name => $field ) {
			if ( 'password' === ( $field['type'] ?? '' ) ) {
				$description                    = Values::text( $field['description'] ?? '' );
				$fields[ $name ]['description'] = trim( $description . ' ' . __( 'Leave this blank to keep any saved password.', 'so-widgets-bundle' ) );
			} elseif ( ! empty( $field['fields'] ) && is_array( $field['fields'] ) ) {
				$fields[ $name ]['fields'] = self::describe( $field['fields'] );
			}
		}
		return $fields;
	}

	public static function display( array $paths, array $values, array $saved, string $context ): array {
		foreach ( $paths as $name => $path ) {
			if ( true === $path ) {
				unset( $values[ $name ] );
				continue;
			}
			if ( ! isset( $values[ $name ] ) ) {
				continue;
			}
			$prior  = Values::data( $saved[ $name ] ?? array() );
			$group  = Values::data( $values[ $name ] );
			$target = $context . '/' . rawurlencode( (string) $name );
			if ( ! $path['rows'] ) {
				$values[ $name ] = self::display( $path['fields'], $group, $prior, $target );
				continue;
			}
			$values[ $name ] = array();
			foreach ( $group as $index => $item ) {
				$old   = Values::data( $prior[ $index ] ?? array() );
				$owner = self::owner( $target, $index, $old );
				$row   = self::display( $path['fields'], Values::data( $item ), $old, $owner );
				unset( $row[ self::ROW ] );
				if ( $old && $owner ) {
					$row[ self::ROW ] = $owner;
				}
				$values[ $name ][] = $row;
			}
		}
		return $values;
	}

	/** The ordinary field validators have already processed replacements. */
	public static function keep( array $paths, array $saved, array $posted, array $clean, string $context ): array {
		foreach ( $paths as $name => $path ) {
			if ( true === $path ) {
				if ( array_key_exists( $name, $saved ) && ( ! isset( $posted[ $name ] ) || '' === Values::text( $posted[ $name ] ) ) ) {
					$clean[ $name ] = $saved[ $name ];
				}
				continue;
			}
			if ( ! isset( $posted[ $name ] ) ) {
				if ( array_key_exists( $name, $saved ) ) {
					$clean[ $name ] = $saved[ $name ];
				}
				continue;
			}
			$old    = Values::data( $saved[ $name ] ?? array() );
			$input  = Values::data( $posted[ $name ] );
			$result = Values::data( $clean[ $name ] ?? array() );
			$target = $context . '/' . rawurlencode( (string) $name );
			if ( ! $path['rows'] ) {
				$clean[ $name ] = self::keep( $path['fields'], $old, $input, $result, $target );
				continue;
			}
			$clean[ $name ] = self::rows( $path['fields'], $old, $input, $result, $target );
		}
		return $clean;
	}

	/** Work backwards from validation order to submitted order, then to stored identity. */
	private static function rows( array $fields, array $old, array $input, array $result, string $target ): array {
		$owners = array();
		foreach ( $old as $index => $item ) {
			$row = Values::data( $item );
			$owners[ self::owner( $target, $index, $row ) ] = $row;
		}
		unset( $owners[''] );
		$rows = array_values( array_filter( $input, 'is_array' ) );
		foreach ( $result as $index => $item ) {
			$position = $item[ self::ROW ] ?? null;
			if ( ! is_int( $position ) || ! isset( $rows[ $position ] ) ) {
				// An extension discarded or duplicated a tracked row identity.
				return $old;
			}
			$row = $rows[ $position ];
			unset( $rows[ $position ], $item[ self::ROW ] );
			$owner = Values::text( $row[ self::ROW ] ?? '' );
			if ( isset( $row[ self::ROW ] ) && ( ! $owner || ! isset( $owners[ $owner ] ) ) ) {
				// Stale and duplicated markers cannot claim another row.
				return $old;
			}
			$result[ $index ] = self::keep( $fields, $owners[ $owner ] ?? array(), $row, $item, $owner );
			unset( $owners[ $owner ] );
		}
		return $result;
	}
}
