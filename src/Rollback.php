<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Older Gutenberg registrations save an empty block. Only the exact,
 * generated portable body can be removed. Unknown or edited bodies stay put.
 */
final class Rollback {
	const META = '_sowb_rollback_v2';
	const AREA = '_sowb_rollback_widget_block';

	public static function prepare( string $content ): string {
		return self::inspect( $content )['content'];
	}

	private static function generated( array $token, string $body, int $post_id, int $author ): bool {
		$attrs = $token['attrs'];
		if ( ( $attrs['widgetClass'] ?? '' ) !== $token['class'] || ( $attrs['widgetMarkup'] ?? null ) !== '' ||
			( $attrs['widgetIcons'] ?? null ) !== array() || trim( $body ) === '' ) {
			return false;
		}
		if ( isset( $attrs['sowFallbackHash'] ) ) {
			return ( $attrs['sowVersion'] ?? 0 ) === 2 && $attrs['sowFallbackHash'] === hash( 'sha256', $body );
		}
		// Early version 2 builds had no marker. Verify built-ins by reproducing
		// their portable representation, never an arbitrary third-party template.
		if ( ! Catalog::slug( $token['class'] ) ) {
			return false;
		}
		$widget = Catalog::widget( $token['class'] );
		return $widget && $body === Context::preview(
			static function () use ( $widget, $attrs, $author ) {
				return $widget->html( $attrs['widgetData'], Blocks::wrapper( $attrs ) + array( 'sow_author' => $author ), true );
			},
			$post_id
		);
	}

	public static function inspect( string $content, int $post_id = 0, int $author = 0 ): array {
		$result  = '';
		$at      = 0;
		$changed = 0;
		$skipped = 0;
		foreach ( BlockContent::tokens( $content ) as $token ) {
			if ( ! isset( $token['opening'] ) ) {
				continue;
			}
			$opening = substr( $content, $token['start'], $token['opening'] );
			$body    = substr( $content, $token['start'] + $token['opening'], $token['length'] - $token['opening'] - $token['closing'] );
			if ( substr( $opening, -3 ) !== '-->' || ! self::generated( $token, $body, $post_id, $author ) ) {
				++$skipped;
				continue;
			}
			// Preserve the original name, attributes, spacing and parent delimiters.
			$result .= substr( $content, $at, $token['start'] - $at ) . substr( $opening, 0, -3 ) . '/-->';
			$at      = $token['start'] + $token['length'];
			++$changed;
		}
		return array(
			'content' => $result . substr( $content, $at ),
			'changed' => $changed,
			'skipped' => $skipped,
		);
	}

	private static function widget_areas( array $value ): array {
		$changed = 0;
		$skipped = 0;
		foreach ( $value as $key => $item ) {
			if ( ! isset( $item['content'] ) || ! is_string( $item['content'] ) ) {
				continue;
			}
			$result                   = self::inspect( $item['content'] );
			$value[ $key ]['content'] = $result['content'];
			$changed                 += $result['changed'];
			$skipped                 += $result['skipped'];
		}
		return array(
			'content' => $value,
			'changed' => $changed,
			'skipped' => $skipped,
		);
	}

