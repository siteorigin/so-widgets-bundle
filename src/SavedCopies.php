<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Optional, additive preparation for older self-closing Widget blocks.
 * Discovery only inspects block delimiters. Rendering is reserved for an
 * explicit write and is confined to the selected, unrestricted built-ins.
 */
final class SavedCopies extends DocumentChange {
	const PAGE    = 'sowb-copies';
	const META    = '_sowb_saved_copy_source';
	const AREA    = '_sowb_saved_copy_widgets';
	const ERROR   = 'sowb_copies_';
	const UPDATED = 'siteorigin_widgets_copies_updated';

	public static function register() {
		add_action( 'admin_menu', array( SavedCopiesTools::class, 'menu' ) );
		add_action( 'admin_post_sowb_copies', array( SavedCopiesTools::class, 'submit' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'siteorigin-widgets copies', array( SavedCopiesCommand::class, 'cli' ) );
		}
	}

	public static function url( int $post_id = 0 ): string {
		$args = array( 'page' => self::PAGE );
		if ( $post_id > 0 ) {
			$args['post_id'] = $post_id;
		}
		return add_query_arg( $args, admin_url( 'tools.php' ) );
	}

	/** A page of document IDs. The workflow never edits a paginated selection. */
	public static function batch( int $after, int $limit, bool $restore = false ): array {
		return DocumentScope::review(
			static function ( DocumentScope $scope ) use ( $after, $limit, $restore ) {
				return self::documentIds( $scope, $after, $limit, $restore );
			},
			array(
				'items'      => array(),
				'next_after' => null,
			)
		);
	}

	private static function documentIds( DocumentScope $scope, int $after, int $limit, bool $restore ): array {
		if ( ! current_user_can( 'manage_options' ) || $after < 0 || $limit < 1 || $limit > 100 ) {
			return array(
				'items'      => array(),
				'next_after' => null,
			);
		}
		$ids      = self::candidates( $after, $limit + 1, $restore );
		$more     = count( $ids ) > $limit;
		$ids      = array_map( 'intval', array_slice( $ids, 0, $limit ) );
		$next     = $more ? end( $ids ) : null;
		$editable = array();
		foreach ( $ids as $id ) {
			if ( ! $scope->current() ) {
				break;
			}
			if ( current_user_can( 'edit_post', $id ) ) {
				$editable[] = $id;
			}
		}
		return array(
			'items'      => $editable,
			'next_after' => $next,
		);
	}

	private static function restricted( int $id ): bool {
		return $id > 0 && ( '' !== get_post_field( 'post_password', $id, 'raw' ) || Audience::document( $id ) );
	}

	protected static function fingerprint( $current, $post ): string {
		if ( ! $post ) {
			return parent::fingerprint( $current, $post );
		}
		// Author Box, visibility, and the active post-format template can
		// all change the planned copy without an edit to the block source.
		$inputs   = array( $current, $post->post_author, $post->post_status, self::restricted( $post->ID ) );
		$template = Unwind::copies( (int) $post->ID );
		if ( $template ) {
			$inputs[] = $template->video() ? 'video' : 'image';
		}
		return parent::fingerprint( $inputs, $post );
	}

	/**
	 * Keep a strict stack for review. Unlike a frontend render, this tool
	 * must refuse malformed boundaries and avoid other plugins' saved HTML.
	 */
	private static function leaves( string $content, bool $restricted ) {
		$items = array();
		$stack = array();
		$owned = false;
		foreach ( BlockContent::delimiters( $content ) as $token ) {
			list( $kind, $name, $attrs, $start, $length, $wrapped ) = $token;
			if ( 'block-closer' === $kind ) {
				if ( ! $stack ) {
					return false;
				}
				list( $parent, $restricted, $owned, $index ) = array_pop( $stack );
				if ( $parent !== $name ) {
					return false;
				}
				if ( $index !== null ) {
					$open                       = $items[ $index ]['start'] + $items[ $index ]['length'];
					$items[ $index ]['body']    = substr( $content, $open, $start - $open );
					$items[ $index ]['present'] = trim( $items[ $index ]['body'] ) !== '';
					$items[ $index ]['length']  = $start + $length - $items[ $index ]['start'];
				}
				continue;
			}

			$widget = strpos( $name, 'sowb/' ) === 0;
			$index  = null;
			if ( $widget && ! $owned ) {
				$index   = count( $items );
				$items[] = compact( 'name', 'attrs', 'restricted', 'start', 'length', 'wrapped' );
			}
			if ( 'block-opener' === $kind ) {
				$stack[]    = array( $name, $restricted, $owned, $index );
				$owned      = $owned || $widget || strpos( $name, 'siteorigin-panels/' ) === 0 ||
					in_array( $name, array( 'core/code', 'core/html', 'core/preformatted' ), true );
				$restricted = $restricted || ! is_array( $attrs ) || Audience::guarded( $attrs );
			}
		}
		return $stack ? false : $items;
	}

