<?php
namespace SiteOrigin\Widgets;

defined( 'ABSPATH' ) || exit;

/**
 * Give a verified, saved Editor block one narrowly scoped rendering option.
 * A raw instance, a preview flag, or a visitor's capabilities cannot opt in.
 */
final class EditorEmbeds {
	private $source;

	private function __construct( string $source ) {
		$this->source = $source;
	}

	public static function saved( $block, string $class, array $data ) {
		$text = $data['text'] ?? null;
		if ( ! is_string( $text ) || false === stripos( $text, '<iframe' ) ||
			! ( $block instanceof \WP_Block ) || ! doing_filter( 'the_content' ) ||
			is_admin() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ||
			Context::active() || Context::isPreview() || Context::amp() ||
			! function_exists( 'wp_pre_kses_block_attributes' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ||
			( did_action( 'wp' ) && ( is_feed() || is_preview() ) ) ) {
			return null;
		}

		// Do not infer a source from the global post when a preview, query,
		// template, pattern or nested layout supplies different attributes.
		$id = $block->context['postId'] ?? 0;
		if ( ! is_int( $id ) || $id < 1 || $id !== get_the_ID() ) {
			return null;
		}
		$post = get_post( $id );
		if ( ! $post || ! is_post_publicly_viewable( $post ) || '' !== $post->post_password ||
			! user_can( $post->post_author, 'unfiltered_html' ) || Audience::document( $id ) ) {
			return null;
		}
		foreach ( BlockContent::tokens( $post->post_content, true ) as $token ) {
			if ( $token['name'] === $block->name && $token['class'] === $class && ! $token['conditional'] &&
				! Audience::restricted( $token['attrs'] ) &&
				( $token['attrs']['widgetData']['text'] ?? null ) === $text ) {
				return new self( $text );
			}
		}
		return null;
	}

	/**
	 * Match the player path first. Consult local oEmbed registration using
	 * its canonical watch URL so removing a provider is respected. Never
	 * use discovery, fetch an embed, or forward stored iframe permissions.
	 */
	public static function player( string $tag ): string {
		$frame = new \WP_HTML_Tag_Processor( $tag . '</iframe>' );
		if ( ! $frame->next_tag( 'iframe' ) ) {
			return '';
		}
		$src = $frame->get_attribute( 'src' );
		if ( ! is_string( $src ) || strlen( $src ) > 2048 || preg_match( '/[^a-zA-Z0-9_.:?=&%+\/#,~-]/', $src ) ) {
			return '';
		}
		$base = substr( $src, 0, strcspn( $src, '?#' ) );
		if ( preg_match( '~\Ahttps://(?:www\.)?youtube(?:-nocookie)?\.com/embed/([a-zA-Z0-9_-]{11})/?\z~', $base, $match ) ) {
			$url   = 'https://www.youtube.com/watch?v=' . $match[1];
			$title = 'YouTube';
		} elseif ( preg_match( '~\Ahttps://player\.vimeo\.com/video/([1-9][0-9]{0,14})/?\z~', $base, $match ) ) {
			$url   = 'https://vimeo.com/' . $match[1];
			$title = 'Vimeo';
		} else {
			return '';
		}
		if ( ! _wp_oembed_get_object()->get_provider( $url, array( 'discover' => false ) ) ) {
			return '';
		}

		$label = sanitize_text_field( Values::text( $frame->get_attribute( 'title' ) ) );
		// Respect restrictions set by the author. Do not add features to a
		// narrower sandbox, or change an explicit no-referrer policy.
		$sandbox = array( 'allow-scripts', 'allow-same-origin', 'allow-presentation' );
		if ( null !== $frame->get_attribute( 'sandbox' ) ) {
			$sandbox = array_intersect( $sandbox, preg_split( '/\s+/', Values::text( $frame->get_attribute( 'sandbox' ) ) ) );
		}
		$features = array_intersect(
			array( 'autoplay', 'encrypted-media', 'picture-in-picture', 'fullscreen' ),
			array_map( 'trim', explode( ';', Values::text( $frame->get_attribute( 'allow' ) ) ) )
		);
		$policy   = $frame->get_attribute( 'referrerpolicy' );
		if ( ! in_array( $policy, array( 'no-referrer', 'same-origin', 'strict-origin' ), true ) ) {
			$policy = 'strict-origin-when-cross-origin';
		}
		$attrs = array(
			'src'             => $src,
			'title'           => '' !== $label ? $label : $title,
			'loading'         => 'lazy',
			'referrerpolicy'  => $policy,
			'sandbox'         => $sandbox ? implode( ' ', $sandbox ) : true,
			'allow'           => implode( '; ', $features ),
			'allowfullscreen' => null !== $frame->get_attribute( 'allowfullscreen' ),
		);
		foreach ( array(
			'width'  => '560',
			'height' => '315',
		) as $key => $default ) {
			$value         = Values::text( $frame->get_attribute( $key ) );
			$attrs[ $key ] = preg_match( '/\A(?:[1-9][0-9]{0,3}|100%)\z/', $value ) ? $value : $default;
		}
		return Html::tag( 'iframe', $attrs, '' );
	}

	/** Keep the normal KSES policy for all markup surrounding a player. */
	public function filtered( string $content, bool $html_mode = false ): string {
		if ( $content !== $this->source ) {
			return wp_kses_post( $content );
		}
		$tokens  = wp_html_split( $content );
		$html    = '';
		$pending = '';
		$count   = count( $tokens );
		for ( $i = 0; $i < $count; ++$i ) {
			$tag = $tokens[ $i ];
			if ( 1 === $i % 2 && preg_match( '/\A<iframe\s/i', $tag ) &&
				'' === trim( $tokens[ $i + 1 ] ?? '' ) &&
				preg_match( '~\A</iframe\s*>\z~i', $tokens[ $i + 2 ] ?? '' ) ) {
				$html   .= EditorContent::prose( $pending, $html_mode ) . self::player( $tag );
				$pending = '';
				$i      += 2;
			} else {
				$pending .= $tag;
			}
		}
		return $html . EditorContent::prose( $pending, $html_mode );
	}
}
