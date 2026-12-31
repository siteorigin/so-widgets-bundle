<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A synced pattern can move independently of the articles selected by its widgets.
 * The standalone importer visits new patterns before their pages. Keep any widget
 * changes for the same document in that single, reviewed WordPress update.
 */
final class PatternImport {
	private $posts      = array();
	private $ids        = array();
	private $sources    = array();
	private $widgets    = array();
	private $references = array();
	private $changes    = array();
	private $state      = array();
	private $checklist;

	public function __construct() {
		if ( is_admin() && did_action( 'load-importer-wordpress' ) && ! wp_doing_ajax() && ! ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			$this->checklist = new PatternChecklist();
		}
	}

	/** Called only after confirming the inserted post against its processed fields. */
	public function observe( \WP_Post $post, int $old, array $raw ) {
		$pattern = 'wp_block' === $post->post_type;
		if ( ! $post->post_author || $old !== Values::id( $raw['post_id'] ?? null ) || ! is_string( $raw['post_content'] ?? null ) ||
			$post->post_type !== ( $raw['post_type'] ?? null ) || ( ! $pattern && ! is_post_type_viewable( $post->post_type ) ) ||
			( $pattern && ( 'publish' !== ( $raw['status'] ?? '' ) || '' !== ( $raw['post_password'] ?? '' ) ) ) ) {
			return;
		}
		$refs   = self::slots( $post->post_content );
		$widget = $pattern && self::widget( $post->post_content );
		if ( ! $refs && ! $widget ) {
			return;
		}
		if ( $post->post_content !== $raw['post_content'] && ( array_values( $refs ) !== array_values( self::slots( $raw['post_content'] ) ) ||
			( $widget && ! self::widget( $raw['post_content'] ) ) ) ) {
			return;
		}
		$id                      = $post->ID;
		$this->posts[ $id ]      = $post;
		$this->sources[ $id ]    = $old;
		$this->widgets[ $id ]    = $widget;
		$this->references[ $id ] = array_values( $refs );
	}

	public function tracks( int $id ): bool {
		return isset( $this->posts[ $id ] );
	}

	/** Accept a verified native image substitution, preserving any independent changes. */
	public function backfilled( \WP_Post $post ) {
		$id = $post->ID;
		if ( $this->tracks( $id ) && array_values( self::slots( $post->post_content ) ) === $this->references[ $id ] &&
			( ! $this->widgets[ $id ] || self::widget( $post->post_content ) ) ) {
			$this->posts[ $id ] = $post;
		}
	}

	/** Reused posts also receive metadata. A second candidate invalidates the match. */
	public function confirm( int $id, array $item ) {
		$source = Values::id( $item['post_id'] ?? null );
		if ( $source ) {
			if ( $this->checklist && $id && 'wp_block' === ( $item['post_type'] ?? '' ) && is_string( $item['post_content'] ?? null ) ) {
				$body = $item['post_content'];
				$this->checklist->source( $source, $id, self::widget( $body ), self::slots( $body ) );
			}
			$unique               = ! isset( $this->ids[ $source ] ) && $source === ( $this->sources[ $id ] ?? 0 ) &&
				$this->posts[ $id ]->post_type === ( $item['post_type'] ?? null );
			$this->ids[ $source ] = $unique ? $id : 0;
		}
	}

	private static function widget( string $body ): bool {
		foreach ( BlockContent::tokens( $body, true, true ) as $widget ) {
			return true;
		}
		return false;
	}

	/** Read only self-closing references outside saved copies and literal examples. */
	private static function slots( string $body ): array {
		if ( ! BlockContent::mentions( $body, 'core/block' ) ) {
			return array();
		}
		$parents = array();
		$ignore  = 0;
		$slots   = array();
		foreach ( BlockContent::delimiters( $body ) as $block ) {
			list( $kind, $name, $attrs, $at, $length ) = $block;
			if ( 'block-opener' === $kind ) {
				if ( count( $parents ) >= 32 ) {
					return array();
				}
				$parents[] = $name;
				if ( $ignore || 0 === strpos( $name, 'sowb/' ) || 0 === strpos( $name, 'siteorigin-panels/' ) ||
					in_array( $name, array( 'core/code', 'core/html', 'core/preformatted', 'core/shortcode', 'core/block' ), true ) ) {
					++$ignore;
				}
			} elseif ( 'block-closer' === $kind ) {
				if ( $name !== array_pop( $parents ) ) {
					return array();
				}
				$ignore = max( 0, $ignore - 1 );
			} elseif ( ! $ignore && 'core/block' === $name && is_int( $attrs['ref'] ?? null ) && $attrs['ref'] > 0 ) {
				$comment = substr( $body, $at, $length );
				$id      = (string) $attrs['ref'];
				if ( 1 !== preg_match_all( '/"ref"\s*:/', $comment ) ||
					! preg_match( '/"ref"\s*:\s*\K' . $id . '(?=\s*[,}])/', $comment, $match, PREG_OFFSET_CAPTURE ) ) {
					continue;
				}
				// Confirm the byte range affects the top-level reference, never an override.
				$offset = $match[0][1];
				$probe  = substr_replace( $comment, '0', $offset, strlen( $id ) );
				$first  = strpos( $probe, '{' );
				$json   = substr( $probe, $first, strrpos( $probe, '}' ) - $first + 1 );
				if ( 0 === ( json_decode( $json, true, 256 )['ref'] ?? null ) ) {
					$slots[ $at + $offset ] = $attrs['ref'];
				}
			}
		}
		return $parents ? array() : $slots;
	}

