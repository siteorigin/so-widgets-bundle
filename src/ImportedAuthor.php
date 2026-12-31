<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** An optional Recent Posts control on a built-in Author Box in WXR data. */
final class ImportedAuthor {
	private static $active;
	private static $identity;
	private $key;
	private $scope;
	private $id;
	private $source;
	private $body;

	private function __construct( array $fields ) {
		if ( ! self::$identity ) {
			self::$identity = new \stdClass();
		}
		$this->key    = self::$identity;
		$this->scope  = new DocumentScope();
		$this->id     = Values::id( $fields['ID'] ?? null );
		$this->source = Values::id( $fields['import_id'] ?? null );
		$this->body   = hash( 'sha256', $fields['post_content'] );
	}

	/** Mark only the verified importer's unslashed write, never the surrounding request. */
	public static function mark( array $fields ): array {
		if ( is_string( $fields['post_content'] ?? null ) && current_user_can( 'import' ) &&
			( Values::id( $fields['ID'] ?? null ) || Values::id( $fields['import_id'] ?? null ) ) ) {
			$fields['_sow_author_import'] = new self( $fields );
		}
		return $fields;
	}

	/** The third wp_insert_post_data argument contains the original slashed input. */
	public static function matches( array $original ): bool {
		$marker = $original['_sow_author_import'] ?? null;
		return $marker instanceof self && self::$identity && $marker->key === self::$identity &&
			$marker->id === Values::id( $original['ID'] ?? null ) &&
			$marker->source === Values::id( $original['import_id'] ?? null ) &&
			is_string( $original['post_content'] ?? null ) &&
			$marker->body === hash( 'sha256', wp_unslash( $original['post_content'] ) ) &&
			$marker->scope->current() && current_user_can( 'import' );
	}

	public static function during( callable $save ) {
		$prior = self::$active;
		// A callback during validation may save a different document or form.
		self::$active = array( new DocumentScope(), $GLOBALS['wp_current_filter'] ?? array() );
		try {
			return $save();
		} finally {
			self::$active = $prior;
		}
	}

	private static function offered( array $fields ): bool {
		$controls = $fields['settings']['fields'] ?? null;
		return is_array( $controls ) && ! array_key_exists( 'recent_posts', $controls ) &&
			! array_key_exists( 'recent_posts_widget', $controls ) &&
			true === apply_filters( 'siteorigin_widgets_import_dormant_author_posts', false );
	}

	/** Matching code separately declares the same child to the import mapper. */
	public static function schema( array $fields ): array {
		if ( self::offered( $fields ) ) {
			$fields['settings']['fields']['recent_posts_widget'] = array(
				'type'  => 'widget',
				'class' => 'SiteOrigin_Widget_Recent_Posts_Widget',
			);
		}
		return $fields;
	}

	public static function clean( array $fields, array $input, array $clean ): array {
		$settings = $input['settings'] ?? null;
		if ( ! self::$active || self::$active[1] !== ( $GLOBALS['wp_current_filter'] ?? array() ) ||
			! self::$active[0]->current() || ! is_array( $settings ) ||
			! isset( $settings['recent_posts'] ) || ! self::offered( $fields ) ) {
			return $clean;
		}
		$child                             = $settings['recent_posts_widget'] ?? null;
		$query                             = $child['recent_query'] ?? null;
		$clean['settings']['recent_posts'] = false;
		unset( $clean['settings']['recent_posts_widget'] );
		if ( ! is_array( $child ) || ! ImportedQuery::authorFeed( $query ) ) {
			return $clean;
		}
		// Only the bundle's own Recent Posts controls participate. Inactive
		// extension fields cannot register validators or supply raw settings.
		$controls = Catalog::schema( 'recent-posts' );
		$saved    = Values::clean( $controls, array_intersect_key( $child, $controls ) );
		if ( ( $saved['recent_query'] ?? null ) === $query ) {
			$clean['settings']['recent_posts_widget'] = $saved;
			$clean['settings']['recent_posts']        = Values::yes( $settings['recent_posts'] );
		}
		return $clean;
	}
}
