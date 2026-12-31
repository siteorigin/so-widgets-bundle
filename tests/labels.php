<?php
/**
 * Check authored formatting through a form edit, a native block and the copy
 * left behind for visitors when the plugin is deactivated. No post writes.
 */
use SiteOrigin\Widgets\Blocks;
use SiteOrigin\Widgets\Catalog;
use SiteOrigin\Widgets\Html;

defined( 'WP_CLI' ) && WP_CLI || exit;

$count  = 0;
$expect = static function ( $pass, string $reason ) use ( &$count ) {
	if ( ! $pass ) {
		throw new RuntimeException( $reason );
	}
	++$count;
};

$fixtures = require __DIR__ . '/examples.php';
$fixtures['sow-image-grid']['display']['title_position']              = 'below';
$fixtures['sow-simple-masonry']['title']['position']                  = 'below';
$fixtures['sow-cta']['design']['fonts']['title_tag']                  = 'h4';
$fixtures['sow-contact-form']['fields']                               = array(
	array(
		'name' => 'shore',
		'type' => 'text',
	),
);
$fixtures['sow-contact-form']['settings']['required_field_indicator'] = true;
$fixtures['sow-hero']['frames'][0]['content']                        .= ' [buttons]';

// A real theme may treat every widget_title as literal text. 1.x formatted
// headings were rendered from the widget itself, including on Vantage.
$plain_label = static function ( $text ) {
	return esc_html( $text );
};
add_filter( 'widget_title', $plain_label, 999 );
try {
	$formatted = array(
		'sow-accordion'            => 'title panels.0.title',
		'sow-blog'                 => 'title',
		'sow-button'               => 'text',
		'sow-button-grid'          => 'buttons.0.widget.text',
		'sow-contact-form'         => 'title',
		'sow-cta'                  => 'title sub_title button.text',
		'sow-editor'               => 'title text',
		'sow-features'             => 'features.0.title features.0.text features.0.more_text',
		'sow-headline'             => 'headline.text sub_headline.text',
		'sow-hero'                 => 'frames.0.buttons.0.button.text',
		'sow-image'                => 'title',
		'sow-image-grid'           => 'images.0.title',
		'sow-price-table'          => 'title columns.0.title columns.0.price columns.0.sale_price columns.0.per columns.0.features.0.text',
		'sow-recent-posts'         => 'title',
		'sow-simple-masonry'       => 'widget_title items.0.title',
		'sow-social-media-buttons' => 'title',
		'sow-tabs'                 => 'title tabs.0.title',
		'sow-testimonials'         => 'title testimonials.0.text',
		'sow-video'                => 'title',
	);
	$literal   = array(
		'sow-anything-carousel'    => 'title items.0.title',
		'sow-button'               => 'attributes.title',
		'sow-contact-form'         => 'fields.0.label settings.submit_text settings.required_field_indicator_message',
		'sow-features'             => 'features.0.icon_title',
		'sow-image'                => 'alt',
		'sow-image-grid'           => 'images.0.alt',
		'sow-post-carousel'        => 'title',
		'sow-price-table'          => 'columns.0.button columns.0.features.0.hover',
		'sow-social-media-buttons' => 'networks.0.icon_title',
		'sow-testimonials'         => 'testimonials.0.name testimonials.0.location',
	);
	foreach ( Catalog::all() as $definition ) {
		list( $class, $base ) = $definition;
		$input                = $fixtures[ $base ];
		$markers              = array();
		foreach ( array( $formatted, $literal ) as $escape => $paths ) {
			if ( ! isset( $paths[ $base ] ) ) {
				continue;
			}
			foreach ( explode( ' ', $paths[ $base ] ) as $path ) {
				$marker = 'Cliff <em>Ridge' . count( $markers ) . '</em>';
				_wp_array_set( $input, explode( '.', $path ), $marker );
				$markers[ $path ] = array( $marker, $escape ? esc_html( $marker ) : $marker );
			}
		}
		if ( ! $markers ) {
			continue;
		}
		$widget = Catalog::widget( $class );
		$draft  = $widget->update_without_saving( $input );
		$stored = $widget->update( $draft, $input );
		$source = get_comment_delimited_block_content(
			Catalog::block( $class ),
			array(
				'widgetClass' => $class,
				'widgetData'  => $stored,
			),
			''
		);
		$saved  = Blocks::rewrite( $source, '', get_current_user_id() );
		$parsed = parse_blocks( $saved )[0];
		$views  = array(
			'widget' => $widget->html( $stored ),
			'block'  => do_blocks( $saved ),
		);
		foreach ( $markers as $path => $pair ) {
			list( $marker, $rendered ) = $pair;
			$keys                      = explode( '.', $path );
			$field                     = $base . ' ' . $path;
			$expect( $marker === _wp_array_get( $draft, $keys ), $field . ' draft value' );
			$expect( $marker === _wp_array_get( $stored, $keys ), $field . ' saved value' );
			$expect( $marker === _wp_array_get( $parsed['attrs']['widgetData'], $keys ), $field . ' block attributes' );
			foreach ( $views as $context => $html ) {
				$expect( false !== strpos( $html, $rendered ), $field . ' presentation in ' . $context );
			}
			if ( $marker === $rendered || ( 'title' === $path && in_array( $base, array( 'sow-anything-carousel', 'sow-post-carousel' ), true ) ) ) {
				$expect( false !== strpos( $parsed['innerHTML'], $rendered ), $field . ' presentation in the saved copy' );
			}
		}
	}
	// Captions exposed only for particular media, layouts and post contexts.
	$conditional = array(
		'sow-contact-form'  => 'fields.0.required.missing_message',
		'sow-hero'          => 'frames.0.background.alt',
		'sow-icon'          => 'title',
		'sow-layout-slider' => 'frames.0.background.alt',
		'sow-price-table'   => 'columns.0.image_title columns.0.image_alt',
		'sow-recent-posts'  => 'recent_settings.excerpt_trim recent_settings.read_more_text',
		'sow-taxonomy'      => 'title',
	);
	foreach ( $conditional as $base => $fields ) {
		$example = $fixtures[ $base ];
		$marker  = 'Garden <em>path</em>';
		foreach ( explode( ' ', $fields ) as $path ) {
			_wp_array_set( $example, explode( '.', $path ), $marker );
		}
		$result = Catalog::widget( $base )->update_without_saving( $example );
		foreach ( explode( ' ', $fields ) as $path ) {
			$expect( $marker === _wp_array_get( $result, explode( '.', $path ) ), $base . ' ' . $path . ' conditional field value' );
		}
	}
	$button = Catalog::widget( 'button' );
	// In a block, core can still apply the site's typography after the
	// widget returns. Classic Page Builder inserts its labels later.
	$invitation = 'LET\'S TALK about "the trail"';
	foreach ( array( $invitation, '<em>' . $invitation . '</em>' ) as $label ) {
		$buttonData = array(
			'text' => $label,
			'url'  => '#contact',
		);
		$live       = $button->html( $buttonData );
		$expect( false !== strpos( $live, $label ), 'Keep literal quotes in a live inline label until the content filters run.' );
		$expect( false !== strpos( wptexturize( $live ), wptexturize( $label ) ), 'Let the active WordPress typography rules format plain and emphasized labels alike.' );
		$expect( $label === $button->update_without_saving( $buttonData )['text'], 'A display choice must not change an apostrophe in the editor.' );
	}
	$expect( 'R&amp;D &#039;Guide&#039;' === Html::inline( 'R&D &#039;Guide&#039;' ), 'Leave deliberately encoded punctuation alone and escape ampersands.' );
	foreach ( array( 'Shore & Hill', 'Shore &amp; Hill', 'A  coast %20 walk', 'Cafés “nearby”' ) as $label ) {
		$expect( $label === $button->update_without_saving( array( 'text' => $label ) )['text'], 'Plain label stays exact: ' . $label );
	}
	$label = '<span class="badge">Try</span><br><em>Today</em>';
	$expect(
		false !== strpos(
			$button->html(
				array(
					'url'  => '/walk/',
					'text' => $label,
				)
			),
			$label
		),
		'Inline spans and line breaks remain in a button label.'
	);
	$one_link = Html::inline( '<a href="/guide/">Guide <strong>included</strong></a>' );
	$expect( 'Guide <strong>included</strong>' === $one_link, 'Text and emphasis survive inside an existing interactive label.' );
	$heading = Html::title( '<a href="/plan/">Route <em>map</em></a>', array(), '/extra/' );
	$expect( 1 === substr_count( $heading, '<a ' ) && false === strpos( $heading, '/extra/' ), 'A linked formatted heading never gets a second destination.' );
	$expect( false !== strpos( Html::title( '&lt;em&gt;Example&lt;/em&gt;' ), '&lt;em&gt;Example&lt;/em&gt;' ), 'Code samples in a title stay literal.' );
} finally {
	remove_filter( 'widget_title', $plain_label, 999 );
}
// A plain URL field is still a destination. A text sanitizer can remove
// percent-encoded path bytes, spaces, query values or mail subjects.
$protocols = static function ( $values ) {
	$values[] = 'guide';
	return $values;
};
$has_url   = static function ( $html, $destination ) {
	$processor = new WP_HTML_Tag_Processor( $html );
	while ( $processor->next_tag() ) {
		if ( $processor->get_attribute( 'href' ) === $destination || $processor->get_attribute( 'src' ) === $destination ) {
			return true;
		}
	}
	return false;
};
// A zero is a label. It must survive separately from an empty heading.
$carousel = Catalog::widget( 'anything-carousel' );
foreach ( array( '0', 0, '' ) as $name ) {
	$values = array(
		'title' => $name,
		'items' => array(
			array(
				'title'        => $name,
				'content_text' => 'Continue',
			),
		),
	);
	$copy   = Blocks::rewrite(
		get_comment_delimited_block_content(
			Catalog::block( get_class( $carousel ) ),
			array(
				'widgetClass' => get_class( $carousel ),
				'widgetData'  => $values,
			),
			''
		)
	);
	foreach ( array( $carousel->html( $values ), $carousel->html( $values, array(), true ), parse_blocks( $copy )[0]['innerHTML'] ) as $markup ) {
		$expect( ( '' === $name ? 0 : 2 ) === substr_count( $markup, '>0</' ) && false !== strpos( $markup, 'Continue' ), 'Carousel and item headings display zero without inventing a label for empty titles.' );
	}
}

