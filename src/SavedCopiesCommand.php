<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** List candidates or process an explicit selection. Print no widget contents. */
final class SavedCopiesCommand {
	/**
	 * Check older widget blocks for missing static content and optionally add it.
	 *
	 * Without a target this command lists one read-only batch of documents.
	 * A preview counts eligible blocks without rendering them. A write can
	 * skip additional blocks which have no useful static representation.
	 * The gallery_settings count covers protected or existing blocks where
	 * only the JSON encoding of the shortcode changes. On supported Video posts,
	 * video_urls counts widgets that need URL escapes in their settings or
	 * a matching saved copy, including any gallery escapes in the same block.
	 *
	 * ## OPTIONS
	 *
	 * [<post-id>...]
	 * : One or more editable documents on this site.
	 *
	 * [--all]
	 * : Select all matching documents on this site.
	 *
	 * [--widgets]
	 * : Include the WordPress block widget areas.
	 *
	 * [--restore]
	 * : Restore the original bytes if the prepared document is unchanged.
	 *
	 * [--apply]
	 * : Write the selected changes. The default is a read-only review.
	 *
	 * [--check=<digest>]
	 * : Require the state from a previous review of a single target.
	 *
	 * [--shortcodes]
	 * : List only possible WPBakery references. This check never changes content.
	 *
	 * [--after=<id>]
	 * : Start a read-only batch after this ID.
	 *
	 * [--limit=<count>]
	 * : Review 1 to 100 documents in one read-only batch. Defaults to 25.
	 *
	 * [--format=<format>]
	 * : Show counts as a table or JSON.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 * ---
	 */
	public static function cli( $ids, $flags ) {
		$scope = new DocumentScope();
		if ( ! current_user_can( 'manage_options' ) ) {
			\WP_CLI::error( 'Use --user with a site administrator.' );
		}
		$scope->continueBatch();
		$all     = true === ( $flags['all'] ?? false );
		$areas   = true === ( $flags['widgets'] ?? false );
		$restore = true === ( $flags['restore'] ?? false );
		$apply   = true === ( $flags['apply'] ?? false );
		$page    = ! $all && ! $areas && ! $ids;
		$after   = (string) ( $flags['after'] ?? '0' );
		$limit   = (string) ( $flags['limit'] ?? '25' );
		$check   = (string) ( $flags['check'] ?? '' );
		$format  = $flags['format'] ?? 'table';
		if ( $all && $ids || $apply && $page ) {
			\WP_CLI::error( 'Choose post IDs, --all or --widgets before applying changes. --all cannot be combined with post IDs.' );
		}
		if ( ! $page && ( isset( $flags['after'] ) || isset( $flags['limit'] ) ) ) {
			\WP_CLI::error( 'Use --after and --limit only to review documents without a target.' );
		}
		if ( ( '0' !== $after && ! SavedCopies::targetId( $after ) ) || ! Values::id( $limit ) || Values::id( $limit ) > 100 ) {
			\WP_CLI::error( 'Use a nonnegative --after and a --limit from 1 to 100.' );
		}
		if ( isset( $flags['check'] ) && ( $all || count( $ids ) + (int) $areas !== 1 || ! preg_match( '/^[a-f0-9]{64}$/D', $check ) ) ) {
			\WP_CLI::error( 'Use the review check with exactly one document or the widget areas.' );
		}
		if ( isset( $flags['shortcodes'] ) ) {
			if ( true !== $flags['shortcodes'] || ! $page || $restore || $apply || isset( $flags['check'] ) ) {
				\WP_CLI::error( 'Use --shortcodes only with --after, --limit or --format.' );
			}
			$batch = ShortcodeReview::batch( (int) $after, (int) $limit );
			if ( is_wp_error( $batch ) ) {
				\WP_CLI::error( $batch->get_error_message() );
			}
			if ( 'json' === $format ) {
				\WP_CLI::line( wp_json_encode( $batch ) );
			} else {
				foreach ( $batch['items'] as $id ) {
					\WP_CLI::line( 'Review document #' . $id );
				}
				if ( $batch['next_after'] ) {
					\WP_CLI::line( 'Continue with --shortcodes --after=' . $batch['next_after'] );
				}
				\WP_CLI::success( 'Checked document content and excerpts only. Review widget areas and custom fields separately.' );
			}
			return;
		}
		foreach ( $ids as $id ) {
			if ( ! SavedCopies::targetId( $id ) ) {
				\WP_CLI::error( 'Use positive integer post IDs.' );
			}
		}

		$rows    = array();
		$failed  = false;
		$process = static function ( $target ) use ( $scope, $restore, $apply, $check, &$rows, &$failed ) {
			$scope->continueBatch();
			$result = SavedCopies::result( $target, $restore, $apply, $check );
			$scope->continueBatch();
			$action  = $restore ? 'restore' : 'prepare';
			$problem = is_wp_error( $result );
			if ( $problem ) {
				$failed = true;
				$action = $result->get_error_message();
				$result = array();
			} elseif ( ! $result['changed'] ) {
				$action = 'unchanged';
			} elseif ( ! $apply ) {
				$action = 'preview ' . $action;
			}
			$rows[] = array(
				'target'           => $target,
				'changed'          => $result['changed'] ?? 0,
				'gallery_settings' => $result['stats']['gallery_settings'] ?? 0,
				'video_urls'       => $result['stats']['video_urls'] ?? 0,
				'present'          => $result['stats']['present'] ?? 0,
				'restricted_media' => $result['stats']['restricted_media'] ?? 0,
				'protected'        => $result['stats']['protected'] ?? 0,
				'unsupported'      => $result['stats']['unsupported'] ?? 0,
				'empty'            => $result['stats']['empty'] ?? 0,
				'skipped'          => $result['skipped'] ?? 0,
				'action'           => $action,
				'applied'          => $result['applied'] ?? false,
				'check'            => $result['check'] ?? '',
			);
		};
		$next    = null;
		if ( $page || $all ) {
			do {
				$batch = SavedCopies::batch( (int) $after, $all ? 100 : (int) $limit, $restore );
				$scope->continueBatch();
				foreach ( $batch['items'] as $id ) {
					$process( $id );
				}
				$next  = $batch['next_after'];
				$after = $next;
			} while ( $all && $next );
		} else {
			foreach ( array_unique( $ids ) as $id ) {
				$process( (int) $id );
			}
		}
		if ( $areas ) {
			$process( 'widgets' );
		}
		if ( $format === 'json' ) {
			\WP_CLI::line(
				wp_json_encode(
					$page ? array(
						'items'      => $rows,
						'next_after' => $next,
					) : $rows
				)
			);
		} else {
			\WP_CLI\Utils\format_items( 'table', $rows, array( 'target', 'changed', 'gallery_settings', 'video_urls', 'present', 'restricted_media', 'protected', 'unsupported', 'empty', 'action' ) );
			if ( $next ) {
				\WP_CLI::line( 'Continue with --after=' . $next );
			}
			if ( ! $failed ) {
				\WP_CLI::success( $apply ? 'Finished. Review skipped blocks separately.' : 'Read-only review. No content was rendered or changed.' );
			}
		}
		if ( $failed ) {
			\WP_CLI::halt( 1 );
		}
	}
}
