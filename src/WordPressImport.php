<?php
namespace SiteOrigin\Widgets;

use WordPress\DataLiberation\BlockMarkup\BlockMarkupUrlProcessor;

defined( 'ABSPATH' ) || exit;

/** One WordPress Importer run. Page Builder owns the batch when both plugins are active. */
final class WordPressImport {
	private static $stack = array();
	private $scope;
	private $targets;
	private $patterns;
	private $finishing  = false;
	private $inserted   = array();
	private $documents  = array();
	private $arrivals   = array();
	private $selections = array();
	private $links      = array();
	private $rewrites   = array();

	/**
	 * WXR metadata follows wp_insert_post(). Keep the restriction on this
	 * insertion only, including when Page Builder handles imported media.
	 */
	public static function visibility( $fields, $record ) {
		if ( ! is_array( $fields ) || ! is_array( $record ) || ! empty( $fields['ID'] ) ||
			! is_string( $fields['post_content'] ?? null ) ||
			! Values::id( $fields['import_id'] ?? null ) ||
			Values::id( $fields['import_id'] ) !== Values::id( $record['post_id'] ?? null ) ) {
			return $fields;
		}
		// A standalone visibility check must not authorize a document write.
		if ( 'wp_import_post_data_processed' === current_filter() ) {
			$fields = ImportedAuthor::mark( $fields );
		}
		if ( empty( $record['postmeta'] ) || false === strpos( $fields['post_content'], 'wp:sowb/' ) ) {
			return $fields;
		}
		foreach ( (array) $record['postmeta'] as $meta ) {
			if ( is_array( $meta ) && 'siteorigin_premium_meta' === ( $meta['key'] ?? null ) && self::restricted( $meta['value'] ?? null ) ) {
				$fields['_sow_import_restricted'] = true;
				break;
			}
		}
		return $fields;
	}

	private static function restricted( $value ): bool {
		if ( is_string( $value ) && 0 === strpos( ltrim( $value ), 'a:' ) && is_serialized( $value ) ) {
			// WXR values must never instantiate classes supplied by an extension.
			$value = @unserialize( trim( $value ), array( 'allowed_classes' => false ) );
		}
		if ( ! is_array( $value ) ) {
			return '' !== $value && null !== $value;
		}
		$rule = $value['toggle_visibility'] ?? array();
		return ! is_array( $rule ) || ! in_array( $rule['target'] ?? 'none', array( 'none', 'page', 'content' ), true ) || Audience::documentRule( $rule );
	}

	public static function start() {
		$run           = new self();
		$run->scope    = new DocumentScope();
		$run->targets  = new ImportedLinks();
		$run->patterns = new PatternImport();
		self::$stack[] = $run;
		add_action( 'wp_insert_post', array( $run, 'created' ), PHP_INT_MIN, 3 );
		add_action( 'wp_import_insert_post', array( $run, 'imported' ), PHP_INT_MIN, 4 );
		add_action( 'wp_import_post_exists', array( $run, 'duplicate' ) );
		add_action( 'add_attachment', array( $run, 'added' ) );
		add_filter( 'wp_import_post_meta', array( $run, 'media' ), PHP_INT_MIN, 3 );
		add_action( 'import_end', array( self::class, 'complete' ) );
	}

	private function active(): bool {
		return $this === end( self::$stack ) && $this->scope->current();
	}

	/** The import filter can supply an existing ID. Only a fresh insertion qualifies. */
	public function created( $id, $post, $update ) {
		if ( $update || ! $post instanceof \WP_Post || ! $this->active() ) {
			return;
		}
		$this->targets->created( $post );
		if ( is_string( $post->post_content ) && ( false !== strpos( $post->post_content, 'wp:sowb/' ) || BlockContent::mentions( $post->post_content, 'core/block' ) ) &&
			! in_array( $post->post_type, array( 'attachment', 'revision', 'customize_changeset' ), true ) ) {
			$this->inserted[ $id ] = array( clone $post, count( $this->arrivals ) );
		}
	}

