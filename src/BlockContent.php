<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress' own tokenizer supplies exact byte offsets. Only replace complete
 * leaf widgets, leaving parent block delimiters and sibling blocks untouched.
 */
final class BlockContent {
	/** Accept the complete whitespace grammar, including multiline block names. */
	public static function mentions( string $source, string $type ): bool {
		$core = 0 === strpos( $type, 'core/' );
		$name = $core ? substr( $type, 5 ) : $type;
		return false !== strpos( $source, $name ) && (bool) preg_match( '~<!--\s+wp:' . ( $core ? '(?:core/)?' : '' ) . preg_quote( $name, '~' ) . '\s~', $source );
	}

	/** Stream offsets from core, avoiding WP_Block_Parser::next_token on WordPress 7.2+. */
	private static function raw( string $source ): \Generator {
		if ( class_exists( '\WP_Block_Processor' ) ) {
			$reader = new \WP_Block_Processor( $source );
			$types  = array(
				\WP_Block_Processor::OPENER => 'block-opener',
				\WP_Block_Processor::CLOSER => 'block-closer',
				\WP_Block_Processor::VOID   => 'void-block',
			);
			while ( $reader->next_delimiter() ) {
				$span = $reader->get_span();
				$data = $reader->allocate_and_return_parsed_attributes();
				if ( null === $data && JSON_ERROR_NONE === $reader->get_last_json_error() ) {
					$data = array();
				}
				yield array( $types[ $reader->get_delimiter_type() ], $reader->get_block_type(), $data, $span->start, $span->length );
			}
			return;
		}
		$parser           = new \WP_Block_Parser();
		$parser->offset   = 0;
		$parser->document = $source;
		for ( ;; ) {
			$token = $parser->next_token();
			if ( 'no-more-tokens' === $token[0] || ! $token[4] || $token[3] < $parser->offset ) {
				return;
			}
			$parser->offset = $token[3] + $token[4];
			yield $token;
		}
	}

	/**
	 * A visibility shortcode can begin in a preceding block and end in the
	 * next. Only read text between block comments, never the JSON inside.
	 */
	public static function delimiters( string $source ): \Generator {
		$scan   = false !== stripos( $source, 'toggle_visibility' );
		$offset = 0;
		$depth  = 0;
		foreach ( self::raw( $source ) as $token ) {
			if ( $scan && $offset < $token[3] ) {
				$segment = substr( $source, $offset, $token[3] - $offset );
				if ( preg_match_all( '~(?<!\[)\[\s*(/?)toggle_visibility(?=[\s/\]])[^\]]*\]~i', $segment, $matches, PREG_SET_ORDER ) ) {
					foreach ( $matches as $tag ) {
						if ( '/' === $tag[1] ) {
							$depth = max( 0, $depth - 1 );
						} elseif ( ! preg_match( '~/\s*\]$~', $tag[0] ) ) {
							++$depth;
						}
					}
				}
			}
			$offset   = $token[3] + $token[4];
			$token[5] = $depth > 0;
			yield $token;
		}
	}

	public static function tokens( string $content, bool $skip_opaque = false, bool $inactive = false ): \Generator {
		yield from self::leaves( $content, false, $skip_opaque, $inactive );
	}

	/** Keep unrelated siblings byte-for-byte intact during search analysis. */
	public static function referencesIn( string $content ): \Generator {
		yield from self::leaves( $content, true );
	}