	/** Find candidates without loading their bodies or touching revision rows. */
	public static function candidates( int $after = 0, int $limit = 100, bool $restore = false ): array {
		global $wpdb;
		$limit = max( 1, min( 500, $limit ) );
		if ( $restore ) {
			return $wpdb->get_col(
				$wpdb->prepare(
					"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON p.ID=m.post_id WHERE m.meta_key=%s AND p.ID>%d ORDER BY p.ID LIMIT %d",
					self::META,
					$after,
					$limit
				)
			);
		}
		return $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND post_type NOT IN ('revision','attachment') AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s ORDER BY ID LIMIT %d",
				$after,
				'%' . $wpdb->esc_like( 'wp:sowb/' ) . '%',
				$limit
			)
		);
	}

	private static function digest( $data ) {
		return hash( 'sha256', maybe_serialize( $data ) );
	}

	public static function result( $target, bool $restore = false, bool $apply = false, string $expected = '' ) {
		$area = $target === 'widgets';
		$post = $area ? null : get_post( absint( $target ) );
		if ( ! current_user_can( 'manage_options' ) || ( $area && ! current_user_can( 'edit_theme_options' ) ) ||
			( ! $area && ( ! $post || (int) $post->ID !== (int) $target || ! current_user_can( 'edit_post', $post->ID ) ||
			in_array( $post->post_type, array( 'revision', 'attachment' ), true ) || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) ) ) {
			return new \WP_Error( 'sowb_rollback_permission', __( 'Choose an editable document or widget area.', 'so-widgets-bundle' ) );
		}
		if ( ! $area && $apply ) {
			if ( ! function_exists( 'wp_check_post_lock' ) ) {
				require_once ABSPATH . 'wp-admin/includes/post.php';
			}
			if ( wp_check_post_lock( $post->ID ) ) {
				return new \WP_Error( 'sowb_rollback_locked', __( 'This document is currently being edited.', 'so-widgets-bundle' ) );
			}
		}
		$current = $area ? get_option( 'widget_block', array() ) : $post->post_content;
		$check   = self::digest( $current );
		if ( $expected !== '' && $check !== $expected ) {
			return new \WP_Error( 'sowb_rollback_stale', __( 'The document changed after the preview. Review the latest settings and try again.', 'so-widgets-bundle' ) );
		}
		$backup = $area ? get_option( self::AREA ) : get_post_meta( $post->ID, self::META, true );
		if ( $restore ) {
			if ( ! is_array( $backup ) || ! isset( $backup['prepared'], $backup['original'], $backup['changed'] ) || ( $area ? ! is_array( $backup['original'] ) : ! is_string( $backup['original'] ) ) ) {
				return new \WP_Error( 'sowb_rollback_missing', __( 'No rollback snapshot is available.', 'so-widgets-bundle' ) );
			}
			if ( $backup['prepared'] !== self::digest( $current ) ) {
				return new \WP_Error( 'sowb_rollback_edited', __( 'The content changed after preparation. Restore newer snapshots first or review the changes manually.', 'so-widgets-bundle' ) );
			}
			$plan = array(
				'content' => $backup['original'],
				'changed' => (int) $backup['changed'],
				'skipped' => 0,
			);
		} else {
			$plan = $area ? self::widget_areas( (array) $current ) : self::inspect( $current, (int) $post->ID, (int) $post->post_author );
			if ( $plan['changed'] && $backup ) {
				return new \WP_Error( 'sowb_rollback_exists', __( 'An earlier snapshot already exists. Restore it before preparing another downgrade.', 'so-widgets-bundle' ) );
			}
		}
		$status = array(
			'target'  => $target,
			'changed' => $plan['changed'],
			'skipped' => $plan['skipped'],
			'applied' => false,
			'check'   => $check,
		);
		if ( ! $apply || ! $status['changed'] ) {
			return $status;
		}
		$next = $plan['content'];
		if ( ! $restore ) {
			$backup = array(
				'original' => $current,
				'prepared' => self::digest( $next ),
				'changed'  => $status['changed'],
				'created'  => time(),
				'record'   => wp_generate_uuid4(),
				'owner'    => get_current_user_id(),
			);
			$saved  = $area ? add_option( self::AREA, $backup, '', false ) : add_post_meta( $post->ID, self::META, wp_slash( $backup ), true );
			$stored = $area ? get_option( self::AREA ) : get_post_meta( $post->ID, self::META, true );
			if ( ! $saved || $stored !== $backup ) {
				// A metadata filter may have changed or declined the snapshot.
				if ( ! $area && is_int( $saved ) && $saved > 0 ) {
					delete_metadata_by_mid( 'post', $saved );
				}
				return new \WP_Error( 'sowb_rollback_snapshot', __( 'The rollback snapshot could not be stored. No changes were made.', 'so-widgets-bundle' ) );
			}
		}
		$success = $area ? self::swap_widgets( $current, $next ) : self::swap_post( $post, $next );
		if ( ( $restore && $success ) || ( ! $restore && ! $success ) ) {
			// Restore consumed its snapshot, or the preparation lost a concurrent write.
			if ( $area ) {
				if ( get_option( self::AREA ) === $backup ) {
					delete_option( self::AREA );
				}
			} else {
				delete_post_meta( $post->ID, self::META, wp_slash( $backup ) );
			}
		}
		if ( ! $success ) {
			return new \WP_Error( 'sowb_rollback_changed', __( 'The database did not accept the unchanged source document. Check for concurrent edits.', 'so-widgets-bundle' ) );
		}
		$status['applied'] = true;
		return $status;
	}

	private static function swap_post( \WP_Post $post, string $next ): bool {
		global $wpdb;
		// A normal update re-creates the fallback in both page-builder filters.
		// A conditional update keeps metadata and unrelated content untouched.
		wp_save_post_revision( $post->ID );
		if ( defined( 'DB_ENGINE' ) && DB_ENGINE === 'sqlite' ) {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content=%s WHERE ID=%d AND post_content=%s", $next, $post->ID, $post->post_content ) );
		} else {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content=%s WHERE ID=%d AND BINARY post_content=BINARY %s", $next, $post->ID, $post->post_content ) );
		}
		if ( $matched !== 1 ) {
			return false;
		}
		clean_post_cache( $post->ID );
		wp_save_post_revision( $post->ID );
		do_action( 'siteorigin_widgets_rollback_updated', $post->ID );
		return true;
	}

	private static function swap_widgets( array $before, array $next ): bool {
		global $wpdb;
		if ( defined( 'DB_ENGINE' ) && DB_ENGINE === 'sqlite' ) {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name='widget_block' AND option_value=%s", maybe_serialize( $next ), maybe_serialize( $before ) ) );
		} else {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value=%s WHERE option_name='widget_block' AND BINARY option_value=BINARY %s", maybe_serialize( $next ), maybe_serialize( $before ) ) );
		}
		if ( $matched !== 1 ) {
			return false;
		}
		wp_cache_delete( 'widget_block', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		do_action( 'update_option_widget_block', $before, $next, 'widget_block' );
		do_action( 'updated_option', 'widget_block', $before, $next );
		return true;
	}
}