	public function imported( $id, $original, $data, $raw = array() ) {
		$id  = Values::id( $id );
		$old = Values::id( $original );
		if ( ! $id || ! $old || ! is_array( $data ) || ! $this->active() || $old !== Values::id( $data['import_id'] ?? null ) ) {
			return;
		}
		if ( is_array( $raw ) && $this->targets->inserted( $id, $old, $data, $raw ) ) {
			$this->arrivals[ $id ] = count( $this->arrivals ) + 1;
		}
		if ( ! isset( $this->inserted[ $id ] ) ) {
			return;
		}
		$post = $this->inserted[ $id ][0];
		if ( empty( $data['ID'] ) && $post->post_type === ( $data['post_type'] ?? '' ) &&
			(int) $post->post_author === Values::id( $data['post_author'] ?? null ) ) {
			if ( is_array( $raw ) ) {
				$this->patterns->observe( $post, $old, $raw );
			}
			if ( ! $this->patterns->tracks( $id ) && false === strpos( $post->post_content, 'wp:sowb/' ) ) {
				unset( $this->inserted[ $id ] );
				return;
			}
			$this->documents[ $id ] = $this->inserted[ $id ];
			if ( is_array( $raw ) && is_string( $raw['post_content'] ?? null ) && is_string( $data['post_content'] ?? null ) &&
				class_exists( BlockMarkupUrlProcessor::class, false ) && method_exists( BlockMarkupUrlProcessor::class, 'next_url' ) &&
				method_exists( BlockMarkupUrlProcessor::class, 'get_raw_url' ) ) {
				try {
					$this->rewrites[ $id ] = self::rewrittenUrls( $raw['post_content'], wp_unslash( $data['post_content'] ) );
				} catch ( \Throwable $unsupported ) {
					// Keep the strict source comparison for other processor versions.
				}
			}
		}
		unset( $this->inserted[ $id ] );
	}

	/**
	 * Importer 0.9.7 can change the source site in a native image before
	 * insertion. Its later SQL replacement uses that exact intermediate URL,
	 * while the resized-image stem still starts at the WXR source.
	 */
	private static function rewrittenUrls( string $source, string $processed ): array {
		if ( $source === $processed ) {
			return array();
		}
		$site = trailingslashit( get_site_url() );
		$urls = array();
		$old  = new BlockMarkupUrlProcessor( $source, $site );
		$new  = new BlockMarkupUrlProcessor( $processed, $site );
		while ( $old->next_url() ) {
			if ( ! $new->next_url() ) {
				return array();
			}
			$from = $old->get_raw_url();
			$to   = $new->get_raw_url();
			if ( $from !== $to && is_string( $from ) && is_string( $to ) && 0 === strpos( $to, $site ) && preg_match( '~^https?://~i', $from ) ) {
				if ( isset( $urls[ $from ] ) && $urls[ $from ] !== $to ) {
					return array();
				}
				$urls[ $from ] = $to;
			}
		}
		return $new->next_url() ? array() : $urls;
	}

	public function added( $id ) {
		if ( $this->active() ) {
			$this->arrivals[ $id ] = count( $this->arrivals ) + 1;
		}
	}

	public function duplicate( $item ) {
		if ( $this->active() && is_array( $item ) ) {
			$this->patterns->confirm( 0, $item );
		}
	}

	/** This filter also runs for a previously imported attachment the importer reused. */
	public function media( $meta, $id, $data ) {
		$id = Values::id( $id );
		if ( ! $id || ! is_array( $data ) || ! $this->active() ) {
			return $meta;
		}
		$this->targets->record( $id, $data );
		$this->patterns->confirm( $id, $data );
		if ( 'attachment' === ( $data['post_type'] ?? '' ) ) {
			$old = Values::id( $data['post_id'] ?? null );
			if ( $old ) {
				$previous                 = $this->selections[ $old ] ?? $id;
				$this->selections[ $old ] = $previous === $id ? $id : 0;
				if ( isset( $this->arrivals[ $id ] ) ) {
					$guid                = $data['guid'] ?? '';
					$this->links[ $old ] = array( ! empty( $data['attachment_url'] ) ? $data['attachment_url'] : $guid, $guid );
				}
			}
		}
		return $meta;
	}

	/** Do not remove a priority from import_end while WordPress is iterating it. */
	public static function complete() {
		$run = end( self::$stack );
		if ( $run && ! $run->finishing ) {
			$run->finishing = true;
			$run->finish();
		}
	}