	private static function leaves( string $content, bool $references, bool $skip_opaque = false, bool $save = false ): \Generator {
		$skipping    = 0;
		$pending     = null;
		$parents     = array();
		$conditional = false;
		foreach ( self::delimiters( $content ) as $token ) {
			list( $kind, $name, $attrs, $start, $length, $wrapped ) = $token;
			if ( $skip_opaque && ( $skipping || ( 'block-opener' === $kind && (
				0 === strpos( $name, 'siteorigin-panels/' ) || in_array( $name, array( 'core/code', 'core/preformatted', 'core/html' ), true )
			) ) ) ) {
				$pending = null;
				if ( 'block-opener' === $kind ) {
					++$skipping;
				} elseif ( 'block-closer' === $kind ) {
					--$skipping;
				}
				continue;
			}
			if ( $pending && $kind === 'block-closer' && $name === $pending['name'] ) {
				$pending['opening'] = $pending['length'];
				$pending['closing'] = $length;
				$pending['length']  = $start + $length - $pending['start'];
				yield $pending;
			}
			$pending = null;
			if ( $kind === 'block-closer' ) {
				if ( $parents ) {
					$conditional = array_pop( $parents );
				}
				continue;
			}
			if ( $kind === 'block-opener' ) {
				$parents[]   = $conditional;
				$conditional = $conditional || Audience::guarded( $attrs );
			}
			if ( ! is_array( $attrs ) ) {
				continue;
			}
			if ( $references ) {
				if ( 'core/block' !== $name ) {
					continue;
				}
				$widget          = compact( 'name', 'attrs', 'start', 'length', 'conditional' );
				$widget['depth'] = count( $parents );
			} else {
				if ( strpos( $name, 'sowb/' ) !== 0 ) {
					continue;
				}
				$class = Blocks::resolve( $name, $attrs );
				// An inactive Cards add-on has no renderer or registered block.
				// Its existing selector is still needed on activation or rollback.
				$inactive = $save && ! $class && 'SiteOrigin_Premium_Post_Carousel_Cards' === ( $attrs['widgetClass'] ?? '' ) &&
					( Blocks::LEGACY === $name || Catalog::block( $attrs['widgetClass'] ) === $name );
				if ( $inactive ) {
					$class = $attrs['widgetClass'];
				}
				if ( ! $class || ! isset( $attrs['widgetData'] ) || ! is_array( $attrs['widgetData'] ) ) {
					continue;
				}
				$widget = compact( 'name', 'class', 'attrs', 'start', 'length', 'conditional' );
				if ( $inactive ) {
					$widget['inactive'] = true;
				}
			}
			$widget['conditional'] = $conditional || $wrapped || Audience::hidden( $attrs );
			if ( $kind === 'void-block' ) {
				yield $widget;
			} elseif ( $kind === 'block-opener' ) {
				$pending = $widget;
			}
		}
	}

	/**
	 * WordPress parses an empty object and a zero-based numeric object as lists.
	 * Only consult the original JSON for the container type. All keys and values
	 * come from the validated result, including when an add-on removed a key.
	 */
	private static function structure( $clean, $shape, int $depth = 0 ) {
		if ( $depth > 256 || ( ! is_array( $clean ) && ! $clean instanceof \stdClass ) ||
			( ! is_array( $shape ) && ! $shape instanceof \stdClass ) ) {
			return $clean;
		}
		// Before PHP 7.2 a cast can leave numeric object properties inaccessible as array keys.
		$out      = $clean instanceof \stdClass ? get_object_vars( $clean ) : $clean;
		$original = $shape instanceof \stdClass ? get_object_vars( $shape ) : $shape;
		foreach ( $out as $key => $item ) {
			if ( isset( $original[ $key ] ) ) {
				$out[ $key ] = self::structure( $item, $original[ $key ], $depth + 1 );
			}
		}
		$matching = $shape instanceof \stdClass && count( $out ) === count( $original ) && ! array_diff_key( $out, $original );
		return $matching || $clean instanceof \stdClass ? (object) $out : $out;
	}

	private static function types( string $document, array $token, array $attrs ): array {
		$opening = substr( $document, $token['start'], $token['opening'] ?? $token['length'] );
		$begin   = strpos( $opening, '{' );
		$end     = strrpos( $opening, '}' );
		if ( $begin !== false && $end !== false && $end > $begin ) {
			$original = json_decode( substr( $opening, $begin, $end - $begin + 1 ) );
			if ( $original instanceof \stdClass ) {
				// These are bundle-owned values, even if an old client sent
				// malformed icon data or an empty top-level instance array.
				unset( $original->widgetIcons );
				$attrs = (array) self::structure( $attrs, $original );
			}
		}
		return $attrs;
	}

	/** Encode one previously tokenized widget without rebuilding the parent. */
	public static function serialize( string $document, array $token, array $attrs, string $body ): string {
		$block = get_comment_delimited_block_content( $token['name'], self::types( $document, $token, $attrs ), $body );
		return ThemeGallery::settings( $block );
	}

