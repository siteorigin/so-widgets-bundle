<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * A read-only view for search and sitemap providers. Old self-closing blocks
 * do not have a readable inner fragment. Use only the installed widget and
 * its visitor-facing fallback. Never use the stored editor HTML.
 */
final class Indexing {
	private static $running      = false;
	private static $sitemapPosts = array();

	/** Metadata and shared indexes cannot inherit the current editor's audience. */
	public static function shared(): bool {
		return self::$running || doing_action( 'wpseo_head' );
	}

	public static function register() {
		SharedDescriptions::register();
		add_filter( 'wpseo_video_index_content', array( self::class, 'video' ), 20, 3 );
		foreach ( array(
			'wpseo_pre_analysis_post_content',
			'aioseo_analysis_content',
		) as $filter ) {
			add_filter( $filter, array( self::class, 'content' ), 20, 2 );
		}
		// Yoast sends only a string before scanning images. Defer widget
		// rendering to the per-post step where visibility metadata is known.
		foreach ( array( 'wpseo_sitemap_content_before_parse_html_images', 'rank_math/sitemap/content_before_parse_html_images' ) as $filter ) {
			add_filter( $filter, array( self::class, 'withoutWidgets' ), 20 );
		}
		add_filter( 'wpseo_sitemap_urlimages', array( self::class, 'entries' ), 20, 2 );
		add_filter( 'rank_math/sitemap/urlimages', array( self::class, 'entries' ), 20, 2 );
		add_filter( 'seopress_sitemaps_single_img', array( self::class, 'xmlImages' ), 20, 2 );
		add_filter( 'aioseo_sitemap_images', array( self::class, 'images' ), 20, 2 );
		add_filter( 'aioseo_sitemap_post', array( self::class, 'remember' ), 1, 2 );
		add_filter( 'aioseo_sitemap_posts', array( self::class, 'listings' ), 1 );
	}

	/** Scheduled scans sometimes pass a partial row or a decimal ID string. */
	private static function page( $record ) {
		if ( $record instanceof \WP_Post ) {
			return $record;
		}
		$id = Values::id( is_object( $record ) ? ( $record->ID ?? null ) : $record );
		return $id ? get_post( $id ) : null;
	}

	/** Yoast supplies the post third. Never use a loop post or the video record. */
	public static function video( $source, $video = null, $post = null ) {
		if ( self::$running || ! is_string( $source ) || ! IndexPatterns::possible( $source ) || ! $post instanceof \WP_Post ) {
			return $source;
		}
		$id   = Values::id( $post->ID );
		$page = $id ? get_post( $id ) : null;
		if ( ! $page || $page->post_content !== $post->post_content || ! IndexPatterns::possible( $page->post_content ) ) {
			return $source;
		}
		if ( ! is_post_publicly_viewable( $page ) || '' !== $page->post_password || Audience::document( $id ) ) {
			return self::withoutWidgets( IndexPatterns::view( $source, true )->body );
		}
		if ( $source !== $page->post_content ) {
			// Page Builder can expand Layouts first. Accept only matching public
			// siblings in their original sequence, including synced patterns.
			if ( false === has_filter( 'wpseo_video_index_content', 'siteorigin_yoast_video_render_page_builder' ) ||
				self::videoWidgets( $source ) !== self::videoWidgets( $page->post_content ) ) {
				return $source;
			}
		}
		return self::content( $source, $page );
	}

	private static function videoWidgets( string $body ): array {
		$widgets = array();
		$view    = IndexPatterns::view( Excerpt::shared( $body ), false );
		foreach ( BlockContent::tokens( $view->body ) as $token ) {
			if ( ! $token['conditional'] && ! Audience::restricted( $token['attrs'] ) ) {
				$widgets[] = array( $token['name'], $token['attrs'] );
			}
		}
		return $widgets;
	}

	public static function content( $source, $post = null ) {
		if ( self::$running || ! is_string( $source ) || ! IndexPatterns::possible( $source ) ) {
			return $source;
		}
		$page = self::page( $post );
		if ( ! $page && isset( $GLOBALS['post']->post_content ) && $GLOBALS['post']->post_content === $source ) {
			$page = get_post( $GLOBALS['post'] );
		}
		$restricted    = ( $page && $page->post_password !== '' ) || Audience::document( $page ? (int) $page->ID : 0 );
		self::$running = true;
		try {
			return Context::preview(
				static function () use ( $source, $page, $restricted ) {
					$source = IndexPatterns::view( Excerpt::shared( $source ), $restricted )->body;
					return MediaBatch::copy(
						$restricted ? array() : MediaBatch::document( $source ),
						static function () use ( $source, $page, $restricted ) {
							return self::publicText( $source, $page, $restricted );
						}
					);
				},
				$page ? (int) $page->ID : 0
			);
		} finally {
			self::$running = false;
		}
	}

