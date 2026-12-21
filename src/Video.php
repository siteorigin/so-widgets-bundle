<?php
use SiteOrigin\Widgets\Context;
use SiteOrigin\Widgets\Values;

defined( 'ABSPATH' ) || exit;

/** Shared provider handling for the video widget and slideshow backgrounds. */
class SiteOrigin_Video {
	/** The normalized provider URL, before frame and playback parameters. */
	public $src;

	private static function service( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$host = preg_replace( '/^(?:www|m|player|music)\./', '', $host );
		return $host;
	}

	private static function youtube_id( $url ) {
		$host = self::service( $url );
		if ( ! in_array( $host, array( 'youtu.be', 'youtube.com', 'youtube-nocookie.com' ), true ) ) {
			return '';
		}
		$path = (string) wp_parse_url( $url, PHP_URL_PATH );
		if ( $host === 'youtu.be' ) {
			$video = trim( $path, '/' );
		} elseif ( preg_match( '~^/(?:embed|shorts|v|live)/([A-Za-z0-9_-]+)/?$~D', $path, $match ) ) {
			$video = $match[1];
		} else {
			wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
			$video = Values::text( $query['v'] ?? '' );
		}
		return preg_match( '/^[A-Za-z0-9_-]{1,64}$/D', $video ) ? $video : '';
	}

	/** Short YouTube sharing URLs include parameters the provider rejects. */
	private static function url( $input ) {
		$url = esc_url_raw( Values::text( $input ), array( 'https', 'http' ) );
		if ( ! $url || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
			return '';
		}
		$id = self::youtube_id( $url );
		if ( $id && ( self::service( $url ) === 'youtu.be' || wp_parse_url( $url, PHP_URL_PATH ) === '/watch' ) ) {
			return 'https://www.youtube.com/watch?v=' . $id;
		}
		return $url;
	}

	public function can_oembed( $url ) {
		$url = self::url( $url );
		return $url !== '' && (bool) _wp_oembed_get_object()->get_provider( $url, array( 'discover' => false ) );
	}

	/** Options are applied to one player, independently of other embeds. */
	private static function playback( $url, array $settings, $original = '' ) {
		$parameters = array();
		$vimeo      = self::service( $url ) === 'vimeo.com';
		if ( ! empty( $settings['autoplay'] ) ) {
			$parameters['autoplay'] = '1';
			$parameters['mute']     = '1';
			if ( $vimeo ) {
				$parameters['muted'] = '1';
			}
		}
		if ( ! empty( $settings['loop'] ) ) {
			$id = self::youtube_id( $url ) ?: self::youtube_id( $original );
			if ( $id ) {
				$parameters['playlist'] = $id;
			}
			$parameters['loop'] = '1';
		}
		if ( ! empty( $settings['js_api'] ) ) {
			if ( $vimeo ) {
				$parameters['api'] = 'true';
			} else {
				$parameters['enablejsapi'] = '1';
				if ( self::youtube_id( $url ) ) {
					$site = wp_parse_url( home_url() );
					if ( ! empty( $site['host'] ) && ! empty( $site['scheme'] ) ) {
						$origin               = $site['scheme'] . '://' . $site['host'] . ( isset( $site['port'] ) ? ':' . $site['port'] : '' );
						$parameters['origin'] = rawurlencode( $origin );
					}
				}
			}
		}
		return $parameters ? add_query_arg( $parameters, $url ) : $url;
	}

	private function callback( $match, $setting ) {
		$url = esc_url_raw( html_entity_decode( Values::text( $match[1] ?? '' ), ENT_QUOTES, 'UTF-8' ), array( 'https', 'http' ) );
		if ( ! $url ) {
			return '';
		}
		return 'src="' . esc_url( self::playback( $url, array( $setting => true ) ), array( 'https', 'http' ) ) . '"';
	}

	public function autoplay_callback( $match ) {
		return $this->callback( $match, 'autoplay' );
	}

	public function loop_callback( $match ) {
		return $this->callback( $match, 'loop' );
	}

	public function js_api_callback( $match ) {
		return $this->callback( $match, 'js_api' );
	}

	/** Keep the provider response separate from per-render plugin filters. */
	private function frame( $url ) {
		if ( Context::isPreview() || defined( 'REST_REQUEST' ) && REST_REQUEST || ! empty( $GLOBALS['SITEORIGIN_PANELS_CACHE_RENDER'] ) || ! empty( $GLOBALS['SITEORIGIN_PANELS_POST_CONTENT_RENDER'] ) || ! $this->can_oembed( $url ) ) {
			return '';
		}
		$args             = wp_embed_defaults( $url );
		$args['discover'] = false;
		$key              = 'sowb_player_' . md5( wp_json_encode( array( $url, $args, get_locale() ) ) );
		$markup           = get_transient( $key );
		if ( $markup !== false ) {
			return Values::text( $markup );
		}
		$response = wp_oembed_get( $url, $args );
		if ( ! is_string( $response ) || stripos( $response, '<iframe' ) === false ) {
			return '';
		}
		$allowed = array( 'src', 'title', 'width', 'height', 'frameborder', 'allow', 'referrerpolicy', 'loading', 'allowfullscreen', 'class', 'id' );
		$markup  = wp_kses( $response, array( 'iframe' => array_fill_keys( $allowed, true ) ), array( 'https', 'http' ) );
		if ( $markup ) {
			set_transient( $key, $markup, DAY_IN_SECONDS );
		}
		return $markup;
	}

