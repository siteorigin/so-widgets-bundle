<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** Match the link picker's post references using one WordPress Importer run. */
final class ImportedLinks {
	private $created = array();
	private $targets = array();
	private $keys    = array();

	/** Keep only the identity needed to confirm a new destination, without a query. */
	public function created( \WP_Post $post ) {
		if ( $post->post_author > 0 && in_array( $post->post_type, array( 'post', 'page' ), true ) &&
			'publish' === $post->post_status && '' === $post->post_password ) {
			$this->created[ $post->ID ] = array( $post->post_type, (int) $post->post_author );
		}
	}

	/** Only a new post with matching source, processed fields and local identity can qualify. */
	public function inserted( int $id, int $old, array $fields, array $item ): bool {
		$source = 'post: ' . $old;
		if ( $old < 1 || $id < 1 || ! empty( $fields['ID'] ) || ! isset( $this->created[ $id ] ) ||
			$old !== Values::id( $fields['import_id'] ?? null ) || $old !== Values::id( $item['post_id'] ?? null ) ||
			$this->created[ $id ] !== array( $fields['post_type'] ?? '', Values::id( $fields['post_author'] ?? null ) ) ||
			$this->created[ $id ][0] !== ( $item['post_type'] ?? null ) ) {
			return false;
		}
		if ( isset( $this->targets[ $source ] ) && $this->targets[ $source ] !== $id ) {
			$this->targets[ $source ] = 0;
			unset( $this->keys[ $source ] );
			return false;
		}
		$this->targets[ $source ] = $id;
		return true;
	}

	/** Metadata arrives for reused posts too. Conflicting mappings cannot be guessed. */
	public function record( int $id, array $item ) {
		$old = Values::id( $item['post_id'] ?? null );
		if ( ! $old ) {
			return;
		}
		$source = 'post: ' . $old;
		if ( $id < 1 || ( $this->targets[ $source ] ?? 0 ) !== $id ||
			$this->created[ $id ][0] !== ( $item['post_type'] ?? null ) ) {
			$this->targets[ $source ] = 0;
			unset( $this->keys[ $source ] );
			return;
		}
		$this->keys[ $source ] = 0;
	}

	/** A zero value requests observation without changing the selected destination. */
	public function probes(): array {
		return $this->keys;
	}

	public function target( string $source ): int {
		return isset( $this->keys[ $source ] ) ? $this->targets[ $source ] : 0;
	}

	/** Check only selected destinations, including immediately before writing. */
	public function valid( string $source, int $id ): bool {
		if ( $id < 1 || $this->target( $source ) !== $id ) {
			return false;
		}
		$post = get_post( $id );
		return $post && 'publish' === $post->post_status && '' === $post->post_password &&
			$this->created[ $id ] === array( $post->post_type, (int) $post->post_author ) &&
			is_post_publicly_viewable( $post ) && current_user_can( 'read_post', $id ) && ! Audience::document( $id );
	}
}