	private static function supported( $attrs ): bool {
		return is_array( $attrs ) && is_array( $attrs['widgetData'] ?? null ) && empty( $attrs['widgetNotFound'] ) && ( $attrs['sowVersion'] ?? 0 ) <= 2;
	}

	private static function known( array $item ): bool {
		$attrs = $item['attrs'];
		$class = Blocks::resolve( $item['name'], $attrs );
		return $class && Catalog::slug( $class ) && ( empty( $attrs['widgetClass'] ) || $class === $attrs['widgetClass'] );
	}

	private static function classify( array $item ): string {
		$attrs = $item['attrs'];
		if ( ! empty( $item['present'] ) ) {
			return 'present';
		}
		if ( ! self::supported( $attrs ) || isset( $attrs['sowFallbackHash'] ) || ! empty( $attrs['fallback'] ) || ! empty( $attrs['html'] ) ) {
			return 'unsupported';
		}
		if ( $item['restricted'] || $item['wrapped'] || Audience::hidden( $attrs ) || Audience::restricted( $attrs ) ) {
			return 'protected';
		}
		return self::known( $item ) ? 'eligible' : 'unsupported';
	}

	private static function prepare( string $leaf, string $name, int $page, int $author, $unwind ): string {
		// The current editor already defines the allowed static subset. Feed
		// only this leaf to its unchanged-settings path. Rebuilding its parent
		// would unnecessarily touch every sibling block and its whitespace.
		$next = Context::preview(
			static function () use ( $leaf, $author, $page, $unwind ) {
				return Blocks::rewrite( $leaf, $leaf, $author, false, 0 === $page, $unwind );
			},
			$page
		);
		return strpos( $next, '<!-- /wp:' . $name . ' -->' ) !== false ? $next : '';
	}

	public static function inspect( string $content, int $post_id = 0, int $author = 0, bool $apply = false ): array {
		$stats = array_fill_keys( array( 'eligible', 'present', 'protected', 'unsupported', 'empty', 'restricted_media', 'gallery_settings', 'video_urls' ), 0 );
		$items = false === strpos( $content, 'wp:sowb/' ) ? array() : self::leaves( $content, self::restricted( $post_id ) );
		if ( false === $items ) {
			$stats['unsupported'] = 1;
			$items                = array();
		}
		return MediaBatch::copy(
			MediaBatch::tokens( $items, ! $apply ),
			static function () use ( $items, $stats, $content, $post_id, $author, $apply ) {
				return self::summarize( $items, $stats, $content, $post_id, $author, $apply );
			}
		);
	}

	private static function summarize( array $items, array $stats, string $content, int $post_id, int $author, bool $apply ): array {
		$position  = 0;
		$out       = '';
		$galleries = false !== strpos( $content, '[gallery' ) || false !== strpos( $content, '[/gallery' );
		$unwind    = $post_id && $items ? Unwind::copies( $post_id ) : null;
		$video     = $unwind && $unwind->video();
		foreach ( $items as $item ) {
			$reason = self::classify( $item );
			++$stats[ $reason ];
			if ( 'present' === $reason && is_array( $item['attrs']['widgetData'] ?? null ) ) {
				$slug = Catalog::slug( Blocks::resolve( $item['name'], $item['attrs'] ) );
				if ( $slug && PortableMedia::stale( $item['body'], $slug, $item['attrs']['widgetData'] ) ) {
					++$stats['restricted_media'];
				}
			}
			// Existing copies get only equivalent theme-specific escapes. Never
			// run a renderer on them or add a body to a protected widget.
			$settings = ( $galleries || $video ) && in_array( $reason, array( 'protected', 'present' ), true ) &&
				self::supported( $item['attrs'] ) && self::known( $item );
			if ( ! $settings && ( ! $apply || 'eligible' !== $reason ) ) {
				continue;
			}
			$leaf = substr( $content, $item['start'], $item['length'] );
			if ( $settings ) {
				$gallery = $galleries ? ThemeGallery::settings( $leaf ) : $leaf;
				$next    = $video ? $unwind->videoCopy( $gallery, $item ) : $gallery;
				if ( $next === $leaf ) {
					continue;
				}
				++$stats[ $next === $gallery ? 'gallery_settings' : 'video_urls' ];
				if ( ! $apply ) {
					continue;
				}
			}
			$before = substr( $content, $position, $item['start'] - $position );
			if ( $unwind ) {
				$unwind->advance( $before );
			}
			if ( ! $settings ) {
				$next = self::prepare( $leaf, $item['name'], $post_id, $author, $unwind );
			} elseif ( $unwind ) {
				$unwind->advance( $leaf );
			}
			if ( '' === $next || $next === $leaf ) {
				++$stats['empty'];
				continue;
			}
			$out     .= $before . $next;
			$position = $item['start'] + $item['length'];
		}

		return array(
			'content' => $position ? $out . substr( $content, $position ) : $content,
			'changed' => $stats['eligible'] - $stats['empty'] + $stats['gallery_settings'] + $stats['video_urls'],
			'skipped' => $stats['unsupported'] + $stats['protected'] + $stats['empty'],
			'stats'   => $stats,
		);
	}
}
