<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Read a temporary index of the published synced patterns used on one page.
 * Widget settings stay inside their original block boundaries. Only a
 * reference containing a Widgets Bundle block is replaced on the host page.
 */
final class IndexPatterns {
	public $body       = '';
	public $siblings   = '';
	private $withheld  = array();
	private $reconcile = false;
	private $widgets   = 0;
	private $visits    = 0;
	private $bytes     = 0;

	public static function possible( string $source ): bool {
		return strpos( $source, 'wp:sowb/' ) !== false || BlockContent::mentions( $source, 'core/block' );
	}

	public static function view( string $source, bool $restricted, bool $reconcile = false ): self {
		$index       = new self();
		$index->body = $source;
		if ( ! BlockContent::mentions( $source, 'core/block' ) ) {
			return $index;
		}
		$index->reconcile = $reconcile;
		$copy             = '';
		$position         = 0;
		foreach ( BlockContent::referencesIn( $source ) as $token ) {
			$before = $index->widgets;
			$html   = $index->read( $token['attrs'], array(), $token['depth'], $restricted || $token['conditional'] );
			if ( $index->widgets === $before ) {
				continue;
			}
			$copy            .= substr( $source, $position, $token['start'] - $position ) . $html;
			$position         = $token['start'] + $token['length'];
			$index->siblings .= Indexing::withoutWidgets( $html ) . "\n";
		}
		if ( $position ) {
			$index->body = $copy . substr( $source, $position );
		}
		return $index;
	}

	public function tokens(): \Generator {
		yield from BlockContent::tokens( $this->body );
		// A provider may have scanned a once-public image before a visibility
		// change. Use these settings only to identify that provider's old row.
		foreach ( $this->withheld as $widget ) {
			yield $widget;
		}
	}

	private function read( array $attrs, array $parents, int $depth, bool $hidden ): string {
		$id = $attrs['ref'] ?? null;
		if ( ! is_int( $id ) || $id < 1 || isset( $parents[ $id ] ) || $depth >= 32 || ++$this->visits > 256 ) {
			return '';
		}
		$post = get_post( $id );
		if ( ! $post || 'wp_block' !== $post->post_type || 'publish' !== $post->post_status || '' !== $post->post_password ) {
			return '';
		}
		$this->bytes += strlen( $post->post_content );
		if ( $this->bytes > 16 * MB_IN_BYTES ) {
			return '';
		}
		$hidden = $hidden || Audience::guarded( $attrs ) || Audience::document( $id );
		$values = $attrs['content'] ?? $attrs['overrides'] ?? array();
		$values = is_array( $values ) ? $values : array();
		// A second reference in the next sibling is a separate occurrence.
		$parents[ $id ] = true;
		$body           = '';
		foreach ( parse_blocks( $post->post_content ) as $block ) {
			$body .= $this->piece( $block, $parents, $depth + 1, $hidden, $values );
		}
		return $body;
	}

	private function piece( array $block, array $parents, int $depth, bool $hidden, array $values ): string {
		if ( $depth > 32 ) {
			return '';
		}
		$name   = $block['blockName'] ?? '';
		$attrs  = (array) ( $block['attrs'] ?? array() );
		$hidden = $hidden || Audience::guarded( $attrs );
		if ( 'core/block' === $name ) {
			return $this->read( $attrs, $parents, $depth, $hidden );
		}
		if ( strpos( $name, 'sowb/' ) === 0 ) {
			$class = Blocks::resolve( $name, $attrs );
			if ( ! $class || ! Catalog::slug( $class ) || ! is_array( $attrs['widgetData'] ?? null ) || ! empty( $block['innerBlocks'] ) ) {
				// A restricted static fallback still makes this occurrence our
				// responsibility even when its original widget is unavailable.
				if ( $hidden || Audience::restricted( $attrs ) ) {
					++$this->widgets;
				}
				return '';
			}
			++$this->widgets;
			if ( $hidden || Audience::restricted( $attrs ) ) {
				if ( $this->reconcile ) {
					$this->withheld[] = array(
						'class'       => $class,
						'attrs'       => $attrs,
						'conditional' => true,
					);
				}
				return '';
			}
			// Ignore all saved previews. The document's author and visibility
			// rules apply to the visitor-facing copy, just as for a direct block.
			unset( $attrs['widgetMarkup'], $attrs['widgetIcons'] );
			return get_comment_delimited_block_content( $name, $attrs, '' );
		}
		if ( 'siteorigin-panels/layout-block' === $name ) {
			// Page Builder owns its layout projection and its image hooks.
			return '';
		}
		if ( ! empty( $block['innerBlocks'] ) ) {
			$body = '';
			$i    = 0;
			foreach ( $block['innerContent'] as $part ) {
				if ( $part === null ) {
					$body .= $this->piece( $block['innerBlocks'][ $i++ ], $parents, $depth + 1, $hidden, $values );
				} elseif ( ! $hidden && ! Audience::restricted( $part ) ) {
					$body .= $part;
				}
			}
			return $body;
		}
		if ( $hidden ) {
			return '';
		}
		$markup = self::leaf( $block, $values );
		return Audience::restricted( $markup ) ? '' : $markup;
	}

	/** Only ask WordPress to apply explicitly named core override bindings. */
	private static function leaf( array $block, array $values ): string {
		$html     = $block['innerHTML'] ?? '';
		$metadata = $block['attrs']['metadata'] ?? array();
		$name     = $metadata['name'] ?? '';
		if ( ! is_string( $name ) || $name === '' || ! is_array( $values[ $name ] ?? null ) ||
			! in_array( $block['blockName'], array( 'core/paragraph', 'core/heading', 'core/list-item', 'core/image', 'core/button' ), true ) ||
			! function_exists( 'get_block_bindings_source' ) || ! get_block_bindings_source( 'core/pattern-overrides' ) ) {
			return $html;
		}
		$overrides = $values[ $name ]['values'] ?? $values[ $name ];
		$supported = array();
		foreach ( (array) $overrides as $field => $value ) {
			$binding = $metadata['bindings'][ $field ] ?? $metadata['bindings']['__default'] ?? array();
			if ( is_string( $field ) && is_scalar( $value ) && ( $binding['source'] ?? null ) === 'core/pattern-overrides' ) {
				$supported[ $field ] = $value;
			}
		}
		if ( ! $supported ) {
			return $html;
		}
		$block['attrs']['metadata']['bindings'] = array_fill_keys( array_keys( $supported ), array( 'source' => 'core/pattern-overrides' ) );
		$leaf                                   = new \WP_Block( $block, array( 'pattern/overrides' => array( $name => $supported ) ) );
		return $leaf->render( array( 'dynamic' => false ) );
	}
}