	public function queue( \WP_Post $post, string $next, array $used ): bool {
		if ( ! isset( $this->posts[ $post->ID ] ) ) {
			return false;
		}
		// The caller already checked any intervening attachment URL substitutions.
		$this->posts[ $post->ID ]   = $post;
		$this->changes[ $post->ID ] = array( $next, $used );
		return true;
	}

	public function finish( DocumentScope $scope, callable $read, callable $save ) {
		foreach ( $this->references as $id => $refs ) {
			if ( $refs ) {
				$this->visit( $id, $read, $save, 0 );
			}
		}
		// An unresolved pattern must not prevent an independent widget correction.
		foreach ( $this->changes as $id => $change ) {
			$save( $this->posts[ $id ], $change[0], $change[1], null );
		}
		if ( $this->checklist ) {
			$this->checklist->report( $this->references, $scope );
		}
	}

	private function verified( int $id, callable $read ): bool {
		$post    = $this->posts[ $id ];
		$current = $read( $post );
		if ( ! $current || $current->post_content !== $post->post_content || metadata_exists( 'post', $id, 'panels_data' ) ) {
			return false;
		}
		return 'wp_block' !== $post->post_type || ( 'publish' === $post->post_status && '' === $post->post_password &&
			current_user_can( 'read_post', $id ) && 'unsynced' !== get_post_meta( $id, 'wp_pattern_sync_status', true ) && ! Audience::document( $id ) );
	}

	/** Null marks a cycle or excessive nesting. Only a confirmed widget pattern returns true. */
	private function visit( int $id, callable $read, callable $save, int $depth ) {
		if ( $depth >= 32 || array_key_exists( $id, $this->state ) ) {
			return $this->state[ $id ] ?? null;
		}
		$this->state[ $id ] = null;
		$post               = $this->posts[ $id ];
		if ( $id !== ( $this->ids[ $this->sources[ $id ] ] ?? 0 ) || ! $this->verified( $id, $read ) ) {
			$this->state[ $id ] = false;
			return false;
		}
		$map = array();
		foreach ( array_unique( $this->references[ $id ] ) as $source ) {
			$child = $this->ids[ $source ] ?? 0;
			if ( ! $child || 'wp_block' !== $this->posts[ $child ]->post_type ) {
				continue;
			}
			$found = $this->visit( $child, $read, $save, $depth + 1 );
			if ( null === $found ) {
				return null;
			}
			if ( $found ) {
				$map[ $source ] = $child;
			}
		}
		list( $next, $used ) = $this->changes[ $id ] ?? array( $post->post_content, array() );
		$slots               = self::slots( $next );
		$this->state[ $id ]  = false;
		if ( array_values( $slots ) !== $this->references[ $id ] ) {
			return false;
		}
		foreach ( array_reverse( $slots, true ) as $at => $source ) {
			if ( isset( $map[ $source ] ) && $source !== $map[ $source ] ) {
				$next = substr_replace( $next, (string) $map[ $source ], $at, strlen( (string) $source ) );
			}
		}
		$guard = function () use ( $map, $read, $id ) {
			foreach ( $map as $target ) {
				if ( ! $this->verified( $target, $read ) ) {
					return false;
				}
			}
			return $this->verified( $id, $read );
		};
		if ( ! $guard() ) {
			return false;
		}
		if ( $used || $next !== $post->post_content ) {
			unset( $this->changes[ $id ] );
			if ( $id !== $save( $post, $next, $used, $guard ) ) {
				return false;
			}
			// WordPress may have refreshed a widget's saved HTML during the write.
			$saved = get_post( $id );
			if ( ! $saved || $post->post_type !== $saved->post_type || $post->post_author !== $saved->post_author ||
				array_values( self::slots( $next ) ) !== array_values( self::slots( $saved->post_content ) ) ||
				( $this->widgets[ $id ] && ! self::widget( $saved->post_content ) ) ) {
				return false;
			}
			$this->posts[ $id ] = $saved;
			if ( $this->checklist ) {
				$this->references[ $id ] = array_diff( $this->references[ $id ], array_keys( $map ) );
			}
		}
		$this->state[ $id ] = 'wp_block' === $post->post_type && ( $map || $this->widgets[ $id ] );
		return $this->state[ $id ];
	}
}
