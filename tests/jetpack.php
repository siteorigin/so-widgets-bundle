<?php
/**
 * Run in a fresh, isolated WP-CLI process with Jetpack installed. Modules are
 * exercised through local PHP hooks only. No site settings or posts are saved.
 */
use Automattic\Jetpack\Classic_Theme_Helper\Jetpack_Portfolio;
use Automattic\Jetpack\Image_CDN\Image_CDN;
use SiteOrigin\Widgets\BlogTerms;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Context;

defined( 'WP_CLI' ) && WP_CLI || exit;
if ( ! current_user_can( 'manage_options' ) || ! in_array( wp_parse_url( home_url(), PHP_URL_HOST ), array( '127.0.0.1', 'localhost', '[::1]' ), true ) ||
	! defined( 'WP_HTTP_BLOCK_EXTERNAL' ) || ! WP_HTTP_BLOCK_EXTERNAL || ! defined( 'JETPACK__PLUGIN_DIR' ) || ! class_exists( 'Jetpack' ) ) {
	WP_CLI::error( 'Use a loopback site with Jetpack, an administrator and external HTTP blocked.' );
}
$requests = 0;
$checks   = 0;
$expect   = static function ( $ok, $message ) use ( &$checks ) {
	if ( ! $ok ) {
		throw new RuntimeException( $message );
	}
	++$checks;
};
add_filter(
	'pre_http_request',
	static function () use ( &$requests ) {
		++$requests;
		return new WP_Error( 'offline', 'Offline test.' );
	},
	PHP_INT_MAX
);
$before = Jetpack::get_active_modules();
if ( ! class_exists( 'WPCom_Markdown', false ) ) {
	require_once JETPACK__PLUGIN_DIR . '/modules/markdown/easy-markdown.php';
}
$enabled = false;
$modules = static function ( $list ) use ( &$enabled ) {
	$list = array_diff( $list, array( 'markdown' ) );
	if ( $enabled ) {
		$list[] = 'markdown';
	}
	return $list;
};
add_filter( 'jetpack_active_modules', $modules );
$changes = 0;
$observe = static function ( $text, $options ) use ( &$changes, $expect ) {
	$expect( false === $options['unslash'], 'The module receives unslashed widget values.' );
	++$changes;
	return $text;
};
add_filter( 'wpcom_markdown_transform_pre', $observe, 10, 2 );
$editor   = Catalog::widget( 'editor' );
$data     = array(
	'text'                 => "**Clifftop path**\n\n[Map](/walk/)\n\n<em>Visitor's route</em>",
	'text_selected_editor' => 'html',
	'autop'                => true,
);
$original = $data;
try {
	$expect( ! Jetpack::is_module_active( 'markdown' ), 'Use the disabled module state first.' );
	$expect( false !== strpos( $editor->html( $data ), '**Clifftop path**' ) && ! $changes, 'A loaded but disabled module leaves the source alone.' );
	$enabled = true;
	$expect( Jetpack::is_module_active( 'markdown' ), 'The provider supplies the requested local module state.' );
	foreach ( array( 'tinymce', '', null ) as $selection ) {
		$other = $data;
		if ( null === $selection ) {
			unset( $other['text_selected_editor'] );
		} else {
			$other['text_selected_editor'] = $selection;
		}
		$expect( false !== strpos( $editor->html( $other ), '**Clifftop path**' ) && ! $changes, 'Only an explicit HTML mode selects Markdown.' );
	}
	$written = $editor->update( $data, array() );
	$expect( 'html' === $written['text_selected_editor'] && $data['text'] === $written['text'], 'A save retains the chosen mode and editable Markdown.' );
	$preview = Context::preview(
		static function () use ( $editor, $written ) {
			return $editor->html( $written );
		}
	);
	$static  = $editor->html( $written, array(), true );
	$expect( ! $changes && false !== strpos( $preview, '**Clifftop path**' ) && false !== strpos( $static, '**Clifftop path**' ), 'Previews and copies do not execute the live provider.' );
	$html = $editor->html( $written );
	$expect( 1 === $changes && false !== strpos( $html, '<strong>Clifftop path</strong>' ), 'The real Jetpack parser runs once.' );
	$expect( false !== strpos( $html, 'href="/walk/"' ) && false === strpos( $html, '\"' ), 'Provider output includes a usable link without post slashes.' );
	$expect( $html === $editor->html( $written ) && $data === $original, 'The next render starts with unchanged input.' );
	$additional = static function ( $rendered ) {
		return $rendered . '<iframe title="Extra"></iframe><strong>Supplement</strong>';
	};
	add_filter( 'wpcom_markdown_transform_post', $additional );
	try {
		$html = $editor->html( $data );
		$expect( false === stripos( $html, '<iframe' ) && false !== strpos( $html, '<strong>Supplement</strong>' ), 'A provider filter still passes through normal post markup rules.' );
	} finally {
		remove_filter( 'wpcom_markdown_transform_post', $additional );
	}
} finally {
	remove_filter( 'wpcom_markdown_transform_pre', $observe );
	remove_filter( 'jetpack_active_modules', $modules );
}
$expect( $before === Jetpack::get_active_modules(), 'Original module choices remain intact.' );

