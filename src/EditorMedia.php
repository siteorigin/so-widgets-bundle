<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Use the WordPress parser for [embed], line breaks and standalone paragraphs.
 * Restrict rendering to local media and players that need no lookup request.
 */
final class EditorMedia extends \WP_Embed {
	/** The global WP_Embed instance already registered its post filters. */
	public function __construct() {}

	public static function expand( string $content ): string {
		if ( false === stripos( $content, 'http' ) ) {
			return $content;
		}
		$parser = new self();
		if ( has_shortcode( $content, 'embed' ) ) {
			$original = $GLOBALS['shortcode_tags'];
			try {
				$content = $parser->run_shortcode( $content );
			} finally {
				// A filter in the core shortcode parser can throw.
				$GLOBALS['shortcode_tags'] = $original;
			}
		}
		return $parser->autoembed( $content );
	}

	public function shortcode( $attr, $url = '' ) {
		$input = html_entity_decode( trim( Values::text( $url ) ), ENT_QUOTES, 'UTF-8' );
		$parts = wp_parse_url( $input );
		if ( ! in_array( $parts['scheme'] ?? '', array( 'https', 'http' ), true ) ||
			empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || strlen( $input ) > 2048 ) {
			return esc_html( $input );
		}
		$size = array();
		foreach ( array( 'width', 'height' ) as $name ) {
			$value = Values::text( $attr[ $name ] ?? null );
			if ( preg_match( '/\A[1-9][0-9]{0,3}\z/', $value ) ) {
				$size[ $name ] = (int) $value;
			}
		}
		$player = $this->watch( $parts );
		if ( $player ) {
			$frame = EditorEmbeds::player(
				'<iframe' . Html::attrs(
					array(
						'src'             => $player,
						'allowfullscreen' => true,
						'allow'           => 'encrypted-media; picture-in-picture; fullscreen',
					) + $size
				) . '>'
			);
			if ( $frame ) {
				return $frame;
			}
		} elseif ( $this->local( $input, $parts ) ) {
			$settings = array(
				'src'     => esc_url_raw( $input ),
				'preload' => 'none',
			);
			return 'video' === wp_ext2type( pathinfo( $parts['path'], PATHINFO_EXTENSION ) ) ?
				wp_video_shortcode( $settings + $size ) : wp_audio_shortcode( $settings );
		}

		return $this->linkifunknown ? $this->maybe_make_link( $input ) : esc_html( $input );
	}

	private function local( string $input, array $parts ): bool {
		$path = $parts['path'] ?? '';
		if ( ! in_array( wp_ext2type( pathinfo( $path, PATHINFO_EXTENSION ) ), array( 'audio', 'video' ), true ) ) {
			return false;
		}
		$uploads = wp_get_upload_dir();
		if ( empty( $uploads['baseurl'] ) ||
			0 !== strpos( $input, trailingslashit( $uploads['baseurl'] ) ) ||
			0 !== strpos( $input, trailingslashit( home_url() ) ) ) {
			return false;
		}
		$id = attachment_url_to_postid( substr( $input, 0, strcspn( $input, '?#' ) ) );
		return $id && ! PortableMedia::restricted( $id ) && ( wp_attachment_is( 'audio', $id ) || wp_attachment_is( 'video', $id ) );
	}

	private function watch( array $parts ): string {
		if ( isset( $parts['port'] ) ) {
			return '';
		}
		$host  = strtolower( $parts['host'] );
		$path  = $parts['path'] ?? '';
		$query = array();
		parse_str( $parts['query'] ?? '', $query );
		$fragment = preg_replace( '/\At=/', '', $parts['fragment'] ?? '' );
		$start    = $this->seconds( Values::text( $query['start'] ?? $query['t'] ?? $fragment ) );
		if ( in_array( $host, array( 'vimeo.com', 'www.vimeo.com', 'player.vimeo.com' ), true ) &&
			preg_match( '~\A/(?:video/)?([1-9][0-9]{0,14})(?:/([a-zA-Z0-9]+))?/?\z~', $path, $match ) ) {
			$player = 'https://player.vimeo.com/video/' . $match[1];
			$hash   = Values::text( $query['h'] ?? $match[2] ?? '' );
			if ( preg_match( '/\A[a-zA-Z0-9]{1,64}\z/', $hash ) ) {
				$player = add_query_arg( 'h', $hash, $player );
			}
			if ( '1' === ( $query['dnt'] ?? '' ) ) {
				$player = add_query_arg( 'dnt', 1, $player );
			}
			return $player . ( $start ? '#t=' . $start . 's' : '' );
		}
		if ( 'youtu.be' === $host ) {
			$id = trim( $path, '/' );
		} elseif ( in_array( $host, array( 'www.youtube.com', 'youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com', 'youtube-nocookie.com' ), true ) ) {
			if ( '/watch' === $path ) {
				$id = Values::text( $query['v'] ?? '' );
			} elseif ( preg_match( '~\A/(?:shorts|embed|live|v)/([^/]+)/?\z~', $path, $match ) ) {
				$id = $match[1];
			}
		}
		if ( ! preg_match( '/\A[a-zA-Z0-9_-]{11}\z/', $id ?? '' ) ) {
			return '';
		}
		$service = false === strpos( $host, '-nocookie.' ) ? 'youtube.com' : 'youtube-nocookie.com';
		$url     = 'https://www.' . $service . '/embed/' . $id;
		if ( $start ) {
			$url = add_query_arg( 'start', $start, $url );
		}
		$end = $this->seconds( Values::text( $query['end'] ?? '' ) );
		if ( $end > $start ) {
			$url = add_query_arg( 'end', $end, $url );
		}
		foreach ( array( 'rel', 'playsinline', 'controls', 'cc_load_policy' ) as $control ) {
			if ( in_array( $query[ $control ] ?? null, array( '0', '1' ), true ) ) {
				$url = add_query_arg( $control, $query[ $control ], $url );
			}
		}
		return $url;
	}

	private function seconds( string $input ): int {
		if ( preg_match( '/\A(?:([0-9]{1,4})h)?(?:([0-9]{1,5})m)?(?:([0-9]{1,7})s?)?\z/', $input, $parts ) ) {
			return 3600 * (int) ( $parts[1] ?? 0 ) + 60 * (int) ( $parts[2] ?? 0 ) + (int) ( $parts[3] ?? 0 );
		}
		return 0;
	}
}