$lottie = Catalog::widget( 'lottie-player' );
$file   = 'https://media.example.test/trail.json';
$hits   = 0;
add_shortcode(
	'sowb_missing_player_target',
	static function () use ( &$hits ) {
		++$hits;
		return '/another/';
	}
);
try {
	foreach ( array( '[sowb_missing_player_target]', 'http://[sowb_missing_player_target]' ) as $target ) {
		$item   = array(
			'url'           => $target,
			'file_fallback' => $file,
		);
		$stored = $lottie->update( $item, array() );
		foreach ( array( $lottie->html( $item ), $lottie->html( $stored ), $lottie->html( $stored, array(), true ) ) as $markup ) {
			$expect( $has_url( $markup, $file ) && false === strpos( $markup, 'sowb_missing_player_target' ) && false === strpos( $markup, 'data-link=' ), 'A placeholder destination leaves a working animation file link.' );
		}
		$expect( '' === $lottie->html( array( 'file_fallback' => $target ), array(), true ), 'An unsupported animation source produces no broken fallback URL.' );
	}
	$expect( 0 === $hits, 'A Lottie link never executes a shortcode provider.' );
} finally {
	remove_shortcode( 'sowb_missing_player_target' );
}
foreach ( array( '#route', '/?filters[location][country]=za&tags[]=walks', 'https://[::1]/view/' ) as $target ) {
	$item = array(
		'url'           => $target,
		'file_fallback' => $file,
	);
	foreach ( array( true, false ) as $portable ) {
		$expect( $has_url( $lottie->html( $item, array(), $portable ), esc_url_raw( $target ) ), 'Real fragment, query and IPv6 destinations remain usable.' );
	}
}