	private function finish() {
		remove_action( 'wp_insert_post', array( $this, 'created' ), PHP_INT_MIN );
		remove_action( 'wp_import_insert_post', array( $this, 'imported' ), PHP_INT_MIN );
		remove_action( 'wp_import_post_exists', array( $this, 'duplicate' ) );
		remove_action( 'add_attachment', array( $this, 'added' ) );
		remove_filter( 'wp_import_post_meta', array( $this, 'media' ), PHP_INT_MIN );
		$current = $this->scope->current();
		try {
			if ( $current && current_user_can( 'import' ) ) {
				if ( $this->documents && ( $this->selections || $this->targets->probes() ) ) {
					$this->apply();
				}
				$this->patterns->finish(
					$this->scope,
					function ( $post ) {
						return $this->editable( $post );
					},
					function ( $post, $body, $used, $check ) {
						return $this->save( $post, $body, $used, $check );
					}
				);
			}
		} catch ( DocumentDrift $drift ) {
			// Keep later jobs on the same request separate from this interrupted import.
		} finally {
			array_pop( self::$stack );
			if ( $current ) {
				$this->scope->restore();
			}
		}
	}

	/** Resolve only attachments and saved destinations actually selected by an imported widget. */
	private function candidates(): array {
		$required = array();
		$probes   = $this->targets->probes();
		foreach ( $this->documents as $id => $document ) {
			$this->scope->check();
			list( $post, $order ) = $document;
			$used                 = array();
			$peers                = array();
			$restricted           = null;
			ImportedMedia::blocks(
				$post->post_content,
				$probes,
				function ( $source, $displayed ) use ( &$used, &$peers, &$restricted, $order, $id ) {
					$link   = is_string( $source );
					$target = $link ? $this->targets->target( $source ) : ( $this->selections[ $source ] ?? 0 );
					$same   = $link ? $source === 'post: ' . $target : $source === $target;
					if ( $same && $displayed && ( $this->arrivals[ $target ] ?? 0 ) > $order ) {
						$restricted = $restricted ?? Audience::document( $id );
						if ( ! $restricted ) {
							$used[ $source ] = $target;
						}
					} elseif ( $target && ! $same ) {
						$used[ $source ] = $target;
					} elseif ( $link && $same ) {
						// Validate unchanged members without scheduling a copy for them.
						$peers[ $source ] = $target;
					}
					return false;
				}
			);
			$current = $used || ( $this->links && $this->patterns->tracks( $id ) ) ? $this->editable( $post ) : null;
			if ( ! $current || ( ! $used && $current->post_content === $post->post_content ) ) {
				unset( $this->documents[ $id ] );
				continue;
			}
			$this->documents[ $id ] = array( $current, $used, $post->post_content, $peers );
			$required              += $used + $peers;
			if ( $current->post_content !== $post->post_content ) {
				// The importer's SQL updates can also affect adjacent native images.
				foreach ( $this->links as $old => $urls ) {
					if ( ! isset( $required[ $old ] ) && $this->selections[ $old ] ) {
						foreach ( $urls as $url ) {
							if ( is_string( $url ) && $url && ( false !== strpos( $post->post_content, self::stem( $url ) ) ||
								isset( $this->rewrites[ $id ][ $url ] ) ) ) {
								$required[ $old ] = $this->selections[ $old ];
								break;
							}
						}
					}
				}
			}
		}
		return $required;
	}

	private static function attachment( $id ) {
		$file = get_post( $id );
		return $file && 'attachment' === $file->post_type && ! in_array( $file->post_status, array( 'trash', 'auto-draft' ), true ) &&
			current_user_can( 'read_post', $id ) ? $file : null;
	}