	private static function publicText( string $source, $page, bool $restricted ): string {
		$result   = '';
		$position = 0;
		foreach ( BlockContent::tokens( $source ) as $token ) {
			if ( $restricted || $token['conditional'] || Audience::restricted( $token['attrs'] ) ) {
				$result  .= substr( $source, $position, $token['start'] - $position );
				$position = $token['start'] + $token['length'];
				continue;
			}
			if ( ! Catalog::slug( $token['class'] ) ) {
				continue;
			}
			$widget = Catalog::widget( $token['class'] );
			if ( ! $widget ) {
				continue;
			}
			$args = Blocks::wrapper( $token['attrs'] );
			if ( $page ) {
				$args['sow_author'] = (int) $page->post_author;
			}
			$result  .= substr( $source, $position, $token['start'] - $position );
			$result  .= $widget->html( $token['attrs']['widgetData'], $args, true );
			$position = $token['start'] + $token['length'];
		}
		return $result . substr( $source, $position );
	}

	/** Leave every unrelated byte, including media from an adjacent Layout. */
	public static function withoutWidgets( $content ) {
		if ( ! is_string( $content ) || strpos( $content, 'wp:sowb/' ) === false ) {
			return $content;
		}
		$content  = Excerpt::shared( $content, true );
		$out      = '';
		$position = 0;
		foreach ( BlockContent::tokens( $content ) as $token ) {
			if ( Catalog::slug( $token['class'] ) ) {
				$out     .= substr( $content, $position, $token['start'] - $position );
				$position = $token['start'] + $token['length'];
			}
		}
		return $out . substr( $content, $position );
	}

