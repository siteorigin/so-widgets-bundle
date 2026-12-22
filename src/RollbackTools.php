<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Explicit staging tools. Installing, disabling or upgrading never runs a rollback. */
final class RollbackTools {
	const PAGE = 'sowb-rollback';

	public static function register() {
		add_filter( 'map_meta_cap', array( self::class, 'snapshot_caps' ), 20, 4 );
		add_action( 'admin_menu', array( self::class, 'menu' ) );
		add_action( 'admin_post_sowb_rollback', array( self::class, 'submit' ) );
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( 'WP_CLI' ) ) {
			\WP_CLI::add_command( 'siteorigin-widgets rollback', array( self::class, 'cli' ) );
		}
	}

	/** Snapshots are managed as a unit here, never via the custom-fields UI. */
	public static function snapshot_caps( $caps, $cap, $user, $args ) {
		if ( in_array( $cap, array( 'add_post_meta', 'edit_post_meta', 'delete_post_meta' ), true ) &&
			is_string( $args[1] ?? null ) && in_array( sanitize_key( trim( remove_accents( $args[1] ) ) ), array( Rollback::META, SavedCopies::META ), true ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	}

	/**
	 * Preview or apply a rollback to the version 1 widget block format.
	 *
	 * ## OPTIONS
	 *
	 * [<post-id>...]
	 * : Post IDs on this site.
	 *
	 * [--all]
	 * : Process matching posts in batches.
	 *
	 * [--widgets]
	 * : Include WordPress block widget areas.
	 *
	 * [--restore]
	 * : Restore version 2 snapshots if the content is unchanged.
	 *
	 * [--apply]
	 * : Write changes. The default only previews them.
	 *
	 * [--format=<format>]
	 * : Choose table, csv, json or yaml.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 * ---
	 */
	public static function cli( $ids, $flags ) {
		$scope   = new DocumentScope();
		$all     = true === ( $flags['all'] ?? false );
		$widgets = true === ( $flags['widgets'] ?? false );
		$apply   = true === ( $flags['apply'] ?? false );
		$restore = true === ( $flags['restore'] ?? false );
		if ( ! current_user_can( 'manage_options' ) ) {
			\WP_CLI::error( 'Use --user with a site administrator.' );
		}
		$scope->continueBatch();
		if ( ( $all && $ids ) || ( ! $all && ! $ids && ! $widgets ) ) {
			\WP_CLI::error( 'Choose one or more post IDs, --all, or --widgets.' );
		}
		foreach ( $ids as $id ) {
			if ( ! Rollback::targetId( $id ) ) {
				\WP_CLI::error( 'Use positive integer post IDs.' );
			}
		}
		$rows     = array();
		$failures = 0;
		$process  = static function ( $target ) use ( $scope, &$rows, &$failures, $apply, $restore ) {
			$scope->continueBatch();
			$result = Rollback::result( $target, $restore, $apply );
			$scope->continueBatch();
			if ( is_wp_error( $result ) ) {
				$rows[] = array(
					'target'  => $target,
					'changed' => 0,
					'skipped' => 0,
					'action'  => $result->get_error_message(),
				);
				++$failures;
				return;
			}
			$operation = $restore ? 'restore' : 'prepare';
			$rows[]    = array(
				'target'  => $target,
				'changed' => $result['changed'],
				'skipped' => $result['skipped'],
				'action'  => $result['changed'] ? ( $apply ? $operation : 'preview ' . $operation ) : 'unchanged',
			);
		};
		if ( $all ) {
			$after = 0;
			do {
				$batch = Rollback::candidates( $after, 100, $restore );
				$scope->continueBatch();
				foreach ( $batch as $id ) {
					$after = (int) $id;
					$process( $after );
				}
			} while ( count( $batch ) === 100 );
		} else {
			foreach ( array_unique( $ids ) as $id ) {
				$process( (int) $id );
			}
		}
		if ( $widgets ) {
			$process( 'widgets' );
		}
		$format = $flags['format'] ?? 'table';
		\WP_CLI\Utils\format_items( $format, $rows, array( 'target', 'changed', 'skipped', 'action' ) );
		if ( $failures ) {
			\WP_CLI::halt( 1 );
		}
		if ( $format === 'table' ) {
			\WP_CLI::success( $apply ? 'Finished. Review any skipped blocks before changing versions.' : 'Dry run. No changes were made.' );
		}
	}

	public static function menu() {
		$title = __( 'SiteOrigin Widgets rollback', 'so-widgets-bundle' );
		add_management_page( $title, $title, 'manage_options', self::PAGE, array( self::class, 'page' ) );
	}

	private static function url( $restore = false, $after = 0 ) {
		return add_query_arg(
			array(
				'page'    => self::PAGE,
				'restore' => (int) $restore,
				'after'   => $after,
			),
			admin_url( 'tools.php' )
		);
	}

	private static function nonce( $target, $restore, $check ) {
		return 'sowb_rollback_' . ( $restore ? 'restore' : 'prepare' ) . '_' . $target . '_' . $check;
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$restore = ! empty( $_GET['restore'] );
		$after   = Values::id( $_GET['after'] ?? 0 );
		$batch   = Rollback::candidates( $after, 26, $restore );
		$more    = count( $batch ) > 25;
		$targets = array_slice( $batch, 0, 25 );
		$last    = (int) end( $targets );
		if ( ! $after && ( ! $restore || get_option( Rollback::AREA ) ) ) {
			array_unshift( $targets, 'widgets' );
		}
		?>
		<div class="wrap">
		<h1><?php esc_html_e( 'SiteOrigin Widgets rollback', 'so-widgets-bundle' ); ?></h1>
		<?php if ( ! empty( $_GET['updated'] ) ) : ?>
			<div class="notice notice-success"><p><?php esc_html_e( 'The selected content has been updated.', 'so-widgets-bundle' ); ?></p></div>
		<?php endif; ?>
		<p><?php esc_html_e( 'Use this only before returning to Widgets Bundle 1.x, or to undo an earlier preparation. Keep an independent site backup.', 'so-widgets-bundle' ); ?></p>
		<p><?php esc_html_e( 'Preparation saves a private copy and removes the generated HTML inside matching widget blocks. This lets the earlier editor open them. Their settings remain intact. If you deactivate the bundle after preparation, the widgets may have no visible content.', 'so-widgets-bundle' ); ?></p>
		<p><?php esc_html_e( 'For pages using both plugins, prepare Widgets Bundle before Page Builder. Restore in reverse order. Review skipped blocks separately before switching versions.', 'so-widgets-bundle' ); ?></p>
		<p><a class="button" href="<?php echo esc_url( self::url( ! $restore ) ); ?>"><?php echo $restore ? esc_html__( 'Review preparation', 'so-widgets-bundle' ) : esc_html__( 'Review saved snapshots', 'so-widgets-bundle' ); ?></a></p>
		<h2><?php echo $restore ? esc_html__( 'Restore version 2 content', 'so-widgets-bundle' ) : esc_html__( 'Prepare for version 1', 'so-widgets-bundle' ); ?></h2>
		<table class="widefat striped">
		<thead><tr><th><?php esc_html_e( 'Document', 'so-widgets-bundle' ); ?></th><th><?php esc_html_e( 'Blocks to change', 'so-widgets-bundle' ); ?></th><th><?php esc_html_e( 'Skipped', 'so-widgets-bundle' ); ?></th><th><?php esc_html_e( 'Action', 'so-widgets-bundle' ); ?></th></tr></thead>
		<tbody>
		<?php
		foreach ( $targets as $target ) :
			$plan = Rollback::result( $target, $restore );
			$name = $target === 'widgets' ? __( 'Block widget areas', 'so-widgets-bundle' ) : '#' . $target . ' ' . get_the_title( $target );
			?>
			<tr><td><?php echo esc_html( $name ); ?></td>
			<?php if ( is_wp_error( $plan ) ) : ?>
			<td colspan="3"><?php echo esc_html( $plan->get_error_message() ); ?></td>
			<?php else : ?>
			<td><?php echo (int) $plan['changed']; ?></td>
			<td><?php echo (int) $plan['skipped']; ?></td>
			<td><?php if ( $plan['changed'] ) : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<input type="hidden" name="action" value="sowb_rollback">
			<input type="hidden" name="target" value="<?php echo esc_attr( $target ); ?>">
			<input type="hidden" name="check" value="<?php echo esc_attr( $plan['check'] ); ?>">
			<input type="hidden" name="restore" value="<?php echo (int) $restore; ?>">
			<input type="hidden" name="after" value="<?php echo (int) $after; ?>">
				<?php wp_nonce_field( self::nonce( $target, $restore, $plan['check'] ) ); ?>
				<?php submit_button( $restore ? __( 'Restore snapshot', 'so-widgets-bundle' ) : __( 'Prepare for downgrade', 'so-widgets-bundle' ), 'secondary', 'submit', false ); ?>
			</form>
			<?php else : ?>
				<?php esc_html_e( 'No changes', 'so-widgets-bundle' ); ?>
			<?php endif; ?>
			</td>
			<?php endif; ?></tr>
		<?php endforeach; ?>
		<?php if ( ! $targets ) : ?>
			<tr><td colspan="4"><?php esc_html_e( 'No matching documents.', 'so-widgets-bundle' ); ?></td></tr>
		<?php endif; ?>
		</tbody></table>
		<?php if ( $more ) : ?>
		<p><a class="button" href="<?php echo esc_url( self::url( $restore, $last ) ); ?>"><?php esc_html_e( 'Next documents', 'so-widgets-bundle' ); ?></a></p>
		<?php endif; ?>
		</div>
		<?php
	}

	public static function submit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'This tool requires administrator access.', 'so-widgets-bundle' ), '', array( 'response' => 403 ) );
		}
		$target  = Values::text( wp_unslash( $_POST['target'] ?? '' ) );
		$restore = ! empty( $_POST['restore'] );
		$after   = Values::id( $_POST['after'] ?? 0 );
		$check   = Values::text( wp_unslash( $_POST['check'] ?? '' ) );
		check_admin_referer( self::nonce( $target, $restore, $check ) );
		if ( ! preg_match( '/^[0-9a-f]{64}$/D', $check ) || ( $target !== 'widgets' && ! Rollback::targetId( $target ) ) ) {
			wp_die( esc_html__( 'Invalid selection.', 'so-widgets-bundle' ), '', array( 'response' => 400 ) );
		}
		$result = Rollback::result( $target, $restore, true, $check );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409 ) );
		}
		wp_safe_redirect( add_query_arg( 'updated', 1, self::url( $restore, $after ) ) );
		exit;
	}
}