	/** WordPress Importer replaces URLs directly in SQL after creating all posts. */
	private function apply() {
		$required = $this->candidates();
		$this->scope->check();
		if ( count( $required ) > 1 && ! wp_suspend_cache_addition() ) {
			foreach ( array_chunk( array_unique( $required ), 128 ) as $batch ) {
				_prime_post_caches( $batch, false, false );
				$this->scope->check();
			}
		}
		$ids  = array();
		$urls = array();
		foreach ( $required as $old => $id ) {
			if ( is_string( $old ) ) {
				if ( ! $this->targets->valid( $old, $id ) ) {
					unset( $required[ $old ] );
				} elseif ( $old !== 'post: ' . $id ) {
					$ids[ $old ] = $id;
				}
				$this->scope->check();
				continue;
			}
			$file = self::attachment( $id );
			$this->scope->check();
			if ( ! $file ) {
				unset( $required[ $old ] );
				continue;
			}
			if ( $old !== $id ) {
				$ids[ $old ] = $id;
			}
			foreach ( $this->links[ $old ] ?? array() as $key => $url ) {
				if ( ! is_string( $url ) || ! preg_match( '~^https?://~i', $url ) || ! $file->guid ) {
					continue;
				}
				$urls[ $url ] = $file->guid;
				if ( 0 === $key && 0 === strpos( $file->post_mime_type, 'image/' ) &&
					preg_match( '~^https?://[^/]+/.+\.[a-z0-9]+$~iD', $url ) ) {
					$urls[ self::stem( $url ) ] = self::stem( $file->guid );
				}
			}
		}
		if ( ! $required ) {
			return;
		}
		foreach ( $this->documents as $id => $document ) {
			$this->scope->check();
			list( $post, $selected, $original, $peers ) = $document;
			$used                                       = array_intersect_key( $selected, $required );
			$body                                       = $post->post_content;
			if ( $body !== $original ) {
				if ( ! $this->sameSource( $id, $original, $body, $urls ) ) {
					continue;
				}
				$this->patterns->backfilled( $post );
			}
			if ( ! $used ) {
				continue;
			}
			// A retained destination or attachment can arrive after the page.
			$late  = (bool) array_diff_key( $used, $ids );
			$used += array_intersect_key( $peers, $required );
			$next  = ImportedMedia::blocks( $body, $used );
			if ( ( $late || $next !== $body ) && ! $this->patterns->queue( $post, $next, $used ) ) {
				$this->save( $post, $next, $used );
			}
		}
	}

	/** Replay only exact importer substitutions, in its longest-first order. */
	private function sameSource( $id, string $original, string $body, array $urls ): bool {
		foreach ( $this->rewrites[ $id ] ?? array() as $remote => $local ) {
			if ( ! isset( $urls[ $remote ] ) ) {
				continue;
			}
			if ( isset( $urls[ $local ] ) && $urls[ $local ] !== $urls[ $remote ] ) {
				return false;
			}
			$urls[ $local ] = $urls[ $remote ];
			unset( $urls[ $remote ] );
		}
		uksort(
			$urls,
			static function ( $a, $b ) {
				return strlen( $b ) <=> strlen( $a );
			}
		);
		return str_replace( array_keys( $urls ), array_values( $urls ), $original ) === $body;
	}

	private static function stem( string $url ): string {
		return dirname( $url ) . '/' . pathinfo( $url, PATHINFO_FILENAME );
	}

	private function editable( \WP_Post $post ) {
		if ( ! $this->scope->current() || ! current_user_can( 'import' ) || ! current_user_can( 'edit_post', $post->ID ) ||
			( function_exists( 'wp_check_post_lock' ) && wp_check_post_lock( $post->ID ) ) || ! $this->scope->current() ) {
			return null;
		}
		wp_cache_delete( $post->ID, 'posts' );
		$current = get_post( $post->ID );
		if ( ! $current || in_array( $current->post_status, array( 'trash', 'auto-draft' ), true ) ) {
			return null;
		}
		foreach ( array( 'post_author', 'post_type', 'post_status', 'post_password', 'post_modified_gmt', 'post_title', 'post_excerpt' ) as $key ) {
			if ( $current->$key !== $post->$key ) {
				return null;
			}
		}
		return $current;
	}

	private function save( \WP_Post $post, string $next, array $used, $validate = null ) {
		$this->scope->check();
		return $this->scope->store(
			'pre_post_update',
			static function ( $id ) use ( $post ) {
				return $post->ID === (int) $id;
			},
			static function () use ( $post, $next ) {
				return wp_update_post(
					wp_slash(
						ImportedAuthor::mark(
							array(
								'ID'            => $post->ID,
								'post_content'  => $next,
								'page_template' => '',
							)
						)
					),
					true
				);
			},
			false,
			function () use ( $post, $used, $validate ) {
				if ( $validate && ! $validate() ) {
					return false;
				}
				foreach ( $used as $old => $id ) {
					$valid = is_string( $old ) ? $this->targets->valid( $old, $id ) : self::attachment( $id );
					if ( ! $valid || ! $this->scope->current() ) {
						return false;
					}
				}
				$current = $this->editable( $post );
				return $current && $current->post_content === $post->post_content;
			}
		);
	}
}