	private static function permissions( $src, array $settings ) {
		$defaults = array( 'allow-scripts', 'allow-same-origin', 'allow-presentation' );
		// phpcs:ignore WordPress.NamingConventions.ValidHookName.UseUnderscores -- The published filter includes the widget ID.
		$tokens = apply_filters( 'siteorigin_widgets_sow-video_oembed_iframe_sandbox', $defaults, $src, $settings );
		if ( is_string( $tokens ) ) {
			$tokens = preg_split( '/\s+/', trim( $tokens ) );
		}
		if ( ! $tokens ) {
			return '';
		}
		$permitted = array();
		foreach ( (array) $tokens as $token ) {
			if ( is_string( $token ) && preg_match( '/^allow-[a-z0-9-]+$/D', $token ) ) {
				$permitted[ $token ] = $token;
			}
		}
		return implode( ' ', $permitted ?: $defaults );
	}

	/** A host URL can be played without asking the oEmbed service for markup. */
	public function direct( $src, $autoplay = false, $loop = false, $js_api = false ) {
		$src       = self::url( $src );
		$this->src = $src;
		if ( ! $src || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return '';
		}
		$id = self::youtube_id( $src );
		if ( $id ) {
			$service = self::service( $src ) === 'youtube-nocookie.com' ? 'youtube-nocookie.com' : 'youtube.com';
			$url     = 'https://www.' . $service . '/embed/' . $id;
		} elseif ( self::service( $src ) === 'vimeo.com' && preg_match( '~^/(?:video/)?([0-9]+)/?$~D', (string) wp_parse_url( $src, PHP_URL_PATH ), $matches ) ) {
			$url = 'https://player.vimeo.com/video/' . $matches[1];
		} else {
			return '';
		}
		$markup = '<iframe src="' . esc_url( $url ) . '" allow="autoplay; fullscreen; picture-in-picture" width="640" height="360"></iframe>';
		return self::configure( $markup, $src, $autoplay, $loop, $js_api );
	}

	/** The related-videos argument is retained for existing PHP calls. */
	public function get_video_oembed( $src, $autoplay = false, $related_videos = false, $loop = false, $js_api = false ) {
		$src       = self::url( $src );
		$this->src = $src;
		if ( ! $src || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return '';
		}
		$markup = $this->frame( $src );
		if ( ! $markup ) {
			return '';
		}
		return self::configure( $markup, $src, $autoplay, $loop, $js_api );
	}

	private static function configure( $markup, $src, $autoplay, $loop, $js_api ) {
		$settings = array(
			'autoplay' => Values::yes( $autoplay ),
			'loop'     => Values::yes( $loop ),
			'js_api'   => Values::yes( $js_api ),
		);
		$tokens   = self::permissions( $src, $settings );
		$frames   = new WP_HTML_Tag_Processor( $markup );
		$found    = false;
		while ( $frames->next_tag( 'iframe' ) ) {
			$url = esc_url_raw( Values::text( $frames->get_attribute( 'src' ) ), array( 'https', 'http' ) );
			if ( ! $url || ! wp_parse_url( $url, PHP_URL_HOST ) ) {
				return '';
			}
			$found  = true;
			$player = self::playback( $url, $settings, $src );
			if ( $settings['js_api'] && Context::inSlider() && $settings['autoplay'] ) {
				// Start only when the owning slide is visible and motion is allowed.
				$player = add_query_arg( 'autoplay', '0', $player );
			}
			$frames->set_attribute( 'src', $player );
			if ( $settings['js_api'] && ! $frames->get_attribute( 'allow' ) ) {
				$frames->set_attribute( 'allow', 'autoplay; fullscreen' );
			}
			if ( ! $frames->get_attribute( 'title' ) ) {
				$frames->set_attribute( 'title', __( 'Video player', 'so-widgets-bundle' ) );
			}
			foreach ( array( 'allowfullscreen', 'mozallowfullscreen', 'webkitallowfullscreen' ) as $name ) {
				$frames->set_attribute( $name, true );
			}
			if ( $tokens ) {
				$frames->set_attribute( 'sandbox', $tokens );
			} else {
				$frames->remove_attribute( 'sandbox' );
			}
		}
		return $found ? $frames->get_updated_html() : '';
	}
}