	/** Normalize visitor URLs without merging distinct query strings. */
	private static function url( $value ): string {
		if ( is_numeric( $value ) ) {
			$id    = Values::id( $value );
			$value = $id ? wp_get_attachment_url( $id ) : '';
		}
		if ( ! is_string( $value ) || $value === '' ) {
			return '';
		}
		$value = wp_specialchars_decode( $value );
		if ( $value[0] === '/' ) {
			$value = \WP_Http::make_absolute_url( $value, home_url( '/' ) );
		}
		if ( ! preg_match( '~^https?://~i', $value ) ) {
			return '';
		}
		$url   = esc_url_raw( $value, array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		return ! empty( $parts['host'] ) && ! isset( $parts['user'] ) && ! isset( $parts['pass'] ) ? $url : '';
	}

	private static function sources( string $html ): array {
		$tags = new \WP_HTML_Tag_Processor( $html );
		$urls = array();
		while ( $tags->next_tag( 'IMG' ) ) {
			if ( $tags->get_attribute( 'hidden' ) !== null || $tags->get_attribute( 'data-sitemapexclude' ) !== null ) {
				continue;
			}
			$url = self::url( $tags->get_attribute( 'data-src' ) ) ?: self::url( $tags->get_attribute( 'src' ) );
			if ( $url ) {
				$urls[ $url ] = true;
			}
		}
		return $urls;
	}

	private static function applies( $post ): bool {
		return $post instanceof \WP_Post && IndexPatterns::possible( $post->post_content );
	}

	private static function restricted( \WP_Post $page ): bool {
		return $page->post_password !== '' || ! is_post_publicly_viewable( $page ) ||
			Audience::document( (int) $page->ID ) || ( function_exists( 'siteorigin_panels_render' ) && get_post_meta( $page->ID, 'panels_data', true ) );
	}

	/**
	 * Most parsers receive only public URLs. AIOSEO also sends URLs it has
	 * already discovered by calling do_blocks() outside the document context.
	 * Reconcile only those matching our own widgets. Nothing here executes
	 * shortcodes or consults the saved block's untrusted HTML cache.
	 */
	private static function collect( \WP_Post $page, bool $reconcile = false ): array {
		$restricted = self::restricted( $page );
		if ( self::$running || ( $restricted && ! $reconcile ) ) {
			return array( array(), array(), array() );
		}
		self::$running = true;
		try {
			return Context::preview(
				static function () use ( $page, $restricted, $reconcile ) {
					$view = IndexPatterns::view( $page->post_content, $restricted, $reconcile );
					return MediaBatch::copy(
						$restricted ? array() : MediaBatch::document( $view->body ),
						static function () use ( $view, $page, $restricted, $reconcile ) {
							return self::mediaRows( $view, $page, $restricted, $reconcile );
						}
					);
				},
				(int) $page->ID
			);
		} finally {
			self::$running = false;
		}
	}

	private static function mediaRows( IndexPatterns $view, \WP_Post $page, bool $restricted, bool $reconcile ): array {
		// Static siblings are in the referenced wp_block, outside the
		// page a provider scanned. Add them just once with its widgets.
		$visible  = $restricted ? array() : self::sources( $view->siblings );
		$withheld = array();
		foreach ( $view->tokens() as $token ) {
			$hidden = $restricted || $token['conditional'] || Audience::restricted( $token['attrs'] );
			if ( ( $hidden && ! $reconcile ) || ! Catalog::slug( $token['class'] ) ) {
				continue;
			}
			$widget = Catalog::widget( $token['class'] );
			if ( ! $widget ) {
				continue;
			}
			$args               = Blocks::wrapper( $token['attrs'] );
			$args['sow_author'] = (int) $page->post_author;
			if ( $reconcile ) {
				list( $html, $skipped ) = PortableMedia::capture(
					static function () use ( $widget, $token, $args ) {
						return $widget->html( $token['attrs']['widgetData'], $args, true );
					}
				);
				foreach ( $skipped as $url ) {
					$url = self::url( $url );
					if ( $url ) {
						$withheld[ $url ] = true;
					}
				}
			} else {
				$html = $widget->html( $token['attrs']['widgetData'], $args, true );
			}
			if ( $hidden ) {
				$withheld += self::sources( $html );
			} else {
				$visible += self::sources( $html );
			}
		}
		$native = $reconcile ? self::sources( self::withoutWidgets( $view->body ) ) : array();
		return array( $visible, $withheld, $native );
	}

	/** Use the provider's image filters after checking the source document. */
	public static function entries( $entries, $id ) {
		if ( ! is_array( $entries ) ) {
			return $entries;
		}
		$page = self::page( $id );
		if ( ! self::applies( $page ) ) {
			return $entries;
		}
		$rank_math = current_filter() === 'rank_math/sitemap/urlimages';
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math uses slash-separated sitemap hook names.
		$allow_external = $rank_math && apply_filters( 'rank_math/sitemap/include_external_image', false );
		$host           = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$rows           = array();
		foreach ( $entries as $key => $row ) {
			if ( is_array( $row ) ) {
				$url = self::url( $row['src'] ?? '' );
				if ( $url ) {
					$rows[ $key ] = $url;
				}
			}
		}
		// An earlier scanner can still supply yesterday's eligible image.
		// Remove only references owned by a now-hidden widget or upload.
		list( $visible, $withheld, $native ) = self::collect( $page, ! empty( $rows ) );
		$known                               = $visible + $withheld;
		$withheld                            = array_diff_key( $withheld, $visible, $native );
		$seen                                = array();
		foreach ( $rows as $key => $url ) {
			if ( isset( $withheld[ $url ] ) || isset( $known[ $url ], $seen[ $url ] ) ) {
				unset( $entries[ $key ] );
			} else {
				$seen[ $url ] = true;
			}
		}
		foreach ( $visible as $url => $_ ) {
			$image_host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( isset( $seen[ $url ] ) || ( ! $allow_external && preg_replace( '/^www\./', '', $image_host ) !== preg_replace( '/^www\./', '', $host ) ) ) {
				continue;
			}
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math uses slash-separated sitemap hook names.
			$source = $rank_math ? apply_filters( 'rank_math/sitemap/xml_img_src', $url, $page ) : apply_filters( 'wpseo_xml_sitemap_img_src', $url, $page );
			if ( ! self::url( $source ) ) {
				continue;
			}
			$item = array( 'src' => $source );
			// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- Rank Math uses slash-separated sitemap hook names.
			$item     = $rank_math ? apply_filters( 'rank_math/sitemap/xml_img', $item, $page ) : apply_filters( 'wpseo_xml_sitemap_img', $item, $page );
			$filtered = is_array( $item ) ? self::url( $item['src'] ?? '' ) : '';
			if ( $filtered && ! isset( $seen[ $filtered ] ) ) {
				$item['src']       = $filtered;
				$entries[]         = $item;
				$seen[ $filtered ] = true;
				$seen[ $url ]      = true;
			}
		}
		return $entries;
	}

	/** SEOPress emits a shortened CDATA variant of an existing image src. */
	private static function aliases( array $urls ): array {
		$aliases = $urls;
		foreach ( $urls as $url => $_ ) {
			$aliases[ preg_replace( '/[?#].*$/', '', $url ) ] = true;
			$parts = wp_parse_url( $url );
			if ( isset( $parts['scheme'], $parts['host'], $parts['path'] ) ) {
				$aliases[ $parts['scheme'] . '://' . $parts['host'] . $parts['path'] ] = true;
			}
		}
		return $aliases;
	}

	/** SEOPress passes the accumulated XML up to the current closing URL tag. */
	public static function xmlImages( $xml, $id ) {
		if ( ! is_string( $xml ) ) {
			return $xml;
		}
		$page = self::page( $id );
		if ( ! self::applies( $page ) ) {
			return $xml;
		}
		$start                             = strrpos( $xml, '<url>' );
		$offset                            = $start === false ? 0 : $start;
		$current                           = substr( $xml, $offset );
		list( $visible, $hidden, $native ) = self::collect( $page, true );
		$native                            = self::aliases( $native );
		$wanted                            = array();
		foreach ( $visible as $image => $_ ) {
			$url = self::url( apply_filters( 'seopress_sitemaps_single_img_url', $image ) );
			if ( $url ) {
				$wanted[ $url ] = true;
			}
		}
		$known       = self::aliases( $visible + $hidden + $wanted );
		$widget_urls = array_diff_key( $known, $native );
		$seen        = array();
		$clean       = preg_replace_callback(
			'~<image:image>.*?</image:image>~s',
			static function ( $row ) use ( $known, $widget_urls, $wanted, &$seen ) {
				if ( ! preg_match( '~<image:loc>\s*(.*?)\s*</image:loc>~s', $row[0], $matches ) ) {
					return $row[0];
				}
				$url = self::url( preg_replace( '/^<!\[CDATA\[(.*)\]\]>$/s', '$1', $matches[1] ) );
				if ( isset( $known[ $url ], $seen[ $url ] ) || ( isset( $widget_urls[ $url ] ) && ! isset( $wanted[ $url ] ) ) ) {
					return '';
				}
				$seen[ $url ] = true;
				return $row[0];
			},
			$current
		);
		if ( $clean === null ) {
			return $xml;
		}
		foreach ( array_diff_key( $wanted, $seen ) as $url => $_ ) {
			$clean .= '<image:image><image:loc>' . esc_xml( $url ) . '</image:loc></image:image>';
		}
		return substr( $xml, 0, $offset ) . $clean;
	}

	/** The paginated AIOSEO response contains URLs but no longer the post IDs. */
	public static function remember( $entry, $id ) {
		$id = Values::id( $id );
		if ( $id && is_array( $entry ) && is_string( $entry['loc'] ?? null ) && is_array( $entry['images'] ?? null ) ) {
			self::$sitemapPosts[ $entry['loc'] ] = array( $id, $entry['images'] );
		}
		return $entry;
	}

	/**
	 * An empty AIOSEO image batch can lose a public core/image which uses
	 * exactly the same URL as a withdrawn widget. Recover only that overlap.
	 * Never replay arbitrary block previews, bindings or unrelated images.
	 */
	private static function sharedImages( \WP_Post $page, array $overlap ): array {
		$source = $page->post_content;
		if ( ! $overlap || ! BlockContent::mentions( $source, 'core/image' ) || self::restricted( $page ) ) {
			return array();
		}
		$containers = array( 'core/group', 'core/columns', 'core/column', 'core/gallery' );
		$parents    = array();
		$found      = array();
		$pending    = null;
		foreach ( BlockContent::delimiters( $source ) as $token ) {
			list( $kind, $name, $attrs, $start, $length, $wrapped ) = $token;
			if ( 'block-closer' === $kind ) {
				$parent = array_pop( $parents );
				if ( ! $parent || $name !== $parent[0] ) {
					return array();
				}
				if ( null !== $pending && ! $wrapped ) {
					$html = substr( $source, $pending, $start - $pending );
					if ( ! Audience::restricted( $html ) ) {
						$found += array_intersect_key( self::sources( $html ), $overlap );
					}
				}
				$pending = null;
				continue;
			}
			$pending = null;
			if ( 'block-opener' !== $kind ) {
				continue;
			}
			$public = ( ! $parents || end( $parents )[1] ) && ! $wrapped && is_array( $attrs )
				&& empty( $attrs['metadata']['bindings'] ) && ! Audience::guarded( $attrs );
			if ( $public && 'core/image' === $name ) {
				$id = Values::id( $attrs['id'] ?? null );
				if ( empty( $attrs['id'] ) || ( $id && ! PortableMedia::restricted( $id ) ) ) {
					$pending = $start + $length;
				}
			}
			$parents[] = array( $name, $public && in_array( $name, $containers, true ) );
		}
		return $parents ? array() : $found;
	}

	/**
	 * AIOSEO stores relative paths with query strings removed. Refresh just
	 * the widget-owned entries so a visibility change does not require waiting
	 * for the next scheduled scan. Do not override a later per-post filter.
	 */
	public static function listings( $entries ) {
		global $wpdb;
		$posts              = self::$sitemapPosts;
		self::$sitemapPosts = array();
		if ( ! $posts || ! is_array( $entries ) || self::$running ) {
			return $entries;
		}
		$keys = array();
		foreach ( $entries as $index => $entry ) {
			$loc = $entry['loc'] ?? null;
			if ( is_string( $loc ) && isset( $posts[ $loc ] ) && $posts[ $loc ][1] === ( $entry['images'] ?? null ) ) {
				$keys[ $posts[ $loc ][0] ] = $index;
			}
		}
		// One ID lookup per batch. Ordinary posts need no widget or metadata reads.
		foreach ( array_chunk( array_keys( $keys ), 250 ) as $ids ) {
			$selected = $wpdb->get_col(
				$wpdb->prepare(
					"SELECT ID FROM {$wpdb->posts} WHERE ID IN (" . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s)',
					array_merge( $ids, array( '%wp:sowb/%', '%wp:block%', '%wp:core/block%' ) )
				)
			);
			if ( ! $selected ) {
				continue;
			}
			_prime_post_caches( $selected, false, true );
			foreach ( $selected as $id ) {
				$page = get_post( $id );
				if ( ! self::applies( $page ) ) {
					continue;
				}
				$key                               = $keys[ $id ];
				list( $visible, $hidden, $native ) = self::collect( $page, true );
				if ( empty( $entries[ $key ]['images'] ) && $hidden && $native ) {
					$visible += self::sharedImages( $page, array_intersect_key( $native, $hidden ) );
				}
				$native = self::aliases( $native );
				$known  = self::aliases( $visible + $hidden );
				$owned  = array_diff_key( $known, $native );
				$output = array();
				$seen   = array();
				foreach ( $entries[ $key ]['images'] as $item ) {
					$image = (array) $item;
					$url   = self::url( $image['image:loc'] ?? null );
					if ( isset( $known[ $url ], $seen[ $url ] ) || ( isset( $owned[ $url ] ) && ! isset( $visible[ $url ] ) ) ) {
						continue;
					}
					$output[]     = $item;
					$seen[ $url ] = true;
				}
				foreach ( array_diff_key( $visible, $seen ) as $url => $_ ) {
					$output[] = array( 'image:loc' => $url );
				}
				$entries[ $key ]['images'] = $output;
			}
		}
		return $entries;
	}

	public static function images( $images, $page ) {
		// Scheduled scans use a partial database row without password, status or author.
		$page = self::page( $page );
		if ( ! is_array( $images ) || ! self::applies( $page ) ) {
			return $images;
		}
		$reconcile                             = $images && current_filter() === 'aioseo_sitemap_images';
		list( $remaining, $withheld, $native ) = self::collect( $page, $reconcile );
		$known                                 = $remaining + $withheld;
		$seen                                  = array();
		if ( $reconcile ) {
			// A published use of the very same file takes precedence.
			$withheld = array_diff_key( $withheld, $remaining, $native );
		}
		foreach ( $images as $key => $item ) {
			$url = self::url( $item );
			if ( isset( $withheld[ $url ] ) || isset( $known[ $url ], $seen[ $url ] ) ) {
				unset( $images[ $key ] );
			} else {
				$seen[ $url ] = true;
				unset( $remaining[ $url ] );
			}
		}
		foreach ( $remaining as $url => $_ ) {
			$images[] = $url;
		}
		return $images;
	}
}
