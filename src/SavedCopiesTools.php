<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Administrators choose one reviewed document or the block widget areas per action. */
final class SavedCopiesTools {
	public static function menu() {
		$title = __( 'SiteOrigin Widgets saved copies', 'so-widgets-bundle' );
		add_management_page( $title, $title, 'manage_options', SavedCopies::PAGE, array( self::class, 'page' ) );
	}

	private static function url( bool $restore, int $after = 0, int $post = 0 ): string {
		return add_query_arg(
			array(
				'restore' => (int) $restore,
				'after'   => $after,
			),
			SavedCopies::url( $post )
		);
	}

	private static function nonce( $target, bool $restore, string $check ): string {
		return 'sowb_copies_' . ( $restore ? 'restore' : 'prepare' ) . '_' . $target . '_' . $check;
	}

	private static function row( $target, bool $restore, int $after, bool $single ) {
		$report  = SavedCopies::result( $target, $restore );
		$widgets = 'widgets' === $target;
		$name    = $widgets ? __( 'Block widget areas', 'so-widgets-bundle' ) : '#' . $target;
		if ( ! $widgets && current_user_can( 'edit_post', $target ) ) {
			$name .= ' ' . get_post_field( 'post_title', $target, 'raw' );
		}
		echo '<tr><th scope="row">', esc_html( $name ), '</th>';
		if ( is_wp_error( $report ) ) {
			echo '<td colspan="5">', esc_html( $report->get_error_message() ), '</td></tr>';
			return;
		}
		$check = $report['check'];
		$stats = $report['stats'];
		$label = $restore ? __( 'Restore original', 'so-widgets-bundle' ) : __( 'Prepare saved copies', 'so-widgets-bundle' );
		?>
		<td>
			<?php echo esc_html( number_format_i18n( $report['changed'] ) ); ?>
			<?php if ( ! empty( $stats['video_urls'] ) ) : ?>
				<p><?php esc_html_e( 'Your theme can remove a link from a Video post. Keep widget URLs intact by changing how they are written in the settings and any unmodified saved copies.', 'so-widgets-bundle' ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $stats['gallery_settings'] ) ) : ?>
				<p>
					<?php
					/* translators: %s is the number of gallery settings updates. */
					echo esc_html( sprintf( _n( 'For %s widget only the gallery settings change.', 'For %s widgets only the gallery settings change.', $stats['gallery_settings'], 'so-widgets-bundle' ), number_format_i18n( $stats['gallery_settings'] ) ) );
					?>
					<?php esc_html_e( 'This keeps shortcodes inside the widget and preserves its visibility.', 'so-widgets-bundle' ); ?>
				</p>
			<?php endif; ?>
		</td>
		<td>
			<?php echo esc_html( number_format_i18n( $stats['present'] ?? 0 ) ); ?>
			<?php if ( ! empty( $stats['restricted_media'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Restricted media in saved copies', 'so-widgets-bundle' ); ?></strong></p>
				<p><?php esc_html_e( 'Review this content and save it again in the editor before disabling Widgets Bundle. Preparing missing copies leaves existing media in place.', 'so-widgets-bundle' ); ?></p>
			<?php endif; ?>
		</td>
		<td><?php echo esc_html( number_format_i18n( $stats['protected'] ?? 0 ) ); ?></td>
		<td><?php echo esc_html( number_format_i18n( $stats['unsupported'] ?? 0 ) ); ?></td>
		<td>
		<?php if ( $report['changed'] ) : ?>
			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post">
				<input type="hidden" name="action" value="sowb_copies">
				<input type="hidden" name="target" value="<?php echo esc_attr( $target ); ?>">
				<input type="hidden" name="restore" value="<?php echo (int) $restore; ?>">
				<input type="hidden" name="check" value="<?php echo esc_attr( $check ); ?>">
				<input type="hidden" name="after" value="<?php echo (int) $after; ?>">
				<input type="hidden" name="single" value="<?php echo (int) $single; ?>">
				<?php wp_nonce_field( self::nonce( $target, $restore, $check ), '_sowb_' . $target, false ); ?>
				<button type="submit" class="button"><?php echo esc_html( $label ); ?><span class="screen-reader-text"> <?php echo esc_html( $name ); ?></span></button>
			</form>
		<?php else : ?>
			<?php esc_html_e( 'No change needed', 'so-widgets-bundle' ); ?>
		<?php endif; ?>
		</td></tr>
		<?php
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$restore = ! empty( $_GET['restore'] );
		$after   = Values::id( $_GET['after'] ?? 0 );
		if ( '1' === ( $_GET['shortcodes'] ?? '' ) ) {
			ShortcodeReview::page( $after );
			return;
		}
		$post = SavedCopies::targetId( $_GET['post_id'] ?? 0 );
		if ( $post ) {
			$targets = array( $post );
			$next    = null;
		} else {
			$batch   = SavedCopies::batch( $after, 25, $restore );
			$targets = $batch['items'];
			$next    = $batch['next_after'];
			if ( ! $after && current_user_can( 'edit_theme_options' ) && ( ! $restore || get_option( SavedCopies::AREA ) ) ) {
				array_unshift( $targets, 'widgets' );
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'SiteOrigin Widgets saved copies', 'so-widgets-bundle' ); ?></h1>
			<?php if ( isset( $_GET['completed'] ) ) : ?>
				<div class="notice notice-success" role="status"><p>
					<?php
					$count = Values::id( $_GET['completed'] );
					if ( $count ) {
						/* translators: %s is the number of widget blocks. */
						echo esc_html( sprintf( _n( 'Updated %s widget block.', 'Updated %s widget blocks.', $count, 'so-widgets-bundle' ), number_format_i18n( $count ) ) );
					} else {
						esc_html_e( 'No static content was available. The document was left unchanged.', 'so-widgets-bundle' );
					}
					?>
				</p></div>
			<?php endif; ?>
			<p><?php esc_html_e( 'Older widget blocks can disappear when Widgets Bundle is off. A saved copy keeps readable content on the page. Forms, slideshows and live queries still need the plugin for full functionality.', 'so-widgets-bundle' ); ?></p>
			<p><?php esc_html_e( 'This review reads block information without running widgets. Choose a document to save a private snapshot, prepare missing copies and apply any listed encoding changes. Only public widgets receive new copies. Third-party blocks and Page Builder layouts stay unchanged. Some widgets have no static content to save.', 'so-widgets-bundle' ); ?></p>
			<p><?php esc_html_e( 'Keep a separate backup. Restore changes in reverse order when using more than one tool. A newer edit prevents restoration.', 'so-widgets-bundle' ); ?></p>
			<p>
				<a class="button" href="<?php echo esc_url( self::url( ! $restore, 0, $post ) ); ?>"><?php echo $restore ? esc_html__( 'Review missing copies', 'so-widgets-bundle' ) : esc_html__( 'Review snapshots', 'so-widgets-bundle' ); ?></a>
				<a class="button" href="<?php echo esc_url( ShortcodeReview::url() ); ?>"><?php esc_html_e( 'Review WPBakery shortcodes', 'so-widgets-bundle' ); ?></a>
				<?php if ( $post || $after ) : ?>
					<a href="<?php echo esc_url( self::url( $restore ) ); ?>"><?php esc_html_e( 'Start from the first document', 'so-widgets-bundle' ); ?></a>
				<?php endif; ?>
			</p>
			<h2 id="sowb-copies-title"><?php echo $restore ? esc_html__( 'Restore original documents', 'so-widgets-bundle' ) : esc_html__( 'Review missing copies', 'so-widgets-bundle' ); ?></h2>
			<table class="widefat striped" aria-labelledby="sowb-copies-title">
				<thead><tr>
					<th scope="col"><?php esc_html_e( 'Document', 'so-widgets-bundle' ); ?></th>
					<th scope="col"><?php echo $restore ? esc_html__( 'Blocks to restore', 'so-widgets-bundle' ) : esc_html__( 'Eligible', 'so-widgets-bundle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Already present', 'so-widgets-bundle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Protected', 'so-widgets-bundle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Unsupported', 'so-widgets-bundle' ); ?></th>
					<th scope="col"><?php esc_html_e( 'Action', 'so-widgets-bundle' ); ?></th>
				</tr></thead>
				<tbody>
					<?php
					foreach ( $targets as $target ) {
						self::row( $target, $restore, $after, $post > 0 );
					}
					if ( ! $targets ) {
						echo '<tr><td colspan="6">', esc_html__( 'No matching documents in this batch.', 'so-widgets-bundle' ), '</td></tr>';
					}
					?>
				</tbody>
			</table>
			<?php if ( $next ) : ?>
				<p><a class="button" href="<?php echo esc_url( self::url( $restore, $next ) ); ?>"><?php esc_html_e( 'Review next documents', 'so-widgets-bundle' ); ?></a></p>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function submit() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'This tool requires administrator access.', 'so-widgets-bundle' ), '', array( 'response' => 403 ) );
		}
		$target  = Values::text( wp_unslash( $_POST['target'] ?? '' ) );
		$check   = Values::text( wp_unslash( $_POST['check'] ?? '' ) );
		$restore = ! empty( $_POST['restore'] );
		if ( ( 'widgets' !== $target && ! SavedCopies::targetId( $target ) ) || ! preg_match( '/^[0-9a-f]{64}$/D', $check ) ) {
			wp_die( esc_html__( 'Invalid selection.', 'so-widgets-bundle' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::nonce( $target, $restore, $check ), '_sowb_' . $target );
		$result = SavedCopies::result( $target, $restore, true, $check );
		if ( is_wp_error( $result ) ) {
			wp_die( esc_html( $result->get_error_message() ), '', array( 'response' => 409 ) );
		}
		$after = Values::id( $_POST['after'] ?? 0 );
		$post  = ! empty( $_POST['single'] ) ? SavedCopies::targetId( $target ) : 0;
		$url   = self::url( $restore && ! $post, $after, $post );
		wp_safe_redirect( add_query_arg( 'completed', $result['changed'], $url ) );
		exit;
	}
}
