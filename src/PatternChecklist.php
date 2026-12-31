<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** A short, request-local checklist on the WordPress importer results screen. */
final class PatternChecklist {
	private $shifted = array();
	private $edges   = array();
	private $widgets = array();

	public function source( int $old, int $local, bool $widget, array $children ) {
		if ( $old !== $local ) {
			$this->shifted[ $old ] = true;
		}
		if ( $widget ) {
			$this->widgets[ $old ] = true;
		}
		foreach ( $children as $child ) {
			$this->edges[ $child ][ $old ] = true;
		}
	}

	/** Propagate ownership to wrappers without following unrelated native-only cycles. */
	public function affected( array $remaining ): array {
		$patterns = $this->widgets;
		$pending  = $patterns;
		while ( $pending ) {
			$next = array();
			foreach ( $pending as $key => $unused ) {
				$next += $this->edges[ $key ] ?? array();
			}
			$pending   = array_diff_key( $next, $patterns );
			$patterns += $pending;
		}
		$shifted = array_intersect_key( $patterns, $this->shifted );
		$items   = array();
		if ( $shifted ) {
			foreach ( $remaining as $id => $refs ) {
				if ( array_intersect_key( array_flip( $refs ), $shifted ) ) {
					$items[] = $id;
				}
			}
		}
		return $items;
	}

	public function report( array $remaining, DocumentScope $scope ) {
		$items = $this->affected( $remaining );
		if ( ! $items || ! $scope->current() || ! current_user_can( 'import' ) ) {
			return;
		}
		$links = array();
		foreach ( array_slice( $items, 0, 10 ) as $id ) {
			$scope->check();
			$url = get_edit_post_link( $id, 'raw' );
			if ( $url && current_user_can( 'edit_post', $id ) ) {
				$links[ $url ] = '#' . $id . ' ' . get_post_field( 'post_title', $id, 'raw' );
			}
		}
		$scope->check();
		echo '<div class="notice notice-warning inline siteorigin-pattern-review" role="alert"><p>';
		esc_html_e( 'Check synced patterns before publishing. Some imported references still use the original site’s numbers and may show a different design here.', 'so-widgets-bundle' );
		echo '</p>';
		if ( $links ) {
			echo '<ul>';
			foreach ( $links as $url => $label ) {
				echo '<li><a href="', esc_url( $url ), '">', esc_html( $label ), '</a></li>';
			}
			echo '</ul>';
		}
		if ( count( $items ) > count( $links ) ) {
			echo '<p>', esc_html__( 'More items need review. Check the other imported pages and patterns too.', 'so-widgets-bundle' ), '</p>';
		}
		echo '</div>';
	}
}
