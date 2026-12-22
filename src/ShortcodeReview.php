<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Find possible WPBakery dependencies without rendering, decoding or printing widget settings. */
final class ShortcodeReview {
	/**
	 * Keep the marker checks in the SELECT list. Filtering the table by a
	 * wildcard in WHERE could scan every page on a site with few matches.
	 * Each database call instead visits the next 100 primary keys at most.
	 */
	public static function batch( int $after = 0, int $limit = 25 ) {
		return DocumentScope::review(
			static function ( DocumentScope $scope ) use ( $after, $limit ) {
				return self::documentIds( $scope, $after, $limit );
			},
			new \WP_Error( 'sowb_review_changed', __( 'The site or account changed during this operation. Review the document again.', 'so-widgets-bundle' ) )
		);
	}

	private static function documentIds( DocumentScope $scope, int $after, int $limit ) {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) || $after < 0 || $limit < 1 || $limit > 100 ) {
			return new \WP_Error( 'sowb_review_forbidden', __( 'Use an administrator account and a valid review range.', 'so-widgets-bundle' ) );
		}
		$tag      = '%' . $wpdb->esc_like( \SiteOrigin_Widgets_Bundle_Visual_Composer::SHORTCODE ) . '%';
		$key      = '%' . $wpdb->esc_like( \SiteOrigin_Widgets_Bundle_Visual_Composer::PARAMETER ) . '%';
		$deadline = microtime( true ) + 0.5;
		$items    = array();
		$cursor   = $after;
		$failed   = __( 'This review could not finish. Try this batch again.', 'so-widgets-bundle' );
		for ( $step = 0; $step < 10; ++$step ) {
			$rows = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT ID, CASE WHEN post_type NOT IN ('revision','customize_changeset','oembed_cache')
						AND post_status NOT IN ('trash','auto-draft')
						AND ((post_content LIKE %s AND post_content LIKE %s)
							OR (post_excerpt LIKE %s AND post_excerpt LIKE %s))
						THEN 1 ELSE 0 END AS has_marker
					FROM {$wpdb->posts} WHERE ID > %d ORDER BY ID ASC LIMIT 100",
					$tag,
					$key,
					$tag,
					$key,
					$cursor
				)
			);
			if ( ! is_array( $rows ) || $wpdb->last_error ) {
				return new \WP_Error( 'sowb_review_failed', $failed );
			}
			foreach ( $rows as $row ) {
				$id = Values::id( $row->ID );
				if ( $id <= $cursor ) {
					return new \WP_Error( 'sowb_review_range', $failed );
				}
				$cursor = $id;
				if ( $row->has_marker && post_type_exists( get_post_type( $id ) ) && current_user_can( 'edit_post', $id ) ) {
					$items[] = $id;
				}
				if ( ! $scope->current() || count( $items ) >= $limit || microtime( true ) >= $deadline ) {
					break 2;
				}
			}
			if ( count( $rows ) < 100 ) {
				$cursor = null;
				break;
			}
		}
		return array(
			'items'      => $items,
			'next_after' => $cursor,
		);
	}

	public static function url( int $after = 0 ): string {
		return add_query_arg(
			array(
				'shortcodes' => 1,
				'after'      => $after,
			),
			SavedCopies::url()
		);
	}

	public static function page( int $after ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$batch = self::batch( $after );
		?>
		<div class="wrap" id="sowb-shortcode-review">
			<h1><?php esc_html_e( 'Review WPBakery shortcodes', 'so-widgets-bundle' ); ?></h1>
			<p><?php esc_html_e( 'Turning off Widgets Bundle can expose shortcode text, including old form settings. Review these documents before deactivation. Move private verification keys to a server setting and clear the old fields. Replace any shortcodes you still need with ordinary page content.', 'so-widgets-bundle' ); ?></p>
			<p><?php esc_html_e( 'This read-only check looks for the shortcode and its settings parameter in editable document content and excerpts. Examples can match too. Check widget areas, custom fields and third-party storage separately.', 'so-widgets-bundle' ); ?></p>
			<?php if ( is_wp_error( $batch ) ) : ?>
				<p role="alert"><?php echo esc_html( $batch->get_error_message() ); ?></p>
			<?php else : ?>
				<?php if ( $batch['items'] ) : ?>
					<ul class="ul-disc">
					<?php foreach ( $batch['items'] as $id ) : ?>
						<?php
						$link = get_edit_post_link( $id, 'raw' );
						/* translators: %d is the WordPress document ID. */
						$label = sprintf( __( 'Document #%d', 'so-widgets-bundle' ), $id );
						?>
						<li>
							<?php if ( $link ) : ?>
								<a href="<?php echo esc_url( $link ); ?>"><?php echo esc_html( $label ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $label ); ?>
							<?php endif; ?>
						</li>
					<?php endforeach; ?>
					</ul>
				<?php else : ?>
					<p><?php esc_html_e( 'No matching documents in this batch.', 'so-widgets-bundle' ); ?></p>
				<?php endif; ?>
				<?php if ( $batch['next_after'] ) : ?>
					<p><a class="button" href="<?php echo esc_url( self::url( $batch['next_after'] ) ); ?>"><?php esc_html_e( 'Review next documents', 'so-widgets-bundle' ); ?></a></p>
				<?php else : ?>
					<p><?php esc_html_e( 'End of the document review.', 'so-widgets-bundle' ); ?></p>
				<?php endif; ?>
			<?php endif; ?>
			<p><a href="<?php echo esc_url( SavedCopies::url() ); ?>"><?php esc_html_e( 'Back to saved copies', 'so-widgets-bundle' ); ?></a></p>
		</div>
		<?php
	}
}
