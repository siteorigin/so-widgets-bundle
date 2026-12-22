<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/** A social card is cached outside the viewer's login and audience context. */
final class SharedPreview {
	private static $profiles = array();
	private $published       = array();
	private $manual          = '';
	private $images          = array();
	private $post_id;
	private $site;
	private $whole = true;

	public function register( \WP_Post $post, bool $whole ) {
		$this->post_id = $post->ID;
		$this->site    = get_current_blog_id();
		$this->whole   = $whole;
		if ( ! $whole ) {
			$this->authored( $post );
		}
		$handlers = array(
			'description'  => array(
				'wpseo_metadesc',
				'wpseo_opengraph_desc',
				'wpseo_twitter_description',
				'rank_math/frontend/description',
				'rank_math/opengraph/facebook/og_description',
				'rank_math/opengraph/twitter/twitter_description',
				'seopress_titles_desc',
				'aioseo_description',
			),
			'image'        => array(
				'wpseo_opengraph_image',
				'wpseo_twitter_image',
				'rank_math/opengraph/facebook/image',
				'rank_math/opengraph/twitter/image',
				'rank_math/opengraph/facebook/og_image',
				'rank_math/opengraph/facebook/og_image_secure_url',
				'rank_math/opengraph/twitter/twitter_image',
			),
			'seopress'     => array(
				'seopress_social_og_desc',
				'seopress_social_twitter_card_desc',
				'seopress_social_og_thumb',
				'seopress_social_twitter_card_thumb',
			),
			'attachment'   => array( 'rank_math/opengraph/facebook/image_array', 'rank_math/opengraph/twitter/image_array' ),
			'presentation' => array( 'wpseo_frontend_presentation' ),
			'graph'        => array( 'wpseo_schema_graph', 'rank_math/json_ld', 'aioseo_schema_output' ),
			'social'       => array( 'aioseo_facebook_tags', 'aioseo_twitter_tags' ),
		);
		foreach ( $handlers as $method => $hooks ) {
			foreach ( $hooks as $name ) {
				add_filter( $name, array( $this, $method ), PHP_INT_MAX );
			}
		}
	}

	private function current(): bool {
		return get_current_blog_id() === $this->site && get_queried_object_id() === $this->post_id;
	}

