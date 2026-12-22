<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Protect explicitly selected documents and widget areas with a private,
 * operation-specific snapshot and a conditional write. Site upgrades,
 * routine edits and frontend requests never run these tools.
 */
abstract class DocumentChange {
	abstract public static function inspect( string $content, int $post_id = 0, int $author = 0, bool $apply = false ): array;

	private static function widget_areas( array $value, bool $apply ): array {
		$stats   = array();
		$changed = 0;
		$skipped = 0;
		foreach ( $value as $key => $item ) {
			if ( ! isset( $item['content'] ) || ! is_string( $item['content'] ) ) {
				continue;
			}
			$result = static::inspect( $item['content'], 0, 0, $apply );
			foreach ( $result['stats'] ?? array() as $label => $number ) {
				$stats[ $label ] = ( $stats[ $label ] ?? 0 ) + $number;
			}
			$value[ $key ]['content'] = $result['content'];
			$changed                 += $result['changed'];
			$skipped                 += $result['skipped'];
		}
		return array(
			'content' => $value,
			'stats'   => $stats,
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
					static::META,
					$after,
					$limit
				)
			);
		}
		return $wpdb->get_col(
			$wpdb->prepare(
				"SELECT ID FROM {$wpdb->posts} WHERE ID>%d AND post_type NOT IN ('revision','attachment','customize_changeset','oembed_cache') AND post_status NOT IN ('trash','auto-draft') AND post_content LIKE %s ORDER BY ID LIMIT %d",
				$after,
				'%' . $wpdb->esc_like( 'wp:sowb/' ) . '%',
				$limit
			)
		);
	}

	protected static function fingerprint( $current, $post ): string {
		return self::digest( $current );
	}

	private static function digest( $data ) {
		return hash( 'sha256', maybe_serialize( $data ) );
	}

	/** Only explicit canonical IDs may select a document for a write. */
	public static function targetId( $value ): int {
		$id = Values::id( $value );
		return $id && (string) $id === (string) $value ? $id : 0;
	}

	public static function result( $target, bool $restore = false, bool $apply = false, string $expected = '' ) {
		$scope = new DocumentScope();
		try {
			return self::run( $scope, $target, $restore, $apply, $expected );
		} catch ( DocumentDrift $changed ) {
			return new \WP_Error( static::ERROR . 'context', __( 'The site or account changed during this operation. Review the document again.', 'so-widgets-bundle' ) );
		} finally {
			$scope->restore();
		}
	}

	private static function proof( DocumentScope $scope, $current, $post, bool $restore ): string {
		return self::digest( array( static::class, $scope->site(), $scope->account(), $post ? $post->ID : 'widgets', $restore, static::fingerprint( $current, $post ) ) );
	}

	private static function run( DocumentScope $scope, $target, bool $restore, bool $apply, string $expected ) {
		$area = $target === 'widgets';
		$id   = self::targetId( $target );
		$post = $id ? get_post( $id ) : null;
		if ( ! current_user_can( 'manage_options' ) || ( $area && ! current_user_can( 'edit_theme_options' ) ) ||
			( ! $area && ( ! $post || (int) $post->ID !== $id || ! current_user_can( 'edit_post', $post->ID ) ||
			! post_type_exists( $post->post_type ) || in_array( $post->post_type, array( 'revision', 'attachment', 'customize_changeset', 'oembed_cache' ), true ) || in_array( $post->post_status, array( 'trash', 'auto-draft' ), true ) ) ) ) {
			return new \WP_Error( static::ERROR . 'permission', __( 'Choose an editable document or widget area.', 'so-widgets-bundle' ) );
		}
		$scope->check();
		if ( ! $area && $apply ) {
			if ( ! function_exists( 'wp_check_post_lock' ) ) {
				require_once ABSPATH . 'wp-admin/includes/post.php';
			}
			if ( wp_check_post_lock( $post->ID ) ) {
				return new \WP_Error( static::ERROR . 'locked', __( 'This document is currently being edited.', 'so-widgets-bundle' ) );
			}
		}
		$scope->check();
		$current = $area ? get_option( 'widget_block', array() ) : $post->post_content;
		$check   = self::proof( $scope, $current, $post, $restore );
		$scope->check();
		if ( $expected !== '' && $check !== $expected ) {
			return new \WP_Error( static::ERROR . 'stale', __( 'The document changed after the preview. Review the latest settings and try again.', 'so-widgets-bundle' ) );
		}
		$backup = $area ? get_option( static::AREA ) : get_post_meta( $post->ID, static::META, true );
		$scope->check();
		if ( $restore ) {
			if ( ! is_array( $backup ) || ! isset( $backup['prepared'], $backup['original'], $backup['changed'] ) || ( $area ? ! is_array( $backup['original'] ) : ! is_string( $backup['original'] ) ) ) {
				return new \WP_Error( static::ERROR . 'missing', __( 'No saved snapshot is available.', 'so-widgets-bundle' ) );
			}
			if ( $backup['prepared'] !== self::digest( $current ) || ( isset( $backup['site'] ) && $backup['site'] !== $scope->site() ) || ( isset( $backup['target'] ) && $backup['target'] !== ( $area ? 'widgets' : $id ) ) ) {
				return new \WP_Error( static::ERROR . 'edited', __( 'The content changed after preparation. Restore newer snapshots first or review the changes manually.', 'so-widgets-bundle' ) );
			}
			$plan = array(
				'content' => $backup['original'],
				'changed' => (int) $backup['changed'],
				'skipped' => 0,
			);
		} else {
			$generate = $apply && ! $backup;
			try {
				$plan = $area ? self::widget_areas( (array) $current, $generate ) : static::inspect( $current, (int) $post->ID, (int) $post->post_author, $generate );
			} catch ( \Throwable $error ) {
				return new \WP_Error( static::ERROR . 'render', __( 'A widget could not be prepared. The document was left unchanged.', 'so-widgets-bundle' ) );
			}
			if ( $plan['changed'] && $backup ) {
				return new \WP_Error( static::ERROR . 'exists', __( 'An earlier snapshot already exists. Restore it before preparing another change.', 'so-widgets-bundle' ) );
			}
		}
		$scope->check();
		$status = array(
			'target'  => $target,
			'changed' => $plan['changed'],
			'skipped' => $plan['skipped'],
			'applied' => false,
			'check'   => $check,
			'stats'   => $plan['stats'] ?? array(),
		);
		if ( ! $apply || ! $status['changed'] ) {
			return $status;
		}
		$next    = $plan['content'];
		$success = false;
		$saved   = false;
		$matched = $area ? static function ( $key ) {
			return $key === static::AREA;
		} : static function ( $post_id, $key ) use ( $id ) {
			return $id === (int) $post_id && static::META === $key;
		};
		try {
			if ( ! $restore ) {
				$backup = array(
					'original' => $current,
					'prepared' => self::digest( $next ),
					'changed'  => $status['changed'],
					'created'  => time(),
					'record'   => wp_generate_uuid4(),
					'owner'    => $scope->account(),
					'site'     => $scope->site(),
					'target'   => $area ? 'widgets' : $id,
				);
				$scope->check();
				$saved = $scope->store(
					$area ? 'add_option' : 'add_post_meta',
					$matched,
					static function () use ( $area, $backup, $id ) {
						return $area ? add_option( static::AREA, $backup, '', false ) : add_post_meta( $id, static::META, wp_slash( $backup ), true );
					}
				);
				$scope->check();
				$stored = $area ? get_option( static::AREA ) : get_post_meta( $id, static::META, true );
				$scope->check();
				if ( ! $saved || $stored !== $backup ) {
					return new \WP_Error( static::ERROR . 'snapshot', __( 'The snapshot could not be stored. No changes were made.', 'so-widgets-bundle' ) );
				}
			}
			$success = $area ? self::swap_widgets( $scope, $current, $next ) : self::swap_post( $scope, $post, $next, $check, $restore );
		} finally {
			// Remove only the new provisional record, or a consumed snapshot,
			// on the original site. Never touch a matching ID on a switched site.
			if ( ( ( $restore && $success ) || ( ! $restore && $saved && ! $success ) ) && $scope->restore() ) {
				if ( $area ) {
					if ( get_option( static::AREA ) === $backup && $scope->sameSite() ) {
						$scope->store(
							'delete_option',
							$matched,
							static function () {
								return delete_option( static::AREA );
							},
							true
						);
					}
				} elseif ( ! $restore && is_int( $saved ) && $saved > 0 ) {
					delete_metadata_by_mid( 'post', $saved );
				} else {
					delete_post_meta( $id, static::META, wp_slash( $backup ) );
				}
			}
		}
		if ( ! $success ) {
			return new \WP_Error( static::ERROR . 'changed', __( 'The database did not accept the unchanged source document. Check for concurrent edits.', 'so-widgets-bundle' ) );
		}
		$status['applied'] = true;
		return $status;
	}

	private static function revision( DocumentScope $scope, int $id ) {
		$hook  = 'wp_save_post_revision_revisions_before_deletion';
		$frame = array_merge( $GLOBALS['wp_current_filter'] ?? array(), array( $hook ) );
		$prune = static function ( $revisions, $post_id ) use ( $scope, $id, $frame ) {
			if ( $frame === $GLOBALS['wp_current_filter'] && $id === (int) $post_id && ! $scope->current() ) {
				return array();
			}
			return $revisions;
		};
		add_filter( $hook, $prune, PHP_INT_MAX, 2 );
		try {
			$scope->store(
				'wp_insert_post_data',
				static function ( $data ) use ( $id ) {
					return 'revision' === ( $data['post_type'] ?? '' ) && (int) ( $data['post_parent'] ?? 0 ) === $id;
				},
				static function () use ( $id ) {
					return wp_save_post_revision( $id );
				}
			);
		} finally {
			remove_filter( $hook, $prune, PHP_INT_MAX );
		}
	}

	private static function swap_post( DocumentScope $scope, \WP_Post $post, string $next, string $check, bool $restore ): bool {
		global $wpdb;
		// A normal update re-creates the fallback in both page-builder filters.
		// A conditional update keeps metadata and unrelated content untouched.
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post->ID ) || wp_check_post_lock( $post->ID ) ) {
			return false;
		}
		$scope->check();
		self::revision( $scope, $post->ID );
		$scope->check();
		// Rendering and revision hooks can run between review and the write.
		// Recheck locks, permissions and any change in visibility policy.
		$fresh = get_post( $post->ID );
		if ( ! $fresh || ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_post', $post->ID ) || wp_check_post_lock( $post->ID ) || self::proof( $scope, $fresh->post_content, $fresh, $restore ) !== $check ) {
			return false;
		}
		$scope->check();
		if ( defined( 'DB_ENGINE' ) && DB_ENGINE === 'sqlite' ) {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content=%s WHERE ID=%d AND post_content=%s", $next, $post->ID, $post->post_content ) );
		} else {
			$matched = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_content=%s WHERE ID=%d AND BINARY post_content=BINARY %s", $next, $post->ID, $post->post_content ) );
		}
		if ( $matched !== 1 ) {
			return false;
		}
		clean_post_cache( $post->ID );
		if ( $scope->current() ) {
			try {
				self::revision( $scope, $post->ID );
			} catch ( DocumentDrift $changed ) {
				// The conditional update already committed on the original site.
				return true;
			}
		}
		if ( $scope->current() ) {
			do_action( static::UPDATED, $post->ID );
		}
		return true;
	}

	private static function swap_widgets( DocumentScope $scope, array $before, array $next ): bool {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || ! current_user_can( 'edit_theme_options' ) ) {
			return false;
		}
		$scope->check();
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
		if ( $scope->current() ) {
			do_action( 'updated_option', 'widget_block', $before, $next );
		}
		return true;
	}
}
