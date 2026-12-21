<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * WordPress' own tokenizer supplies exact byte offsets. Only replace complete
 * leaf widgets, leaving parent block delimiters and sibling blocks untouched.
 */
final class BlockContent {
	public static function tokens( string $content ): \Generator {
		$parser           = new \WP_Block_Parser();
		$parser->offset   = 0;
		$parser->document = $content;
		$pending          = null;
		$parents          = array();
		$conditional      = false;
		for ( ;; ) {
			list( $kind, $name, $attrs, $start, $length ) = $parser->next_token();
			if ( $kind === 'no-more-tokens' || ! $length || $start < $parser->offset ) {
				return;
			}
			$parser->offset = $start + $length;
			if ( $pending && $kind === 'block-closer' && $name === $pending['name'] ) {
				$pending['opening'] = $pending['length'];
				$pending['closing'] = $length;
				$pending['length']  = $parser->offset - $pending['start'];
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
				$conditional = $conditional || Audience::conditional( $attrs['siteoriginPremium'] ?? null );
			}
			if ( strpos( $name, 'sowb/' ) !== 0 || ! is_array( $attrs ) ) {
				continue;
			}
			$class = Blocks::resolve( $name, $attrs );
			if ( ! $class || ! isset( $attrs['widgetData'] ) || ! is_array( $attrs['widgetData'] ) ) {
				continue;
			}
			$widget = compact( 'name', 'class', 'attrs', 'start', 'length', 'conditional' );
			if ( $kind === 'void-block' ) {
				yield $widget;
			} elseif ( $kind === 'block-opener' ) {
				$pending = $widget;
			}
		}
	}

	/** A stored counterpart may supply unchanged fields from a disabled add-on. */
	private static function references( string $previous ): array {
		$refs = array();
		foreach ( self::tokens( $previous ) as $token ) {
			$instance                    = $token['attrs']['widgetData'];
			$class                       = $token['class'];
			$refs[ $class ]['ordered'][] = $instance;
			$refs[ $class ]['same'][ self::key( $instance ) ] = $instance;
			if ( ! empty( $instance['_sow_form_id'] ) && is_string( $instance['_sow_form_id'] ) ) {
				$refs[ $class ]['identified'][ $instance['_sow_form_id'] ] = $instance;
			}
		}
		return $refs;
	}

	private static function key( array $value ): string {
		return hash( 'sha256', wp_json_encode( $value ) );
	}

	public static function save( string $content, string $previous, int $author, bool $restricted_document = false ): string {
		$refs     = self::references( $previous );
		$seen     = array();
		$out      = '';
		$position = 0;
		foreach ( self::tokens( $content ) as $token ) {
			$class  = $token['class'];
			$widget = Catalog::widget( $class );
			if ( ! $widget ) {
				continue;
			}
			$attrs          = $token['attrs'];
			$input          = $attrs['widgetData'];
			$index          = $seen[ $class ] ?? 0;
			$seen[ $class ] = $index + 1;
			$form           = Values::text( $input['_sow_form_id'] ?? '' );
			$old            = $refs[ $class ]['same'][ self::key( $input ) ] ??
				$refs[ $class ]['identified'][ $form ] ?? $refs[ $class ]['ordered'][ $index ] ?? null;
			if ( $old === $input ) {
				$instance = $input;
			} else {
				$instance = $widget->update( $input, $old ?: array() );
				// A block uses the post revision for conflict detection. Do not
				// generate a different timestamp on every serialization.
				unset( $instance['_sow_form_timestamp'] );
				if ( isset( $input['_sow_form_timestamp'] ) && is_numeric( $input['_sow_form_timestamp'] ) ) {
					$instance['_sow_form_timestamp'] = $input['_sow_form_timestamp'];
				}
			}
			$wrapper    = Blocks::wrapper( $attrs );
			$restricted = $restricted_document || $token['conditional'] || Audience::conditional( $attrs['siteoriginPremium'] ?? null );
			$portable   = $restricted ? '' : $widget->html( $instance, $wrapper + array( 'sow_author' => $author ), true );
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
			$out     .= substr( $content, $position, $token['start'] - $position );
			$out     .= get_comment_delimited_block_content( $token['name'], $attrs + $wrapper, $portable );
			$position = $token['start'] + $token['length'];
		}
		return $out . substr( $content, $position );
	}
}