add_filter( 'siteorigin_esc_url_protocols', $protocols );
try {
	$encoded = 'https://example.test/caf%C3%A9/?q=one%20two&next=%2Fwalk%2F';
	$targets = array(
		'sow-button'               => 'url',
		'sow-headline'             => 'headline.destination_url',
		'sow-image'                => 'url',
		'sow-social-media-buttons' => 'networks.0.url',
		'sow-testimonials'         => 'testimonials.0.url',
		'sow-hero'                 => 'frames.0.background.videos.0.url',
		'sow-layout-slider'        => 'frames.0.background.videos.0.url',
		'sow-slider'               => 'frames.0.background_videos.0.url',
	);
	foreach ( $targets as $name => $path ) {
		$video   = false !== strpos( $path, 'videos.' );
		$value   = $video ? str_replace( '/?q', '/hill%20walk.mp4?q', $encoded ) : $encoded;
		$keys    = explode( '.', $path );
		$example = $fixtures[ $name ];
		_wp_array_set( $example, $keys, $value );
		$widget = Catalog::widget( $name );
		$input  = $widget->update_without_saving( $example );
		$stored = $widget->update( $input, $example );
		$expect( _wp_array_get( $stored, $keys ) === $value, $name . ' stores exact URL bytes after a draft and save.' );
		$expect( $has_url( $widget->html( $stored ), $value ), $name . ' renders a decodable URL.' );
		$expect( $has_url( $widget->html( $stored, array(), true ), $value ), $name . ' copies a decodable URL.' );
	}
	$network = Catalog::widget( 'social-media-buttons' );
	foreach ( array(
		array( 'rss', 'guide://route/caf%C3%A9' ),
		array( 'steam', 'steam://store/100' ),
		array( 'skype', 'skype:coast?call' ),
		array( 'phone', '+1 212 555 0100', 'tel:+12125550100' ),
		array( 'envelope', 'guide+city@example.test', 'mailto:guide+city@example.test' ),
		array( 'envelope', 'mailto:guide@example.test?subject=Find%20us' ),
		array( 'rss', '#about%20us' ),
		array( 'rss', 'example.test/wild%20places', 'http://example.test/wild%20places' ),
	) as $case ) {
		list( $name, $url ) = $case;
		$input              = $network->update_without_saving(
			array(
				'networks' => array(
					array(
						'name' => $name,
						'url'  => $url,
					),
				),
			)
		);
		$expect( $input['networks'][0]['url'] === $url, $name . ' keeps its authored destination.' );
		$expect( $has_url( $network->html( $input ), $case[2] ?? $url ), $name . ' opens its registered destination.' );
		$expect( $has_url( $network->html( $input, array(), true ), $case[2] ?? $url ), $name . ' keeps the same destination when disabled.' );
	}
} finally {
	remove_filter( 'siteorigin_esc_url_protocols', $protocols );
}
WP_CLI::success( $count . ' widget label checks passed.' );