	private static function text( $input ): string {
		if ( ! is_string( $input ) || '' === trim( $input ) ) {
			return '';
		}
		return trim( html_entity_decode( $input, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/** Observe loaded AIOSEO models without asking the plugin to create, update or migrate a row. */
	public static function observe( $record ) {
		if ( $record instanceof \AIOSEO\Plugin\Common\Models\Post && is_callable( array( $record, 'exists' ) ) && $record->exists() && $record->post_id ) {
			$key                    = get_current_blog_id() . '/' . $record->post_id;
			self::$profiles[ $key ] = array(
				'text'  => array( $record->description, $record->og_description, $record->twitter_description ),
				'media' => array(
					'custom_image' === $record->og_image_type ? $record->og_image_custom_url : '',
					'custom_image' === $record->twitter_image_type ? $record->twitter_image_custom_url : '',
				),
			);
			if ( count( self::$profiles ) > 64 ) {
				array_shift( self::$profiles );
			}
		}
		return $record;
	}

	/** Only a literal value already authored for this item can be compared directly. */
	private function authored( \WP_Post $post ) {
		$excerpt  = get_post_field( 'post_excerpt', $post->ID, 'raw' );
		$plain    = array( $excerpt );
		$media    = array();
		$keys     = array();
		$pictures = array();
		$suffix   = '';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$keys     = array( '_yoast_wpseo_metadesc', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_twitter-description' );
			$suffix   = '-id';
			$pictures = array( '_yoast_wpseo_opengraph-image', '_yoast_wpseo_twitter-image' );
		} elseif ( defined( 'RANK_MATH_VERSION' ) ) {
			$keys     = array( 'rank_math_description', 'rank_math_facebook_description', 'rank_math_twitter_description' );
			$suffix   = '_id';
			$pictures = array( 'rank_math_facebook_image', 'rank_math_twitter_image' );
		} elseif ( defined( 'SEOPRESS_VERSION' ) ) {
			$keys     = array( '_seopress_titles_desc', '_seopress_social_fb_desc', '_seopress_social_twitter_desc' );
			$suffix   = '_attachment_id';
			$pictures = array( '_seopress_social_fb_img', '_seopress_social_twitter_img' );
		} elseif ( defined( 'AIOSEO_VERSION' ) ) {
			$keys = array( '_aioseo_description', '_aioseo_og_description', '_aioseo_twitter_description' );
		}
		foreach ( $keys as $key ) {
			$plain[] = get_post_meta( $post->ID, $key, true );
		}
		foreach ( $pictures as $key ) {
			$id = Values::id( get_post_meta( $post->ID, $key . $suffix, true ) );
			if ( $id && get_post( $id ) ) {
				if ( ! PortableMedia::restricted( $id ) ) {
					$media[] = wp_get_attachment_image_url( $id, 'full' );
				}
				continue;
			}
			$media[] = get_post_meta( $post->ID, $key, true );
		}
		$this->accept( $plain, $media );
		if ( in_array( self::text( $excerpt ), $this->published, true ) ) {
			$this->manual = esc_attr( self::text( $excerpt ) );
		}
	}

	private function accept( array $plain, array $media ) {
		foreach ( $plain as $text ) {
			$text = self::text( $text );
			if ( '' !== $text && ! preg_match( '~[<\[\{]|%[a-z_]+%|#[a-z]+_[a-z]+~i', $text ) ) {
				$this->published[] = $text;
			}
		}
		foreach ( $media as $url ) {
			$url = self::text( $url );
			if ( '' !== $url && esc_url_raw( $url, array( 'http', 'https' ) ) === $url && PortableMedia::allowsUrl( $url ) ) {
				$this->images[] = $url;
			}
		}
	}

	/** Some AIOSEO versions populate their model only when the social presenter runs. */
	private function metadata() {
		$key = $this->site . '/' . $this->post_id;
		if ( ! $this->whole && $this->current() && isset( self::$profiles[ $key ] ) ) {
			$data = self::$profiles[ $key ];
			unset( self::$profiles[ $key ] );
			$this->accept( $data['text'], $data['media'] );
		}
	}

	/** Yoast retains the old URL when an image filter returns an empty string. */
	public function presentation( $value ) {
		if ( ! $this->current() || ! $value instanceof \Yoast\WP\SEO\Presentations\Indexable_Presentation ) {
			return $value;
		}
		$output  = clone $value;
		$allowed = array();
		if ( $this->images ) {
			foreach ( $output->open_graph_images as $item ) {
				if ( $this->attachment( $item ) ) {
					$allowed[] = $item;
				}
			}
		}
		$output->open_graph_images = $allowed;
		return $output;
	}

	public function description( $value ) {
		$this->metadata();
		if ( ! $this->current() || in_array( self::text( $value ), $this->published, true ) ) {
			return $value;
		}
		// Only replace a proposed description, never enable a disabled tag.
		return '' === self::text( $value ) ? '' : $this->manual;
	}

	public function image( $value ) {
		$this->metadata();
		if ( ! $this->current() || in_array( self::text( $value ), $this->images, true ) ) {
			return $value;
		}
		return is_array( $value ) ? array() : '';
	}

	/** Rank Math ignores an empty URL but also offers a complete image candidate. */
	public function attachment( $item ) {
		if ( ! $this->current() ) {
			return $item;
		}
		return is_array( $item ) && in_array( self::text( $item['url'] ?? '' ), $this->images, true ) ? $item : array();
	}

	/** SEOPress filters can receive a single value or a complete HTML fragment. */
	public function seopress( $value ) {
		if ( ! $this->current() ) {
			return $value;
		}
		$image = false !== strpos( current_filter(), '_thumb' );
		if ( ! is_string( $value ) || false === stripos( $value, '<meta' ) ) {
			return $image ? $this->image( $value ) : $this->description( $value );
		}
		$tags   = new \WP_HTML_Tag_Processor( $value );
		$output = '';
		while ( $tags->next_tag( 'META' ) ) {
			$key = $tags->get_attribute( 'property' ) ?: $tags->get_attribute( 'name' );
			if ( ! in_array( $key, $image ? array( 'og:image', 'twitter:image' ) : array( 'og:description', 'twitter:description' ), true ) ) {
				continue;
			}
			$content = $tags->get_attribute( 'content' );
			$allowed = $image ? $this->image( $content ) : $this->description( $content );
			if ( '' !== $allowed ) {
				$type    = 0 === strpos( $key, 'og:' ) ? 'property' : 'name';
				$output .= '<meta ' . $type . '="' . esc_attr( $key ) . '" content="' . esc_attr( $allowed ) . '">' . "\n";
			}
		}
		return $output;
	}

	/** A graph can embed an entire article or FAQ answer at any depth. */
	public function graph( $graph ) {
		return $this->current() ? array() : $graph;
	}

	public function social( $tags ) {
		if ( ! is_array( $tags ) || ! $this->current() ) {
			return $tags;
		}
		$this->metadata();
		foreach ( $tags as $key => $value ) {
			if ( preg_match( '~^(?:og|twitter):description$~', $key ) ) {
				$tags[ $key ] = $this->description( $value );
				if ( '' === $tags[ $key ] ) {
					unset( $tags[ $key ] );
				}
			} elseif ( preg_match( '~^(?:og|twitter):image(?:$|:)~', $key ) && ! in_array( self::text( $value ), $this->images, true ) ) {
				unset( $tags[ $key ] );
			}
		}
		return $tags;
	}
}