	/**
	 * Block Hooks in the WordPress REST controller reserialize the document
	 * before editor reads and writes. Repair only the JSON of matching widgets.
	 * Keep hook-inserted markup, metadata, and all other block comments intact.
	 */
	public static function restore( string $content, string $source ): string {
		if ( $content === $source || strpos( $content, 'wp:sowb/' ) === false || strpos( $source, 'wp:sowb/' ) === false ||
			! preg_match( '/\{\s*(?:\}|"\d+"\s*:)/', $source ) ) {
			return $content;
		}
		$by_data = array();
		foreach ( self::tokens( $source ) as $original ) {
			$key               = self::key( array( $original['name'], $original['attrs']['widgetData'] ) );
			$by_data[ $key ][] = $original;
		}
		$seen     = array();
		$out      = '';
		$position = 0;
		foreach ( self::tokens( $content ) as $token ) {
			$key          = self::key( array( $token['name'], $token['attrs']['widgetData'] ) );
			$n            = $seen[ $key ] ?? 0;
			$seen[ $key ] = $n + 1;
			if ( ! isset( $by_data[ $key ][ $n ] ) ) {
				continue;
			}
			$original = $by_data[ $key ][ $n ];
			$attrs    = self::types( $source, $original, $token['attrs'] );
			if ( $attrs === $token['attrs'] ) {
				continue;
			}
			self::attributes( $content, $token, $attrs, $out, $position );
		}
		return $out . substr( $content, $position );
	}

	/** Amend just the opening attributes, preserving any stored fallback. */
	private static function attributes( string $content, array $token, array $attrs, string &$out, int &$position ) {
		$opening = substr( $content, $token['start'], $token['opening'] ?? $token['length'] );
		$begin   = strpos( $opening, '{' );
		$end     = strrpos( $opening, '}' );
		if ( $begin !== false && $end !== false && $end > $begin ) {
			$out     .= substr( $content, $position, $token['start'] + $begin - $position ) . serialize_block_attributes( $attrs );
			$position = $token['start'] + $end + 1;
		}
	}

	/** A stored counterpart may supply unchanged fields from a disabled add-on. */
	private static function references( string $previous, array &$languages ): array {
		$refs       = array();
		$translated = false !== strpos( $previous, 'pll_lang' );
		foreach ( self::leaves( $previous, false, false, true ) as $token ) {
			$instance                    = $token['attrs']['widgetData'];
			$class                       = $token['class'];
			$refs[ $class ]['ordered'][] = $instance;
			$refs[ $class ]['same'][ self::key( $instance ) ] = $instance;
			if ( $translated ) {
				$key = self::languageKey( $class, $instance );
				if ( $key ) {
					$languages[ $key ] = isset( $languages[ $key ] ) ? false : ( $instance['pll_lang'] ?? '' );
				}
			}
			if ( ! empty( $instance['_sow_form_id'] ) && is_string( $instance['_sow_form_id'] ) ) {
				$refs[ $class ]['identified'][ $instance['_sow_form_id'] ] = $instance;
			}
		}
		return $refs;
	}

	private static function key( array $value ): string {
		return hash( 'sha256', wp_json_encode( $value ) );
	}

	/**
	 * A filtered editor can move old blocks with no form ID. Compare the
	 * entire instance again with only a known selector's separators restored
	 * before relying on the old position. This never supplies new values.
	 */
	private static function movedSelector( array $same, string $class, array $value ) {
		if ( ! $same ) {
			return null;
		}
		if ( 'SiteOrigin_Widget_Author_Box_Widget' === $class && isset( $value['settings']['recent_posts_widget']['recent_query'] ) ) {
			$query = &$value['settings']['recent_posts_widget']['recent_query'];
		} elseif ( 'SiteOrigin_Premium_Post_Carousel_Cards' === $class && isset( $value['posts'] ) ) {
			$query = &$value['posts'];
		} else {
			return null;
		}
		if ( is_array( $query ) && isset( $query['additional'] ) ) {
			$query = &$query['additional'];
		}
		if ( ! is_string( $query ) || false === strpos( $query, '&amp;' ) ) {
			return null;
		}
		$query = Queries::retained( $query, str_replace( '&amp;', '&', $query ) );
		return $same[ self::key( $value ) ] ?? null;
	}

	/** Sidebar migration IDs and saved form IDs move with their blocks. */
	private static function languageKey( string $class, array $data ): string {
		foreach ( array( '_sow_form_id', 'so_sidebar_emulator_id' ) as $field ) {
			if ( ! empty( $data[ $field ] ) && is_string( $data[ $field ] ) ) {
				return $class . ':' . $field . ':' . $data[ $field ];
			}
		}
		unset( $data['title'], $data['alt'], $data['pll_lang'] );
		return $data ? $class . ':' . self::key( $data ) : '';
	}

	/** Match an omitted language only once in each document, never by position. */
	private static function uniqueLanguages( array $languages, string $content ): array {
		$languages = array_filter( $languages );
		if ( ! $languages ) {
			return array();
		}
		$seen = array();
		foreach ( self::tokens( $content ) as $token ) {
			$key = self::languageKey( $token['class'], $token['attrs']['widgetData'] );
			if ( isset( $seen[ $key ] ) ) {
				unset( $languages[ $key ] );
			}
			$seen[ $key ] = true;
		}
		return $languages;
	}

