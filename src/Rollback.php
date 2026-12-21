<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Older Gutenberg registrations save an empty block. Only the exact,
 * generated portable body can be removed. Unknown or edited bodies stay put.
 */
final class Rollback extends DocumentChange {
	const ERROR   = 'sowb_rollback_';
	const UPDATED = 'siteorigin_widgets_rollback_updated';
	const META    = '_sowb_rollback_v2';
	const AREA    = '_sowb_rollback_widget_block';

	public static function prepare( string $content ): string {
		return self::inspect( $content )['content'];
	}

	private static function generated( array $token, string $body, int $post_id, int $author ): bool {
		$attrs = $token['attrs'];
		if ( ( $attrs['widgetClass'] ?? '' ) !== $token['class'] || ( $attrs['widgetMarkup'] ?? null ) !== '' ||
			( $attrs['widgetIcons'] ?? null ) !== array() || trim( $body ) === '' ) {
			return false;
		}
		if ( isset( $attrs['sowFallbackHash'] ) ) {
			return ( $attrs['sowVersion'] ?? 0 ) === 2 && $attrs['sowFallbackHash'] === hash( 'sha256', $body );
		}
		// Early version 2 builds had no marker. Verify built-ins by reproducing
		// their portable representation, never an arbitrary third-party template.
		if ( ! Catalog::slug( $token['class'] ) ) {
			return false;
		}
		$widget = Catalog::widget( $token['class'] );
		return $widget && $body === Context::preview(
			static function () use ( $widget, $attrs, $author ) {
				return $widget->html( $attrs['widgetData'], Blocks::wrapper( $attrs ) + array( 'sow_author' => $author ), true );
			},
			$post_id
		);
	}

	public static function inspect( string $content, int $post_id = 0, int $author = 0, bool $apply = false ): array {
		$result  = '';
		$at      = 0;
		$changed = 0;
		$skipped = 0;
		foreach ( BlockContent::tokens( $content ) as $token ) {
			if ( ! isset( $token['opening'] ) ) {
				continue;
			}
			$opening = substr( $content, $token['start'], $token['opening'] );
			$body    = substr( $content, $token['start'] + $token['opening'], $token['length'] - $token['opening'] - $token['closing'] );
			if ( substr( $opening, -3 ) !== '-->' || ! self::generated( $token, $body, $post_id, $author ) ) {
				++$skipped;
				continue;
			}
			// Preserve the original name, attributes, spacing and parent delimiters.
			$result .= substr( $content, $at, $token['start'] - $at ) . substr( $opening, 0, -3 ) . '/-->';
			$at      = $token['start'] + $token['length'];
			++$changed;
		}
		return array(
			'content' => $result . substr( $content, $at ),
			'changed' => $changed,
			'skipped' => $skipped,
		);
	}
}