$taxonomy = static function ( $type ) {
	$query        = new WP_Query();
	$query->query = array( 'post_type' => $type );
	return BlogTerms::facets( array(), $query, false )['taxonomy'];
};
if ( ! post_type_exists( 'jetpack-portfolio' ) ) {
	$expect( 'category' === $taxonomy( 'jetpack-portfolio' ), 'No project taxonomy when the post type is absent.' );
	add_filter( 'classic_theme_helper_should_display_portfolios', '__return_true' );
	try {
		$projects = new Jetpack_Portfolio();
		$projects->register_post_types();
	} finally {
		remove_filter( 'classic_theme_helper_should_display_portfolios', '__return_true' );
	}
}
$expect( post_type_exists( 'jetpack-portfolio' ) && taxonomy_exists( 'jetpack-portfolio-type' ), 'The provider registered the real portfolio type and terms.' );
foreach ( array( 'jetpack-portfolio', array( 'jetpack-portfolio' ) ) as $selection ) {
	$expect( 'jetpack-portfolio-type' === $taxonomy( $selection ), 'A portfolio-only listing selects project terms.' );
}
foreach ( array( 'post', 'page', array( 'post', 'jetpack-portfolio' ) ) as $selection ) {
	$expect( 'category' === $taxonomy( $selection ), 'Other and mixed listings keep ordinary categories.' );
}

// Exercise the real local URL transformation, never fetch an image.
Image_CDN::instance();
add_filter( 'jetpack_photon_development_mode', '__return_false' );
$src = 'https://pictures.example.test/route.jpg';
$img = static function ( $html ) use ( $expect ) {
	$element = new WP_HTML_Tag_Processor( $html );
	$expect( $element->next_tag( 'img' ), 'Locate the test image.' );
	return $element;
};
try {
	$markup   = '<img src="' . $src . '" alt="Shore" width="800" height="533" />';
	$rendered = $editor->html( array( 'text' => $markup ) );
	$image    = $img( $rendered );
	$expect( 'Shore' === $image->get_attribute( 'alt' ) && '800' === $image->get_attribute( 'width' ), 'The image keeps its alternative text and dimensions.' );
	$expect( 1 === substr_count( $image->get_attribute( 'src' ), '.wp.com/pictures.example.test/route.jpg' ), 'The Editor widget_text hook receives the transformed URL.' );
	$again = $img( apply_filters( 'jetpack_image_cdn_content', $rendered ) );
	$expect( $image->get_attribute( 'src' ) === $again->get_attribute( 'src' ), 'A later content pass leaves the already rewritten image intact.' );
	$rendered = Catalog::widget( 'image' )->html(
		array(
			'image_fallback' => $src,
			'alt'            => 'Shore',
		)
	);
	$image    = $img( apply_filters( 'jetpack_image_cdn_content', $rendered ) );
	$expect( false !== strpos( $image->get_attribute( 'src' ), '.wp.com/pictures.example.test/route.jpg' ) && 'Shore' === $image->get_attribute( 'alt' ), 'Image widget output remains compatible with the provider content filter.' );
	$skip = static function ( $prior, $url ) use ( $src ) {
		return $prior || $url === $src;
	};
	add_filter( 'jetpack_photon_skip_image', $skip, 10, 2 );
	try {
		$frame  = array(
			'background_image_fallback' => $src,
			'background_image_type'     => 'cover',
		);
		$slider = Catalog::widget( 'slider' )->html( array( 'frames' => array( $frame ) ) );
		$image  = $img( apply_filters( 'jetpack_image_cdn_content', $slider ) );
		$expect( $src === $image->get_attribute( 'src' ), 'A site-specific rule can keep the original slider URL.' );
	} finally {
		remove_filter( 'jetpack_photon_skip_image', $skip );
	}
} finally {
	remove_filter( 'jetpack_photon_development_mode', '__return_false' );
}
$expect( 0 === $requests, 'No HTTP discovery or live CDN connection.' );
WP_CLI::success( $checks . ' Jetpack ' . JETPACK__VERSION . ' local Markdown, Portfolio and image checks.' );