	public static function save( string $content, string $previous, int $author, bool $restricted_document = false, bool $area = false, $unwind = null ): string {
		$languages = array();
		$refs      = self::references( $previous, $languages );
		$languages = self::uniqueLanguages( $languages, $content );
		$seen      = array();
		$out       = '';
		$position  = 0;
		foreach ( self::leaves( $content, false, false, true ) as $token ) {
			$class  = $token['class'];
			$widget = empty( $token['inactive'] ) ? Catalog::widget( $class ) : null;
			if ( ! $widget && empty( $token['inactive'] ) ) {
				continue;
			}
			$attrs          = $token['attrs'];
			$input          = $attrs['widgetData'];
			$index          = $seen[ $class ] ?? 0;
			$seen[ $class ] = $index + 1;
			$form           = Values::text( $input['_sow_form_id'] ?? '' );
			$old            = $refs[ $class ]['same'][ self::key( $input ) ] ??
				$refs[ $class ]['identified'][ $form ] ??
				self::movedSelector( $refs[ $class ]['same'] ?? array(), $class, $input ) ??
				$refs[ $class ]['ordered'][ $index ] ?? null;
			if ( ! $widget ) {
				$posts = Queries::retained( $input['posts'] ?? null, $old['posts'] ?? null );
				if ( $posts !== ( $input['posts'] ?? null ) ) {
					$attrs['widgetData']['posts'] = $posts;
					self::attributes( $content, $token, self::types( $content, $token, $attrs ), $out, $position );
				}
				continue;
			}
			if ( $old === $input ) {
				$instance = $input;
			} else {
				$instance = BuilderField::updateBlock( $widget, $input, $old ?: array() );
				$given    = array_key_exists( 'pll_lang', $input );
				$language = $input['pll_lang'] ?? '';
				if ( ! $given && $languages ) {
					$language = $languages[ self::languageKey( $class, $input ) ] ?? '';
				}
				if ( ! isset( $instance['pll_lang'] ) && is_string( $language ) && $language && sanitize_key( $language ) === $language &&
					( ! $given || ( function_exists( 'pll_languages_list' ) && in_array( $language, (array) pll_languages_list( array( 'fields' => 'slug' ) ), true ) ) ) &&
					! isset( $widget->form_options()['pll_lang'] ) ) {
					$instance['pll_lang'] = $language;
				}
				// A block uses the post revision for conflict detection. Do not
				// generate a different timestamp on every serialization.
				unset( $instance['_sow_form_timestamp'] );
				if ( isset( $input['_sow_form_timestamp'] ) && is_numeric( $input['_sow_form_timestamp'] ) ) {
					$instance['_sow_form_timestamp'] = $input['_sow_form_timestamp'];
				}
			}
			$wrapper    = Blocks::wrapper( $attrs );
			$restricted = $restricted_document || $token['conditional'] || Audience::guarded( $attrs );
			$display    = $area && ! $restricted ? Blocks::areaTitle( $widget, $instance ) : array();
			$portable   = $restricted ? '' : $widget->html( $instance, $wrapper + $display + array( 'sow_author' => $author ), true );
			$before     = substr( $content, $position, $token['start'] - $position );
			if ( $unwind ) {
				$unwind->advance( $before );
				$portable = $unwind->widget( $portable, $class );
			}
			unset( $attrs['anchor'], $attrs['className'], $attrs['align'], $attrs['fallback'], $attrs['html'] );
			$attrs['widgetClass'] = $class;
			$attrs['widgetData']  = (object) $instance;
			// v1 reads the optional cache. An empty cache restores dynamic rendering.
			$attrs['widgetMarkup'] = '';
			$attrs['widgetIcons']  = array();
			// Permit a later rollback to recognize this exact fallback after
			// linked pages, media or dynamic list results have changed.
			$attrs['sowVersion'] = 2;
			unset( $attrs['sowFallbackHash'] );
			if ( $portable !== '' ) {
				$attrs['sowFallbackHash'] = hash( 'sha256', $portable );
			}
			$out     .= $before;
			$block    = self::serialize( $content, $token, $attrs + $wrapper, $portable );
			$out     .= $unwind ? $unwind->videoCopy( $block ) : $block;
			$position = $token['start'] + $token['length'];
		}
		return $out . substr( $content, $position );
	}
}
